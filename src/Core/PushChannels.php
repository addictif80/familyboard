<?php
namespace App\Core;

/**
 * Notifications vers ntfy ou Gotify (serveur de l'utilisateur ou ntfy.sh) en plus du Web Push : utile sur iOS sans PWA installée, ou pour qui préfère une
 * application de notification à lui. Voir docs/NOTIFICATIONS_NTFY_GOTIFY.md.
 *
 * - enqueue() est appelé par Push::sendToUser() ; il ne fait aucune requête réseau (file push_channel_outbox, vidée par cron).
 * - Seuls certains types de notification sortent (liste blanche) : agenda, tâches, documents, garanties, budget, projets, alertes officielles, minuteurs.
 *   Jamais messages privés, mur, journal parental, garde, position, médicaments, courrier.
 * - Respecte les réglages Push de l'utilisateur (catégories désactivées, heures calmes) : ce canal est un autre « tuyau » du Push.
 * - Destinations : mêmes protections que les webhooks (https, hôte public uniquement, connexion fixée sur l'IP vérifiée, pas de redirection).
 */
class PushChannels
{
    /** Types de Notification::create() autorisés. */
    public const TYPES = ['calendar', 'task', 'documents', 'warranties', 'budget', 'projects'];
    /** Catégories autorisées pour les envois directs de Push::sendToUser(). */
    public const CATEGORIES = ['events', 'birthdays', 'tasks', 'shopping', 'expiry', 'recurring', 'official_alerts', 'timers'];
    public const MAX_ATTEMPTS = 3;
    public const RETRY_DELAYS = [60, 600];
    public const DISABLE_AFTER_FAILURES = 5;
    public const RETENTION_DAYS = 7;

    /** Remplacé par les tests : fn(string $url, string $ip, array $headers, string $body): array{code:int,error:?string}. */
    public static $transport = null;

    public static function allowed(?string $type, ?string $category): bool
    {
        return ($type !== null && in_array($type, self::TYPES, true)) || ($category !== null && in_array($category, self::CATEGORIES, true));
    }

    /** Met un message en file si l'utilisateur a un canal actif et que le type est autorisé. Ne lève jamais d'exception. */
    public static function enqueue(int $userId, string $title, string $message, ?string $link, ?string $type, ?string $category): void
    {
        try {
            if (!self::allowed($type, $category)) return;
            $ch = Database::fetch('SELECT user_id FROM user_push_channels WHERE user_id = ? AND is_active = 1', [$userId]);
            if (!$ch) return;
            Database::insert(
                "INSERT INTO push_channel_outbox (user_id, title, message, link, status, attempts, next_attempt_at, created_at) VALUES (?,?,?,?, 'pending', 0, UTC_TIMESTAMP(), UTC_TIMESTAMP())",
                [$userId, mb_substr($title, 0, 200), mb_substr($message, 0, 600), $link !== null ? mb_substr($link, 0, 500) : null]
            );
        } catch (\Throwable $e) {
            error_log('PushChannels::enqueue : ' . $e->getMessage());
        }
    }

    /** @return array<string,mixed>|null configuration de l'utilisateur (sans le jeton en clair) */
    public static function get(int $userId): ?array
    {
        return Database::fetch('SELECT user_id, kind, server_url, topic, is_active, consecutive_failures, disabled_reason, last_success_at, (token_enc IS NOT NULL) AS has_token FROM user_push_channels WHERE user_id = ?', [$userId]);
    }

    /** @throws ValidationException */
    public static function save(int $userId, string $kind, string $serverUrl, string $topic, string $token, bool $keepToken = false): void
    {
        if (!in_array($kind, ['ntfy', 'gotify'], true)) throw new ValidationException('Choisissez ntfy ou Gotify.', ['kind']);
        $serverUrl = rtrim(trim($serverUrl), '/');
        if (($e = Webhooks::checkUrl($serverUrl)) !== null) throw new ValidationException($e, ['server_url']);
        if (mb_strlen($serverUrl) > 300) throw new ValidationException('Adresse trop longue.', ['server_url']);
        $topic = trim($topic);
        if ($kind === 'ntfy') {
            if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $topic)) throw new ValidationException('Sujet ntfy : lettres, chiffres, tiret et souligné (64 caractères au plus).', ['topic']);
        } else {
            $topic = '';
        }
        $token = trim($token);
        $existing = Database::fetch('SELECT token_enc FROM user_push_channels WHERE user_id = ?', [$userId]);
        if ($token === '' && $keepToken && $existing) {
            $tokenEnc = $existing['token_enc'];
        } else {
            if ($kind === 'gotify' && $token === '') throw new ValidationException('Gotify exige le jeton de l\'application.', ['token']);
            if (mb_strlen($token) > 200) throw new ValidationException('Jeton trop long.', ['token']);
            $tokenEnc = $token !== '' ? Crypto::encrypt($token) : null;
        }
        Database::execute(
            'INSERT INTO user_push_channels (user_id, kind, server_url, topic, token_enc, is_active) VALUES (?,?,?,?,?,1)
             ON DUPLICATE KEY UPDATE kind=VALUES(kind), server_url=VALUES(server_url), topic=VALUES(topic), token_enc=VALUES(token_enc), is_active=1, consecutive_failures=0, disabled_reason=NULL',
            [$userId, $kind, $serverUrl, $topic !== '' ? $topic : null, $tokenEnc]
        );
    }

    public static function delete(int $userId): void
    {
        // Les messages en file pour ce canal disparaissent aussitôt : rien ne doit partir vers un serveur que l'utilisateur vient de retirer.
        Database::execute('DELETE FROM push_channel_outbox WHERE user_id = ?', [$userId]);
        Database::execute('DELETE FROM user_push_channels WHERE user_id = ?', [$userId]);
    }

    /** Message de test (file d'envoi, parti à la minute suivante). */
    public static function enqueueTest(int $userId): bool
    {
        if (!Database::fetch('SELECT 1 FROM user_push_channels WHERE user_id = ?', [$userId])) return false;
        Database::insert(
            "INSERT INTO push_channel_outbox (user_id, title, message, link, status, attempts, next_attempt_at, created_at) VALUES (?, 'FamilyBoard', 'Notification de test : ce canal fonctionne.', NULL, 'pending', 0, UTC_TIMESTAMP(), UTC_TIMESTAMP())",
            [$userId]
        );
        return true;
    }

    /** Construit la requête (URL, en-têtes, corps) d'un message ; séparé de l'envoi pour être testable. @return array{url:string,headers:list<string>,body:string} */
    public static function buildRequest(array $channel, ?string $token, string $title, string $message, ?string $absLink): array
    {
        $headers = ['Content-Type: application/json', 'User-Agent: FamilyBoard-Notifier/1'];
        $base = rtrim((string)$channel['server_url'], '/');
        if ($channel['kind'] === 'gotify') {
            if ($token !== null && $token !== '') $headers[] = 'X-Gotify-Key: ' . $token;
            $payload = ['title' => $title, 'message' => $message, 'priority' => 5];
            if ($absLink) $payload['extras'] = ['client::notification' => ['click' => ['url' => $absLink]]];
            return ['url' => $base . '/message', 'headers' => $headers, 'body' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
        }
        if ($token !== null && $token !== '') $headers[] = 'Authorization: Bearer ' . $token;
        $payload = ['topic' => (string)$channel['topic'], 'title' => $title, 'message' => $message];
        if ($absLink) $payload['click'] = $absLink;
        return ['url' => $base, 'headers' => $headers, 'body' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
    }

    /** Envoie les messages dus ; retourne le nombre traité. */
    public static function processDue(int $limit = 30): int
    {
        $rows = Database::fetchAll(
            "SELECT o.*, c.kind, c.server_url, c.topic, c.token_enc, c.is_active FROM push_channel_outbox o JOIN user_push_channels c ON c.user_id = o.user_id
             WHERE o.status = 'pending' AND o.next_attempt_at <= UTC_TIMESTAMP() ORDER BY o.id LIMIT " . max(1, min(100, $limit))
        );
        $done = 0;
        foreach ($rows as $o) {
            $claimed = Database::execute(
                "UPDATE push_channel_outbox SET next_attempt_at = UTC_TIMESTAMP() + INTERVAL 5 MINUTE WHERE id = ? AND status = 'pending' AND next_attempt_at <= UTC_TIMESTAMP()", [$o['id']]
            );
            if ($claimed !== 1) continue;
            self::attempt($o);
            $done++;
        }
        // Messages orphelins (canal supprimé) : rien à envoyer.
        Database::execute("DELETE o FROM push_channel_outbox o LEFT JOIN user_push_channels c ON c.user_id = o.user_id WHERE c.user_id IS NULL");
        return $done;
    }

    private static function attempt(array $o): void
    {
        $attempts = (int)$o['attempts'] + 1;
        $code = null; $error = null;
        try {
            if (!(int)$o['is_active']) throw new \RuntimeException('Canal désactivé');
            $token = $o['token_enc'] !== null ? Crypto::decrypt((string)$o['token_enc']) : null;
            if ($o['token_enc'] !== null && $token === null) throw new \RuntimeException('Jeton illisible (clé de chiffrement changée ?)');
            if (($e = Webhooks::checkUrl((string)$o['server_url'])) !== null) throw new \RuntimeException($e);
            $ip = Webhooks::publicIp((string)parse_url((string)$o['server_url'], PHP_URL_HOST));
            if ($ip === null) throw new \RuntimeException('Adresse non publique');
            $abs = null;
            if (!empty($o['link'])) $abs = preg_match('#^https?://#i', (string)$o['link']) ? (string)$o['link'] : Url::origin() . '/' . ltrim((string)$o['link'], '/');
            $req = self::buildRequest($o, $token, (string)$o['title'], (string)$o['message'], $abs);
            $res = (self::$transport ?? [Webhooks::class, 'post'])($req['url'], $ip, $req['headers'], $req['body']);
            $code = (int)$res['code']; $error = $res['error'] ?? null;
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }
        $ok = $code !== null && $code >= 200 && $code < 300;
        $error = $ok ? null : mb_substr((string)($error ?? ('Réponse HTTP ' . $code)), 0, 255);
        if ($ok) {
            Database::execute("UPDATE push_channel_outbox SET status='sent', attempts=?, error=NULL WHERE id=?", [$attempts, $o['id']]);
            Database::execute('UPDATE user_push_channels SET consecutive_failures = 0, last_success_at = UTC_TIMESTAMP() WHERE user_id = ?', [$o['user_id']]);
            return;
        }
        if ($attempts >= self::MAX_ATTEMPTS) {
            Database::execute("UPDATE push_channel_outbox SET status='failed', attempts=?, error=? WHERE id=?", [$attempts, $error, $o['id']]);
            Database::execute('UPDATE user_push_channels SET consecutive_failures = consecutive_failures + 1 WHERE user_id = ?', [$o['user_id']]);
            Database::execute("UPDATE user_push_channels SET is_active = 0, disabled_reason = 'Désactivé après des échecs répétés' WHERE user_id = ? AND consecutive_failures >= ?", [$o['user_id'], self::DISABLE_AFTER_FAILURES]);
            return;
        }
        $delay = self::RETRY_DELAYS[$attempts - 1] ?? 600;
        Database::execute("UPDATE push_channel_outbox SET attempts=?, error=?, next_attempt_at = UTC_TIMESTAMP() + INTERVAL $delay SECOND WHERE id=?", [$attempts, $error, $o['id']]);
    }

    /** Dernier état utile à l'affichage : derniers messages de l'utilisateur. @return list<array<string,mixed>> */
    public static function recent(int $userId, int $limit = 5): array
    {
        return Database::fetchAll('SELECT title, status, attempts, error, created_at FROM push_channel_outbox WHERE user_id = ? ORDER BY id DESC LIMIT ' . max(1, min(20, $limit)), [$userId]);
    }

    public static function purgeOld(): int
    {
        return Database::execute("DELETE FROM push_channel_outbox WHERE created_at < UTC_TIMESTAMP() - INTERVAL " . (int)self::RETENTION_DAYS . " DAY AND status IN ('sent','failed') LIMIT 5000");
    }
}
