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


class ContentController extends AdminBaseController
{
    protected string $perm = 'content';

    public function createTestimonial(array $params): void
    {
        $this->requireSuperAdmin();
        $authorName = trim($_POST['author_name'] ?? '');
        $content = trim($_POST['content'] ?? '');
        if ($authorName === '' || $content === '') {
            $this->redirect('/admin?tab=testimonials&msg=testimonial_invalid');
            return;
        }
        $authorRole = trim($_POST['author_role'] ?? '') ?: null;
        $rating = (int)($_POST['rating'] ?? 0);
        $rating = ($rating >= 1 && $rating <= 5) ? $rating : null;
        \App\Models\Testimonial::createManual($authorName, $authorRole, $content, $rating, !empty($_POST['approve_now']));
        $this->redirect('/admin?tab=testimonials&msg=testimonial_saved');
    }

    public function approveTestimonial(array $params): void
    {
        $this->requireSuperAdmin();
        \App\Models\Testimonial::approve((int)$params['id']);
        $this->redirect('/admin?tab=testimonials&msg=testimonial_approved');
    }

    public function rejectTestimonial(array $params): void
    {
        $this->requireSuperAdmin();
        \App\Models\Testimonial::reject((int)$params['id']);
        $this->redirect('/admin?tab=testimonials&msg=testimonial_rejected');
    }

    public function updateTestimonialOrder(array $params): void
    {
        $this->requireSuperAdmin();
        \App\Models\Testimonial::updateSortOrder((int)$params['id'], max(0, (int)($_POST['sort_order'] ?? 0)));
        $this->redirect('/admin?tab=testimonials&msg=testimonial_saved');
    }

    public function deleteTestimonial(array $params): void
    {
        $this->requireSuperAdmin();
        \App\Models\Testimonial::delete((int)$params['id']);
        $this->redirect('/admin?tab=testimonials&msg=testimonial_deleted');
    }

    public function createHighlight(array $params): void
    {
        $this->requireSuperAdmin();
        $title = trim($_POST['title'] ?? '');
        $url = trim($_POST['url'] ?? '');
        if (!$title || !filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $url)) {
            $this->redirect('/admin?tab=highlights&msg=highlight_invalid');
            return;
        }
        $image = $this->uploadImage('image');
        AbhdHighlight::create([
            'title'             => $title,
            'description'       => trim($_POST['description'] ?? ''),
            'url'               => $url,
            'image_path'        => $image,
            'show_dashboard'    => !empty($_POST['show_dashboard']),
            'show_module_pages' => !empty($_POST['show_module_pages']),
            'show_email'        => !empty($_POST['show_email']),
            'show_coparent'     => !empty($_POST['show_coparent']),
            'show_modal'        => !empty($_POST['show_modal']),
            'is_active'         => !empty($_POST['is_active']),
        ]);
        $this->redirect('/admin?tab=highlights&msg=highlight_saved');
    }

    public function updateHighlight(array $params): void
    {
        $this->requireSuperAdmin();
        $highlight = AbhdHighlight::getById((int)($params['id'] ?? 0));
        if (!$highlight) { $this->redirect('/admin?tab=highlights'); return; }

        $title = trim($_POST['title'] ?? '');
        $url = trim($_POST['url'] ?? '');
        if (!$title || !filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $url)) {
            $this->redirect('/admin?tab=highlights&msg=highlight_invalid');
            return;
        }
        $image = $this->uploadImage('image');
        AbhdHighlight::update($highlight['id'], [
            'title'             => $title,
            'description'       => trim($_POST['description'] ?? ''),
            'url'               => $url,
            'image_path'        => $image,
            'show_dashboard'    => !empty($_POST['show_dashboard']),
            'show_module_pages' => !empty($_POST['show_module_pages']),
            'show_email'        => !empty($_POST['show_email']),
            'show_coparent'     => !empty($_POST['show_coparent']),
            'show_modal'        => !empty($_POST['show_modal']),
            'is_active'         => !empty($_POST['is_active']),
        ]);
        if ($image && $highlight['image_path']) @unlink(BASE_PATH . $highlight['image_path']);
        $this->redirect('/admin?tab=highlights&msg=highlight_saved');
    }

    public function deleteHighlight(array $params): void
    {
        $this->requireSuperAdmin();
        $highlight = AbhdHighlight::getById((int)($params['id'] ?? 0));
        if ($highlight) {
            if ($highlight['image_path']) @unlink(BASE_PATH . $highlight['image_path']);
            AbhdHighlight::delete($highlight['id']);
        }
        $this->redirect('/admin?tab=highlights&msg=highlight_deleted');
    }

    public function createCertifiedLink(array $params): void
    {
        $this->requireSuperAdmin();
        $title = trim($_POST['title'] ?? '');
        $url = trim($_POST['url'] ?? '');
        if (!$url) {
            $this->redirect('/admin?tab=links&msg=link_invalid');
            return;
        }

        $preview = \App\Core\LinkPreview::fetch($url);
        if (!$preview['ok']) {
            $this->redirect('/admin?tab=links&msg=link_unreachable');
            return;
        }
        if (!$title) $title = $preview['title'];

        PortalLink::createCertified([
            'title'               => $title,
            'url'                 => $url,
            'description'         => trim($_POST['description'] ?? ''),
            'image_path'          => $preview['image_path'],
            'visible_to_coparent' => !empty($_POST['visible_to_coparent']),
        ]);
        $this->redirect('/admin?tab=links&msg=link_saved');
    }

    public function updateCertifiedLink(array $params): void
    {
        $this->requireSuperAdmin();
        $link = PortalLink::getById((int)($params['id'] ?? 0));
        if (!$link || empty($link['certified'])) { $this->redirect('/admin?tab=links'); return; }

        $title = trim($_POST['title'] ?? '');
        $url = trim($_POST['url'] ?? '');
        if (!$title || !$url) {
            $this->redirect('/admin?tab=links&msg=link_invalid');
            return;
        }
        PortalLink::updateCertified($link['id'], [
            'title'               => $title,
            'url'                 => $url,
            'description'         => trim($_POST['description'] ?? ''),
            'visible_to_coparent' => !empty($_POST['visible_to_coparent']),
        ]);
        $this->redirect('/admin?tab=links&msg=link_saved');
    }

    public function deleteCertifiedLink(array $params): void
    {
        $this->requireSuperAdmin();
        $link = PortalLink::getById((int)($params['id'] ?? 0));
        if ($link && !empty($link['certified'])) {
            if ($link['image_path']) @unlink(BASE_PATH . $link['image_path']);
            PortalLink::delete($link['id']);
        }
        $this->redirect('/admin?tab=links&msg=link_deleted');
    }

    /** Relance la vérification/aperçu (titre + image) d'un lien certifié déjà ajouté — utile
     *  pour les liens créés avant l'amélioration de la détection d'image. */
    public function refreshCertifiedLinkPreview(array $params): void
    {
        $this->requireSuperAdmin();
        $link = PortalLink::getById((int)($params['id'] ?? 0));
        if (!$link || empty($link['certified'])) { $this->redirect('/admin?tab=links'); return; }

        $preview = \App\Core\LinkPreview::fetch($link['url']);
        if (!$preview['ok'] || !$preview['image_path']) {
            $this->redirect('/admin?tab=links&msg=link_unreachable');
            return;
        }
        if ($link['image_path']) @unlink(BASE_PATH . $link['image_path']);
        PortalLink::updatePreviewImage($link['id'], $preview['image_path']);
        $this->redirect('/admin?tab=links&msg=link_saved');
    }

    public function updateLegalContent(array $params): void
    {
        $this->requireSuperAdmin();
        $type = $_POST['type'] ?? '';
        if (!isset(LegalContent::TYPES[$type])) {
            $this->redirect('/admin?tab=legal');
            return;
        }
        LegalContent::set($type, trim($_POST['content'] ?? ''));
        $this->redirect('/admin?tab=legal&msg=legal_saved');
    }

    public function resetLegalContent(array $params): void
    {
        $this->requireSuperAdmin();
        $type = $params['type'] ?? '';
        if (isset(LegalContent::TYPES[$type])) {
            LegalContent::set($type, '');
        }
        $this->redirect('/admin?tab=legal&msg=legal_reset');
    }

    public function createRoadmapItem(array $params): void
    {
        $this->requireSuperAdmin();
        $title = trim($_POST['title'] ?? '');
        $status = $_POST['status'] ?? 'idea';
        if ($title === '' || !in_array($status, ['idea', 'in_progress', 'done'], true)) {
            $this->redirect('/admin?tab=roadmap&msg=roadmap_invalid');
            return;
        }
        RoadmapItem::create($title, trim($_POST['description'] ?? '') ?: null, $status);
        $this->redirect('/admin?tab=roadmap&msg=roadmap_saved');
    }

    public function updateRoadmapItem(array $params): void
    {
        $this->requireSuperAdmin();
        $item = RoadmapItem::getById((int)($params['id'] ?? 0));
        if (!$item) { $this->redirect('/admin?tab=roadmap'); return; }

        $title = trim($_POST['title'] ?? '');
        $status = $_POST['status'] ?? 'idea';
        if ($title === '' || !in_array($status, ['idea', 'in_progress', 'done'], true)) {
            $this->redirect('/admin?tab=roadmap&msg=roadmap_invalid');
            return;
        }
        RoadmapItem::update($item['id'], $title, trim($_POST['description'] ?? '') ?: null, $status);
        $this->redirect('/admin?tab=roadmap&msg=roadmap_saved');
    }

    public function deleteRoadmapItem(array $params): void
    {
        $this->requireSuperAdmin();
        $item = RoadmapItem::getById((int)($params['id'] ?? 0));
        if ($item) RoadmapItem::delete($item['id']);
        $this->redirect('/admin?tab=roadmap&msg=roadmap_deleted');
    }

    public function addNameDay(array $params): void
    {
        $this->requireSuperAdmin();
        $name = trim($_POST['name'] ?? '');
        // <input type="date"> renvoie AAAA-MM-JJ ; seuls le mois et le jour sont pertinents
        // pour une fête, qui revient chaque année.
        $date = trim($_POST['name_day'] ?? '');
        $mmdd = preg_match('/^\d{4}-(\d{2}-\d{2})$/', $date, $m) ? $m[1] : '';
        $ok   = $name && $mmdd && NameDay::addCustom($name, $mmdd);
        $this->redirect('/admin?tab=namedays' . ($ok ? '&msg=nameday_added' : '&msg=nameday_invalid'));
    }

    public function deleteNameDay(array $params): void
    {
        $this->requireSuperAdmin();
        NameDay::deleteCustom((int)$params['id']);
        $this->redirect('/admin?tab=namedays');
    }
}
