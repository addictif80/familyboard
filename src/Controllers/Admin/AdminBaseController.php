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
    /** Permission requise par défaut pour les actions du contrôleur (surchargée par action au besoin). */
    protected string $perm = 'view';

    /**
     * Garde de toutes les actions /admin : session administrateur valide (vérifiée côté serveur),
     * obligations de compte en attente (changement de mot de passe, 2FA si la politique l'exige),
     * permission du rôle, jeton CSRF des formulaires, puis entrée du journal d'audit pour tout POST.
     * Le nom (historique) est conservé : il est appelé au début de chaque action.
     */
    protected function requireSuperAdmin(?string $perm = null): void
    {
        $perm ??= $this->perm;
        $account = \App\Core\AdminAuth::current();
        if ($account === null) {
            if ($this->isAjax()) {
                http_response_code(401);
                header('Content-Type: application/json');
                echo json_encode(['error' => 'Session administrateur expirée.']);
                exit;
            }
            header('Location: ' . BASE_URL . '/admin/login');
            exit;
        }

        // Obligations en attente : seules la page de profil (pour les remplir) et la déconnexion restent accessibles.
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
        $onProfile = (bool)preg_match('#/admin/(profile|logout)(/|$)#', $path);
        if (!$onProfile) {
            $pending = null;
            if ((int)$account['must_change_password'] === 1) {
                $pending = 'must_change_password';
            } elseif (\App\Core\AdminAuth::twoFactorRequired() && (int)$account['totp_enabled'] !== 1) {
                $pending = 'two_factor_required';
            }
            if ($pending !== null) {
                if ($this->isAjax()) {
                    http_response_code(403);
                    header('Content-Type: application/json');
                    echo json_encode(['error' => 'Action requise sur votre compte : ouvrez « Mon profil ».']);
                    exit;
                }
                header('Location: ' . BASE_URL . '/admin/profile?error=' . $pending);
                exit;
            }
        }

        // Nom de l'action appelante (journal d'audit) : la méthode de contrôleur qui a appelé cette garde.
        $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]['function'] ?? 'unknown';

        if (!\App\Core\AdminAuth::can($perm)) {
            \App\Core\AdminAudit::recordRequest($caller, 'denied');
            $this->forbidden($perm);
        }

        // Les appels fetch() JS envoient déjà X-Requested-With (vérifié par isAjax()), ce qui
        // bloque les soumissions de <form> cross-origin classiques ; le jeton CSRF protège
        // en plus les formulaires HTML POST natifs (impersonation, blocage, IPs…).
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$this->isAjax() && !\App\Core\Csrf::verify()) {
                http_response_code(403);
                echo 'Jeton de sécurité invalide ou expiré. Rechargez la page et réessayez.';
                exit;
            }
            \App\Core\AdminAudit::recordRequest($caller);
        }
    }

    protected function forbidden(string $perm): void
    {
        http_response_code(403);
        if ($this->isAjax()) {
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Votre rôle ne permet pas cette action.']);
            exit;
        }
        $adminShell = ['title' => 'Accès refusé', 'desc' => '', 'active' => null, 'crumbs' => [['Administration', null], ['Accès refusé', null]]];
        require BASE_PATH . '/templates/admin/forbidden.php';
        exit;
    }

    protected function redirect(string $path): void
    {
        // Les contrôleurs peuvent encore passer d'anciens chemins (« /admin?tab=users&msg=… ») :
        // traduits vers la nouvelle arborescence plutôt que de rebondir par une redirection de plus.
        header('Location: ' . BASE_URL . \App\Core\AdminPages::translatePath($path));
        exit;
    }
}
