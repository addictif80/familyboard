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

class MembersController extends SettingsBaseController
{
    public function removeMember(array $params): void
    {
        $this->requireAdmin();
        $user = Session::user();
        $id = (int)$params['id'];
        if ($id !== $user['id']) {
            $member = User::findById($id);
            if ($member && $member['family_id'] === $user['family_id']) {
                // L'administrateur fondateur ne peut être retiré par personne d'autre que
                // lui-même (via la suppression de compte, qui gère déjà le transfert de rôle).
                if (!empty($member['is_founder']) && !$user['is_founder']) {
                    Session::flash('error', 'Seul l\'administrateur fondateur peut retirer son propre compte.');
                    header('Location: ' . BASE_URL . '/settings/membres');
                    exit;
                }
                // Un co-parent retiré perd son accès à la garde partagée : journalisé dans le
                // journal d'activité (immuable) de chaque planning concerné, avant suppression
                // du compte — cohérent avec les autres actions liées à la garde partagée, voir
                // CustodyActivityLog. Sans effet si la journalisation n'est pas encore active
                // pour un planning (le co-parent ne s'y est jamais connecté).
                if ($member['role'] === 'coparent') {
                    foreach (Custody::getSchedulesForUser($id) as $schedule) {
                        CustodyActivityLog::record((int)$schedule['id'], (int)$user['id'], 'coparent_access_removed');
                    }
                }

                // Contenu préservé (jamais supprimé en cascade) et tracé dans deleted_users,
                // pour tout membre — voir AccountDeletion::deleteUser()/deleteCoparent().
                if ($member['role'] === 'coparent') {
                    AccountDeletion::deleteCoparent($id, 'family_admin');
                } else {
                    AccountDeletion::deleteUser($id, (int)$member['family_id'], 'family_admin');
                }
            }
        }
        header('Location: ' . BASE_URL . '/settings/membres');
        exit;
    }

    /** Promeut un membre au rôle d'administrateur — n'importe quel admin peut le faire. */
    public function promoteMember(array $params): void
    {
        $this->requireAdmin();
        $user = Session::user();
        $id = (int)$params['id'];
        if ($id !== $user['id']) {
            $member = User::findById($id);
            if ($member && $member['family_id'] === $user['family_id'] && $member['role'] === 'member') {
                \App\Core\Database::execute("UPDATE users SET role='admin' WHERE id=?", [$id]);
                if (!empty($member['ldap_username'])) {
                    try {
                        \App\Core\LdapService::syncFamilyRole($member['ldap_username'], (int)$member['family_id'], true);
                    } catch (\Throwable $e) {
                        error_log('LdapService::syncFamilyRole failed on promote for user ' . $id . ': ' . $e->getMessage());
                    }
                    try {
                        \App\Core\NextcloudGroupFolderService::syncAdminDelegation((int)$member['family_id']);
                    } catch (\Throwable $e) {
                        error_log('NextcloudGroupFolderService::syncAdminDelegation failed on promote for user ' . $id . ': ' . $e->getMessage());
                    }
                }
                \App\Models\Notification::create(
                    $id, 'settings', 'Vous êtes maintenant administrateur',
                    $user['name'] . ' vous a promu administrateur de la famille.', BASE_URL . '/settings'
                );
            }
        }
        Session::flash('success', 'Membre promu administrateur.');
        header('Location: ' . BASE_URL . '/settings/membres');
        exit;
    }

    /** Rétrograde un administrateur au rôle de membre — impossible sur l'administrateur
     *  fondateur, sauf par lui-même. */
    public function demoteMember(array $params): void
    {
        $this->requireAdmin();
        $user = Session::user();
        $id = (int)$params['id'];
        if ($id !== $user['id']) {
            $member = User::findById($id);
            if ($member && $member['family_id'] === $user['family_id'] && $member['role'] === 'admin') {
                if (!empty($member['is_founder']) && !$user['is_founder']) {
                    Session::flash('error', 'Seul l\'administrateur fondateur peut modifier son propre rôle.');
                    header('Location: ' . BASE_URL . '/settings/membres');
                    exit;
                }
                \App\Core\Database::execute("UPDATE users SET role='member' WHERE id=?", [$id]);
                if (!empty($member['ldap_username'])) {
                    try {
                        \App\Core\LdapService::syncFamilyRole($member['ldap_username'], (int)$member['family_id'], false);
                    } catch (\Throwable $e) {
                        error_log('LdapService::syncFamilyRole failed on demote for user ' . $id . ': ' . $e->getMessage());
                    }
                    try {
                        \App\Core\NextcloudGroupFolderService::syncAdminDelegation((int)$member['family_id']);
                    } catch (\Throwable $e) {
                        error_log('NextcloudGroupFolderService::syncAdminDelegation failed on demote for user ' . $id . ': ' . $e->getMessage());
                    }
                }
                \App\Models\Notification::create(
                    $id, 'settings', 'Rôle administrateur retiré',
                    $user['name'] . ' vous a retiré le rôle d\'administrateur de la famille.', BASE_URL . '/settings'
                );
            }
        }
        Session::flash('success', 'Administrateur rétrogradé.');
        header('Location: ' . BASE_URL . '/settings/membres');
        exit;
    }

    /** Bascule un membre vers le rôle "ado" : accès conservé aux modules du quotidien, mais
     *  automatiquement privé des modules financiers/juridiques/administratifs sensibles (voir
     *  Family::ADO_RESTRICTED_MODULES) — utile pour donner un accès autonome à un adolescent
     *  sans exposer le budget familial, le coffre-fort ou les dossiers de litige. */
    public function setAdo(array $params): void
    {
        $this->requireAdmin();
        $user = Session::user();
        $id = (int)$params['id'];
        if ($id !== $user['id']) {
            $member = User::findById($id);
            if ($member && $member['family_id'] === $user['family_id'] && $member['role'] === 'member') {
                \App\Core\Database::execute("UPDATE users SET role='ado' WHERE id=?", [$id]);
                \App\Models\Notification::create(
                    $id, 'settings', 'Type de compte modifié',
                    $user['name'] . ' a activé l\'accès « ado » sur votre compte : certains modules (budget, coffre-fort, litiges…) ne sont plus accessibles.', BASE_URL . '/settings'
                );
            }
        }
        Session::flash('success', 'Accès ado activé.');
        header('Location: ' . BASE_URL . '/settings/membres');
        exit;
    }

    /** Rétablit un compte ado en membre à accès complet. */
    public function unsetAdo(array $params): void
    {
        $this->requireAdmin();
        $user = Session::user();
        $id = (int)$params['id'];
        if ($id !== $user['id']) {
            $member = User::findById($id);
            if ($member && $member['family_id'] === $user['family_id'] && $member['role'] === 'ado') {
                \App\Core\Database::execute("UPDATE users SET role='member' WHERE id=?", [$id]);
                \App\Models\Notification::create(
                    $id, 'settings', 'Type de compte modifié',
                    $user['name'] . ' a retiré la restriction « ado » de votre compte : accès complet rétabli.', BASE_URL . '/settings'
                );
            }
        }
        Session::flash('success', 'Accès complet rétabli.');
        header('Location: ' . BASE_URL . '/settings/membres');
        exit;
    }

    /**
     * Un admin de famille envoie une notification à ses membres. Si "inclure le co-parent"
     * est coché, les comptes ayant un accès garde partagée à cette famille (custody_access)
     * sont notifiés en plus, et l'envoi est journalisé dans le journal d'activité de la garde
     * partagée (immuable) pour chaque planning concerné.
     */
    public function sendNotification(array $params): void
    {
        $this->requireAdmin();
        $this->json(function () {
            $user = Session::user();
            $data = $this->jsonInput();
            $title = trim($data['title'] ?? '');
            $message = trim($data['message'] ?? '');
            $includeCoparent = !empty($data['include_coparent']);

            if (!$title || !$message) {
                return ['success' => false, 'error' => 'Titre et message requis.'];
            }
            if (mb_strlen($title) > 150 || mb_strlen($message) > 2000) {
                return ['success' => false, 'error' => 'Texte trop long.'];
            }

            $familyId = (int)$user['family_id'];

            $recipients = [];
            foreach (User::getByFamily($familyId) as $m) {
                if ((int)$m['id'] === (int)$user['id']) continue;
                if ($m['role'] === 'coparent' && !$includeCoparent) continue;
                $recipients[(int)$m['id']] = true;
            }

            $coparents = $includeCoparent ? Custody::getCoparentUsersForFamily($familyId) : [];
            foreach ($coparents as $cp) {
                if ((int)$cp['id'] !== (int)$user['id']) $recipients[(int)$cp['id']] = true;
            }

            foreach (array_keys($recipients) as $uid) {
                Notification::create($uid, 'family_admin', $title, $message, BASE_URL . '/');
            }

            if ($includeCoparent) {
                $scheduleIds = [];
                foreach ($coparents as $cp) {
                    foreach ($cp['schedule_ids'] as $sid) $scheduleIds[$sid] = true;
                }
                foreach (array_keys($scheduleIds) as $sid) {
                    CustodyActivityLog::record($sid, $user['id'], 'notification_sent', mb_strimwidth("$title — $message", 0, 150, '…'));
                }
            }

            return ['success' => true, 'count' => count($recipients)];
        });
    }
}
