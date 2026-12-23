<?php
namespace App\Core;

use App\Models\AuthToken;
use App\Models\NotificationPreference;

/**
 * Appareils connectés d'un utilisateur de l'application (Paramètres › Sécurité).
 *
 * Une session = une ligne user_sessions, créée par Session::login() (point unique couvrant connexion
 * directe, 2FA et « se souvenir de moi »). Un appareil = un navigateur, reconnu par le cookie fb_did
 * (identifiant aléatoire, 1 an) : ses sessions successives se regroupent sous le même appareil.
 * Révoquer un appareil coupe ses sessions ET supprime ses jetons « se souvenir de moi » ; l'appareil est
 * déconnecté à sa prochaine requête, au plus 60 s plus tard (la validité n'est relue qu'une fois par minute).
 *
 * L'IP vient de ClientIp::resolve() (réelle derrière nginx proxy manager, à condition que le proxy soit
 * déclaré de confiance), le lieu de GeoIp : approximatif, jamais de coordonnées stockées.
 */
class UserSessions
{
    private const COOKIE = 'fb_did';
    private const DEFAULT_RECHECK_SECONDS = 60;
    private const TOUCH_SECONDS = 300;
    public const IDLE_DAYS = 90;

    /** Appelé par Session::login(). Ne fait rien pendant une impersonation (ce n'est pas l'utilisateur). */
    public static function start(array $user, bool $viaRemember = false): void
    {
        if (!empty($_SESSION['impersonation'])) return;
        // Ré-authentification du même utilisateur dans la même session (ex. rafraîchissement du rôle) :
        // pas une nouvelle connexion, pas de nouvelle ligne.
        if (!empty($_SESSION['usess_token']) && (int)($_SESSION['usess_user'] ?? 0) === (int)$user['id']) return;
        try {
            $userId = (int)$user['id'];
            $deviceId = self::deviceId();
            $isNewDevice = !Database::fetch('SELECT id FROM user_sessions WHERE user_id = ? AND device_id = ? LIMIT 1', [$userId, $deviceId]);
            $everSeen = (bool)Database::fetch('SELECT id FROM user_sessions WHERE user_id = ? LIMIT 1', [$userId]);
            $id = self::insert($userId, $deviceId, $viaRemember);

            $ctx = self::context();
            UserSecurityLog::record($userId, $viaRemember ? 'login_remembered' : 'login', $isNewDevice && $everSeen ? 'Nouvel appareil' : '');
            // Alerte e-mail (facultative) : seulement pour un appareil jamais vu sur un compte qui en avait déjà.
            if ($isNewDevice && $everSeen && !$viaRemember && NotificationPreference::allows($userId, 'security_new_device', 'email')) {
                self::sendNewDeviceAlert($user, $ctx);
            }
            $_SESSION['usess_id'] = $id;
        } catch (\Throwable $e) {
            // Le suivi des appareils ne doit jamais empêcher quelqu'un de se connecter.
            error_log('UserSessions::start : ' . $e->getMessage());
        }
    }

    private static function insert(int $userId, string $deviceId, bool $viaRemember): int
    {
        $ctx = self::context();
        $token = bin2hex(random_bytes(32));
        $id = Database::insert(
            'INSERT INTO user_sessions (user_id, device_id, token_hash, ip, last_ip, user_agent, device_label, country_code, location_label, via_remember)
             VALUES (?,?,?,?,?,?,?,?,?,?)',
            [$userId, $deviceId, hash('sha256', $token), $ctx['ip'], $ctx['ip'], $ctx['ua'], $ctx['device'], $ctx['geo']['country_code'], $ctx['geo']['label'], $viaRemember ? 1 : 0]
        );
        $_SESSION['usess_token'] = $token;
        $_SESSION['usess_user'] = $userId;
        $_SESSION['usess_device'] = $deviceId;
        $_SESSION['usess_checked'] = time();
        return $id;
    }

    /** @return array{ip:?string,ua:string,device:string,geo:array} contexte de la requête en cours */
    public static function context(): array
    {
        $ip = ClientIp::resolve();
        $ua = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
        return ['ip' => $ip, 'ua' => $ua, 'device' => UserAgent::describe($ua), 'geo' => GeoIp::lookup((string)$ip)];
    }

    private static function deviceId(): string
    {
        $c = (string)($_COOKIE[self::COOKIE] ?? '');
        if (preg_match('/^[a-f0-9]{32}$/', $c)) return $c;
        $id = bin2hex(random_bytes(16));
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            setcookie(self::COOKIE, $id, ['expires' => time() + 365 * 86400, 'path' => (BASE_URL ?: '') . '/', 'httponly' => true, 'secure' => Session::isHttps(), 'samesite' => 'Lax']);
        }
        $_COOKIE[self::COOKIE] = $id;
        return $id;
    }

    /** Délai entre deux relectures de la validité en base (réglable : USER_SESSION_RECHECK_SECONDS). */
    private static function recheckSeconds(): int
    {
        $v = getenv('USER_SESSION_RECHECK_SECONDS');
        return ($v !== false && ctype_digit((string)$v)) ? (int)$v : self::DEFAULT_RECHECK_SECONDS;
    }

    /** Identifiant de l'appareil de la session en cours (pour rattacher le jeton « se souvenir de moi »). */
    public static function currentDeviceId(): ?string
    {
        return $_SESSION['usess_device'] ?? null;
    }

    /**
     * Appelé par BaseController::requireAuth() : la session a-t-elle été révoquée depuis un autre appareil ?
     * Une session antérieure au déploiement (sans ligne) est enregistrée au passage, sans alerte.
     */
    public static function stillValid(int $userId): bool
    {
        if (!empty($_SESSION['impersonation'])) return true;
        try {
            $token = (string)($_SESSION['usess_token'] ?? '');
            if ($token === '') {
                self::insert($userId, self::deviceId(), false);
                return true;
            }
            if (time() - (int)($_SESSION['usess_checked'] ?? 0) < self::recheckSeconds()) return true;
            $row = Database::fetch('SELECT id, revoked_at, last_seen_at, last_ip FROM user_sessions WHERE token_hash = ? AND user_id = ?', [hash('sha256', $token), $userId]);
            if (!$row) {                                   // ligne purgée : on la recrée plutôt que de déconnecter à tort
                self::insert($userId, self::deviceId(), false);
                return true;
            }
            if ($row['revoked_at'] !== null) return false;
            $_SESSION['usess_checked'] = time();
            if (strtotime($row['last_seen_at'] . ' UTC') < time() - self::TOUCH_SECONDS) {
                $ctx = self::context();
                if ($ctx['ip'] !== null && $ctx['ip'] !== $row['last_ip']) {
                    Database::execute('UPDATE user_sessions SET last_seen_at = UTC_TIMESTAMP(), last_ip = ?, country_code = ?, location_label = ? WHERE id = ?',
                        [$ctx['ip'], $ctx['geo']['country_code'], $ctx['geo']['label'], $row['id']]);
                } else {
                    Database::execute('UPDATE user_sessions SET last_seen_at = UTC_TIMESTAMP() WHERE id = ?', [$row['id']]);
                }
            }
            return true;
        } catch (\Throwable $e) {
            error_log('UserSessions::stillValid : ' . $e->getMessage());
            return true;                                   // en cas de panne du suivi, on ne déconnecte personne
        }
    }

    /** Appareils actifs (une ligne par appareil, session la plus récente), le plus récent d'abord. */
    public static function devices(int $userId): array
    {
        $rows = Database::fetchAll(
            'SELECT s.* FROM user_sessions s
             JOIN (SELECT device_id, MAX(id) mid FROM user_sessions WHERE user_id = ? AND revoked_at IS NULL AND last_seen_at > UTC_TIMESTAMP() - INTERVAL ? DAY GROUP BY device_id) m ON m.mid = s.id
             ORDER BY s.last_seen_at DESC',
            [$userId, self::IDLE_DAYS]
        );
        $current = $_SESSION['usess_device'] ?? null;
        foreach ($rows as &$r) $r['is_current'] = $r['device_id'] === $current;
        return $rows;
    }

    /** Déconnecte un appareil : ses sessions sont révoquées, ses jetons « se souvenir de moi » supprimés. */
    public static function revokeDevice(int $userId, string $deviceId, string $reason = 'user'): bool
    {
        $n = Database::execute('UPDATE user_sessions SET revoked_at = UTC_TIMESTAMP(), revoked_reason = ? WHERE user_id = ? AND device_id = ? AND revoked_at IS NULL', [$reason, $userId, $deviceId]);
        $t = Database::execute('DELETE FROM auth_tokens WHERE user_id = ? AND device_id = ?', [$userId, $deviceId]);
        return $n + $t > 0;
    }

    /** Déconnecte tout, sauf éventuellement l'appareil indiqué. */
    public static function revokeAll(int $userId, ?string $exceptDeviceId = null, string $reason = 'user_all'): int
    {
        $except = $exceptDeviceId ?? '';
        $n = Database::execute('UPDATE user_sessions SET revoked_at = UTC_TIMESTAMP(), revoked_reason = ? WHERE user_id = ? AND revoked_at IS NULL AND device_id <> ?', [$reason, $userId, $except]);
        Database::execute('DELETE FROM auth_tokens WHERE user_id = ? AND (device_id IS NULL OR device_id <> ?)', [$userId, $except]);
        return $n;
    }

    public static function purgeOld(): int
    {
        return Database::execute('DELETE FROM user_sessions WHERE (revoked_at IS NOT NULL AND revoked_at < UTC_TIMESTAMP() - INTERVAL 90 DAY) OR last_seen_at < UTC_TIMESTAMP() - INTERVAL 1 YEAR')
            + Database::execute('DELETE FROM user_security_events WHERE created_at < UTC_TIMESTAMP() - INTERVAL 12 MONTH');
    }

    private static function sendNewDeviceAlert(array $user, array $ctx): void
    {
        $when = date('d/m/Y à H:i');
        $html = EmailLayout::render(
            'Nouvelle connexion à votre compte',
            '<p>Votre compte FamilyBoard vient d\'être utilisé depuis un appareil que nous ne connaissions pas.</p>'
            . EmailLayout::box('<strong>' . htmlspecialchars($ctx['device']) . '</strong><br>'
                . 'Lieu approximatif : ' . htmlspecialchars($ctx['geo']['label']) . '<br>'
                . 'Adresse IP : ' . htmlspecialchars((string)$ctx['ip']) . '<br>'
                . 'Le ' . htmlspecialchars($when))
            . '<p>Si c\'est vous, ignorez ce message. Sinon, ouvrez Paramètres › Sécurité pour déconnecter cet appareil et changer votre mot de passe.</p>',
            ['label' => 'Voir mes appareils', 'url' => ((getenv('APP_URL') ?: 'https://board.abhd.fr') . BASE_URL) . '/settings/securite']
        );
        // Type « security » : jamais filtré par les préférences (c'est précisément l'alerte demandée).
        Mail::send((int)$user['family_id'], $user['email'], $user['name'], 'Nouvelle connexion à votre compte FamilyBoard', $html, 'security');
    }
}
