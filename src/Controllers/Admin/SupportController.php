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


class SupportController extends AdminBaseController
{
    protected string $perm = 'support';

    public function viewTicket(array $params): void
    {
        $this->requireSuperAdmin();
        $id      = (int)$params['id'];
        $ticket  = SupportTicket::getById($id);
        if (!$ticket) { $this->redirect('/admin?tab=tickets'); return; }
        $messages = SupportTicket::getMessages($id);
        require BASE_PATH . '/templates/admin/ticket.php';
    }

    public function replyTicket(array $params): void
    {
        $this->requireSuperAdmin();
        $id      = (int)$params['id'];
        $message = trim($_POST['message'] ?? '');
        if ($message) {
            SupportTicket::addMessage($id, null, true, $message);
            SupportTicket::setStatus($id, 'in_progress');
            // Send push to ticket owner if subscribed
            $ticket = SupportTicket::getById($id);
        }
        $this->redirect('/admin/tickets/' . $id);
    }

    public function closeTicket(array $params): void
    {
        $this->requireSuperAdmin();
        $id = (int)$params['id'];
        SupportTicket::setStatus($id, 'closed');
        $this->redirect('/admin/tickets/' . $id);
    }

    public function reopenTicket(array $params): void
    {
        $this->requireSuperAdmin();
        $id = (int)$params['id'];
        SupportTicket::setStatus($id, 'open');
        $this->redirect('/admin/tickets/' . $id);
    }

    public function analyzeTicketWithAi(array $params): void
    {
        $this->requireSuperAdmin();
        $this->json(function () use ($params) {
            $id = (int)$params['id'];
            $ticket = SupportTicket::getById($id);
            if (!$ticket) return ['success' => false, 'error' => 'Ticket introuvable.'];
            if (empty($ticket['error_file'])) {
                return ['success' => false, 'error' => 'Aucun fichier identifié pour ce ticket.'];
            }
            // Le sujet est tronqué à 80 caractères (voir ErrorReporter::report()) — le premier
            // message du ticket contient le message d'erreur complet ("Détails : …").
            $firstMessage = SupportTicket::getMessages($id)[0]['message'] ?? '';
            $errorMessage = preg_match('/Détails\s*:\s*(.+)/u', $firstMessage, $m) ? trim($m[1]) : $ticket['subject'];
            $result = \App\Core\AiCodeFixer::proposeFix($errorMessage, $ticket['error_file'], $ticket['error_line'] ? (int)$ticket['error_line'] : null);
            if (!$result['ok']) {
                SupportTicket::saveAiFixError($id, $result['error']);
                return ['success' => false, 'error' => $result['error']];
            }
            SupportTicket::saveAiFixProposal($id, $result['diagnosis'], $result['relative_path'], $result['original_content'], $result['proposed_content']);
            return ['success' => true];
        });
    }

    public function publishTicketFix(array $params): void
    {
        $this->requireSuperAdmin();
        $this->json(function () use ($params) {
            $id = (int)$params['id'];
            $ticket = SupportTicket::getById($id);
            if (!$ticket || $ticket['ai_fix_status'] !== 'proposed') {
                return ['success' => false, 'error' => 'Aucune proposition en attente pour ce ticket.'];
            }
            $result = \App\Core\GitHubPublisher::openFixPr(
                $id,
                $ticket['ai_fix_relative_path'],
                $ticket['ai_fix_proposed_content'],
                $ticket['ai_fix_diagnosis'],
                $ticket['subject']
            );
            if (!$result['ok']) {
                SupportTicket::saveAiFixError($id, $result['error']);
                return ['success' => false, 'error' => $result['error']];
            }
            SupportTicket::saveAiFixPrUrl($id, $result['pr_url']);
            return ['success' => true, 'pr_url' => $result['pr_url']];
        });
    }

    public function rejectTicketFix(array $params): void
    {
        $this->requireSuperAdmin();
        $this->json(function () use ($params) {
            SupportTicket::clearAiFixProposal((int)$params['id']);
            return ['success' => true];
        });
    }
}
