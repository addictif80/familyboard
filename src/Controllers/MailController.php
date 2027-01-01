<?php
namespace App\Controllers;

use App\Core\Abmail;
use App\Core\Database;
use App\Core\FamilyMail;
use App\Core\FileStore;
use App\Core\Session;
use App\Models\AbmailSettings;
use App\Models\Document;
use App\Models\Family;
use App\Models\MailScanMessage;

/**
 * Messagerie de la famille (abmailserver) : adresses, accès au webmail par connexion unique, badge
 * de messages non lus, pièces jointes de scan à trier. Le courrier lui-même se lit dans le webmail
 * d'abmailserver — FamilyBoard ne stocke ni ne voit aucun message ni mot de passe de messagerie.
 */
class MailController extends BaseController
{
    public function index(array $params): void
    {
        $this->requireAuth();
        $user = Session::user();
        $familyId = (int)$user['family_id'];
        $family = Family::findById($familyId);
        if (!AbmailSettings::configured() || in_array('mail', Family::getDisabledModules($family ?? []), true)) {
            http_response_code(404);
            require BASE_PATH . '/templates/404.php';
            return;
        }
        $prov = FamilyMail::ensureProvisioned($familyId);
        $mail = $prov['family'];
        $provisionError = $prov['ok'] ? null : $prov['error'];
        $toReview = $prov['ok'] ? MailScanMessage::toReview($familyId) : [];
        $unread = $prov['ok'] ? FamilyMail::unreadCached($mail, true) : null;
        require BASE_PATH . '/templates/mail/index.php';
    }

    /** Page intermédiaire : formulaire POST auto-soumis vers abmailserver (le jeton ne transite jamais par une URL). */
    public function open(array $params): void
    {
        $this->requireAuth();
        $user = Session::user();
        $familyId = (int)$user['family_id'];
        if (!AbmailSettings::configured()) { http_response_code(404); echo 'Messagerie non activée.'; return; }
        $prov = FamilyMail::ensureProvisioned($familyId);
        if (!$prov['ok']) { http_response_code(503); echo 'Messagerie momentanément indisponible.'; return; }

        $slug = $prov['family']['mail_slug'];
        // Lien profond optionnel vers un message (liste du tableau de bord) : validé strictement, puis signé dans le jeton.
        $open = null;
        $folder = (string)($_POST['folder'] ?? '');
        $uid = (int)($_POST['uid'] ?? 0);
        if ($uid > 0 && Abmail::validFolder($folder)) $open = ['folder' => $folder, 'uid' => $uid];
        $token = Abmail::ssoToken(AbmailSettings::webhookSecret(), $slug, 'u' . (int)$user['id'], null, $open);
        $target = AbmailSettings::baseUrl() . '/sso/familyboard';

        // La CSP globale limite form-action à 'self' : on autorise ici, et ici seulement, l'origine d'abmailserver.
        foreach (headers_list() as $h) {
            if (stripos($h, 'Content-Security-Policy:') === 0) {
                $u = parse_url($target);
                $origin = $u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '');
                header(str_replace("form-action 'self'", "form-action 'self' " . $origin, $h));
            }
        }
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        echo '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><title>Ouverture de la messagerie…</title></head><body>'
           . '<form id="f" method="POST" action="' . htmlspecialchars($target, ENT_QUOTES) . '">'
           . '<input type="hidden" name="t" value="' . htmlspecialchars($token, ENT_QUOTES) . '">'
           . '<noscript><p>Ouverture de la messagerie…</p><button type="submit">Continuer</button></noscript></form>'
           . '<script nonce="' . \App\Core\Csp::nonce() . '">document.getElementById("f").submit();</script></body></html>';
    }

    public function unread(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $family = Database::fetch('SELECT mail_slug, mail_provisioned_at FROM families WHERE id = ?', [(int)$user['family_id']]);
            if (!$family || !AbmailSettings::configured()) return ['unread' => null];
            return ['unread' => FamilyMail::unreadCached($family)];
        });
    }

    /** Derniers non lus pour le tableau de bord (chargés après l'affichage de la page : jamais bloquant). */
    public function recent(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            if (!AbmailSettings::configured() || ($user['role'] ?? '') === 'ado') return ['unread' => null, 'messages' => [], 'supported' => false, 'csrf' => ''];
            $family = Database::fetch('SELECT mail_slug, mail_provisioned_at FROM families WHERE id = ?', [(int)$user['family_id']]);
            $data = $family ? FamilyMail::recentCached($family) : ['unread' => null, 'messages' => [], 'supported' => false];
            // Le jeton CSRF permet au tableau de bord de construire les formulaires d'ouverture d'un message.
            return $data + ['csrf' => \App\Core\Csrf::token()];
        });
    }

    /** Range une pièce jointe « à traiter » dans Documents (sans OCR, à la main), puis la retire de la file. */
    public function adopt(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $row = Database::fetch("SELECT * FROM mail_scan_files WHERE id = ? AND family_id = ? AND status = 'to_review'", [(int)$params['id'], (int)$user['family_id']]);
            if (!$row || empty($row['file_path'])) return ['success' => false, 'error' => 'Fichier introuvable ou déjà traité.'];
            $local = FileStore::resolveLocalPath($row['file_path']);
            if (!$local || !is_file($local)) return ['success' => false, 'error' => 'Fichier indisponible.'];

            $copy = sys_get_temp_dir() . '/adopt_' . bin2hex(random_bytes(8));
            if (!@copy($local, $copy)) return ['success' => false, 'error' => 'Copie impossible.'];
            $data = $this->jsonInput();
            $title = trim((string)($data['title'] ?? '')) ?: (pathinfo($row['original_name'], PATHINFO_FILENAME) ?: 'Document reçu par e-mail');
            $docId = Document::create((int)$user['family_id'], (int)$user['id'], [
                'title' => mb_substr($title, 0, 180), 'doc_type' => (string)($data['doc_type'] ?? 'other'), 'issue_date' => '', 'expiry_date' => '',
                'tags' => 'scan-mail', 'notes' => 'Reçu par e-mail (trié à la main)', 'ocr_text' => '',
            ], ['name' => $row['original_name'], 'type' => $row['mime'] ?: 'application/pdf', 'tmp_name' => $copy, 'error' => UPLOAD_ERR_OK, 'size' => filesize($copy), 'local_trusted' => true]);
            @unlink($copy);
            MailScanMessage::resolve((int)$row['id'], $docId);
            return ['success' => true, 'id' => $docId];
        });
    }

    public function dismiss(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $row = Database::fetch("SELECT id FROM mail_scan_files WHERE id = ? AND family_id = ? AND status = 'to_review'", [(int)$params['id'], (int)$user['family_id']]);
            if (!$row) return ['success' => false, 'error' => 'Fichier introuvable ou déjà traité.'];
            MailScanMessage::discard((int)$row['id']);
            return ['success' => true];
        });
    }
}
