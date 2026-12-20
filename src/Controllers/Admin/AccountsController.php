<?php
namespace App\Controllers\Admin;

use App\Core\AdminAudit;
use App\Core\AdminAuth;
use App\Core\Database;
use App\Models\AppSetting;

/**
 * Gestion des comptes administrateurs (réservée aux super-administrateurs, permission « accounts »).
 * Garde-fous : on ne peut pas retirer le rôle, désactiver ni supprimer le dernier super-administrateur
 * actif, ni se désactiver / se supprimer soi-même. Les mots de passe sont générés (jamais choisis par
 * un autre administrateur), affichés une seule fois, et doivent être changés à la première connexion.
 */
class AccountsController extends AdminBaseController
{
    protected string $perm = 'accounts';

    private function target(array $params): ?array
    {
        return Database::fetch('SELECT * FROM admin_accounts WHERE id = ?', [(int)($params['id'] ?? 0)]);
    }

    private function back(string $msg, bool $error = false): void
    {
        $this->redirect('/admin/securite/comptes-admin?' . ($error ? 'error=' : 'msg=') . $msg);
    }

    private function generatePassword(): string
    {
        // Lettres sans ambiguïté (pas de 0/O, 1/l/I) + chiffres : conforme à la politique de mot de passe.
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
        do {
            $p = '';
            for ($i = 0; $i < 16; $i++) $p .= $chars[random_int(0, strlen($chars) - 1)];
        } while (AdminAuth::passwordProblem($p) !== null);
        return $p;
    }

    private function flashCredentials(string $username, string $password): void
    {
        $_SESSION['admin_new_credentials'] = ['username' => $username, 'password' => $password];
    }

    public function create(array $params): void
    {
        $this->requireSuperAdmin();
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $role = $_POST['role'] ?? '';
        if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) { $this->back('invalid_username', true); return; }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { $this->back('invalid_email', true); return; }
        if (!isset(AdminAuth::ROLES[$role])) { $this->back('invalid_role', true); return; }
        if (Database::fetch('SELECT id FROM admin_accounts WHERE username = ?', [$username])) { $this->back('username_taken', true); return; }

        $password = $this->generatePassword();
        $id = Database::insert(
            'INSERT INTO admin_accounts (username, email, password_hash, role, must_change_password, created_by, password_changed_at) VALUES (?,?,?,?,1,?, UTC_TIMESTAMP())',
            [$username, $email, AdminAuth::hashPassword($password), $role, AdminAuth::id()]
        );
        AdminAudit::record('account.created', "Compte « $username » créé (rôle $role)", 'admin_account', (string)$id, ['role' => $role]);
        $this->flashCredentials($username, $password);
        $this->back('account_created');
    }

    public function updateRole(array $params): void
    {
        $this->requireSuperAdmin();
        $t = $this->target($params);
        $role = $_POST['role'] ?? '';
        if (!$t || !isset(AdminAuth::ROLES[$role])) { $this->back('not_found', true); return; }
        if ($t['role'] === 'super' && $role !== 'super' && AdminAuth::isLastSuper((int)$t['id'])) { $this->back('last_super', true); return; }
        Database::execute('UPDATE admin_accounts SET role = ? WHERE id = ?', [$role, $t['id']]);
        AdminAudit::record('account.role_changed', "Rôle de « {$t['username']} » : {$t['role']} → $role", 'admin_account', (string)$t['id'], ['from' => $t['role'], 'to' => $role]);
        // Un changement de rôle s'applique tout de suite (les droits sont relus à chaque requête) ; on coupe
        // quand même ses sessions si c'est une rétrogradation, par prudence.
        if ($t['role'] === 'super' && $role !== 'super') AdminAuth::revokeAll((int)$t['id'], null, AdminAuth::id());
        $this->back('account_updated');
    }

    public function toggle(array $params): void
    {
        $this->requireSuperAdmin();
        $t = $this->target($params);
        if (!$t) { $this->back('not_found', true); return; }
        $activate = (int)$t['active'] !== 1;
        if (!$activate) {
            if ((int)$t['id'] === AdminAuth::id()) { $this->back('self_action', true); return; }
            if (AdminAuth::isLastSuper((int)$t['id'])) { $this->back('last_super', true); return; }
        }
        Database::execute('UPDATE admin_accounts SET active = ? WHERE id = ?', [$activate ? 1 : 0, $t['id']]);
        if (!$activate) AdminAuth::revokeAll((int)$t['id'], null, AdminAuth::id());
        AdminAudit::record($activate ? 'account.enabled' : 'account.disabled', ($activate ? 'Compte réactivé : ' : 'Compte désactivé : ') . $t['username'], 'admin_account', (string)$t['id']);
        $this->back($activate ? 'account_enabled' : 'account_disabled');
    }

    public function resetPassword(array $params): void
    {
        $this->requireSuperAdmin();
        $t = $this->target($params);
        if (!$t) { $this->back('not_found', true); return; }
        $password = $this->generatePassword();
        Database::execute('UPDATE admin_accounts SET password_hash = ?, must_change_password = 1, password_changed_at = UTC_TIMESTAMP() WHERE id = ?', [AdminAuth::hashPassword($password), $t['id']]);
        AdminAuth::revokeAll((int)$t['id'], (int)$t['id'] === AdminAuth::id() ? AdminAuth::currentSessionId() : null, AdminAuth::id());
        AdminAudit::record('account.password_reset', "Mot de passe de « {$t['username']} » réinitialisé", 'admin_account', (string)$t['id']);
        $this->flashCredentials($t['username'], $password);
        $this->back('password_reset');
    }

    public function resetTwoFactor(array $params): void
    {
        $this->requireSuperAdmin();
        $t = $this->target($params);
        if (!$t) { $this->back('not_found', true); return; }
        AdminAuth::disableTotp((int)$t['id']);
        AdminAudit::record('account.2fa_reset', "Double authentification de « {$t['username']} » réinitialisée", 'admin_account', (string)$t['id']);
        $this->back('two_factor_reset');
    }

    public function revokeSessions(array $params): void
    {
        $this->requireSuperAdmin();
        $t = $this->target($params);
        if (!$t) { $this->back('not_found', true); return; }
        $n = AdminAuth::revokeAll((int)$t['id'], (int)$t['id'] === AdminAuth::id() ? AdminAuth::currentSessionId() : null, AdminAuth::id());
        AdminAudit::record('account.sessions_revoked', "$n session(s) de « {$t['username']} » déconnectée(s)", 'admin_account', (string)$t['id']);
        $this->back('sessions_revoked');
    }

    public function delete(array $params): void
    {
        $this->requireSuperAdmin();
        $t = $this->target($params);
        if (!$t) { $this->back('not_found', true); return; }
        if ((int)$t['id'] === AdminAuth::id()) { $this->back('self_action', true); return; }
        if (AdminAuth::isLastSuper((int)$t['id'])) { $this->back('last_super', true); return; }
        AdminAuth::revokeAll((int)$t['id'], null, AdminAuth::id());
        Database::execute('DELETE FROM admin_accounts WHERE id = ?', [$t['id']]);
        // Les entrées d'audit du compte supprimé restent (admin_username est conservé dans chaque ligne).
        AdminAudit::record('account.deleted', "Compte « {$t['username']} » supprimé", 'admin_account', (string)$t['id'], ['role' => $t['role']]);
        $this->back('account_deleted');
    }

    /** Politique optionnelle : 2FA obligatoire pour tous les administrateurs. */
    public function updatePolicy(array $params): void
    {
        $this->requireSuperAdmin();
        $require = !empty($_POST['require_2fa']);
        // On n'impose pas la 2FA si le compte qui la demande ne l'a pas lui-même (il se verrouillerait hors de la page).
        if ($require && (int)(Database::fetch('SELECT totp_enabled t FROM admin_accounts WHERE id = ?', [AdminAuth::id()])['t'] ?? 0) !== 1) {
            $this->back('policy_needs_own_2fa', true);
            return;
        }
        AppSetting::set('admin_require_2fa', $require ? '1' : '0');
        AdminAudit::record('account.policy_2fa', $require ? '2FA obligatoire pour tous les administrateurs' : '2FA facultative pour les administrateurs');
        $this->back('policy_saved');
    }
}
