<?php
namespace App\Controllers\Admin;

use App\Core\AdminAudit;
use App\Core\AdminAuth;
use App\Core\Database;
use App\Core\Totp;
use App\Models\AppSetting;

/**
 * Mon compte administrateur : profil, mot de passe, double authentification optionnelle (TOTP + codes
 * de secours) et sessions ouvertes. Ouvert à tout compte connecté, quel que soit son rôle ; le mot de
 * passe actuel est redemandé pour toute modification sensible.
 */
class AccountController extends AdminBaseController
{
    protected string $perm = 'view';

    private function me(): array
    {
        return Database::fetch('SELECT * FROM admin_accounts WHERE id = ?', [(int)AdminAuth::id()]);
    }

    private function passwordOk(array $me): bool
    {
        return password_verify((string)($_POST['current_password'] ?? ''), $me['password_hash']);
    }

    public function showProfile(array $params): void
    {
        $this->requireSuperAdmin();
        $me = $this->me();
        $sessions = AdminAuth::sessions((int)$me['id']);
        $currentSessionId = AdminAuth::currentSessionId();
        $recoveryLeft = AdminAuth::recoveryCodesLeft($me);
        $twoFactorRequired = AdminAuth::twoFactorRequired();
        $totpSetup = $_SESSION['admin_totp_setup'] ?? null;
        $totpUri = $totpSetup ? Totp::provisioningUri($totpSetup, $me['username'], 'FamilyBoard Admin') : null;
        $newRecoveryCodes = $_SESSION['admin_recovery_flash'] ?? null;
        unset($_SESSION['admin_recovery_flash']);
        $contactEmail = AdminAuth::can('accounts') ? (AppSetting::get('admin_email') ?? '') : null;
        require BASE_PATH . '/templates/admin/profile.php';
    }

    public function updateProfile(array $params): void
    {
        $this->requireSuperAdmin();
        $me = $this->me();
        if (!$this->passwordOk($me)) { $this->redirect('/admin/profile?error=wrong_password'); return; }

        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        if ($username !== '' && !preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) { $this->redirect('/admin/profile?error=invalid_username'); return; }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { $this->redirect('/admin/profile?error=invalid_email'); return; }
        $username = $username !== '' ? $username : $me['username'];
        $taken = Database::fetch('SELECT id FROM admin_accounts WHERE username = ? AND id <> ?', [$username, $me['id']]);
        if ($taken) { $this->redirect('/admin/profile?error=username_taken'); return; }

        Database::execute('UPDATE admin_accounts SET username = ?, email = ? WHERE id = ?', [$username, $email, $me['id']]);
        // Adresse de contact de la plateforme (tickets, mentions légales, rapport URSSAF) : réservée aux super-admins.
        if (AdminAuth::can('accounts') && isset($_POST['contact_email'])) {
            $contact = trim($_POST['contact_email']);
            if ($contact !== '' && !filter_var($contact, FILTER_VALIDATE_EMAIL)) { $this->redirect('/admin/profile?error=invalid_email'); return; }
            AppSetting::set('admin_email', $contact);
        }
        AdminAuth::reset();
        $this->redirect('/admin/profile?msg=saved');
    }

    public function changePassword(array $params): void
    {
        $this->requireSuperAdmin();
        $me = $this->me();
        if (!$this->passwordOk($me)) { $this->redirect('/admin/profile?error=wrong_password'); return; }
        $new = (string)($_POST['new_password'] ?? '');
        if ($new !== (string)($_POST['confirm_password'] ?? '')) { $this->redirect('/admin/profile?error=password_mismatch'); return; }
        if (AdminAuth::passwordProblem($new) !== null) { $this->redirect('/admin/profile?error=password_weak'); return; }
        if (password_verify($new, $me['password_hash'])) { $this->redirect('/admin/profile?error=password_same'); return; }

        Database::execute(
            'UPDATE admin_accounts SET password_hash = ?, must_change_password = 0, password_changed_at = UTC_TIMESTAMP() WHERE id = ?',
            [AdminAuth::hashPassword($new), $me['id']]
        );
        // Un mot de passe changé coupe toutes les autres sessions (le but est souvent d'en éjecter une).
        $n = AdminAuth::revokeAll((int)$me['id'], AdminAuth::currentSessionId(), (int)$me['id']);
        AdminAudit::record('account.password_changed', 'Mot de passe modifié' . ($n ? " ($n autre(s) session(s) déconnectée(s))" : ''), 'admin_account', (string)$me['id']);
        $this->redirect('/admin/profile?msg=password_changed');
    }

    // ── Double authentification ────────────────────────────────

    public function startTwoFactor(array $params): void
    {
        $this->requireSuperAdmin();
        if ((int)$this->me()['totp_enabled'] === 1) { $this->redirect('/admin/profile'); return; }
        $_SESSION['admin_totp_setup'] = Totp::generateSecret();
        $this->redirect('/admin/profile?msg=2fa_started#two-factor');
    }

    public function enableTwoFactor(array $params): void
    {
        $this->requireSuperAdmin();
        $me = $this->me();
        $secret = $_SESSION['admin_totp_setup'] ?? null;
        if (!$secret) { $this->redirect('/admin/profile'); return; }
        if (!Totp::verifyCode($secret, (string)($_POST['code'] ?? ''))) {
            $this->redirect('/admin/profile?error=invalid_code#two-factor');
            return;
        }
        AdminAuth::enableTotp((int)$me['id'], $secret);
        // Le code qui vient de servir ne doit pas pouvoir être rejoué pour une connexion.
        $counter = Totp::matchCounter($secret, (string)$_POST['code']);
        if ($counter !== null) Database::execute('UPDATE admin_accounts SET last_totp_counter = ? WHERE id = ?', [$counter, $me['id']]);
        unset($_SESSION['admin_totp_setup']);
        $_SESSION['admin_recovery_flash'] = AdminAuth::generateRecoveryCodes((int)$me['id']);
        AdminAudit::record('account.2fa_enabled', 'Double authentification activée', 'admin_account', (string)$me['id']);
        $this->redirect('/admin/profile?msg=2fa_enabled#two-factor');
    }

    public function cancelTwoFactorSetup(array $params): void
    {
        $this->requireSuperAdmin();
        unset($_SESSION['admin_totp_setup']);
        $this->redirect('/admin/profile#two-factor');
    }

    public function disableTwoFactor(array $params): void
    {
        $this->requireSuperAdmin();
        $me = $this->me();
        if (!$this->passwordOk($me)) { $this->redirect('/admin/profile?error=wrong_password#two-factor'); return; }
        if (AdminAuth::twoFactorRequired()) { $this->redirect('/admin/profile?error=two_factor_policy#two-factor'); return; }
        AdminAuth::disableTotp((int)$me['id']);
        AdminAudit::record('account.2fa_disabled', 'Double authentification désactivée', 'admin_account', (string)$me['id']);
        $this->redirect('/admin/profile?msg=2fa_disabled#two-factor');
    }

    public function regenerateRecoveryCodes(array $params): void
    {
        $this->requireSuperAdmin();
        $me = $this->me();
        if ((int)$me['totp_enabled'] !== 1) { $this->redirect('/admin/profile'); return; }
        if (!$this->passwordOk($me)) { $this->redirect('/admin/profile?error=wrong_password#two-factor'); return; }
        $_SESSION['admin_recovery_flash'] = AdminAuth::generateRecoveryCodes((int)$me['id']);
        AdminAudit::record('account.recovery_regenerated', 'Codes de secours régénérés', 'admin_account', (string)$me['id']);
        $this->redirect('/admin/profile?msg=recovery_regenerated#two-factor');
    }

    // ── Sessions ───────────────────────────────────────────────

    public function revokeSession(array $params): void
    {
        $this->requireSuperAdmin();
        $id = (int)($params['id'] ?? 0);
        if ($id === AdminAuth::currentSessionId()) { $this->redirect('/admin/profile'); return; }
        $ok = AdminAuth::revokeSession($id, (int)AdminAuth::id(), AdminAuth::id());
        if ($ok) AdminAudit::record('account.session_revoked', 'Session déconnectée', 'admin_session', (string)$id);
        $this->redirect('/admin/profile?msg=session_revoked#sessions');
    }

    public function revokeOtherSessions(array $params): void
    {
        $this->requireSuperAdmin();
        $n = AdminAuth::revokeAll((int)AdminAuth::id(), AdminAuth::currentSessionId(), AdminAuth::id());
        AdminAudit::record('account.sessions_revoked', "$n autre(s) session(s) déconnectée(s)", 'admin_account', (string)AdminAuth::id());
        $this->redirect('/admin/profile?msg=sessions_revoked#sessions');
    }
}
