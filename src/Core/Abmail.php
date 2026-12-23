<?php
namespace App\Core;

use App\Models\AbmailSettings;

/**
 * Client de l'API d'intégration FamilyBoard d'abmailserver (/api/v1/familyboard/…) et fabrique des
 * jetons de connexion unique vers son webmail. FamilyBoard ne connaît aucun mot de passe de
 * messagerie : les familles n'en ont pas, on n'entre dans leur courrier que par un jeton signé.
 */
class Abmail
{
    private const TIMEOUT = 15;

    /** Durée de vie d'un jeton de connexion unique (le serveur accepte 120 s au maximum). */
    public const SSO_TTL = 60;

    /** @return array{status:int,json:?array,error:?string} */
    public static function request(string $method, string $path, ?array $body = null): array
    {
        $base = AbmailSettings::baseUrl();
        if (!str_starts_with($base, 'https://') || AbmailSettings::apiToken() === '') {
            return ['status' => 0, 'json' => null, 'error' => 'Intégration abmailserver non configurée.'];
        }
        $ch = curl_init($base . '/api/v1/familyboard' . $path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
            CURLOPT_USERAGENT      => 'FamilyBoard/1.0',
            CURLOPT_HTTPHEADER     => array_filter([
                'Authorization: Bearer ' . AbmailSettings::apiToken(),
                'Accept: application/json',
                $body !== null ? 'Content-Type: application/json' : null,
            ]),
        ]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false) return ['status' => 0, 'json' => null, 'error' => 'abmailserver injoignable : ' . ($err ?: 'erreur réseau')];
        $json = json_decode((string)$raw, true);
        return ['status' => $status, 'json' => is_array($json) ? $json : null, 'error' => null];
    }

    /**
     * Extrait les adresses d'une réponse de création/lecture de famille. Formes acceptées :
     *  {family_address, scan_address} · {addresses:{family, scan}} · {family:"…"|{address}, scan:"…"|{address}}
     * @return array{family:string,scan:string}|null
     */
    public static function extractAddresses(?array $j): ?array
    {
        if (!$j) return null;
        $j = $j['data'] ?? $j;
        $pick = function ($v) { return is_array($v) ? ($v['address'] ?? $v['email'] ?? null) : $v; };
        $family = $j['family_address'] ?? $pick($j['addresses']['family'] ?? null) ?? $pick($j['family'] ?? null);
        $scan   = $j['scan_address']   ?? $pick($j['addresses']['scan'] ?? null)   ?? $pick($j['scan'] ?? null);
        $ok = fn($a) => is_string($a) && preg_match('/^[a-z0-9._-]+@[a-z0-9.-]+\.[a-z]{2,}$/i', $a);
        return ($ok($family) && $ok($scan)) ? ['family' => strtolower($family), 'scan' => strtolower($scan)] : null;
    }

    /** @return array{ok:bool,status:int,addresses:?array,error:?string,conflict:bool} */
    public static function createFamily(string $slug): array
    {
        $r = self::request('POST', '/families', ['slug' => $slug]);
        if ($r['error']) return ['ok' => false, 'status' => 0, 'addresses' => null, 'error' => $r['error'], 'conflict' => false];
        if ($r['status'] === 200 || $r['status'] === 201) {
            $addr = self::extractAddresses($r['json']);
            return $addr
                ? ['ok' => true, 'status' => $r['status'], 'addresses' => $addr, 'error' => null, 'conflict' => false]
                : ['ok' => false, 'status' => $r['status'], 'addresses' => null, 'error' => 'Réponse d\'abmailserver sans adresses exploitables.', 'conflict' => false];
        }
        $msg = match (true) {
            $r['status'] === 409 => 'Adresse déjà utilisée.',
            $r['status'] === 422 => 'Identifiant de messagerie invalide.',
            in_array($r['status'], [401, 403], true) => 'Jeton d\'API refusé par abmailserver.',
            $r['status'] === 404 => 'Intégration désactivée côté abmailserver.',
            default => 'Réponse inattendue d\'abmailserver (HTTP ' . $r['status'] . ').',
        };
        return ['ok' => false, 'status' => $r['status'], 'addresses' => null, 'error' => $msg, 'conflict' => $r['status'] === 409];
    }

    /**
     * Test de connexion : jeton accepté et intégration prête côté abmailserver ? (GET /ping, droit familyboard:read)
     * @return array{ok:bool,error:?string,details:array<string,string>}
     */
    public static function ping(): array
    {
        $r = self::request('GET', '/ping');
        $fail = fn(string $e) => ['ok' => false, 'error' => $e, 'details' => []];
        if ($r['error']) return $fail($r['error']);
        $code = is_array($r['json']) ? (string)($r['json']['error'] ?? '') : '';
        switch (true) {
            case in_array($r['status'], [401, 403], true): return $fail('Jeton refusé par abmailserver (droit familyboard:read requis).');
            case $r['status'] === 503 && $code === 'disabled': return $fail("Intégration désactivée côté abmailserver (Console → Réglages → « Intégration FamilyBoard »).");
            case $r['status'] === 409 && $code === 'domain_not_configured': return $fail("Domaine des familles non choisi (ou inactif) côté abmailserver.");
            case $r['status'] === 404: return $fail('Route /ping absente : mettre abmailserver à jour.');
            case $r['status'] !== 200: return $fail('Réponse inattendue (HTTP ' . $r['status'] . ').');
        }
        // Détails d'état : seulement des booléens ou de courts textes, jamais une valeur dont le nom évoque un secret.
        $details = [];
        foreach ((array)$r['json'] as $k => $v) {
            if ($k === 'ok' || !is_string($k)) continue;
            if (is_bool($v)) $details[$k] = $v ? 'oui' : 'non';
            elseif (is_string($v) && strlen($v) <= 80 && !preg_match('/secret|token|key|password/i', $k)) $details[$k] = $v;
        }
        return ['ok' => true, 'error' => null, 'details' => $details];
    }

    /** Messages non lus de la boîte de la famille ; null si indisponible. */
    public static function unread(string $slug): ?int
    {
        $r = self::request('GET', '/families/' . rawurlencode($slug) . '/unread');
        if ($r['status'] !== 200 || !is_array($r['json']) || !isset($r['json']['unread'])) return null;
        return max(0, (int)$r['json']['unread']);
    }

    /**
     * Les plus récents messages non lus de la boîte de la famille (GET /families/{slug}/unread/messages?limit=n).
     * Réponse attendue : {"unread":n,"messages":[{"folder","uid","subject","from":"…"|{name,address},"date"}]}.
     * @return array{unread:?int,messages:?array<int,array{folder:string,uid:int,subject:string,from:string,date:?string}>}
     *         messages = null si la route n'existe pas (serveur plus ancien) ou si le serveur ne répond pas.
     */
    public static function unreadMessages(string $slug, int $limit = 5): array
    {
        $r = self::request('GET', '/families/' . rawurlencode($slug) . '/unread/messages?limit=' . max(1, min(20, $limit)));
        if ($r['status'] !== 200 || !is_array($r['json'])) return ['unread' => null, 'messages' => null];
        $out = [];
        foreach ((array)($r['json']['messages'] ?? []) as $m) {
            if (!is_array($m)) continue;
            $uid = (int)($m['uid'] ?? 0);
            $folder = (string)($m['folder'] ?? 'INBOX');
            if ($uid < 1 || !self::validFolder($folder)) continue;
            $from = $m['from'] ?? '';
            if (is_array($from)) $from = trim((string)($from['name'] ?? '')) ?: (string)($from['address'] ?? $from['email'] ?? '');
            $subject = trim(preg_replace('/\s+/u', ' ', (string)($m['subject'] ?? '')));
            $out[] = [
                'folder'  => $folder,
                'uid'     => $uid,
                'subject' => mb_substr($subject !== '' ? $subject : '(sans objet)', 0, 140),
                'from'    => mb_substr(trim((string)$from), 0, 100),
                'date'    => isset($m['date']) && is_string($m['date']) ? mb_substr($m['date'], 0, 40) : null,
            ];
            if (count($out) >= $limit) break;
        }
        return ['unread' => isset($r['json']['unread']) ? max(0, (int)$r['json']['unread']) : null, 'messages' => $out];
    }

    /** Nom de dossier IMAP acceptable pour un lien profond (jamais de caractère de contrôle ni de « # »). */
    public static function validFolder(string $folder): bool
    {
        return $folder !== '' && mb_strlen($folder) <= 80 && preg_match('/^[\p{L}\p{N} ._\/-]+$/u', $folder) === 1;
    }

    /** Suppression différée des boîtes (délai de grâce du serveur) — best-effort. */
    public static function deleteFamily(string $slug): bool
    {
        $r = self::request('DELETE', '/families/' . rawurlencode($slug));
        return in_array($r['status'], [200, 202, 204, 404], true);
    }

    /** Jeton de connexion unique (avec lien profond optionnel vers un message) : v1.<charge base64url>.<hex(HMAC-SHA256(secret, "v1." + charge))>. */
    public static function ssoToken(string $secret, string $slug, string $uid, ?int $now = null, ?array $open = null): string
    {
        $now ??= time();
        $payload = [
            'aud'  => 'abmail-webmail',
            'slug' => $slug,
            'uid'  => $uid,
            'iat'  => $now,
            'exp'  => $now + self::SSO_TTL,
            'jti'  => bin2hex(random_bytes(16)),
        ];
        // Lien profond optionnel (signé) : ouvrir ce message du webmail après la connexion.
        if ($open !== null && self::validFolder((string)($open['folder'] ?? '')) && (int)($open['uid'] ?? 0) > 0) {
            $payload['open'] = ['folder' => (string)$open['folder'], 'uid' => (int)$open['uid']];
        }
        $b = rtrim(strtr(base64_encode(json_encode($payload)), '+/', '-_'), '=');
        return 'v1.' . $b . '.' . hash_hmac('sha256', 'v1.' . $b, $secret);
    }
}
