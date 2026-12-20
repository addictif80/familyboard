<?php
namespace App\Controllers\Admin;

use App\Core\Database;
use App\Core\Mail;
use App\Core\Session;
use App\Models\AbhdHighlight;
use App\Models\AccountDeletion;
use App\Models\PortalLink;
use App\Models\RoadmapItem;
use App\Models\AppSetting;
use App\Models\EmailContent;
use App\Models\LegalContent;
use App\Core\OfficialAlertFeed;
use App\Models\ImpersonationLog;
use App\Models\NameDay;
use App\Models\Notification;
use App\Models\SmtpSettings;
use App\Models\SupportTicket;
use App\Models\User;
use App\Core\EmailLayout;
use App\Core\Vaultwarden;
use App\Models\VaultwardenSettings;
use App\Core\StripeGateway;
use App\Models\Plan;
use App\Models\FamilySubscription;
use App\Models\StorageProduct;
use App\Models\StorageSettings;


class ClientsController extends AdminBaseController
{
    protected string $perm = 'clients.write';

    public function blockUser(array $params): void
    {
        $this->requireSuperAdmin();
        $id     = (int)$params['id'];
        $reason = trim($_POST['reason'] ?? '');
        Database::execute('UPDATE users SET blocked_at=NOW(), blocked_reason=? WHERE id=?', [$reason ?: null, $id]);
        // Destroy any active sessions for this user is not straightforward without session table,
        // but we check blocked_at on every requireAuth call.
        $this->redirect('/admin?tab=users&msg=blocked');
    }

    public function unblockUser(array $params): void
    {
        $this->requireSuperAdmin();
        $id = (int)$params['id'];
        Database::execute('UPDATE users SET blocked_at=NULL, blocked_reason=NULL WHERE id=?', [$id]);
        $this->redirect('/admin?tab=users&msg=unblocked');
    }

    /** Quota de stockage perso illimité (Go/Synology/Nextcloud) pour ce membre — voir
     *  App\Models\User::setStorageUnlimited, qui repousse aussi le quota aux backends actifs. */
    public function setUserStorageUnlimited(array $params): void
    {
        $this->requireSuperAdmin('clients.write');
        \App\Models\User::setStorageUnlimited((int)$params['id'], !empty($_POST['enabled']));
        $this->redirect('/admin?tab=users&msg=storage_unlimited_updated');
    }

    /**
     * Rare cas de collision d'uid LDAP où Nextcloud a renommé son compte interne avec un
     * suffixe numérique (voir users.nextcloud_username, database/add_nextcloud_username_override.sql)
     * — sans ce réglage, toute action Documents/Albums/Calendrier/Contacts de ce membre échoue
     * avec "Principal with name <uid LDAP> not found" côté Nextcloud (vérifié en conditions
     * réelles). Se vérifie via `occ ldap:check-user` + la table oc_ldap_user_mapping côté
     * Nextcloud — jamais devinable à l'avance depuis FamilyBoard.
     */
    public function setUserNextcloudUsername(array $params): void
    {
        $this->requireSuperAdmin();
        $value = trim($_POST['nextcloud_username'] ?? '');
        \App\Models\User::setNextcloudUsernameOverride((int)$params['id'], $value !== '' ? $value : null);
        $this->redirect('/admin?tab=users&msg=nextcloud_username_updated');
    }

    /**
     * Suppression d'un compte membre ou co-parent par l'administrateur système, avec motif
     * obligatoire. AccountDeletion::deleteUser() capture un instantané des données personnelles
     * (page HTML, voir DataExport::buildHtmlPage()) et le motif avant toute anonymisation ; cet
     * instantané sert à envoyer l'e-mail de suppression ci-dessous, et reste disponible pour un
     * renvoi ultérieur (voir resendDeletedUserReport()) même après une purge définitive du
     * contenu si "Tout supprimer" est coché.
     * Volontairement limité aux rôles membre/co-parent : supprimer un compte administrateur de
     * famille nécessite de transférer son rôle ou de supprimer toute la famille (choix qui
     * appartient à cette famille, pas à un administrateur système agissant seul).
     */
    public function deleteUserAccount(array $params): void
    {
        $this->requireSuperAdmin('clients.delete');
        $id = (int)$params['id'];
        $reason = trim($_POST['reason'] ?? '');
        $purgeAll = !empty($_POST['purge_all']);
        $target = User::findById($id);

        if (!$target || $reason === '') {
            $this->redirect('/admin?tab=users&msg=delete_failed');
            return;
        }
        if ($target['role'] === 'admin') {
            $this->redirect('/admin?tab=users&msg=delete_admin_blocked');
            return;
        }

        if ($target['role'] === 'coparent') {
            AccountDeletion::deleteCoparent($id, 'system_admin', $reason);
        } else {
            AccountDeletion::deleteUser($id, (int)$target['family_id'], 'system_admin', $reason);
        }

        $deletedRow = Database::fetch('SELECT * FROM deleted_users WHERE original_user_id=? ORDER BY id DESC LIMIT 1', [$id]);
        if ($deletedRow) {
            AccountDeletion::resendDeletionReport($deletedRow);
            if ($purgeAll) AccountDeletion::purgeDeletedUserData((int)$deletedRow['id']);
        }

        $this->redirect('/admin?tab=users&msg=user_deleted');
    }

    /** Renvoie le rapport de suppression (motif + export de données, si disponibles) à un
     *  compte déjà supprimé — fonctionne même après une purge définitive du contenu. */
    public function resendDeletedUserReport(array $params): void
    {
        $this->requireSuperAdmin('clients.delete');
        $id = (int)$params['id'];
        $row = Database::fetch('SELECT * FROM deleted_users WHERE id=?', [$id]);
        $ok = $row && AccountDeletion::resendDeletionReport($row);
        $this->redirect('/admin?tab=deleted-accounts&msg=' . ($ok ? 'report_resent' : 'report_resend_failed'));
    }

    /**
     * Purge définitive des données conservées d'un compte supprimé (membre classique ou
     * co-parent, quel que soit qui a initié la suppression) — action irréversible.
     */
    public function purgeDeletedUser(array $params): void
    {
        $this->requireSuperAdmin('clients.delete');
        AccountDeletion::purgeDeletedUserData((int)$params['id']);
        $this->redirect('/admin?tab=deleted-accounts&msg=purged');
    }

    /**
     * Se connecte temporairement en tant qu'un membre de famille, pour du support.
     * Ne passe jamais par RememberMe (aucun cookie persistant émis pour le compte
     * ciblé) et reste journalisé dans impersonation_log. La session admin système
     * ($_SESSION['admin_logged_in']) est indépendante de la session utilisateur
     * et n'est jamais touchée ici : l'admin reste connecté au panneau /admin
     * pendant toute la durée de l'impersonation.
     */
    public function impersonate(array $params): void
    {
        $this->requireSuperAdmin('impersonate');
        $id     = (int)$params['id'];
        $target = User::findById($id);

        if (!$target) { $this->redirect('/admin?tab=users&error=not_found'); return; }
        if (!empty($target['blocked_at'])) { $this->redirect('/admin?tab=users&error=blocked_user'); return; }

        // Si l'admin naviguait déjà avec son propre compte membre, on le garde de
        // côté pour pouvoir y revenir plutôt que de simplement déconnecter au retour.
        if (empty($_SESSION['impersonation'])) {
            $_SESSION['impersonation'] = ['original_user_id' => Session::userId()];
        }

        $adminUsername = \App\Core\AdminAuth::username();
        $logId = ImpersonationLog::create($id, (int)$target['family_id'], $adminUsername, \App\Core\ClientIp::resolve());
        $_SESSION['impersonation']['log_id'] = $logId;

        Session::login($target);
        header('Location: ' . BASE_URL . '/');
        exit;
    }

    public function stopImpersonating(array $params): void
    {
        $this->requireSuperAdmin('impersonate');
        $imp = $_SESSION['impersonation'] ?? null;
        unset($_SESSION['impersonation']);

        if ($imp) {
            if (!empty($imp['log_id'])) ImpersonationLog::end((int)$imp['log_id']);
            if (!empty($imp['original_user_id'])) {
                $original = User::findById((int)$imp['original_user_id']);
                if ($original) {
                    Session::login($original);
                    $this->redirect('/');
                    return;
                }
            }
        }

        Session::delete('user_id');
        Session::delete('family_id');
        Session::delete('user');
        $this->redirect('/admin?tab=users');
    }

    /** Quota familial partagé illimité pour CETTE famille uniquement — distinct du réglage admin
     *  global storage_family_quota_unlimited (qui s'applique à toutes les familles en même
     *  temps). Répercute le quota natif Nextcloud dans la foulée si déjà provisionné. */
    public function setFamilyStorageUnlimited(array $params): void
    {
        $this->requireSuperAdmin();
        $familyId = (int)$params['id'];
        $unlimited = !empty($_POST['enabled']);
        Database::execute('UPDATE families SET storage_quota_unlimited = ? WHERE id = ?', [$unlimited ? 1 : 0, $familyId]);
        if (\App\Models\FamilyNextcloudFolder::findByFamily($familyId)) {
            \App\Core\NextcloudGroupFolderService::applyFamilyQuota($familyId);
        }
        $this->redirect('/admin/clients/fiche-famille?id=' . (int)$params['id'] . '&msg=family_storage_unlimited_updated');
    }

    /** Offre gratuite personnalisée pour UNE famille : modules autorisés en plus de la liste
     *  globale (sub_free_modules) et quotas de stockage spécifiques à cette famille, qui
     *  remplacent les réglages globaux "offre gratuite" quand ils sont renseignés — voir
     *  FamilySubscription::freeModulesForFamily()/setFreeTierStorageOverrides(). */
    public function updateFamilyFreeTierOverrides(array $params): void
    {
        $this->requireSuperAdmin();
        $familyId = (int)$params['id'];
        $modules = array_values(array_intersect(
            array_map('trim', (array)($_POST['free_tier_modules'] ?? [])),
            array_keys(\App\Models\Family::MODULES)
        ));
        FamilySubscription::setFreeTierExtraModules($familyId, $modules);

        $familyGb = trim((string)($_POST['free_tier_family_storage_gb'] ?? ''));
        $personalGb = trim((string)($_POST['free_tier_personal_storage_gb'] ?? ''));
        FamilySubscription::setFreeTierStorageOverrides(
            $familyId,
            $familyGb !== '' ? max(0, (int)$familyGb) : null,
            $personalGb !== '' ? max(0, (int)$personalGb) : null
        );
        if (\App\Models\FamilyNextcloudFolder::findByFamily($familyId)) {
            \App\Core\NextcloudGroupFolderService::applyFamilyQuota($familyId);
        }
        $this->redirect('/admin/clients/fiche-famille?id=' . (int)$params['id'] . '&msg=family_free_tier_updated');
    }

    /** Instantané HTML des données premium collecté juste avant leur suppression définitive
     *  (voir PremiumDataPurge::exportHtml(), appelé depuis cron.php) — consultable en cas de
     *  réclamation, jamais accessible à la famille elle-même. */
    public function viewPremiumPurgeExport(array $params): void
    {
        $this->requireSuperAdmin('billing');
        $row = Database::fetch('SELECT export_html FROM premium_data_purges WHERE id=?', [(int)$params['id']]);
        if (!$row || !$row['export_html']) { http_response_code(404); echo 'Introuvable.'; return; }
        // Lecture d'un export de données personnelles (GET : pas couvert par l'audit automatique des POST).
        \App\Core\AdminAudit::record('export.premium_purge', 'Consultation de l\'export d\'une purge Premium', 'premium_purge', (string)(int)$params['id']);
        header('Content-Type: text/html; charset=UTF-8');
        echo $row['export_html'];
    }

    /** Export RGPD complet d'une famille (archive ZIP : données + fichiers), réservé à la permission « gdpr ». */
    public function exportFamilyData(array $params): void
    {
        $this->requireSuperAdmin('gdpr');
        $familyId = (int)$params['id'];
        $family = Database::fetch('SELECT id, name FROM families WHERE id = ?', [$familyId]);
        if (!$family) { http_response_code(404); echo 'Famille introuvable.'; return; }
        // L'export est établi au nom du fondateur de la famille (ses données + celles partagées de la famille).
        $owner = Database::fetch("SELECT id FROM users WHERE family_id = ? ORDER BY is_founder DESC, role = 'admin' DESC, id LIMIT 1", [$familyId]);
        if (!$owner) { $this->redirect('/admin/clients/fiche-famille?id=' . $familyId . '&error=not_found'); return; }

        $zip = \App\Models\DataExport::build((int)$owner['id'], $familyId, true);
        \App\Core\AdminAudit::record('export.family_data', "Export RGPD complet de la famille « {$family['name']} »", 'families', (string)$familyId, ['bytes' => (int)@filesize($zip)]);
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="famille-' . $familyId . '-' . gmdate('Y-m-d') . '.zip"');
        header('Content-Length: ' . filesize($zip));
        readfile($zip);
        @unlink($zip);
        exit;
    }
}
