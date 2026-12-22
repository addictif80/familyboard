<?php
namespace App\Controllers\Settings;

use App\Core\Session;
use App\Core\Totp;
use App\Models\AccountDeletion;
use App\Models\Custody;
use App\Models\CustodyActivityLog;
use App\Models\DataExport;
use App\Models\TwoFactorAuth;
use App\Models\User;
use App\Models\Family;
use App\Models\Notification;
use App\Models\EmailLog;
use App\Models\SitterLink;
use App\Models\KioskLink;
use App\Models\FamilyTimer;

class PrivacyController extends SettingsBaseController
{
    public function exportData(array $params): void
    {
        $this->requireAuth(true);
        $user = Session::user();
        $wholeFamily = ($_GET['scope'] ?? 'mine') === 'family';
        if ($wholeFamily && $user['role'] !== 'admin') {
            http_response_code(403);
            echo 'Réservé à l\'administrateur de la famille.';
            return;
        }

        $zipPath = DataExport::build((int)$user['id'], (int)$user['family_id'], $wholeFamily);
        $filename = ($wholeFamily ? 'famille' : 'mes-donnees') . '-' . date('Y-m-d') . '.zip';

        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($zipPath));
        readfile($zipPath);
        @unlink($zipPath);
        exit;
    }

    /** Nombre de membres de la famille autres que $excludeId. */
    private function otherMembersCount(int $familyId, int $excludeId): int
    {
        $row = \App\Core\Database::fetch(
            'SELECT COUNT(*) as n FROM users WHERE family_id=? AND id!=?',
            [$familyId, $excludeId]
        );
        return (int)($row['n'] ?? 0);
    }

    public function deleteAccount(array $params): void
    {
        $this->requireAuth(true);
        $this->json(function () {
            $user = Session::user();
            $familyId = (int)$user['family_id'];
            $data = $this->jsonInput();

            if ($user['role'] === 'admin' && $this->otherMembersCount($familyId, (int)$user['id']) > 0) {
                $action = $data['action'] ?? '';
                if ($action === 'transfer') {
                    $targetId = (int)($data['transfer_to_user_id'] ?? 0);
                    $target = User::findById($targetId);
                    if (!$target || $target['family_id'] !== $familyId || $targetId === (int)$user['id']) {
                        return ['success' => false, 'error' => 'Membre invalide.'];
                    }
                    AccountDeletion::transferAdminAndDelete((int)$user['id'], $targetId, $familyId);
                } elseif ($action === 'delete_family') {
                    AccountDeletion::deleteFamily($familyId);
                } else {
                    return ['success' => false, 'error' => 'Choisissez de transférer le rôle admin ou de supprimer la famille.'];
                }
            } else {
                // Membre non-admin, co-parent, ou admin seul dans sa famille : suppression directe
                // (dans ce dernier cas, la famille n'a plus personne d'autre à qui la confier).
                if ($user['role'] === 'admin') {
                    AccountDeletion::deleteFamily($familyId);
                } elseif ($user['role'] === 'coparent') {
                    AccountDeletion::deleteCoparent((int)$user['id']);
                } else {
                    AccountDeletion::deleteUser((int)$user['id'], $familyId);
                }
            }

            \App\Core\RememberMe::clear();
            Session::destroy();
            return ['success' => true, 'redirect' => BASE_URL . '/login'];
        });
    }

    /** Soumission d'un témoignage par un membre de la famille — toujours mis en attente de
     *  modération par un administrateur système avant toute publication (voir Testimonial). */
    public function submitTestimonial(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $data = $this->jsonInput();
            $authorName = trim($data['author_name'] ?? '') ?: $user['name'];
            $authorRole = trim($data['author_role'] ?? '') ?: null;
            $content = trim($data['content'] ?? '');
            $rating = (int)($data['rating'] ?? 0);
            $rating = ($rating >= 1 && $rating <= 5) ? $rating : null;
            if ($content === '' || mb_strlen($content) > 1000) {
                return ['success' => false, 'error' => 'Un témoignage (1000 caractères max) est requis.'];
            }
            \App\Models\Testimonial::submit((int)$user['family_id'], $authorName, $authorRole, $content, $rating);
            return ['success' => true];
        });
    }

    /** Consentements : suivi de position (minuteurs) et newsletter. Chaque changement est daté (user_consent_log). */
    public function updateConsents(array $params): void
    {
        $this->requireAuth(true);
        $user = Session::user();
        $uid = (int)$user['id'];
        $fresh = User::findById($uid);

        $tracking = !empty($_POST['location_tracking_enabled']);
        $newsletter = !empty($_POST['newsletter_opt_in']);
        $log = fn(string $type, bool $v) => \App\Core\Database::execute('INSERT INTO user_consent_log (user_id, type, value) VALUES (?,?,?)', [$uid, $type, $v ? 1 : 0]);

        if ($tracking !== !empty($fresh['location_tracking_enabled'])) {
            \App\Core\Database::execute('UPDATE users SET location_tracking_enabled = ? WHERE id = ?', [$tracking ? 1 : 0, $uid]);
            if (!$tracking) {
                // Minimisation : une position n'a plus aucune utilité dès que le suivi est coupé.
                \App\Core\Database::execute('UPDATE users SET last_lat=NULL, last_lng=NULL, last_location_at=NULL WHERE id=?', [$uid]);
            }
            $log('location', $tracking);
        }
        if ($newsletter !== \App\Models\Newsletter::isSubscribedByUser($uid)) {
            if ($newsletter) \App\Models\Newsletter::subscribeAccount($uid, $user['email'], $user['name']);
            else \App\Models\Newsletter::unsubscribeAccount($uid);
            $log('newsletter', $newsletter);
        }
        Session::flash('success', 'Consentements enregistrés.');
        header('Location: ' . BASE_URL . '/settings/donnees#consents');
        exit;
    }
}
