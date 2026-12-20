<?php
namespace App\Core;

use App\Models\AppSetting;

/**
 * Comptes administrateurs de /admin : authentification (mot de passe + TOTP optionnel + codes de
 * secours), sessions révocables côté serveur et permissions par rôle.
 *
 * La session PHP ne contient qu'un jeton aléatoire ($_SESSION['admin_session_token']) dont
 * l'empreinte est stockée dans admin_sessions : révoquer la ligne (ou désactiver le compte)
 * déconnecte immédiatement, même si le cookie de session reste valide.
 */
class AdminAuth
{
    public const IDLE_TIMEOUT_HOURS = 12;
    public const MIN_PASSWORD_LENGTH = 10;

    /** Rôle → libellé, description et permissions ('*' = tout). */
    public const ROLES = [
        'super'   => ['label' => 'Super-administrateur', 'desc' => 'Accès complet, gestion des comptes administrateurs et du journal d\'audit.',
                      'perms' => ['*']],
        'support' => ['label' => 'Support', 'desc' => 'Tickets, consultation et blocage des comptes, impersonation, statistiques.',
                      'perms' => ['view', 'stats', 'clients.read', 'clients.write', 'impersonate', 'support']],
        'billing' => ['label' => 'Facturation', 'desc' => 'Abonnements, plans, paliers, litiges, rapport URSSAF, statistiques ; clients en lecture seule.',
                      'perms' => ['view', 'stats', 'clients.read', 'billing']],
    ];

    /** Permissions connues (pour valider le registre des pages). */
    public const PERMISSIONS = [
        'view', 'stats', 'clients.read', 'clients.write', 'clients.delete', 'impersonate', 'billing', 'support',
        'communication', 'content', 'platform', 'integrations', 'security', 'accounts', 'audit', 'gdpr',
    ];

    private static ?array $account = null;
    private static bool $loaded = false;

    // ── Lecture de l'état courant ──────────────────────────────

    public static function check(): bool
    {
        return self::current() !== null;
    }

    /** Compte connecté (ligne admin_accounts) ou null ; valide la session côté serveur. */
    public static function current(): ?array
    {
        if (self::$loaded) return self::$account;
        self::$loaded = true;
        $id = (int)($_SESSION['admin_id'] ?? 0);
        $token = (string)($_SESSION['admin_session_token'] ?? '');
        if (!$id || $token === '') return self::$account = null;

        $row = Database::fetch(
            'SELECT a.*, s.id AS session_id, s.last_seen_at AS session_seen
             FROM admin_sessions s JOIN admin_accounts a ON a.id = s.admin_id
             WHERE s.token_hash = ? AND s.admin_id = ? AND s.revoked_at IS NULL AND a.active = 1',
            [hash('sha256', $token), $id]
        );
        if (!$row) { self::forget(); return self::$account = null; }

        $seen = strtotime($row['session_seen'] . ' UTC');
        if ($seen < time() - self::IDLE_TIMEOUT_HOURS * 3600) {
            Database::execute('UPDATE admin_sessions SET revoked_at = UTC_TIMESTAMP() WHERE id = ?', [$row['session_id']]);
            self::forget();
            return self::$account = null;
        }
        if ($seen < time() - 60) {
            Database::execute('UPDATE admin_sessions SET last_seen_at = UTC_TIMESTAMP() WHERE id = ?', [$row['session_id']]);
        }
        return self::$account = $row;
    }

    public static function id(): ?int
    {
        return self::current() ? (int)self::current()['id'] : null;
    }

    public static function username(): string
    {
        return self::current()['username'] ?? '';
    }

    public static function role(): string
    {
        return self::current()['role'] ?? '';
    }

    public static function can(string $perm): bool
    {
        $a = self::current();
        return $a !== null && self::roleCan($a['role'], $perm);
    }

    public static function roleCan(string $role, string $perm): bool
    {
        $perms = self::ROLES[$role]['perms'] ?? [];
        return in_array('*', $perms, true) || in_array($perm, $perms, true);
    }

    private static function forget(): void
    {
        unset($_SESSION['admin_id'], $_SESSION['admin_session_token'], $_SESSION['admin_logged_in']);
    }

    /** Remet à zéro le cache de requête (tests, changement de compte dans le même processus). */
    public static function reset(): void
    {
        self::$account = null;
        self::$loaded = false;
    }

    // ── Connexion ──────────────────────────────────────────────

    public static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT);
    }

    /** Message d'erreur si le mot de passe ne respecte pas la politique, sinon null. */
    public static function passwordProblem(string $password): ?string
    {
        if (strlen($password) < self::MIN_PASSWORD_LENGTH) {
            return 'Le mot de passe doit contenir au moins ' . self::MIN_PASSWORD_LENGTH . ' caractères.';
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            return 'Le mot de passe doit contenir au moins une lettre et un chiffre.';
        }
        if (strtolower($password) === 'changeme') return 'Ce mot de passe est trop courant.';
        return null;
    }

    /**
     * Vérifie identifiant + mot de passe. Premier passage sur une installation existante (aucun compte
     * encore créé) : l'ancien couple stocké dans app_settings / config est accepté puis converti en
     * compte « super ». Retourne la ligne du compte, ou null si les identifiants sont invalides.
     */
    public static function verifyPassword(string $username, string $password): ?array
    {
        $hash = Database::fetch('SELECT COUNT(*) c FROM admin_accounts')['c'] ?? 0;
        if ((int)$hash === 0) return self::bootstrapFromLegacy($username, $password);

        $row = Database::fetch('SELECT * FROM admin_accounts WHERE username = ?', [$username]);
        // Toujours un password_verify (même compte inconnu) : temps de réponse constant.
        $ok = password_verify($password, $row['password_hash'] ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
        return ($row && $ok && (int)$row['active'] === 1) ? $row : null;
    }

    private static function bootstrapFromLegacy(string $username, string $password): ?array
    {
        $storedUser = AppSetting::get('admin_username');
        $storedHash = AppSetting::get('admin_password_hash');
        $expectedUser = $storedUser ?? ADMIN_USER;
        $validUser = hash_equals($expectedUser, $username);
        $validPass = $storedHash !== null ? password_verify($password, $storedHash) : hash_equals(ADMIN_PASS, $password);
        if (!($validUser && $validPass)) return null;

        $mustChange = $storedHash === null && ADMIN_PASS === 'changeme';
        $id = Database::insert(
            "INSERT INTO admin_accounts (username, email, password_hash, role, must_change_password, password_changed_at)
             VALUES (?,?,?,'super',?, UTC_TIMESTAMP())",
            [$expectedUser, AppSetting::get('admin_email') ?? '', $storedHash ?? self::hashPassword($password), $mustChange ? 1 : 0]
        );
        AdminAudit::record('account.bootstrap', "Compte « $expectedUser » créé depuis les identifiants historiques (rôle super)", 'admin_account', (string)$id, [], 'ok', ['id' => $id, 'username' => $expectedUser, 'role' => 'super']);
        return Database::fetch('SELECT * FROM admin_accounts WHERE id = ?', [$id]);
    }

    /** Ouvre la session (après mot de passe + éventuel 2e facteur). */
    public static function startSession(array $account): void
    {
        session_regenerate_id(true); // anti-fixation, cf. App\Core\Session::login()
        $token = bin2hex(random_bytes(32));
        Database::insert(
            'INSERT INTO admin_sessions (admin_id, token_hash, ip, user_agent) VALUES (?,?,?,?)',
            [(int)$account['id'], hash('sha256', $token), ClientIp::resolve(), self::userAgent()]
        );
        Database::execute('UPDATE admin_accounts SET last_login_at = UTC_TIMESTAMP(), last_login_ip = ? WHERE id = ?', [ClientIp::resolve(), (int)$account['id']]);
        unset($_SESSION['admin_2fa_pending'], $_SESSION['admin_2fa_since']);
        $_SESSION['admin_id'] = (int)$account['id'];
        $_SESSION['admin_session_token'] = $token;
        $_SESSION['admin_logged_in'] = true; // compatibilité (anciens contrôles)
        self::reset();
    }

    public static function endSession(): void
    {
        $token = (string)($_SESSION['admin_session_token'] ?? '');
        if ($token !== '') {
            Database::execute('UPDATE admin_sessions SET revoked_at = UTC_TIMESTAMP(), revoked_by = admin_id WHERE token_hash = ? AND revoked_at IS NULL', [hash('sha256', $token)]);
        }
        self::forget();
        self::reset();
    }

    public static function userAgent(): string
    {
        return mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    }

    // ── Sessions ───────────────────────────────────────────────

    /** Sessions actives d'un compte (la plus récente d'abord). */
    public static function sessions(int $adminId): array
    {
        $cut = self::IDLE_TIMEOUT_HOURS;
        return Database::fetchAll(
            'SELECT id, ip, user_agent, created_at, last_seen_at FROM admin_sessions
             WHERE admin_id = ? AND revoked_at IS NULL AND last_seen_at > UTC_TIMESTAMP() - INTERVAL ? HOUR ORDER BY last_seen_at DESC',
            [$adminId, $cut]
        );
    }

    public static function currentSessionId(): ?int
    {
        return isset(self::current()['session_id']) ? (int)self::current()['session_id'] : null;
    }

    public static function revokeSession(int $sessionId, int $adminId, ?int $byAdmin = null): bool
    {
        return Database::execute(
            'UPDATE admin_sessions SET revoked_at = UTC_TIMESTAMP(), revoked_by = ? WHERE id = ? AND admin_id = ? AND revoked_at IS NULL',
            [$byAdmin, $sessionId, $adminId]
        ) > 0;
    }

    /** Révoque toutes les sessions d'un compte, sauf éventuellement celle indiquée. */
    public static function revokeAll(int $adminId, ?int $exceptSessionId = null, ?int $byAdmin = null): int
    {
        return Database::execute(
            'UPDATE admin_sessions SET revoked_at = UTC_TIMESTAMP(), revoked_by = ? WHERE admin_id = ? AND revoked_at IS NULL AND id <> ?',
            [$byAdmin, $adminId, $exceptSessionId ?? 0]
        );
    }

    // ── Double authentification (optionnelle) ──────────────────

    public static function totpSecret(array $account): ?string
    {
        if (empty($account['totp_secret'])) return null;
        return Crypto::decrypt($account['totp_secret']);
    }

    /** Vérifie un code TOTP (avec blocage du rejeu) OU un code de secours à usage unique. */
    public static function verifySecondFactor(array $account, string $code): bool
    {
        $code = trim($code);
        $secret = self::totpSecret($account);
        if ($secret !== null) {
            $counter = Totp::matchCounter($secret, $code);
            if ($counter !== null) {
                $last = Database::fetch('SELECT last_totp_counter c FROM admin_accounts WHERE id = ?', [(int)$account['id']])['c'] ?? null;
                if ($last === null || $counter > (int)$last) {
                    // UPDATE conditionnel : deux requêtes simultanées avec le même code ne passent pas toutes les deux.
                    return Database::execute(
                        'UPDATE admin_accounts SET last_totp_counter = ? WHERE id = ? AND (last_totp_counter IS NULL OR last_totp_counter < ?)',
                        [$counter, (int)$account['id'], $counter]
                    ) > 0;
                }
                return false;
            }
        }
        return self::consumeRecoveryCode($account, $code);
    }

    /** @return list<string> codes en clair (affichés une seule fois) */
    public static function generateRecoveryCodes(int $adminId, int $count = 8): array
    {
        $plain = []; $hashes = [];
        for ($i = 0; $i < $count; $i++) {
            $c = strtoupper(bin2hex(random_bytes(2))) . '-' . strtoupper(bin2hex(random_bytes(2))) . '-' . strtoupper(bin2hex(random_bytes(2)));
            $plain[] = $c; $hashes[] = hash('sha256', $c);
        }
        Database::execute('UPDATE admin_accounts SET recovery_codes = ? WHERE id = ?', [json_encode($hashes), $adminId]);
        return $plain;
    }

    private static function consumeRecoveryCode(array $account, string $code): bool
    {
        $code = strtoupper(preg_replace('/\s+/', '', $code));
        if (!preg_match('/^[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}$/', $code)) return false;
        $row = Database::fetch('SELECT recovery_codes FROM admin_accounts WHERE id = ?', [(int)$account['id']]);
        $hashes = json_decode($row['recovery_codes'] ?? '[]', true) ?: [];
        $h = hash('sha256', $code);
        $i = array_search($h, $hashes, true);
        if ($i === false) return false;
        unset($hashes[$i]);
        // Remplacement conditionnel sur l'ancienne valeur : un code ne sert qu'une fois, même en concurrence.
        return Database::execute(
            'UPDATE admin_accounts SET recovery_codes = ? WHERE id = ? AND recovery_codes = ?',
            [json_encode(array_values($hashes)), (int)$account['id'], $row['recovery_codes']]
        ) > 0;
    }

    public static function recoveryCodesLeft(array $account): int
    {
        return count(json_decode($account['recovery_codes'] ?? '[]', true) ?: []);
    }

    public static function enableTotp(int $adminId, string $secret): void
    {
        Database::execute('UPDATE admin_accounts SET totp_secret = ?, totp_enabled = 1, last_totp_counter = NULL WHERE id = ?', [Crypto::encrypt($secret), $adminId]);
    }

    public static function disableTotp(int $adminId): void
    {
        Database::execute('UPDATE admin_accounts SET totp_secret = NULL, totp_enabled = 0, last_totp_counter = NULL, recovery_codes = NULL WHERE id = ?', [$adminId]);
    }

    /** Politique optionnelle : 2FA obligatoire pour tous les comptes administrateurs. */
    public static function twoFactorRequired(): bool
    {
        return AppSetting::get('admin_require_2fa') === '1';
    }

    // ── Comptes ────────────────────────────────────────────────

    public static function activeSuperCount(): int
    {
        return (int)(Database::fetch("SELECT COUNT(*) c FROM admin_accounts WHERE role = 'super' AND active = 1")['c'] ?? 0);
    }

    /** Vrai si retirer le rôle super / désactiver / supprimer ce compte laisserait zéro super actif. */
    public static function isLastSuper(int $id): bool
    {
        $row = Database::fetch('SELECT role, active FROM admin_accounts WHERE id = ?', [$id]);
        return $row && $row['role'] === 'super' && (int)$row['active'] === 1 && self::activeSuperCount() <= 1;
    }
}
