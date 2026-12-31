<?php
namespace App\Core;

use App\Models\FamilySubscription;

/**
 * Webhooks sortants signés (docs/WEBHOOKS.md).
 *
 * - emit() n'ouvre AUCUNE connexion : il met des envois en file (webhook_deliveries) pour les points d'accès actifs de la famille qui ont choisi
 *   l'événement. Il ne lève jamais d'exception : une automatisation ne doit jamais empêcher d'ajouter un événement ou une tâche.
 * - processDue() est appelé par cron.php (chaque minute) : envoi, nouvelles tentatives espacées, désactivation après échecs répétés.
 * - Les adresses de destination suivent la règle de LinkPreview / CalDAV : https uniquement, adresse privée ou réservée refusée, connexion fixée sur
 *   l'adresse vérifiée (pas de seconde résolution DNS), aucune redirection suivie.
 * - Signature : X-FamilyBoard-Signature = sha256=HMAC-SHA256(secret, « horodatage.corps »), horodatage dans X-FamilyBoard-Timestamp (anti-rejeu :
 *   le destinataire refuse un horodatage trop ancien).
 * - Données minimales : titres, identifiants, dates. Jamais de santé, de journal parental, de position, ni d'événement lié à une garde partagée.
 */
class Webhooks
{
    /** événement → libellé affiché. Liste stable et documentée : ne pas renommer une clé existante. */
    public const EVENTS = [
        'event.created'       => 'Événement du calendrier ajouté',
        'event.updated'       => 'Événement du calendrier modifié',
        'event.deleted'       => 'Événement du calendrier supprimé',
        'task.created'        => 'Tâche ajoutée',
        'task.completed'      => 'Tâche terminée',
        'shopping.item_added' => 'Article ajouté à une liste de courses',
        'document.added'      => 'Document ajouté',
    ];

    public const MAX_ENDPOINTS_PER_FAMILY = 5;
    /** Délais avant la nouvelle tentative n° 2, 3, 4, 5 (secondes) ; après la 5e tentative l'envoi est abandonné. */
    public const RETRY_DELAYS = [60, 300, 1800, 7200];
    public const MAX_ATTEMPTS = 5;
    /** Envois abandonnés d'affilée avant désactivation du point d'accès. */
    public const DISABLE_AFTER_FAILURES = 5;
    public const RETENTION_DAYS = 30;
    private const BODY_LIMIT = 65536;

    /** Remplacé par les tests : fn(string $url, string $ip, array $headers, string $body): array{code:int,error:?string}. */
    public static $transport = null;

    // ── Mise en file ───────────────────────────────────────────

    /** @param array<string,mixed> $data données de l'événement (déjà minimales) */
    public static function emit(int $familyId, string $event, array $data): void
    {
        try {
            if (!isset(self::EVENTS[$event])) return;
            $endpoints = Database::fetchAll('SELECT id, events FROM webhook_endpoints WHERE family_id = ? AND is_active = 1', [$familyId]);
            if (!$endpoints) return;
            if (!FamilySubscription::isPremium($familyId)) return;   // fonction Premium : rien n'est envoyé hors abonnement
            foreach ($endpoints as $ep) {
                if (!in_array($event, self::splitEvents((string)$ep['events']), true)) continue;
                self::enqueue((int)$ep['id'], $familyId, $event, $data);
            }
        } catch (\Throwable $e) {
            error_log('Webhooks::emit : ' . $e->getMessage());
        }
    }

    /** Met un envoi en file pour un point d'accès précis (utilisé aussi par le bouton « Tester »). */
    public static function enqueue(int $endpointId, int $familyId, string $event, array $data): int
    {
        $payload = json_encode([
            'id'         => bin2hex(random_bytes(8)),
            'event'      => $event,
            'created_at' => gmdate('c'),
            'family_id'  => $familyId,
            'data'       => $data,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        return Database::insert(
            "INSERT INTO webhook_deliveries (endpoint_id, family_id, event, payload, status, attempts, next_attempt_at, created_at)
             VALUES (?, ?, ?, ?, 'pending', 0, UTC_TIMESTAMP(), UTC_TIMESTAMP())",
            [$endpointId, $familyId, $event, $payload]
        );
    }

    /** @return list<string> */
    public static function splitEvents(string $csv): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $csv)), fn($e) => isset(self::EVENTS[$e])));
    }

    /** Événement de calendrier → webhook ; ignoré s'il est lié à une garde partagée (donnée de coparentalité). */
    public static function emitCalendarEvent(string $name, ?array $event): void
    {
        if (!$event || trim((string)($event['custody_schedule_ids'] ?? '')) !== '') return;
        self::emit((int)$event['family_id'], $name, [
            'id' => (int)$event['id'], 'title' => (string)$event['title'],
            'start_datetime' => $event['start_datetime'] ?? null, 'end_datetime' => $event['end_datetime'] ?? null,
            'all_day' => !empty($event['is_all_day']), 'location' => $event['location'] ?? null,
        ]);
    }

    /** Tâche ou article de courses (selon le type de la liste) → webhook. */
    public static function emitTask(string $name, array $task, array $list): void
    {
        $isShopping = ($list['type'] ?? 'tasks') === 'shopping';
        if ($name === 'task.created' && $isShopping) $name = 'shopping.item_added';
        elseif ($isShopping) return;   // « terminé » sur une liste de courses : pas d'événement dédié
        self::emit((int)$list['family_id'], $name, [
            'id' => (int)$task['id'], 'list_id' => (int)$list['id'], 'list_name' => (string)($list['name'] ?? ''), 'title' => (string)$task['title'],
            'due_date' => $task['due_date'] ?? null,
        ] + ($name === 'task.completed' ? ['completed' => true] : []));
    }

    /** Document ajouté → webhook (identifiant et titre) ; ignoré s'il est lié à une garde partagée. */
    public static function emitDocument(int $familyId, int $id, string $title, array $custodyScheduleIds): void
    {
        if ($custodyScheduleIds) return;
        self::emit($familyId, 'document.added', ['id' => $id, 'title' => $title]);
    }

    // ── Points d'accès ─────────────────────────────────────────

    /** @return array<string,mixed>|null */
    public static function findForFamily(int $id, int $familyId): ?array
    {
        return Database::fetch('SELECT * FROM webhook_endpoints WHERE id = ? AND family_id = ?', [$id, $familyId]);
    }

    /** @return list<array<string,mixed>> */
    public static function listForFamily(int $familyId): array
    {
        return Database::fetchAll('SELECT * FROM webhook_endpoints WHERE family_id = ? ORDER BY id', [$familyId]);
    }

    /** @return list<array<string,mixed>> */
    public static function recentDeliveries(int $endpointId, int $limit = 10): array
    {
        return Database::fetchAll(
            'SELECT id, event, status, attempts, response_code, error, created_at, delivered_at FROM webhook_deliveries WHERE endpoint_id = ? ORDER BY id DESC LIMIT ' . max(1, min(50, $limit)),
            [$endpointId]
        );
    }

    public static function newSecret(): string
    {
        return 'whsec_' . bin2hex(random_bytes(24));
    }

    /**
     * Crée un point d'accès. Retourne [id, secret en clair (à montrer une seule fois)].
     * @param list<string> $events
     * @throws ValidationException
     */
    public static function create(int $familyId, int $userId, string $label, string $url, array $events): array
    {
        $label = trim($label);
        if ($label === '' || mb_strlen($label) > 100) throw new ValidationException('Le nom est obligatoire (100 caractères au plus).', ['label']);
        $url = trim($url);
        $err = self::checkUrl($url);
        if ($err !== null) throw new ValidationException($err, ['url']);
        $events = array_values(array_intersect(array_keys(self::EVENTS), $events));
        if (!$events) throw new ValidationException('Choisissez au moins un événement.', ['events']);
        $count = (int)(Database::fetch('SELECT COUNT(*) c FROM webhook_endpoints WHERE family_id = ?', [$familyId])['c'] ?? 0);
        if ($count >= self::MAX_ENDPOINTS_PER_FAMILY) throw new ValidationException('Limite atteinte : ' . self::MAX_ENDPOINTS_PER_FAMILY . ' points d\'accès par famille.', []);
        $secret = self::newSecret();
        $id = Database::insert(
            'INSERT INTO webhook_endpoints (family_id, created_by, label, url, secret_enc, events) VALUES (?, ?, ?, ?, ?, ?)',
            [$familyId, $userId, $label, $url, Crypto::encrypt($secret), implode(',', $events)]
        );
        return [$id, $secret];
    }

    public static function regenerateSecret(int $id, int $familyId): ?string
    {
        if (!self::findForFamily($id, $familyId)) return null;
        $secret = self::newSecret();
        Database::execute('UPDATE webhook_endpoints SET secret_enc = ? WHERE id = ? AND family_id = ?', [Crypto::encrypt($secret), $id, $familyId]);
        return $secret;
    }

    public static function setActive(int $id, int $familyId, bool $active): void
    {
        Database::execute(
            'UPDATE webhook_endpoints SET is_active = ?, consecutive_failures = 0, disabled_reason = NULL WHERE id = ? AND family_id = ?',
            [$active ? 1 : 0, $id, $familyId]
        );
    }

    public static function delete(int $id, int $familyId): void
    {
        Database::execute('DELETE FROM webhook_endpoints WHERE id = ? AND family_id = ?', [$id, $familyId]);
    }

    // ── Adresses de destination ────────────────────────────────

    /** null si l'URL est acceptable, sinon le message d'erreur (en français). Ne fait pas de requête. */
    public static function checkUrl(string $url): ?string
    {
        if ($url === '' || mb_strlen($url) > 500) return 'L\'adresse est obligatoire (500 caractères au plus).';
        $p = parse_url($url);
        if (!$p || ($p['scheme'] ?? '') !== 'https' || empty($p['host'])) return 'L\'adresse doit commencer par https://.';
        if (isset($p['user']) || isset($p['pass'])) return 'L\'adresse ne doit pas contenir d\'identifiant ni de mot de passe : utilisez la signature.';
        if (self::publicIp($p['host']) === null) return 'Adresse refusée : l\'hôte est introuvable ou pointe vers une adresse privée ou réservée.';
        return null;
    }

    /** Adresse IPv4 publique de l'hôte, ou null (hôte introuvable, privé, réservé, loopback…). */
    public static function publicIp(string $host): ?string
    {
        $host = trim($host, '[]');
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : (gethostbyname($host) !== $host ? gethostbyname($host) : null);
        if ($ip === null || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) return null;
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false ? $ip : null;
    }

    // ── Envoi ──────────────────────────────────────────────────

    /** Signature d'un envoi : sha256=hex(HMAC-SHA256(secret, horodatage . '.' . corps)). */
    public static function sign(string $secret, int $timestamp, string $body): string
    {
        return 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret);
    }

    /** Envoie les livraisons dues. Retourne le nombre de livraisons traitées. */
    public static function processDue(int $limit = 25): int
    {
        $rows = Database::fetchAll(
            "SELECT d.*, e.url, e.secret_enc, e.is_active, e.family_id AS ep_family FROM webhook_deliveries d JOIN webhook_endpoints e ON e.id = d.endpoint_id
             WHERE d.status = 'pending' AND d.next_attempt_at <= UTC_TIMESTAMP() ORDER BY d.id LIMIT " . max(1, min(100, $limit))
        );
        $done = 0;
        foreach ($rows as $d) {
            // Réservation : un autre passage du cron ne reprend pas la même livraison ; sans réponse, elle redevient due après 5 minutes.
            $claimed = Database::execute(
                "UPDATE webhook_deliveries SET next_attempt_at = UTC_TIMESTAMP() + INTERVAL 5 MINUTE WHERE id = ? AND status = 'pending' AND next_attempt_at <= UTC_TIMESTAMP()",
                [$d['id']]
            );
            if ($claimed !== 1) continue;
            self::attempt($d);
            $done++;
        }
        return $done;
    }

    /** @param array<string,mixed> $d ligne de livraison jointe à son point d'accès */
    private static function attempt(array $d): void
    {
        $attempts = (int)$d['attempts'] + 1;
        $code = null; $error = null;
        try {
            if (!(int)$d['is_active']) throw new \RuntimeException('Point d\'accès désactivé');
            if ((int)$d['family_id'] !== (int)$d['ep_family']) throw new \RuntimeException('Famille incohérente');
            $secret = Crypto::decrypt((string)$d['secret_enc']);
            if ($secret === null) throw new \RuntimeException('Secret illisible (clé de chiffrement changée ?)');
            $host = (string)(parse_url((string)$d['url'], PHP_URL_HOST) ?? '');
            if (($e = self::checkUrl((string)$d['url'])) !== null) throw new \RuntimeException($e);
            $ip = self::publicIp($host);
            if ($ip === null) throw new \RuntimeException('Adresse non publique');
            $ts = time();
            $body = (string)$d['payload'];
            $headers = [
                'Content-Type: application/json',
                'User-Agent: FamilyBoard-Webhook/1',
                'X-FamilyBoard-Event: ' . $d['event'],
                'X-FamilyBoard-Delivery: ' . (json_decode($body, true)['id'] ?? $d['id']),
                'X-FamilyBoard-Timestamp: ' . $ts,
                'X-FamilyBoard-Signature: ' . self::sign($secret, $ts, $body),
            ];
            $res = (self::$transport ?? [self::class, 'post'])((string)$d['url'], $ip, $headers, $body);
            $code = (int)$res['code']; $error = $res['error'] ?? null;
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }
        $ok = $code !== null && $code >= 200 && $code < 300;
        $error = $ok ? null : mb_substr((string)($error ?? ('Réponse HTTP ' . $code)), 0, 255);

        if ($ok) {
            Database::execute("UPDATE webhook_deliveries SET status='sent', attempts=?, response_code=?, error=NULL, delivered_at=UTC_TIMESTAMP() WHERE id=?", [$attempts, $code, $d['id']]);
            Database::execute('UPDATE webhook_endpoints SET consecutive_failures = 0, last_success_at = UTC_TIMESTAMP() WHERE id = ?', [$d['endpoint_id']]);
            return;
        }
        if ($attempts >= self::MAX_ATTEMPTS) {
            Database::execute("UPDATE webhook_deliveries SET status='failed', attempts=?, response_code=?, error=? WHERE id=?", [$attempts, $code, $error, $d['id']]);
            Database::execute('UPDATE webhook_endpoints SET consecutive_failures = consecutive_failures + 1, last_failure_at = UTC_TIMESTAMP() WHERE id = ?', [$d['endpoint_id']]);
            Database::execute(
                "UPDATE webhook_endpoints SET is_active = 0, disabled_reason = 'Désactivé après des échecs répétés' WHERE id = ? AND consecutive_failures >= ?",
                [$d['endpoint_id'], self::DISABLE_AFTER_FAILURES]
            );
            return;
        }
        $delay = self::RETRY_DELAYS[$attempts - 1] ?? 43200;
        Database::execute(
            "UPDATE webhook_deliveries SET attempts=?, response_code=?, error=?, next_attempt_at = UTC_TIMESTAMP() + INTERVAL $delay SECOND WHERE id=?",
            [$attempts, $code, $error, $d['id']]
        );
        Database::execute('UPDATE webhook_endpoints SET last_failure_at = UTC_TIMESTAMP() WHERE id = ?', [$d['endpoint_id']]);
    }

    /**
     * Requête POST réelle, connexion fixée sur $pinnedIp (aucune seconde résolution DNS), sans redirection, délais courts, réponse limitée.
     * Public pour pouvoir être testée contre un serveur local ; la validation de l'adresse se fait avant (checkUrl / publicIp).
     * @param list<string> $headers
     * @return array{code:int,error:?string}
     */
    public static function post(string $url, string $pinnedIp, array $headers, string $body): array
    {
        if (!function_exists('curl_init')) return ['code' => 0, 'error' => 'cURL indisponible'];
        $p = parse_url($url);
        $scheme = $p['scheme'] ?? 'https';
        $port = $p['port'] ?? ($scheme === 'https' ? 443 : 80);
        $received = 0;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_RESOLVE        => [($p['host'] ?? '') . ":$port:$pinnedIp"],
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_WRITEFUNCTION  => function ($ch, $chunk) use (&$received) {
                $received += strlen($chunk);
                return $received > self::BODY_LIMIT ? 0 : strlen($chunk);   // réponse trop volumineuse : on coupe
            },
        ]);
        curl_exec($ch);
        $errno = curl_errno($ch);
        $err = $errno ? curl_error($ch) : null;
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($errno === CURLE_WRITE_ERROR && $code > 0) $err = null;   // coupure volontaire de la réponse
        return ['code' => $code, 'error' => $err];
    }

    /** Purge du journal ancien. */
    public static function purgeOld(): int
    {
        return Database::execute(
            "DELETE FROM webhook_deliveries WHERE created_at < UTC_TIMESTAMP() - INTERVAL " . (int)self::RETENTION_DAYS . " DAY AND status IN ('sent','failed') LIMIT 5000"
        );
    }
}
