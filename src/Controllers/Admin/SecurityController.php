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


class SecurityController extends AdminBaseController
{
    protected string $perm = 'security';

    public function updateTwoFactorPolicy(array $params): void
    {
        $this->requireSuperAdmin();
        AppSetting::set('require_2fa_all', !empty($_POST['require_2fa_all']) ? '1' : '0');
        $days = max(0, (int)($_POST['require_2fa_grace_days'] ?? 7));
        AppSetting::set('require_2fa_grace_days', (string)$days);
        $this->redirect('/admin/securite/double-authentification?msg=2fa_policy_saved');
    }

    public function addIp(array $params): void
    {
        $this->requireSuperAdmin();
        $ip     = trim($_POST['ip'] ?? '');
        $reason = trim($_POST['reason'] ?? '');
        if ($ip) {
            try {
                Database::insert('INSERT INTO blocked_ips (ip, reason) VALUES (?,?) ON DUPLICATE KEY UPDATE reason=VALUES(reason)', [$ip, $reason ?: null]);
            } catch (\Throwable) {}
        }
        $this->redirect('/admin?tab=ips');
    }

    public function deleteIp(array $params): void
    {
        $this->requireSuperAdmin();
        $id = (int)$params['id'];
        Database::execute('DELETE FROM blocked_ips WHERE id=?', [$id]);
        $this->redirect('/admin?tab=ips');
    }
}
