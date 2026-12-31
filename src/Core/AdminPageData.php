<?php
namespace App\Core;

use App\Models\AbhdHighlight;
use App\Models\AccountDeletion;
use App\Models\AppSetting;
use App\Models\EmailContent;
use App\Models\FamilySubscription;
use App\Models\LegalContent;
use App\Models\NameDay;
use App\Models\Plan;
use App\Models\PortalLink;
use App\Models\RoadmapItem;
use App\Models\SmtpSettings;
use App\Models\SupportTicket;
use App\Models\VaultwardenSettings;

/**
 * Données de chaque page de /admin. Avant ce découpage, AdminController::index() calculait
 * ~100 variables (tous les utilisateurs, toutes les familles, les tickets, les réglages Stripe,
 * IA, stockage…) à CHAQUE chargement, quelle que soit la page affichée. Désormais chaque page ne
 * charge que ce que son template utilise : ses fournisseurs sont déclarés dans le registre
 * (AdminPages::sections(), clé « data ») et la correspondance page → variables est vérifiée par
 * tests/AdminPageDataTest.php.
 *
 * Les rapports d'opérations passés en « flash » de session (migration, resync, audit…) ne sont
 * consommés que par la page qui les affiche — plus par n'importe quelle page visitée entre-temps.
 */
class AdminPageData
{
    /** Variables pour la mise en page commune + celles de la page (voir AdminPages::sections()). */
    public static function forPage(array $page): array
    {
        // Calculé sur chaque page admin : un job bloqué doit être visible dès l'arrivée sur
        // /admin, pas seulement si l'admin pense à aller le chercher.
        $data = ['provisioningPermanentlyFailed' => \App\Models\ProvisioningJob::countPermanentlyFailed()];
        $self = new self();
        foreach (array_unique($page['data'] ?? []) as $provider) {
            $data += $self->$provider();
        }
        return $data;
    }

    private static function flash(string $key)
    {
        $v = Session::get($key);
        Session::delete($key);
        return $v;
    }

    // ── Plateforme : tâches planifiées, maintenance, configuration ──

    private function cronJobs(): array
    {
        $jobs = CronJobs::overview();
        $detailKey = (string)($_GET['job'] ?? '');
        return [
            'cronJobsList'   => $jobs,
            'cronStatus'     => PlatformHealth::cronStatus(),
            'cronDetailKey'  => isset(CronJobs::JOBS[$detailKey]) ? $detailKey : null,
            'cronDetailRuns' => isset(CronJobs::JOBS[$detailKey]) ? CronJobs::recent($detailKey, 25) : [],
        ];
    }

    private function maintenanceMode(): array
    {
        return ['maintenanceState' => MaintenanceMode::state()];
    }

    private function seasonTheme(): array
    {
        return ['seasonState' => SeasonTheme::state(), 'seasonThemes' => SeasonTheme::THEMES];
    }

    private function configCheck(): array
    {
        $rows = ConfigCheck::run();
        return ['configRows' => $rows, 'configCounts' => ConfigCheck::counts($rows)];
    }

    // ── Clients : fiche famille et demandes RGPD ───────────────

    private function familySheet(): array
    {
        $id = (int)($_GET['id'] ?? 0);
        $family = $id ? Database::fetch('SELECT * FROM families WHERE id = ?', [$id]) : null;
        if (!$family) return ['sheet' => null];

        $excluded = FileStore::excludedModules();
        $used = \App\Models\StoredFile::totalBytesForFamily($id, $excluded);
        $unlimited = StorageQuota::familyQuotaUnlimited($id);
        $act = Database::fetch('SELECT COUNT(DISTINCT day) d, COUNT(DISTINCT user_id) u FROM user_activity_daily WHERE family_id = ? AND day > UTC_DATE() - INTERVAL 30 DAY', [$id]);
        return ['sheet' => [
            'family'   => $family,
            'members'  => Database::fetchAll('SELECT id, name, email, role, created_at, last_login_at, blocked_at, two_factor_method FROM users WHERE family_id = ? ORDER BY role = \'admin\' DESC, name', [$id]),
            'sub'      => Database::fetch('SELECT fs.*, p.name plan_name, p.code plan_code FROM family_subscriptions fs LEFT JOIN plans p ON p.id = fs.plan_id WHERE fs.family_id = ?', [$id]),
            'storage'  => [
                'used' => $used, 'unlimited' => $unlimited, 'quota_gb' => StorageQuota::familyQuotaGb($id),
                'by_module' => \App\Models\StoredFile::breakdownByModuleForFamily($id),
            ],
            'activity' => ['days' => (int)($act['d'] ?? 0), 'users' => (int)($act['u'] ?? 0)],
            'tickets'  => Database::fetchAll('SELECT id, subject, status, source, created_at FROM support_tickets WHERE family_id = ? ORDER BY id DESC LIMIT 8', [$id]),
            'emails'   => Database::fetchAll('SELECT subject, type, status, created_at FROM email_logs WHERE family_id = ? ORDER BY id DESC LIMIT 8', [$id]),
            'gdpr'     => Database::fetchAll('SELECT * FROM gdpr_requests WHERE family_id = ? ORDER BY id DESC LIMIT 5', [$id]),
            'audit'    => AdminAuth::can('audit') ? Database::fetchAll("SELECT created_at, admin_username, summary, result FROM admin_audit_log WHERE target_type = 'families' AND target_id = ? ORDER BY id DESC LIMIT 10", [(string)$id]) : [],
            'userActivity' => AdminAuth::can('audit') ? Database::fetchAll('SELECT created_at, user_name, summary, result FROM user_activity_log WHERE family_id = ? ORDER BY id DESC LIMIT 10', [$id]) : [],
        ]];
    }

    private function gdprRequests(): array
    {
        return [
            'gdprList'     => Database::fetchAll('SELECT * FROM gdpr_requests ORDER BY handled_at IS NOT NULL, due_at, id DESC LIMIT 300'),
            'gdprFamilies' => Database::fetchAll('SELECT id, name FROM families ORDER BY name'),
        ];
    }

    // ── Sécurité : comptes administrateurs et journal d'audit ──

    private function adminAccounts(): array
    {
        $creds = $_SESSION['admin_new_credentials'] ?? null;
        unset($_SESSION['admin_new_credentials']); // affiché une seule fois
        return [
            'adminAccountsList' => Database::fetchAll(
                "SELECT a.id, a.username, a.email, a.role, a.active, a.totp_enabled, a.must_change_password, a.last_login_at, a.last_login_ip, a.created_at,
                        (SELECT COUNT(*) FROM admin_sessions s WHERE s.admin_id = a.id AND s.revoked_at IS NULL AND s.last_seen_at > UTC_TIMESTAMP() - INTERVAL " . AdminAuth::IDLE_TIMEOUT_HOURS . " HOUR) AS sessions
                 FROM admin_accounts a ORDER BY a.active DESC, a.role = 'super' DESC, a.username"
            ),
            'adminNewCredentials' => $creds,
            'adminRequire2fa'     => AdminAuth::twoFactorRequired(),
        ];
    }

    private function auditLog(): array
    {
        $filters = array_filter([
            'admin_id' => (int)($_GET['admin'] ?? 0),
            'result'   => trim($_GET['result'] ?? ''),
            'q'        => trim($_GET['q'] ?? ''),
            'from'     => trim($_GET['from'] ?? ''),
            'to'       => trim($_GET['to'] ?? ''),
        ]);
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = 50;
        $out = [
            'auditFilters' => $filters,
            'auditPage'    => $page,
            'auditLimit'   => $limit,
            'auditTotal'   => AdminAudit::count($filters),
            'auditEntries' => AdminAudit::search($filters, $limit, ($page - 1) * $limit),
            'auditAdmins'  => Database::fetchAll("SELECT DISTINCT admin_id, admin_username FROM admin_audit_log WHERE admin_id IS NOT NULL ORDER BY admin_username"),
        ];
        if (($_GET['export'] ?? '') === 'csv') {
            $rows = AdminAudit::search($filters, 20000, 0);
            $out['auditCsv'] = [
                'name' => 'journal-audit',
                'header' => ['date_utc', 'administrateur', 'role', 'action', 'resume', 'resultat', 'cible', 'ip', 'details'],
                'rows' => array_map(fn($r) => [$r['created_at'], $r['admin_username'], $r['role'], $r['action'], $r['summary'], $r['result'],
                    trim(($r['target_type'] ?? '') . ' ' . ($r['target_id'] ?? '')), $r['ip'], $r['details']], $rows),
            ];
        }
        return $out;
    }

    /** Journal d'activité des MEMBRES (voir Core\UserActivityLog) — pendant à auditLog() ci-dessus,
     *  qui ne couvre que les administrateurs de /admin. */
    private function userActivityLog(): array
    {
        $filters = array_filter([
            'family_id' => (int)($_GET['family'] ?? 0),
            'user_id'   => (int)($_GET['user'] ?? 0),
            'result'    => trim($_GET['result'] ?? ''),
            'q'         => trim($_GET['q'] ?? ''),
            'from'      => trim($_GET['from'] ?? ''),
            'to'        => trim($_GET['to'] ?? ''),
        ]);
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = 50;
        $out = [
            'uaFilters' => $filters,
            'uaPage'    => $page,
            'uaLimit'   => $limit,
            'uaTotal'   => \App\Core\UserActivityLog::count($filters),
            'uaEntries' => \App\Core\UserActivityLog::search($filters, $limit, ($page - 1) * $limit),
            'uaFamilies' => Database::fetchAll('SELECT id, name FROM families ORDER BY name'),
            'uaBackfillReport' => self::flash('admin_user_activity_backfill_report'),
        ];
        if (!empty($filters['family_id'])) {
            $out['uaFamilyMembers'] = Database::fetchAll('SELECT id, name FROM users WHERE family_id=? ORDER BY name', [$filters['family_id']]);
        }
        if (($_GET['export'] ?? '') === 'csv') {
            $rows = \App\Core\UserActivityLog::search($filters, 20000, 0);
            $out['uaCsv'] = [
                'name' => 'journal-activite-membres',
                'header' => ['date_utc', 'membre', 'role', 'action', 'resume', 'resultat', 'cible', 'ip', 'details'],
                'rows' => array_map(fn($r) => [$r['created_at'], $r['user_name'], $r['role'], $r['action'], $r['summary'], $r['result'],
                    trim(($r['target_type'] ?? '') . ' ' . ($r['target_id'] ?? '')), $r['ip'], $r['details']], $rows),
            ];
        }
        return $out;
    }

    // ── Statistiques (voir App\Core\AdminStats) ──────────────

    private function statsPeriod(): array
    {
        return AdminStats::period($_GET['period'] ?? null);
    }

    private function statsGrowth(): array
    {
        $p = $this->statsPeriod();
        return ['statsPeriod' => $p, 'statsData' => AdminStats::growth($p)];
    }
    private function statsEngagement(): array
    {
        $p = $this->statsPeriod();
        return ['statsPeriod' => $p, 'statsData' => AdminStats::engagement($p)];
    }
    private function statsModules(): array
    {
        $p = $this->statsPeriod();
        return ['statsPeriod' => $p, 'statsData' => AdminStats::modules($p)];
    }
    private function statsRevenue(): array
    {
        $p = $this->statsPeriod();
        return ['statsPeriod' => $p, 'statsData' => AdminStats::revenue($p)];
    }
    private function statsStorage(): array
    {
        $p = $this->statsPeriod();
        return ['statsPeriod' => $p, 'statsData' => AdminStats::storage($p)];
    }
    private function statsTech(): array
    {
        $p = $this->statsPeriod();
        return ['statsPeriod' => $p, 'statsData' => AdminStats::tech($p)];
    }

    private function dashboard(): array
    {
        return [
            'stats' => [
                'families'       => (int)(Database::fetch('SELECT COUNT(*) c FROM families')['c'] ?? 0),
                'families_month' => (int)(Database::fetch("SELECT COUNT(*) c FROM families WHERE created_at >= DATE_FORMAT(NOW(), '%Y-%m-01')")['c'] ?? 0),
                'users'          => (int)(Database::fetch('SELECT COUNT(*) c FROM users')['c'] ?? 0),
                'users_month'    => (int)(Database::fetch("SELECT COUNT(*) c FROM users WHERE created_at >= DATE_FORMAT(NOW(), '%Y-%m-01')")['c'] ?? 0),
                'blocked'        => (int)(Database::fetch("SELECT COUNT(*) c FROM users WHERE blocked_at IS NOT NULL")['c'] ?? 0),
                'tickets'        => SupportTicket::countOpen(),
                'storage_bytes'  => (int)(Database::fetch('SELECT COALESCE(SUM(size_bytes),0) b FROM stored_files')['b'] ?? 0),
            ],
            'recentFamilies' => Database::fetchAll(
                'SELECT f.*, p.name as plan_name
                 FROM families f
                 LEFT JOIN family_subscriptions fs ON fs.family_id = f.id AND fs.status = "active"
                 LEFT JOIN plans p ON p.id = fs.plan_id
                 ORDER BY f.created_at DESC LIMIT 3'
            ),
        ];
    }

    /** Coûteux (SUM sur information_schema, appel `du`) : uniquement pour l'onglet Santé. */
    private function health(): array
    {
        return [
            'cronStatus'        => PlatformHealth::cronStatus(),
            'errorStats'        => PlatformHealth::errorStats(),
            'emailStats'        => PlatformHealth::emailStats(),
            'dbSizeBytes'       => PlatformHealth::dbSizeBytes(),
            'storageSizeBytes'  => PlatformHealth::storageSizeBytes(),
            'migrationStatus'   => PlatformHealth::migrationStatus(),
        ];
    }

    private function errors(): array
    {
        return ['errorStats' => PlatformHealth::errorStats()];
    }

    private function alerts(): array
    {
        return ['alerts' => AdminAlerts::all()];
    }

    /** Centre de connectivité : configuration + dernier test réel de chaque intégration. */
    private function integrationsOverview(): array
    {
        return ['integrationsOverview' => IntegrationChecks::status()];
    }

    private function families(): array
    {
        return ['families' => Database::fetchAll('SELECT f.*, COUNT(u.id) as member_count FROM families f LEFT JOIN users u ON u.family_id=f.id GROUP BY f.id ORDER BY f.created_at DESC')];
    }

    private function users(): array
    {
        // Colonnes explicites (jamais SELECT u.*) : évite qu'un futur ajout de colonne sensible
        // (mot de passe, secret TOTP...) ne se retrouve exposé sans y penser dans ce tableau.
        return ['users' => Database::fetchAll(
            'SELECT u.id, u.family_id, u.name, u.email, u.role, u.blocked_at, u.blocked_reason, u.storage_quota_unlimited, u.created_at, u.last_login_at, u.ldap_username, u.nextcloud_username, (u.nextcloud_app_password IS NOT NULL) as nextcloud_storage_connected, f.name as family_name
             FROM users u JOIN families f ON f.id=u.family_id ORDER BY u.blocked_at IS NULL DESC, u.created_at DESC'
        )];
    }

    private function ldapReports(): array
    {
        return [
            'legacyLdapUserCount'              => (int)(Database::fetch("SELECT COUNT(*) c FROM users WHERE ldap_username IS NULL AND blocked_at IS NULL")['c'] ?? 0),
            'ldapMigrationReport'              => self::flash('admin_ldap_migration_report'),
            'ldapAuditReport'                  => self::flash('admin_ldap_audit_report'),
            'ldapMoveReport'                   => self::flash('admin_ldap_move_report'),
            'ldapRoleResyncReport'             => self::flash('admin_ldap_role_resync_report'),
            'nextcloudVisibilityResyncReport'  => self::flash('admin_nextcloud_visibility_resync_report'),
        ];
    }

    private function ldapDirectory(): array
    {
        return ['ldapDirectory' => $this->ldapDirectoryRows()];
    }

    private function deletedUsers(): array
    {
        return ['deletedUsers' => AccountDeletion::getDeletedUsers()];
    }

    private function billingLists(): array
    {
        return [
            'plans' => Plan::getAll(),
            'familySubscriptions' => Database::fetchAll(
                'SELECT fs.*, f.name as family_name, p.name as plan_name
                 FROM family_subscriptions fs JOIN families f ON f.id=fs.family_id LEFT JOIN plans p ON p.id=fs.plan_id
                 WHERE fs.status != "none" OR fs.manual = 1 ORDER BY fs.updated_at DESC'
            ),
        ];
    }

    private function billingSettings(): array
    {
        return [
            'subBillingEnabled'   => FamilySubscription::billingEnabled(),
            'subTrialDays'        => (int)(AppSetting::get('sub_trial_days') ?? '14'),
            'subTrialNoCard'      => !(bool)(int)(AppSetting::get('sub_trial_requires_card') ?? '1'),
            'subGraceDays'        => (int)(AppSetting::get('sub_grace_days') ?? '30'),
            'subRenewalGraceDays' => (int)(AppSetting::get('sub_renewal_grace_days') ?? '14'),
            'subAnnualDiscount'   => (int)(AppSetting::get('sub_annual_discount_pct') ?? '20'),
            'subFreeModules'      => FamilySubscription::freeModules(),
        ];
    }

    private function stripePublic(): array
    {
        return [
            'stripePublishableKey' => AppSetting::get('stripe_publishable_key') ?? '',
            'stripeSecretKey'      => AppSetting::get('stripe_secret_key') ?? '',
        ];
    }

    private function stripeKeys(): array
    {
        return $this->stripePublic() + ['stripeWebhookSecret' => AppSetting::get('stripe_webhook_secret') ?? ''];
    }

    private function urssaf(): array
    {
        return [
            'urssafReportEnabled'  => (bool)(int)(AppSetting::get('urssaf_report_enabled') ?? '0'),
            'urssafReportDay'      => (int)(AppSetting::get('urssaf_report_day') ?? '5'),
            'urssafReportLastSent' => AppSetting::get('urssaf_report_last_sent') ?: null,
            'urssafAdminEmail'     => AppSetting::get('admin_email') ?? '',
        ];
    }

    private function premiumPurges(): array
    {
        return ['premiumDataPurges' => Database::fetchAll('SELECT id, family_id, family_name, modules_purged, purged_at FROM premium_data_purges ORDER BY purged_at DESC LIMIT 200')];
    }

    private function referrals(): array
    {
        return [
            'referralEnabled'           => (bool)(int)(AppSetting::get('referral_enabled') ?? '0'),
            'publicSignupBannerEnabled' => AppSetting::get('public_signup_banner_enabled', '1') !== '0',
            'referralRewardDays'        => (int)(AppSetting::get('referral_reward_days') ?? '30'),
            'referrals'                 => \App\Models\Referral::getAll(),
        ];
    }

    private function disputes(): array
    {
        return ['commercialDisputes' => \App\Models\CommercialDispute::getAll()];
    }

    private function tickets(): array
    {
        return ['tickets' => SupportTicket::getAll()];
    }

    private function blockedIps(): array
    {
        return ['blockedIps' => Database::fetchAll('SELECT * FROM blocked_ips ORDER BY created_at DESC')];
    }

    private function integrations(): array
    {
        return [
            'meteoFranceApiKey'   => AppSetting::get('meteofrance_api_key') ?? '',
            'tavilyApiKey'        => AppSetting::get('tavily_api_key') ?? '',
            'vaultwardenSettings' => VaultwardenSettings::get(),
            'abmailEnabled'       => \App\Models\AbmailSettings::enabled(),
            'abmailUrl'           => \App\Models\AbmailSettings::baseUrl(),
            'abmailTokenSet'      => \App\Models\AbmailSettings::apiToken() !== '',
            'abmailSecretSet'     => \App\Models\AbmailSettings::webhookSecret() !== '',
            'ollamaSettings'      => \App\Models\OllamaSettings::get(),
            'oneMinSettings'      => \App\Models\OneMinAiSettings::get(),
            'aiProvider'          => AiProvider::get(),
            'githubConfigured'    => GitHubPublisher::isConfigured(),
            'require2faAll'       => (bool)(int)(AppSetting::get('require_2fa_all') ?? '0'),
            'require2faGraceDays' => (int)(AppSetting::get('require_2fa_grace_days') ?? '7'),
        ];
    }

    private function newsletter(): array
    {
        return [
            'newsletterStats' => [
                'subscribed'   => \App\Models\Newsletter::countByStatus('subscribed'),
                'unsubscribed' => \App\Models\Newsletter::countByStatus('unsubscribed'),
            ],
            'newsletterSubscribers'   => \App\Models\Newsletter::getAll(),
            'newsletterCampaigns'     => \App\Models\Newsletter::getCampaigns(),
            'newsletterEditingDraft'  => !empty($_GET['edit']) ? \App\Models\Newsletter::getCampaign((int)$_GET['edit']) : null,
        ];
    }

    private function smtp(): array
    {
        return ['smtp' => SmtpSettings::get()];
    }

    private function emailContents(): array
    {
        return ['emailContents' => EmailContent::getAll()];
    }

    /** Historique admin des e-mails et notifications envoyés (toutes familles confondues,
     *  rétroactif — voir EmailLog::getAllAdmin()/Notification::getAllAdmin()). */
    private function history(): array
    {
        $historyPage = max(1, (int)($_GET['page'] ?? 1));
        $historyLimit = 50;
        $historyOffset = ($historyPage - 1) * $historyLimit;
        $emailFilters = array_filter([
            'family_id' => (int)($_GET['email_family'] ?? 0),
            'type'      => trim($_GET['email_type'] ?? ''),
            'status'    => trim($_GET['email_status'] ?? ''),
            'q'         => trim($_GET['email_q'] ?? ''),
            'date_from' => trim($_GET['email_from'] ?? ''),
            'date_to'   => trim($_GET['email_to'] ?? ''),
        ]);
        $notifFilters = array_filter([
            'family_id' => (int)($_GET['notif_family'] ?? 0),
            'type'      => trim($_GET['notif_type'] ?? ''),
            'q'         => trim($_GET['notif_q'] ?? ''),
            'date_from' => trim($_GET['notif_from'] ?? ''),
            'date_to'   => trim($_GET['notif_to'] ?? ''),
        ]);
        return [
            'historyPage'         => $historyPage,
            'historyLimit'        => $historyLimit,
            'historyEmails'       => \App\Models\EmailLog::getAllAdmin($emailFilters, $historyLimit, $historyOffset),
            'historyEmailsTotal'  => \App\Models\EmailLog::countAllAdmin($emailFilters),
            'historyEmailTypes'   => \App\Models\EmailLog::getDistinctTypes(),
            'historyNotifs'       => \App\Models\Notification::getAllAdmin($notifFilters, $historyLimit, $historyOffset),
            'historyNotifsTotal'  => \App\Models\Notification::countAllAdmin($notifFilters),
            'historyNotifTypes'   => \App\Models\Notification::getDistinctTypes(),
        ];
    }

    private function announcements(): array
    {
        return [
            'announcements'       => \App\Models\Announcement::getAll(),
            'editingAnnouncement' => !empty($_GET['edit']) ? \App\Models\Announcement::getById((int)$_GET['edit']) : null,
        ];
    }

    private function modals(): array
    {
        $editing = !empty($_GET['edit']) ? \App\Models\AdminModal::getById((int)$_GET['edit']) : null;
        return [
            'adminModals'                 => \App\Models\AdminModal::getAll(),
            'editingAdminModal'           => $editing,
            'editingAdminModalConditions' => $editing ? \App\Models\AdminModal::getConditions((int)$editing['id']) : [],
        ];
    }

    private function testimonials(): array
    {
        return ['testimonials' => \App\Models\Testimonial::getAll()];
    }

    private function namedays(): array
    {
        return ['customNameDays' => NameDay::getCustomEntries()];
    }

    private function highlights(): array
    {
        return ['highlights' => AbhdHighlight::getAll()];
    }

    private function links(): array
    {
        return ['certifiedLinks' => PortalLink::getCertified()];
    }

    private function legal(): array
    {
        return [
            'legalPrivacy'         => LegalContent::get('privacy'),
            'legalTerms'           => LegalContent::get('terms'),
            'legalPrivacyIsCustom' => LegalContent::isCustom('privacy'),
            'legalTermsIsCustom'   => LegalContent::isCustom('terms'),
        ];
    }

    private function roadmap(): array
    {
        return ['roadmapItems' => RoadmapItem::getAll()];
    }

    /** Consommation par famille — coûteux (agrégat sur toutes les familles). */
    private function storageUsage(): array
    {
        $familyStorageUsage = [];
        $excluded = FileStore::excludedModules();
        foreach (Database::fetchAll('SELECT id, name FROM families ORDER BY name') as $fam) {
            $usedBytes = \App\Models\StoredFile::totalBytesForFamily((int)$fam['id'], $excluded);
            if ($usedBytes <= 0) continue;
            $breakdown = \App\Models\StoredFile::breakdownByModuleForFamily((int)$fam['id']);
            $familyUnlimited = StorageQuota::familyQuotaUnlimited((int)$fam['id']);
            // Par famille (pas une valeur globale) : inclut ses propres abonnements d'add-on
            // familiaux (voir FamilyStorageSubscription), différents d'une famille à l'autre.
            $quotaBytes = StorageQuota::familyQuotaGb((int)$fam['id']) * 1024 * 1024 * 1024;
            $familyStorageUsage[] = [
                'family_id'   => $fam['id'],
                'family_name' => $fam['name'],
                'used_bytes'  => $usedBytes,
                'unlimited'   => $familyUnlimited,
                'pct'         => (!$familyUnlimited && $quotaBytes > 0) ? min(999, round($usedBytes / $quotaBytes * 100)) : 0,
                'breakdown'   => $breakdown,
            ];
        }
        usort($familyStorageUsage, fn($a, $b) => $b['used_bytes'] <=> $a['used_bytes']);
        return [
            'familyStorageUsage'          => $familyStorageUsage,
            'storageFamilyQuotaUnlimited' => StorageQuota::familyQuotaUnlimited(),
            'storageFamilyQuotaGb'        => StorageQuota::familyQuotaGb(),
            'storageCapacityThresholdPct' => StorageQuota::capacityAlertThresholdPct(),
        ];
    }

    private function storageSettings(): array
    {
        return [
            'storageBillingEnabled'        => StorageQuota::billingEnabled(),
            'storageFreeQuotaGb'           => StorageQuota::freeQuotaGb(),
            'storageFamilyQuotaGb'         => StorageQuota::familyQuotaGb(),
            'storagePersonalQuotaFreeGb'   => (int)(AppSetting::get('storage_personal_quota_free_gb') ?? '1'),
            'storageFamilyQuotaFreeGb'     => (int)(AppSetting::get('storage_family_quota_free_gb') ?? '1'),
            'storageFamilyQuotaUnlimited'  => StorageQuota::familyQuotaUnlimited(),
            'storageNextcloudFilesEnabled' => FileStore::nextcloudFilesEnabled(),
            'storageMemberAddonCapGb'      => (int)(AppSetting::get('storage_member_addon_cap_gb') ?? '1024'),
            'storageGraceDays'             => StorageQuota::gracePeriodDays(),
            'storageCapacityThresholdPct'  => StorageQuota::capacityAlertThresholdPct(),
            'storageExcludedModules'       => implode(', ', FileStore::excludedModules()),
        ];
    }

    private function packsAdmin(): array
    {
        $packs = \App\Models\Pack::getAll();
        foreach ($packs as &$p) {
            $p['module_list'] = \App\Models\Pack::modulesOf($p);
            $p['subscribers'] = (int)(\App\Core\Database::fetch("SELECT COUNT(*) c FROM family_packs WHERE pack_id = ? AND status IN ('active','past_due')", [$p['id']])['c'] ?? 0);
        }
        unset($p);
        return ['packsList' => $packs, 'packModules' => \App\Models\Family::MODULES];
    }

    private function storageProducts(): array
    {
        return ['storageProducts' => \App\Models\StorageProduct::getAll()];
    }

    /** Connexions LDAP / Synology / Nextcloud (réglages, pas les opérations de maintenance). */
    private function storageInfra(): array
    {
        return [
            'storageSettings'      => \App\Models\StorageSettings::get(),
            'storageLdapEnabled'   => StorageProvisionerFactory::ldapEnabled(),
            'storageLdapGroup'     => AppSetting::get('storage_ldap_group', 'familyboard'),
            'storageLdapPeopleDn'  => AppSetting::get('storage_ldap_people_dn', '') ?? '',
            'storageLdapGroupsDn'  => AppSetting::get('storage_ldap_groups_dn', '') ?? '',
            'storageQuotaBackends' => array_filter(array_map('trim', explode(',', AppSetting::get('storage_quota_backends', '') ?: ''))),
            'nextcloudCalendarSyncEnabled' => NextcloudCalendarSync::isEnabled(),
            'nextcloudContactsSyncEnabled' => NextcloudContactSync::isEnabled(),
        ];
    }

    /** Opérations ponctuelles : leurs rapports (flash de session) ne sont consommés qu'ici. */
    private function maintenance(): array
    {
        return [
            'operationRuns'                => OperationRuns::recent(40),
            'storageSettings'              => \App\Models\StorageSettings::get(),
            'storageLdapEnabled'           => StorageProvisionerFactory::ldapEnabled(),
            'storageOutstandingJobs'       => \App\Models\ProvisioningJob::getOutstanding(100),
            'nextcloudCalendarSyncEnabled' => NextcloudCalendarSync::isEnabled(),
            'nextcloudContactsSyncEnabled' => NextcloudContactSync::isEnabled(),
            'storageBackfillReport'          => self::flash('admin_storage_backfill_report'),
            'storageProvisioningReport'      => self::flash('admin_storage_provisioning_report'),
            'storageLdapMigrationReport'     => self::flash('admin_storage_ldap_migration_report'),
            'nextcloudFileMigrationReport'   => self::flash('admin_nextcloud_file_migration_report'),
            'nextcloudGroupResyncReport'     => self::flash('admin_nextcloud_group_resync_report'),
            'nextcloudFileRenameReport'      => self::flash('admin_nextcloud_file_rename_report'),
            'nextcloudCalendarSyncReport'    => self::flash('admin_nextcloud_calendar_sync_report'),
            'nextcloudContactsSyncReport'    => self::flash('admin_nextcloud_contacts_sync_report'),
        ] + $this->ldapReports();
    }

    /**
     * Annuaire restreint aux groupes/comptes LDAP gérés par FamilyBoard (familyboard,
     * familyboard_admins, family_N, family_N_admins) — lecture seule, pour vérifier visuellement
     * la correspondance famille ↔ groupe et qui en est membre, sans avoir à se connecter en SSH.
     * Résout chaque uid LDAP vers le compte FamilyBoard correspondant quand c'est possible
     * (sinon affiché tel quel — ex. un compte LDAP créé hors FamilyBoard).
     */
    private function ldapDirectoryRows(): array
    {
        if (!\App\Core\LdapService::isAvailable()) {
            return ['available' => false];
        }

        $byLdapUsername = [];
        foreach (Database::fetchAll("SELECT name, email, ldap_username FROM users WHERE ldap_username IS NOT NULL") as $row) {
            $byLdapUsername[mb_strtolower($row['ldap_username'])] = $row;
        }
        $resolve = function (array $uids) use ($byLdapUsername): array {
            return array_map(function (string $uid) use ($byLdapUsername) {
                $match = $byLdapUsername[mb_strtolower($uid)] ?? null;
                return $match ? "{$match['name']} ({$match['email']}) — uid $uid" : "$uid (compte LDAP sans correspondance FamilyBoard)";
            }, $uids);
        };

        $globalGroups = [];
        foreach (['familyboard', \App\Core\LdapService::nextcloudDelegationGroupNamePublic()] as $g) {
            $globalGroups[] = ['name' => $g, 'members' => $resolve(\App\Core\LdapService::listGroupMembers($g))];
        }

        $families = [];
        foreach (Database::fetchAll('SELECT id, name FROM families ORDER BY name') as $f) {
            $group = \App\Core\LdapService::familyGroupNamePublic((int)$f['id']);
            $adminGroup = \App\Core\LdapService::familyAdminGroupNamePublic((int)$f['id']);
            $families[] = [
                'family_id'          => (int)$f['id'],
                'family_name'        => $f['name'],
                'group'              => $group,
                'group_members'      => $resolve(\App\Core\LdapService::listGroupMembers($group)),
                'admin_group'        => $adminGroup,
                'admin_group_members'=> $resolve(\App\Core\LdapService::listGroupMembers($adminGroup)),
            ];
        }

        return ['available' => true, 'global_groups' => $globalGroups, 'families' => $families];
    }
}
