<?php
namespace App\Core;

/** Journal de sécurité visible par l'utilisateur (Paramètres › Sécurité › Activité récente). */
class UserSecurityLog
{
    public const TYPES = [
        'login' => 'Connexion', 'login_remembered' => 'Reconnexion automatique', 'login_failed' => 'Tentative de connexion échouée',
        'password_changed' => 'Mot de passe modifié', 'two_factor_enabled' => 'Double authentification activée',
        'two_factor_disabled' => 'Double authentification désactivée', 'device_revoked' => 'Appareil déconnecté',
        'logout_all' => 'Tous les appareils déconnectés', 'email_changed' => 'Adresse e-mail modifiée',
    ];

    public static function record(int $userId, string $type, string $details = ''): void
    {
        try {
            $ctx = UserSessions::context();
            Database::execute(
                'INSERT INTO user_security_events (user_id, type, ip, device_label, location_label, details) VALUES (?,?,?,?,?,?)',
                [$userId, $type, $ctx['ip'], $ctx['device'], $ctx['geo']['label'], mb_substr($details, 0, 255)]
            );
        } catch (\Throwable $e) {
            error_log('UserSecurityLog::record : ' . $e->getMessage());
        }
    }

    /** Échec de connexion : rattaché au compte s'il existe (jamais révélé à l'auteur de la tentative). */
    public static function recordFailedLogin(string $email): void
    {
        try {
            $row = Database::fetch('SELECT id FROM users WHERE email = ? LIMIT 1', [$email]);
            if ($row) self::record((int)$row['id'], 'login_failed');
        } catch (\Throwable $e) {
            error_log('UserSecurityLog::recordFailedLogin : ' . $e->getMessage());
        }
    }

    public static function recent(int $userId, int $limit = 25): array
    {
        return Database::fetchAll('SELECT * FROM user_security_events WHERE user_id = ? ORDER BY id DESC LIMIT ' . (int)$limit, [$userId]);
    }
}
