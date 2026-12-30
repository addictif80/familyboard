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


class PlatformController extends AdminBaseController
{
    protected string $perm = 'platform';

    /** Garde le rapport d'une opération : flash de session (affiché tout de suite) + historique persistant. */
    private function keepReport(string $sessionKey, array $report): void
    {
        \App\Core\Session::set($sessionKey, $report);
        \App\Core\OperationRuns::record($sessionKey, $report);
    }

    public function platformUpdateStatus(array $params): void
    {
        $this->requireSuperAdmin();
        $this->json(fn() => \App\Core\GitUpdater::status());
    }

    public function platformUpdate(array $params): void
    {
        $this->requireSuperAdmin();
        $this->json(function () {
            $result = \App\Core\GitUpdater::pull();
            if (is_array($result)) \App\Core\OperationRuns::record('platform_update', $result);
            return $result;
        });
    }

    public function updateStorageSettings(array $params): void
    {
        $this->requireSuperAdmin();
        AppSetting::set('storage_billing_enabled', !empty($_POST['storage_billing_enabled']) ? '1' : '0');
        AppSetting::set('storage_free_quota_gb', (string)max(0, (int)($_POST['storage_free_quota_gb'] ?? 5)));
        AppSetting::set('storage_family_quota_gb', (string)max(0, (int)($_POST['storage_family_quota_gb'] ?? 50)));
        // Quotas appliqués aux familles qui ne sont pas (ou plus) en offre premium (essai
        // écoulé/abonnement en défaut) — voir StorageQuota::freeQuotaGb()/familyQuotaGb($familyId).
        AppSetting::set('storage_personal_quota_free_gb', (string)max(0, (int)($_POST['storage_personal_quota_free_gb'] ?? 1)));
        AppSetting::set('storage_family_quota_free_gb', (string)max(0, (int)($_POST['storage_family_quota_free_gb'] ?? 1)));
        AppSetting::set('storage_family_quota_unlimited', !empty($_POST['storage_family_quota_unlimited']) ? '1' : '0');
        AppSetting::set('storage_nextcloud_files_enabled', !empty($_POST['storage_nextcloud_files_enabled']) ? '1' : '0');
        AppSetting::set('storage_member_addon_cap_gb', (string)max(0, (int)($_POST['storage_member_addon_cap_gb'] ?? 1024)));
        AppSetting::set('storage_grace_days', (string)max(0, (int)($_POST['storage_grace_days'] ?? 30)));
        AppSetting::set('storage_capacity_alert_threshold_pct', (string)max(1, min(100, (int)($_POST['storage_capacity_alert_threshold_pct'] ?? 70))));
        $excludedModules = array_values(array_filter(array_map('trim', explode(',', $_POST['storage_quota_excluded_modules'] ?? 'avatar'))));
        AppSetting::set('storage_quota_excluded_modules', implode(',', $excludedModules ?: ['avatar']));
        $this->redirect('/admin/plateforme/stockage-reglages?msg=storage_settings_saved');
    }

    /** Déclenche immédiatement une réconciliation calendrier → Nextcloud pour tous les membres
     *  éligibles (voir App\Core\NextcloudCalendarSync) — sans attendre le prochain passage
     *  throttlé du cron. Aucun accès SSH requis. */
    public function runNextcloudCalendarSync(array $params): void
    {
        $this->requireSuperAdmin();
        $totals = \App\Core\NextcloudCalendarSync::syncAllMembers();
        $this->keepReport('admin_nextcloud_calendar_sync_report', $totals);
        $this->redirect('/admin/plateforme/maintenance?msg=nextcloud_calendar_sync_done');
    }

    /** Déclenche immédiatement une réconciliation contacts → Nextcloud pour toutes les familles
     *  éligibles (voir App\Core\NextcloudContactSync) — sans attendre le prochain passage
     *  throttlé du cron. Aucun accès SSH requis. */
    public function runNextcloudContactSync(array $params): void
    {
        $this->requireSuperAdmin();
        $totals = \App\Core\NextcloudContactSync::syncAllFamilies();
        $this->keepReport('admin_nextcloud_contacts_sync_report', $totals);
        $this->redirect('/admin/plateforme/maintenance?msg=nextcloud_contacts_sync_done');
    }

    /**
     * Simulation de la migration LDAP des membres créés avant cette intégration : pour chacun
     * (ldap_username IS NULL), calcule le uid qu'il recevrait et détecte les conflits (uid déjà
     * pris par un e-mail différent) — n'écrit rien, voir App\Core\LdapService::analyzeExistingAccount().
     * Le mot de passe LDAP lui-même n'est jamais posé ici : il ne peut l'être qu'à la prochaine
     * connexion réussie du membre (voir User::enqueueLdapProvisioningOnLoginIfMissing).
     */
    public function analyzeStorageLdapMigration(array $params): void
    {
        $this->requireSuperAdmin();
        $report = [];
        foreach (\App\Models\User::getWithoutLdapUsername() as $user) {
            $analysis = \App\Core\LdapService::analyzeExistingAccount($user['email']);
            $report[] = array_merge($user, $analysis);
        }
        $this->keepReport('admin_storage_ldap_migration_report', $report);
        $this->redirect('/admin/plateforme/maintenance?msg=storage_ldap_migration_analyzed');
    }

    /** Décision admin pour un conflit de uid détecté par analyzeStorageLdapMigration() :
     *  "adopter" le compte LDAP existant (même e-mail suppose déjà fait automatiquement, donc
     *  ici c'est toujours un choix explicite malgré l'e-mail différent) ou utiliser un uid
     *  alternatif fourni. Ne touche jamais le mot de passe LDAP — seulement la cible que la
     *  prochaine connexion du membre utilisera (voir ldap_resolved_username). */
    public function resolveStorageLdapMigration(array $params): void
    {
        $this->requireSuperAdmin();
        $userId = (int)$params['id'];
        $username = trim($_POST['adopt_username'] ?? '') ?: trim($_POST['ldap_username'] ?? '');
        if ($username !== '') {
            \App\Models\User::setLdapResolvedUsername($userId, $username);
        }
        $this->redirect('/admin/plateforme/maintenance?msg=storage_ldap_migration_resolved');
    }

    /** Traite immédiatement la file provisioning_jobs (voir App\Core\StorageProvisioningRunner)
     *  — aucun accès SSH requis, utile pour ne pas attendre le prochain passage du cron après
     *  avoir activé/corrigé le backend. */
    public function runStorageProvisioning(array $params): void
    {
        $this->requireSuperAdmin();
        $stats = \App\Core\StorageProvisioningRunner::processOutstanding();
        $this->keepReport('admin_storage_provisioning_report', $stats);
        $this->redirect('/admin/plateforme/maintenance?msg=storage_provisioning_done');
    }

    /** Un job ayant épuisé ses 3 tentatives n'est plus jamais repris par "Traiter la file
     *  maintenant" et garde pour toujours le message de son dernier échec — ce bouton le remet
     *  à zéro puis relance immédiatement le traitement, sans accès SSH. */
    public function retryStorageProvisioningJob(array $params): void
    {
        $this->requireSuperAdmin();
        \App\Models\ProvisioningJob::resetForRetry((int)$params['id']);
        $stats = \App\Core\StorageProvisioningRunner::processOutstanding();
        $this->keepReport('admin_storage_provisioning_report', $stats);
        $this->redirect('/admin/plateforme/maintenance?msg=storage_provisioning_retried');
    }

    /** Rattrapage stored_files (voir App\Core\StorageBackfill) directement depuis le panneau
     *  admin — aucun accès SSH requis. Exécuté de façon synchrone (pas de file d'attente dans
     *  cette appli) : le temps max d'exécution est relevé en conséquence, et le rapport est
     *  affiché une seule fois (Session, consommé à la lecture) sur l'onglet Stockage perso. */
    public function runStorageBackfill(array $params): void
    {
        $this->requireSuperAdmin();
        @set_time_limit(300);
        $apply = !empty($_POST['apply']);
        $result = (new \App\Core\StorageBackfill($apply))->run();
        $this->keepReport('admin_storage_backfill_report', $result);
        $this->redirect('/admin/plateforme/maintenance?msg=storage_backfill_done');
    }

    /** Reconstitution partielle du journal d'activité des membres (voir Core\UserActivityBackfill)
     *  pour les actions antérieures à sa mise en place — simulation puis application, même
     *  convention que runStorageBackfill() ci-dessus. */
    public function runUserActivityBackfill(array $params): void
    {
        $this->requireSuperAdmin();
        @set_time_limit(300);
        $apply = !empty($_POST['apply']);
        $result = (new \App\Core\UserActivityBackfill($apply))->run();
        $this->keepReport('admin_user_activity_backfill_report', $result);
        $this->redirect('/admin/securite/journal-activite?msg=user_activity_backfill_done');
    }

    /** Migration des fichiers déjà stockés localement vers le Group Folder Nextcloud de leur
     *  famille (voir App\Core\NextcloudFileMigration) — simulation puis application, même
     *  convention que runStorageBackfill() ci-dessus. */
    public function runNextcloudFileMigration(array $params): void
    {
        $this->requireSuperAdmin();
        @set_time_limit(600);
        $apply = !empty($_POST['apply']);
        $result = (new \App\Core\NextcloudFileMigration($apply))->run();
        $this->keepReport('admin_nextcloud_file_migration_report', $result);
        $this->redirect('/admin/plateforme/maintenance?msg=nextcloud_file_migration_done');
    }

    /** Renomme sur le Group Folder lui-même (voir App\Core\NextcloudFileRename) les fichiers déjà
     *  migrés vers Nextcloud sous un nom aléatoire illisible (avant l'introduction de
     *  FileStore::nextcloudFilename) — simulation puis application, même convention que
     *  runNextcloudFileMigration() ci-dessus. */
    public function runNextcloudFileRename(array $params): void
    {
        $this->requireSuperAdmin();
        @set_time_limit(600);
        $apply = !empty($_POST['apply']);
        $result = (new \App\Core\NextcloudFileRename($apply))->run();
        $this->keepReport('admin_nextcloud_file_rename_report', $result);
        $this->redirect('/admin/plateforme/maintenance?msg=nextcloud_file_rename_done');
    }

    /** Rattrape immédiatement les membres déjà provisionnés LDAP mais jamais ajoutés au groupe
     *  Nextcloud de leur famille (ex. provisionnés avant l'activation du backend fichiers, ou
     *  avant le correctif de NextcloudGroupFolderService::ensureFamilyFolder qui ne revérifiait
     *  l'appartenance qu'à la toute première création du Group Folder) — sans attendre qu'un
     *  document soit enregistré, qui aurait fini par déclencher le même rattrapage de lui-même. */
    public function resyncNextcloudGroups(array $params): void
    {
        $this->requireSuperAdmin();
        @set_time_limit(300);
        $errors = [];
        $count = 0;
        foreach (Database::fetchAll('SELECT id FROM families') as $fam) {
            $error = null;
            if (\App\Core\NextcloudGroupFolderService::ensureFamilyFolder((int)$fam['id'], $error)) {
                $count++;
            } elseif ($error) {
                $errors[] = "famille #{$fam['id']} : $error";
            }
        }
        $this->keepReport('admin_nextcloud_group_resync_report', ['count' => $count, 'errors' => $errors]);
        $this->redirect('/admin/plateforme/maintenance?msg=nextcloud_group_resync_done');
    }

    /**
     * Force la réinitialisation du mot de passe de tout compte créé avant l'intégration LDAP
     * (ldap_username encore NULL) — leur mot de passe FamilyBoard actuel est irrécupérable
     * (hash bcrypt, voir User::enqueueLdapProvisioningOnLoginIfMissing), donc la seule façon de
     * provisionner leur compte LDAP/Nextcloud avec un vrai mot de passe connu de l'utilisateur
     * est de lui en faire choisir un nouveau. Invalide toute session/« se souvenir de moi » en
     * cours (comme un changement de mot de passe volontaire) et envoie le même e-mail que
     * "mot de passe oublié" — la connexion suivante déclenchera le provisioning LDAP normal
     * (voir AuthController::resetPassword -> User::updatePassword).
     */
    public function migrateLegacyUsersToLdap(array $params): void
    {
        $this->requireSuperAdmin();
        @set_time_limit(300);

        $users = Database::fetchAll(
            "SELECT id, name, email, family_id FROM users WHERE ldap_username IS NULL AND blocked_at IS NULL"
        );
        $sent = [];
        $failed = [];
        foreach ($users as $u) {
            try {
                Database::execute('UPDATE users SET force_logout_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s'), $u['id']]);
                \App\Models\AuthToken::deleteForUser((int)$u['id']);

                $token = \App\Models\PasswordReset::create((int)$u['id']);
                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $resetUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . BASE_URL . '/reset-password/' . $token;

                $rendered = EmailContent::render('password_reset', ['user_name' => $u['name']]);
                $html = EmailLayout::render($rendered['subject'], $rendered['message_html'], [
                    'label' => 'Réinitialiser mon mot de passe',
                    'url'   => $resetUrl,
                ]);
                Mail::send((int)$u['family_id'], $u['email'], $u['name'], $rendered['subject'], $html, 'security');
                $sent[] = $u['name'] . ' (' . $u['email'] . ')';
            } catch (\Throwable $e) {
                error_log('migrateLegacyUsersToLdap failed for user ' . $u['id'] . ': ' . $e->getMessage());
                $failed[] = $u['name'] . ' (' . $u['email'] . ') : ' . $e->getMessage();
            }
        }

        $this->keepReport('admin_ldap_migration_report', ['sent' => $sent, 'failed' => $failed]);
        $this->redirect('/admin/plateforme/maintenance?msg=ldap_migration_done');
    }

    /**
     * Rattrape, pour tout compte déjà provisionné LDAP (ldap_username renseigné) AVANT
     * l'introduction des groupes family_N_admins/familyboard_admins, son appartenance aux bons
     * groupes selon son rôle actuel (voir LdapService::syncFamilyRole) — un compte déjà admin
     * avant cette fonctionnalité ne déclenche sinon ce rattrapage qu'à sa prochaine
     * promotion/rétrogradation (qui peut ne jamais arriver s'il est admin depuis toujours).
     * Idempotent, sans effet sur le mot de passe ni aucune autre donnée.
     */
    public function resyncLdapRoles(array $params): void
    {
        $this->requireSuperAdmin();
        @set_time_limit(300);

        $users = Database::fetchAll("SELECT id, ldap_username, family_id, role FROM users WHERE ldap_username IS NOT NULL");
        $count = 0;
        $errors = [];
        $syncedFamilies = [];
        foreach ($users as $u) {
            try {
                \App\Core\LdapService::syncFamilyRole($u['ldap_username'], (int)$u['family_id'], $u['role'] === 'admin');
                $count++;
            } catch (\Throwable $e) {
                $errors[] = $u['ldap_username'] . ' : ' . $e->getMessage();
            }
            // Un seul passage par famille suffit (parcourt tous ses membres à chaque appel) —
            // évite de refaire N fois le même travail pour une famille à plusieurs admins.
            if (!isset($syncedFamilies[$u['family_id']])) {
                $syncedFamilies[$u['family_id']] = true;
                try {
                    \App\Core\NextcloudGroupFolderService::syncAdminDelegation((int)$u['family_id']);
                } catch (\Throwable $e) {
                    $errors[] = 'famille #' . $u['family_id'] . ' (délégation Nextcloud) : ' . $e->getMessage();
                }
            }
        }

        $this->keepReport('admin_ldap_role_resync_report', ['count' => $count, 'errors' => $errors]);
        $this->redirect('/admin/plateforme/maintenance?msg=ldap_role_resync_done');
    }

    /**
     * Rattrape, pour toute paire de familles déjà amies (family_friends, status='accepted')
     * AVANT l'introduction des groupes de visibilité croisée, la création/le peuplement du
     * groupe Nextcloud correspondant (voir NextcloudVisibilityService) — une amitié acceptée
     * avant cette fonctionnalité ne déclenche sinon jamais ce rattrapage (accept()/remove() ne
     * tournent qu'au moment du changement de lien, pas pour l'historique déjà en base).
     * Idempotent, sans effet sur les groupes family_N/family_N_admins (accès au Group Folder).
     */
    public function resyncNextcloudVisibility(array $params): void
    {
        $this->requireSuperAdmin();
        @set_time_limit(300);

        $pairs = Database::fetchAll("SELECT requester_family_id, target_family_id FROM family_friends WHERE status='accepted'");
        $count = 0;
        $errors = [];
        foreach ($pairs as $p) {
            try {
                \App\Core\NextcloudVisibilityService::syncLink((int)$p['requester_family_id'], (int)$p['target_family_id'], true);
                $count++;
            } catch (\Throwable $e) {
                $errors[] = 'familles #' . $p['requester_family_id'] . '/#' . $p['target_family_id'] . ' : ' . $e->getMessage();
            }
        }

        $this->keepReport('admin_nextcloud_visibility_resync_report', ['count' => $count, 'errors' => $errors]);
        $this->redirect('/admin/plateforme/maintenance?msg=nextcloud_visibility_resync_done');
    }

    /**
     * Vérifie, pour chaque compte déjà migré (ldap_username renseigné), que le compte LDAP
     * existe réellement, est bien membre du groupe de sa famille, et — s'il est admin — bien
     * membre du sous-groupe admin de sa famille (voir LdapService::checkFamilyMembership) :
     * rien n'écrit, juste un rapport des écarts constatés, pour repérer un provisioning qui
     * aurait échoué silencieusement ou un rôle qui n'aurait pas été resynchronisé.
     */
    public function auditLdapConsistency(array $params): void
    {
        $this->requireSuperAdmin();
        @set_time_limit(300);

        $issues = [];
        $misplaced = [];
        $checked = 0;
        $users = Database::fetchAll(
            "SELECT id, name, email, family_id, role, ldap_username FROM users WHERE ldap_username IS NOT NULL"
        );
        foreach ($users as $u) {
            $checked++;
            $label = $u['name'] . ' (' . $u['email'] . ', famille #' . $u['family_id'] . ')';

            $lookup = \App\Core\LdapService::lookupUser($u['ldap_username']);
            if (!$lookup['ok']) {
                $issues[] = "$label : connexion LDAP impossible (" . ($lookup['error'] ?: 'erreur inconnue') . ")";
                continue;
            }
            if (!$lookup['found']) {
                $issues[] = "$label : compte LDAP \"{$u['ldap_username']}\" introuvable (supprimé côté serveur ?)";
                continue;
            }
            if (!empty($lookup['misplaced'])) {
                $issues[] = "$label : compte LDAP \"{$u['ldap_username']}\" mal placé dans l'annuaire ({$lookup['dn']}) — non vu par un serveur tiers (ex. Nextcloud) dont la recherche est restreinte au bon conteneur.";
                $misplaced[] = ['username' => $u['ldap_username'], 'label' => $label, 'dn' => $lookup['dn']];
            }

            $membership = \App\Core\LdapService::checkFamilyMembership($u['ldap_username'], (int)$u['family_id']);
            if (!$membership['ok']) {
                $issues[] = "$label : vérification du groupe famille impossible (" . ($membership['error'] ?: 'erreur inconnue') . ")";
                continue;
            }
            if (!$membership['inFamilyGroup']) {
                $issues[] = "$label : absent du groupe LDAP de sa famille";
            }
            if ($u['role'] === 'admin' && !$membership['inAdminGroup']) {
                $issues[] = "$label : admin de famille mais absent du sous-groupe admin LDAP";
            }
            if ($u['role'] !== 'admin' && $membership['inAdminGroup']) {
                $issues[] = "$label : n'est plus admin mais encore membre du sous-groupe admin LDAP";
            }
            if ($u['role'] === 'admin' && !$membership['inDelegationGroup']) {
                $issues[] = "$label : admin de famille mais absent du groupe familyboard_admins (délégation Nextcloud)";
            }
            if ($u['role'] !== 'admin' && $membership['inDelegationGroup']) {
                $issues[] = "$label : n'est plus admin mais encore membre du groupe familyboard_admins (délégation Nextcloud)";
            }
        }

        $this->keepReport('admin_ldap_audit_report', ['checked' => $checked, 'issues' => $issues, 'misplaced' => $misplaced]);
        $this->redirect('/admin/plateforme/maintenance?msg=ldap_audit_done');
    }

    /** Corrige en un clic un compte signalé "mal placé" par auditLdapConsistency() : déplace
     *  son entrée LDAP vers le conteneur attendu (storage_ldap_people_dn), équivalent de la
     *  manipulation ldapmodrdn faite manuellement jusqu'ici. Sans effet sur ses groupes
     *  (memberUid référence le uid, pas le DN) ni sur son mot de passe. */
    public function moveLdapAccount(array $params): void
    {
        $this->requireSuperAdmin();
        $username = trim($_POST['username'] ?? '');
        if ($username === '') {
            $this->redirect('/admin/plateforme/maintenance?msg=ldap_move_missing_username');
            return;
        }
        $error = null;
        $ok = \App\Core\LdapService::moveAccountToPeopleDn($username, $error);
        $this->keepReport('admin_ldap_move_report', ['username' => $username, 'ok' => $ok, 'error' => $error]);
        $this->redirect('/admin/plateforme/maintenance?msg=' . ($ok ? 'ldap_move_done' : 'ldap_move_failed'));
    }

    /** Rapport complet d'une exécution de l'historique des opérations. */
    public function viewOperation(array $params): void
    {
        $this->requireSuperAdmin();
        $run = \App\Core\OperationRuns::find((int)($params['id'] ?? 0));
        if (!$run) { http_response_code(404); require BASE_PATH . '/templates/404.php'; return; }
        $adminShell = ['title' => $run['label'], 'desc' => 'Exécution du ' . \App\Core\DateHelper::fromUtc($run['created_at'], 'd/m/Y H:i') . ' par ' . $run['admin_username'],
            'active' => 'plateforme/maintenance', 'crumbs' => [['Plateforme', null], ['Maintenance', \App\Core\AdminPages::url('plateforme/maintenance')], [$run['label'], null]]];
        require BASE_PATH . '/templates/admin/operation.php';
    }

    /** Active / désactive le mode maintenance (voir App\Core\MaintenanceMode). */
    public function updateMaintenanceMode(array $params): void
    {
        $this->requireSuperAdmin();
        if (!empty($_POST['enable'])) {
            $until = null;
            $raw = trim($_POST['until'] ?? '');
            if ($raw !== '') {
                // Saisi à l'heure du serveur (datetime-local), stocké en UTC.
                $ts = strtotime($raw);
                if ($ts === false || $ts <= time()) { $this->redirect('/admin/plateforme/mode-maintenance?error=maintenance_until_invalid'); return; }
                $until = gmdate('Y-m-d H:i:s', $ts);
            }
            try {
                \App\Core\MaintenanceMode::enable((string)($_POST['message'] ?? ''), $until, \App\Core\AdminAuth::username());
            } catch (\RuntimeException $e) {
                $this->redirect('/admin/plateforme/mode-maintenance?error=maintenance_write_failed');
                return;
            }
            \App\Core\AdminAudit::record('maintenance.enabled', 'Mode maintenance activé' . ($until ? " jusqu'au $until UTC" : ''), 'platform', null, ['message' => mb_substr((string)($_POST['message'] ?? ''), 0, 200)]);
            $this->redirect('/admin/plateforme/mode-maintenance?msg=maintenance_enabled');
            return;
        }
        \App\Core\MaintenanceMode::disable();
        \App\Core\AdminAudit::record('maintenance.disabled', 'Mode maintenance désactivé', 'platform');
        $this->redirect('/admin/plateforme/mode-maintenance?msg=maintenance_disabled');
    }

    /** Active / désactive le thème de saison de toute la plateforme (voir App\Core\SeasonTheme). */
    public function updateSeasonTheme(array $params): void
    {
        $this->requireSuperAdmin();
        $theme = trim((string)($_POST['theme'] ?? ''));
        $back = '/admin/plateforme/theme-saison';
        if ($theme === '' || $theme === 'none') {
            \App\Core\SeasonTheme::set(null, \App\Core\AdminAuth::username());
            \App\Core\AdminAudit::record('season.disabled', 'Thème de saison désactivé', 'platform');
            $this->redirect($back . '?msg=season_disabled');
            return;
        }
        if (!isset(\App\Core\SeasonTheme::THEMES[$theme])) { $this->redirect($back . '?error=season_invalid'); return; }
        try {
            \App\Core\SeasonTheme::set($theme, \App\Core\AdminAuth::username());
        } catch (\RuntimeException $e) {
            $this->redirect($back . '?error=season_write_failed');
            return;
        }
        \App\Core\AdminAudit::record('season.enabled', 'Thème de saison activé : ' . \App\Core\SeasonTheme::THEMES[$theme][0], 'platform', null, ['theme' => $theme]);
        $this->redirect($back . '?msg=season_enabled');
    }
}
