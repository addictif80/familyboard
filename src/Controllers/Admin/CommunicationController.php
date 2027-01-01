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


class CommunicationController extends AdminBaseController
{
    protected string $perm = 'communication';

    public function sendSystemNotification(array $params): void
    {
        $this->requireSuperAdmin();
        $title      = trim($_POST['title'] ?? '');
        $shortText  = trim($_POST['short_text'] ?? '');
        $contentHtml = $this->sanitizeHtml(trim($_POST['content'] ?? ''));
        $contentIsEmpty = trim(strip_tags($contentHtml)) === '';
        $recipients = ($_POST['recipients'] ?? 'all') === 'specific' ? 'specific' : 'all';

        if ($title && $shortText && !$contentIsEmpty && mb_strlen($title) <= 150 && mb_strlen($shortText) <= 300) {
            if ($recipients === 'specific') {
                $userIds = array_map('intval', (array)($_POST['user_ids'] ?? []));
                Notification::sendToUsers($userIds, $title, $shortText, $contentHtml);
            } else {
                Notification::broadcastToAll($title, $shortText, $contentHtml);
            }
        }
        $this->redirect('/admin/communication/envoyer?msg=notification_sent');
    }

    public function saveEmailContent(array $params): void
    {
        $this->requireSuperAdmin();
        $type    = $_POST['type'] ?? '';
        $subject = trim($_POST['subject'] ?? '');
        $message = trim($_POST['message'] ?? '');
        if ($type && $subject && $message) {
            EmailContent::save($type, $subject, $message);
        }
        $this->redirect('/admin?tab=email&msg=email_saved');
    }

    public function resetEmailContent(array $params): void
    {
        $this->requireSuperAdmin();
        $type = $params['type'] ?? '';
        if ($type) EmailContent::reset($type);
        $this->redirect('/admin?tab=email&msg=email_saved');
    }

    /**
     * Preview the fixed email design with sample data, so the admin can see
     * the graphical style without being able to edit it here.
     */
    public function previewEmailContent(array $params): void
    {
        $this->requireSuperAdmin();
        $type = $params['type'] ?? '';
        $sampleVars = [
            'sender_name' => 'Camille', 'family_name' => 'Dupont', 'user_name' => 'exemple@mail.com',
            'child_list' => 'Léo, Nina', 'event_title' => 'Anniversaire de Léo',
            'event_date' => 'demain à 15h00', 'event_description' => 'Ne pas oublier le gâteau !',
            'task_name' => 'Ranger le garage', 'list_name' => 'Courses de la semaine',
            'task_created' => 'lundi 12 mai', 'type_label' => 'prélèvement', 'title' => 'Abonnement internet',
            'amount' => '39,99 €', 'due_date' => '5 août 2026', 'event_count' => '3',
            'author_name' => 'Camille', 'content' => 'On part en week-end samedi, qui est partant ?',
        ];
        $rendered = EmailContent::render($type ?: 'invitation', $sampleVars);
        echo EmailLayout::render($rendered['subject'], $rendered['message_html'], [
            'label' => 'Exemple de bouton',
            'url'   => '#',
        ]);
    }

    public function createAnnouncement(array $params): void
    {
        $this->requireSuperAdmin();
        $title = trim($_POST['title'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $type = array_key_exists($_POST['type'] ?? '', \App\Models\Announcement::TYPES) ? $_POST['type'] : 'info';
        if ($title === '' || $content === '') {
            $this->redirect('/admin?tab=announcements&msg=announcement_invalid');
            return;
        }
        \App\Models\Announcement::create($title, $content, $type, !empty($_POST['publish_now']));
        $this->redirect('/admin?tab=announcements&msg=announcement_saved');
    }

    public function updateAnnouncement(array $params): void
    {
        $this->requireSuperAdmin();
        $id = (int)$params['id'];
        $title = trim($_POST['title'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $type = array_key_exists($_POST['type'] ?? '', \App\Models\Announcement::TYPES) ? $_POST['type'] : 'info';
        if ($title === '' || $content === '') {
            $this->redirect('/admin?tab=announcements&msg=announcement_invalid');
            return;
        }
        \App\Models\Announcement::update($id, $title, $content, $type);
        $this->redirect('/admin?tab=announcements&msg=announcement_saved');
    }

    public function publishAnnouncement(array $params): void
    {
        $this->requireSuperAdmin();
        \App\Models\Announcement::publish((int)$params['id']);
        $this->redirect('/admin?tab=announcements&msg=announcement_published');
    }

    public function unpublishAnnouncement(array $params): void
    {
        $this->requireSuperAdmin();
        \App\Models\Announcement::unpublish((int)$params['id']);
        $this->redirect('/admin?tab=announcements&msg=announcement_unpublished');
    }

    public function deleteAnnouncement(array $params): void
    {
        $this->requireSuperAdmin();
        \App\Models\Announcement::delete((int)$params['id']);
        $this->redirect('/admin?tab=announcements&msg=announcement_deleted');
    }

    public function saveNewsletterDraft(array $params): void
    {
        $this->requireSuperAdmin();
        $subject = trim($_POST['subject'] ?? '');
        $body = $_POST['body_html'] ?? '';
        if ($subject === '' || trim(strip_tags($body)) === '') {
            $this->redirect('/admin?tab=newsletter&msg=newsletter_invalid');
            return;
        }
        $id = !empty($_POST['campaign_id']) ? (int)$_POST['campaign_id'] : null;
        \App\Models\Newsletter::saveDraft($id, $subject, $body, Session::user()['id'] ?? null);
        $this->redirect('/admin?tab=newsletter&msg=newsletter_saved');
    }

    public function sendNewsletterCampaign(array $params): void
    {
        $this->requireSuperAdmin();
        $id = (int)$params['id'];
        $campaign = \App\Models\Newsletter::getCampaign($id);
        if (!$campaign || $campaign['status'] !== 'draft') {
            $this->redirect('/admin?tab=newsletter&msg=newsletter_invalid');
            return;
        }
        $recipients = \App\Models\Newsletter::getActiveRecipients();
        @set_time_limit(0);
        $sent = 0;
        foreach ($recipients as $r) {
            $unsubscribeUrl = \App\Core\Url::absolute('/newsletter/unsubscribe?token=' . $r['unsubscribe_token']);
            $footer = '<p style="font-size:12px;color:#7C7568;margin-top:24px">
                Vous recevez cet e-mail car vous êtes inscrit à la newsletter FamilyBoard.
                <a href="' . htmlspecialchars($unsubscribeUrl, ENT_QUOTES, 'UTF-8') . '">Se désinscrire</a>.</p>';
            $html = \App\Core\EmailLayout::render($campaign['subject'], $campaign['body_html'], null, $footer);
            if (\App\Core\Mail::send(0, $r['email'], $r['name'] ?: $r['email'], $campaign['subject'], $html, 'newsletter', Session::user()['id'] ?? null, [], ['List-Unsubscribe' => '<' . $unsubscribeUrl . '>'])) {
                $sent++;
            }
        }
        \App\Models\Newsletter::markSent($id, $sent);
        $this->redirect('/admin?tab=newsletter&msg=newsletter_sent');
    }

    public function deleteNewsletterCampaign(array $params): void
    {
        $this->requireSuperAdmin();
        \App\Models\Newsletter::deleteCampaign((int)$params['id']);
        $this->redirect('/admin?tab=newsletter&msg=newsletter_deleted');
    }

    public function deleteNewsletterSubscriber(array $params): void
    {
        $this->requireSuperAdmin();
        \App\Models\Newsletter::deleteSubscriber((int)$params['id']);
        $this->redirect('/admin?tab=newsletter&msg=newsletter_sub_deleted');
    }

    private function readAdminModalPost(): array
    {
        $familyIds = array_filter(array_map('intval', (array)($_POST['target_family_ids'] ?? [])));
        return [
            'title'             => trim($_POST['title'] ?? ''),
            'content'           => $_POST['content'] ?? '',
            'icon'              => trim($_POST['icon'] ?? ''),
            'accent_color'      => trim($_POST['accent_color'] ?? ''),
            'button_label'      => trim($_POST['button_label'] ?? ''),
            'button_url'        => trim($_POST['button_url'] ?? ''),
            'match_mode'        => $_POST['match_mode'] ?? 'all',
            'target_family_ids' => $familyIds,
            'starts_at'         => trim($_POST['starts_at'] ?? ''),
            'ends_at'           => trim($_POST['ends_at'] ?? ''),
            'is_active'         => !empty($_POST['is_active']),
            'is_blocking'       => !empty($_POST['is_blocking']),
            'show_logout_button' => !empty($_POST['show_logout_button']),
        ];
    }

    public function createAdminModal(array $params): void
    {
        $this->requireSuperAdmin();
        $data = $this->readAdminModalPost();
        if (!$data['title'] || !trim(strip_tags($data['content']))) {
            $this->redirect('/admin?tab=modals&msg=modal_invalid');
            return;
        }
        $id = \App\Models\AdminModal::create($data);
        $this->saveAdminModalConditions($id);
        $this->redirect('/admin?tab=modals&msg=modal_saved');
    }

    public function updateAdminModal(array $params): void
    {
        $this->requireSuperAdmin();
        $id = (int)($params['id'] ?? 0);
        if (!\App\Models\AdminModal::getById($id)) { $this->redirect('/admin?tab=modals'); return; }
        $data = $this->readAdminModalPost();
        if (!$data['title'] || !trim(strip_tags($data['content']))) {
            $this->redirect('/admin?tab=modals&msg=modal_invalid');
            return;
        }
        \App\Models\AdminModal::update($id, $data);
        Database::execute('DELETE FROM admin_modal_conditions WHERE modal_id=?', [$id]);
        $this->saveAdminModalConditions($id);
        $this->redirect('/admin?tab=modals&msg=modal_saved');
    }

    /** Lignes condition_type[]/condition_operator[]/condition_value[] (index parallèles),
     *  voir le constructeur de formulaire dans templates/admin/tabs/modals.php. */
    private function saveAdminModalConditions(int $modalId): void
    {
        $types = (array)($_POST['condition_type'] ?? []);
        $operators = (array)($_POST['condition_operator'] ?? []);
        $values = (array)($_POST['condition_value'] ?? []);
        foreach ($types as $i => $type) {
            $type = trim((string)$type);
            if (!$type || !isset(\App\Models\AdminModal::CONDITION_TYPES[$type])) continue;
            \App\Models\AdminModal::addCondition($modalId, $type, (string)($operators[$i] ?? 'is'), trim((string)($values[$i] ?? '')) ?: null);
        }
    }

    public function toggleAdminModal(array $params): void
    {
        $this->requireSuperAdmin();
        $modal = \App\Models\AdminModal::getById((int)($params['id'] ?? 0));
        if ($modal) \App\Models\AdminModal::setActive((int)$modal['id'], !$modal['is_active']);
        $this->redirect('/admin?tab=modals');
    }

    public function deleteAdminModal(array $params): void
    {
        $this->requireSuperAdmin();
        \App\Models\AdminModal::delete((int)($params['id'] ?? 0));
        $this->redirect('/admin?tab=modals&msg=modal_deleted');
    }
}
