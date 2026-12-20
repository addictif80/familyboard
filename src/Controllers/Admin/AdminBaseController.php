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


class AdminBaseController extends \App\Controllers\BaseController
{
    protected function requireSuperAdmin(): void
    {
        if (!($_SESSION['admin_logged_in'] ?? false)) {
            header('Location: ' . BASE_URL . '/admin/login');
            exit;
        }
        // Les appels fetch() JS envoient déjà X-Requested-With (vérifié par isAjax()), ce qui
        // bloque les soumissions de &lt;form&gt; cross-origin classiques ; le jeton CSRF protège
        // en plus les formulaires HTML POST natifs (impersonation, blocage, IPs…).
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$this->isAjax() && !\App\Core\Csrf::verify()) {
            http_response_code(403);
            echo 'Jeton de sécurité invalide ou expiré. Rechargez la page et réessayez.';
            exit;
        }
    }

    protected function redirect(string $path): void
    {
        // Les contrôleurs peuvent encore passer d'anciens chemins (« /admin?tab=users&msg=… ») :
        // traduits vers la nouvelle arborescence plutôt que de rebondir par une redirection de plus.
        header('Location: ' . BASE_URL . \App\Core\AdminPages::translatePath($path));
        exit;
    }
}
