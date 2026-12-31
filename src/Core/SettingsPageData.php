<?php
namespace App\Core;

use App\Models\Custody;
use App\Models\EmailLog;
use App\Models\Family;
use App\Models\FamilyChild;
use App\Models\FamilyTimer;
use App\Models\KioskLink;
use App\Models\NotificationPreference;
use App\Models\SitterLink;
use App\Models\TwoFactorAuth;
use App\Models\User;

/**
 * Données de chaque page des paramètres client. Avant ce découpage, l'ancien SettingsController::index() calculait
 * ~60 variables (stockage, abonnement, parrainage, minuteurs, familles amies…) à CHAQUE affichage ; chaque
 * page ne charge plus que ce qu'elle montre (fournisseurs déclarés dans SettingsPages::groups(), clé
 * « data »). tests/SettingsPageDataTest.php vérifie que les variables d'un template sont bien fournies.
 */
class SettingsPageData
{
    public static function forPage(array $page, array $user): array
    {
        $self = new self($user);
        $data = ['user' => $user, 'isCoparentSettings' => ($user['role'] ?? null) === 'coparent'];
        foreach (array_unique($page['data'] ?? []) as $provider) {
            $data += $self->$provider();
        }
        return $data;
    }

    private function __construct(private array $user) {}

    private function fid(): int
    {
        return (int)$this->user['family_id'];
    }

    private function isAdmin(): bool
    {
        return ($this->user['role'] ?? '') === 'admin';
    }

    private function webhooks(): array
    {
        $endpoints = Webhooks::listForFamily($this->fid());
        foreach ($endpoints as &$e) {
            $e['deliveries'] = Webhooks::recentDeliveries((int)$e['id'], 8);
            $e['event_keys'] = Webhooks::splitEvents((string)$e['events']);
        }
        unset($e);
        // Le secret n'est montré qu'une fois, juste après sa création ou sa régénération (flash).
        $once = Session::getFlash('webhook_secret');
        $secretOnce = null;
        if ($once !== null && str_contains($once, ':')) { [$sid, $sec] = explode(':', $once, 2); $secretOnce = ['id' => (int)$sid, 'secret' => $sec]; }
        return ['webhookEndpoints' => $endpoints, 'webhookSecretOnce' => $secretOnce, 'webhookPremium' => \App\Models\FamilySubscription::isPremium($this->fid())];
    }

    private function family(): array
    {
        return ['family' => Family::findById($this->fid())];
    }

    private function children(): array
    {
        return ['familyChildren' => FamilyChild::getByFamily($this->fid())];
    }

    private function members(): array
    {
        $members = User::getByFamily($this->fid());
        return [
            'members'            => $members,
            'family'             => Family::findById($this->fid()),
            'coparentChildren'   => Custody::getChildNamesByUserIds(array_column($members, 'id')),
            'coparentsForNotify' => $this->isAdmin() ? Custody::getCoparentUsersForFamily($this->fid()) : [],
        ];
    }

    private function twoFactor(): array
    {
        return ['twoFactorMethod' => TwoFactorAuth::getMethod((int)$this->user['id'])];
    }

    private function vault(): array
    {
        return ['vaultwardenEnabled' => \App\Models\VaultwardenSettings::get() !== null];
    }

    /** Admin : e-mails envoyés à la famille ; autre membre : ses propres e-mails seulement. */
    private function emailLogs(): array
    {
        if ($this->isAdmin()) return ['emailLogs' => EmailLog::getByFamily($this->fid(), 30), 'emailLogsScope' => 'family'];
        return ['emailLogs' => Database::fetchAll(
            'SELECT * FROM email_logs WHERE family_id = ? AND to_email = ? ORDER BY id DESC LIMIT 30',
            [$this->fid(), $this->user['email']]
        ), 'emailLogsScope' => 'mine'];
    }

    private function sharing(): array
    {
        $fid = $this->fid();
        return [
            'sitterLinks' => SitterLink::getByFamily($fid),
            'kioskLinks'  => $this->isAdmin() ? KioskLink::getByFamily($fid) : [],
            'familyTimers' => $this->isAdmin() ? FamilyTimer::getByFamily($fid) : [],
            'friendFamiliesAccepted' => \App\Models\FamilyFriend::getAcceptedFor($fid),
            'friendFamiliesIncoming' => \App\Models\FamilyFriend::getPendingIncoming($fid),
            'friendFamiliesOutgoing' => \App\Models\FamilyFriend::getPendingOutgoing($fid),
        ];
    }

    private function billing(): array
    {
        $fid = $this->fid();
        $members = User::getByFamily($fid);
        $sub = \App\Models\FamilySubscription::getByFamily($fid);
        $plan = $sub && !empty($sub['plan_id']) ? \App\Models\Plan::getById((int)$sub['plan_id']) : null;
        $usedBytes = \App\Models\StoredFile::totalBytesForFamily($fid, FileStore::excludedModules());
        return [
            'subPlans'            => \App\Models\Plan::getAll(true),
            'subSubscription'     => $sub,
            'subBillingEnabled'   => \App\Models\FamilySubscription::billingEnabled(),
            'subTrialDays'        => (int)(\App\Models\AppSetting::get('sub_trial_days') ?? '14'),
            'subAnnualDiscount'   => (int)(\App\Models\AppSetting::get('sub_annual_discount_pct') ?? '20'),
            'subHasUsedTrial'     => \App\Models\FamilySubscription::hasUsedTrial($fid),
            'subStripeConfigured' => StripeGateway::isConfigured(),
            'subMemberCount'      => count($members),
            // Packs thématiques : proposés seulement si la facturation est active, la famille n'est pas Premium (déjà tout inclus) et le pack est vendable.
            'packsOffer' => (\App\Models\FamilySubscription::billingEnabled() && StripeGateway::isConfigured() && !\App\Models\FamilySubscription::isPremium($fid))
                ? array_values(array_filter(\App\Models\Pack::getAll(true), fn($p) => \App\Models\Pack::isSellable($p))) : [],
            'packsOwned' => array_values(array_filter(\App\Models\FamilyPack::getForFamily($fid), fn($r) => $r['status'] !== 'canceled')),
            // Usage du plan : membres et stockage utilisés face aux plafonds, pour que l'admin sache où il en est.
            'subUsage' => [
                'members'      => count($members),
                'member_limit' => $plan['member_limit'] ?? null,
                'storage_used' => $usedBytes,
                'storage_quota_gb' => StorageQuota::familyQuotaGb($fid),
                'storage_unlimited' => StorageQuota::familyQuotaUnlimited($fid),
            ],
        ];
    }

    private function referral(): array
    {
        $enabled = (bool)(int)(\App\Models\AppSetting::get('referral_enabled') ?? '0');
        $admin = $this->isAdmin();
        return [
            'referralEnabled' => $enabled,
            'referralCode'    => ($enabled && $admin) ? Family::ensureReferralCode($this->fid()) : null,
            'referrals'       => ($enabled && $admin) ? \App\Models\Referral::getByReferrer($this->fid()) : [],
        ];
    }

    private function storage(): array
    {
        $fid = $this->fid();
        $uid = (int)$this->user['id'];
        $fresh = User::findById($uid);
        $billing = StorageQuota::billingEnabled();
        $isAdult = Majority::isAdult($fresh['birthday'] ?? null);
        $admin = $this->isAdmin();
        return [
            'storageBillingEnabled'       => $billing,
            'storageNextcloudUrl'         => !empty($fresh['ldap_username']) ? (\App\Models\StorageSettings::get()['nextcloud_url'] ?: null) : null,
            'myNextcloudStorageConnected' => User::hasNextcloudAppPassword($uid),
            'isAdultForStorage'           => $isAdult,
            'storageFreeQuotaGb'          => StorageQuota::freeQuotaGb($fid),
            'myStorageAddonGb'            => \App\Models\MemberStorageSubscription::totalAddonGbForBeneficiary($uid),
            'myStorageUnlimited'          => StorageQuota::isMemberUnlimited($uid),
            'myStorageSubscriptions'      => \App\Models\MemberStorageSubscription::getForBeneficiary($uid),
            'myStorageRequests'           => \App\Models\StorageRequest::getForBeneficiary($uid),
            'storageMemberProducts'       => $billing ? \App\Models\StorageProduct::getByScope('member') : [],
            // Visible à tout adulte de la famille : n'importe quel adulte peut approuver + régler la demande d'un mineur.
            'pendingStorageRequests'      => $isAdult ? \App\Models\StorageRequest::getPendingForFamily($fid) : [],
            'familyStorageProducts'       => ($admin && $billing) ? \App\Models\StorageProduct::getByScope('family') : [],
            'familyStorageSubscriptions'  => $admin ? \App\Models\FamilyStorageSubscription::getForFamily($fid) : [],
            'familyStorageUsedBytes'      => \App\Models\StoredFile::totalBytesForFamily($fid, FileStore::excludedModules()),
            'familyStorageQuotaGb'        => StorageQuota::familyQuotaGb($fid),
            'familyStorageQuotaUnlimited' => StorageQuota::familyQuotaUnlimited($fid),
        ];
    }

    // ── Sécurité ──

    private function security(): array
    {
        $uid = (int)$this->user['id'];
        return [
            'devices'        => UserSessions::devices($uid),
            'securityEvents' => UserSecurityLog::recent($uid, 25),
            'newDeviceAlert' => NotificationPreference::allows($uid, 'security_new_device', 'email'),
            'geoAvailable'   => GeoIp::dbPath() !== null || isset($_SERVER['HTTP_CF_IPCOUNTRY']) || isset($_SERVER['HTTP_X_GEO_COUNTRY']),
            'passwordMinLength' => 8,
        ];
    }

    // ── Notifications ──

    private function notificationPrefs(): array
    {
        $uid = (int)$this->user['id'];
        $row = Database::fetch('SELECT quiet_hours_start s, quiet_hours_end e FROM users WHERE id = ?', [$uid]);
        $cats = NotificationPreference::categoriesFor($this->user['role'] ?? null);
        $groups = [];
        foreach ($cats as $k => $c) $groups[$c['group']][$k] = $c;
        return [
            'notifPrefs'   => NotificationPreference::get($uid),
            'notifGroups'  => $groups,
            'quietStart'   => $row['s'] ? substr($row['s'], 0, 5) : '',
            'quietEnd'     => $row['e'] ? substr($row['e'], 0, 5) : '',
        ];
    }

    private function pushChannel(): array
    {
        $uid = (int)$this->user['id'];
        return ['pushChannel' => PushChannels::get($uid), 'pushChannelRecent' => PushChannels::recent($uid, 5)];
    }

    private function pushDevices(): array
    {
        return ['pushDevices' => Database::fetchAll('SELECT id, endpoint, user_agent, created_at FROM push_subscriptions WHERE user_id = ? ORDER BY id DESC', [(int)$this->user['id']])];
    }

    // ── Apparence ──

    private function appearance(): array
    {
        $fresh = User::findById((int)$this->user['id']);
        $isCoparent = ($this->user['role'] ?? '') === 'coparent';
        $family = $isCoparent ? null : Family::findById($this->fid());
        // Favoris du menu (même menu visible que dans la barre latérale : modules actifs, rôle, accès particuliers).
        $favorites = [];
        if (!$isCoparent) {
            $nav = \App\Core\ModuleRegistry::navigation(Family::getDisabledModules($family ?? []), $this->user['role'], [
                'custody_access' => !empty(\App\Models\Custody::getSchedulesForUser((int)$this->user['id'])),
                'vaultwarden'    => !empty(\App\Models\VaultwardenSettings::get()),
                'ai_ready'       => \App\Core\AiProvider::isConfigured(),
            ]);
            $favorites = \App\Core\ModuleRegistry::pick($nav, \App\Core\NavPreferences::load((int)$this->user['id'])['favorites']);
        }
        return [
            'userTheme'    => $fresh['theme'] ?? 'auto',
            'family'       => $family,
            'navFavorites' => $favorites,
            'navShortcuts' => $isCoparent ? false : \App\Core\NavPreferences::load((int)$this->user['id'])['shortcuts'],
        ];
    }

    // ── Données et confidentialité ──

    private function privacy(): array
    {
        $uid = (int)$this->user['id'];
        $fresh = User::findById($uid);
        $last = array_column(Database::fetchAll(
            'SELECT c.type, c.value, c.created_at FROM user_consent_log c JOIN (SELECT type, MAX(id) mid FROM user_consent_log WHERE user_id = ? GROUP BY type) m ON m.mid = c.id', [$uid]
        ), null, 'type');
        $isCoparent = ($this->user['role'] ?? '') === 'coparent';
        return [
            'members'        => $isCoparent ? [] : User::getByFamily($this->fid()),
            'myTestimonials' => $isCoparent ? [] : \App\Models\Testimonial::getByFamily($this->fid()),
            'consents' => [
                'location'   => ['value' => !empty($fresh['location_tracking_enabled']), 'at' => $last['location']['created_at'] ?? null],
                'newsletter' => ['value' => \App\Models\Newsletter::isSubscribedByUser($uid), 'at' => $last['newsletter']['created_at'] ?? null],
            ],
        ];
    }
}
