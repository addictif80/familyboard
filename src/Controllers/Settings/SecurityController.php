<?php
namespace App\Controllers\Settings;

use App\Core\Session;
use App\Core\Totp;
use App\Models\AccountDeletion;
use App\Models\Custody;
use App\Models\CustodyActivityLog;
use App\Models\DataExport;
use App\Models\TwoFactorAuth;
use App\Models\User;
use App\Models\Family;
use App\Models\Notification;
use App\Models\EmailLog;
use App\Models\SitterLink;
use App\Models\KioskLink;
use App\Models\FamilyTimer;

class SecurityController extends SettingsBaseController
{
    /** Démarre l'enrôlement TOTP : génère un secret temporaire (non persisté tant que le code
     *  n'est pas confirmé) et le place en session le temps de la vérification. */
    public function startTwoFactorTotp(array $params): void
    {
        $this->requireAuth(true);
        $this->json(function () {
            $user = Session::user();
            $secret = Totp::generateSecret();
            Session::set('pending_totp_secret', $secret);
            return [
                'success' => true,
                'secret'  => $secret,
                'uri'     => Totp::provisioningUri($secret, $user['email']),
            ];
        });
    }

    public function confirmTwoFactorTotp(array $params): void
    {
        $this->requireAuth(true);
        $this->json(function () {
            $user = Session::user();
            $secret = Session::get('pending_totp_secret');
            $code = trim($this->jsonInput()['code'] ?? '');
            if (!$secret || !TwoFactorAuth::verifyTotpCode((int)$user['id'], $secret, $code)) {
                return ['success' => false, 'error' => 'Code invalide.'];
            }
            TwoFactorAuth::enableTotp((int)$user['id'], $secret);
            \App\Core\UserSecurityLog::record((int)$user['id'], 'two_factor_enabled', 'Application d\'authentification');
            Session::delete('pending_totp_secret');
            return ['success' => true];
        });
    }

    public function enableTwoFactorEmail(array $params): void
    {
        $this->requireAuth(true);
        $this->json(function () {
            $user = Session::user();
            TwoFactorAuth::enableEmail((int)$user['id']);
            \App\Core\UserSecurityLog::record((int)$user['id'], 'two_factor_enabled', 'Code par e-mail');
            return ['success' => true];
        });
    }

    /** Désactiver la 2FA exige le mot de passe courant : ne pas laisser une session détournée
     *  (mais sans le mot de passe) désactiver la protection. */
    public function disableTwoFactor(array $params): void
    {
        $this->requireAuth(true);
        $this->json(function () {
            $user = Session::user();
            $password = $this->jsonInput()['password'] ?? '';
            if (!User::verify($user['email'], $password)) {
                return ['success' => false, 'error' => 'Mot de passe incorrect.'];
            }
            TwoFactorAuth::disable((int)$user['id']);
            \App\Core\UserSecurityLog::record((int)$user['id'], 'two_factor_disabled');
            return ['success' => true];
        });
    }

    /** Déconnecte tous les appareils : révoque les jetons "se souvenir de moi" et invalide
     *  toute session déjà ouverte (y compris celle-ci — l'appelant doit rediriger vers /logout). */
    public function logoutAllDevices(array $params): void
    {
        $this->requireAuth(true);
        $this->json(function () {
            $user = Session::user();
            \App\Core\Database::execute('UPDATE users SET force_logout_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s'), $user['id']]);
            \App\Models\AuthToken::deleteForUser((int)$user['id']);
            \App\Core\UserSessions::revokeAll((int)$user['id'], null, 'logout_all');
            \App\Core\UserSecurityLog::record((int)$user['id'], 'logout_all');
            return ['success' => true];
        });
    }

    /** Déclenche l'invitation Vaultwarden pour ce compte — jamais pour un co-parent (accès
     *  restreint à la garde partagée, sans rapport avec le coffre-fort familial). */
    public function requestVaultInvite(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            if ($user['role'] === 'coparent') {
                return ['success' => false, 'error' => 'Non disponible pour ce type de compte.'];
            }
            $result = \App\Core\Vaultwarden::inviteUser($user['email']);
            if (!$result['ok']) {
                return ['success' => false, 'error' => $result['error']];
            }
            \App\Core\Database::execute('UPDATE users SET vault_invited_at=NOW() WHERE id=?', [$user['id']]);
            return ['success' => true, 'already_existed' => $result['already_existed'] ?? false];
        });
    }

    /** Changement de mot de passe (mot de passe actuel exigé). Coupe les autres appareils : celui qui a le
     *  mot de passe d'un compte compromis ne doit pas conserver sa session après le changement. */
    public function changePassword(array $params): void
    {
        $this->requireAuth(true);
        $user = Session::user();
        $current = (string)($_POST['current_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $back = function (string $kind, string $msg): void {
            Session::flash($kind, $msg);
            header('Location: ' . BASE_URL . '/settings/securite#password');
            exit;
        };
        if (!User::verify($user['email'], $current)) $back('error', 'Mot de passe actuel incorrect — il n\'a pas été changé.');
        if ($new !== (string)($_POST['confirm_password'] ?? '')) $back('error', 'Les deux nouveaux mots de passe ne correspondent pas.');
        if (strlen($new) < 8) $back('error', 'Le nouveau mot de passe doit faire au moins 8 caractères.');
        if ($new === $current) $back('error', 'Le nouveau mot de passe doit être différent de l\'actuel.');

        User::updatePassword($user['id'], $new);
        \App\Core\Database::execute('UPDATE users SET force_logout_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s'), $user['id']]);
        \App\Models\AuthToken::deleteForUser((int)$user['id']);
        Session::set('login_at', time());
        $n = \App\Core\UserSessions::revokeAll((int)$user['id'], \App\Core\UserSessions::currentDeviceId(), 'password_changed');
        \App\Core\UserSecurityLog::record((int)$user['id'], 'password_changed', $n ? "$n autre(s) appareil(s) déconnecté(s)" : '');
        $back('success', 'Mot de passe modifié' . ($n ? ' — vos autres appareils ont été déconnectés.' : '.'));
    }

    /** Déconnecte un appareil (identifiant d'appareil, jamais celui de la session en cours). */
    public function revokeDevice(array $params): void
    {
        $this->requireAuth(true);
        $user = Session::user();
        $deviceId = (string)($params['id'] ?? '');
        if (preg_match('/^[a-f0-9]{32}$/', $deviceId) && $deviceId !== \App\Core\UserSessions::currentDeviceId()) {
            if (\App\Core\UserSessions::revokeDevice((int)$user['id'], $deviceId)) {
                \App\Core\UserSecurityLog::record((int)$user['id'], 'device_revoked');
                Session::flash('success', 'Appareil déconnecté.');
            }
        }
        header('Location: ' . BASE_URL . '/settings/securite#devices');
        exit;
    }

    public function revokeOtherDevices(array $params): void
    {
        $this->requireAuth(true);
        $user = Session::user();
        $n = \App\Core\UserSessions::revokeAll((int)$user['id'], \App\Core\UserSessions::currentDeviceId());
        \App\Core\UserSecurityLog::record((int)$user['id'], 'device_revoked', "$n appareil(s) déconnecté(s)");
        Session::flash('success', $n ? 'Les autres appareils ont été déconnectés.' : 'Aucun autre appareil connecté.');
        header('Location: ' . BASE_URL . '/settings/securite#devices');
        exit;
    }

    /** Alerte e-mail à chaque connexion depuis un appareil inconnu (facultative, désactivée par défaut). */
    public function updateAlerts(array $params): void
    {
        $this->requireAuth(true);
        $user = Session::user();
        $on = !empty($_POST['new_device_alert']);
        \App\Core\Database::execute(
            'INSERT INTO notification_preferences (user_id, category, push, email) VALUES (?, ?, 0, ?) ON DUPLICATE KEY UPDATE email = VALUES(email)',
            [(int)$user['id'], 'security_new_device', $on ? 1 : 0]
        );
        \App\Models\NotificationPreference::reset();
        \App\Core\Database::execute('INSERT INTO user_consent_log (user_id, type, value) VALUES (?,?,?)', [(int)$user['id'], 'new_device_alert', $on ? 1 : 0]);
        Session::flash('success', $on ? 'Vous serez prévenu par e-mail à chaque connexion depuis un nouvel appareil.' : 'Alerte de nouvel appareil désactivée.');
        header('Location: ' . BASE_URL . '/settings/securite#devices');
        exit;
    }
}
