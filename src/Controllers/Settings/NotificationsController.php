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

class NotificationsController extends SettingsBaseController
{
    /**
     * GET /api/notifications?filter=unread|all&type=&before=<id>&limit=20 — centre de notifications (cloche et page).
     * Sans paramètre : les 20 dernières (comportement historique), avec le compteur de non lues.
     */
    public function getNotifications(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $uid = (int)$user['id'];
            $filter = ($_GET['filter'] ?? 'all') === 'unread' ? 'unread' : 'all';
            $type = isset($_GET['type']) ? preg_replace('/[^a-z_]/', '', (string)$_GET['type']) : null;
            $before = isset($_GET['before']) ? (int)$_GET['before'] : null;
            $page = Notification::getPage($uid, $filter, $type ?: null, $before, (int)($_GET['limit'] ?? 20));
            $out = [
                'notifications' => $page['items'],
                'has_more'      => $page['has_more'],
                'unread'        => Notification::getUnreadCount($uid),
            ];
            if (!empty($_GET['with_types'])) $out['types'] = Notification::typeCounts($uid);
            return $out;
        });
    }

    public function markNotificationUnread(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            Notification::markUnread((int)$params['id'], (int)Session::user()['id']);
            return ['success' => true];
        });
    }

    public function deleteNotification(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            Notification::delete((int)$params['id'], (int)Session::user()['id']);
            return ['success' => true];
        });
    }

    /** Efface toutes les notifications déjà lues ; les non lues restent. */
    public function clearReadNotifications(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            return ['success' => true, 'deleted' => Notification::deleteRead((int)Session::user()['id'])];
        });
    }

    public function markNotificationRead(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            Notification::markRead((int)$params['id'], $user['id']);
            return ['success' => true];
        });
    }

    public function markAllNotificationsRead(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            Notification::markAllRead($user['id']);
            return ['success' => true];
        });
    }

    /** Préférences de notification (catégories × canaux) et heures calmes. */
    public function savePreferences(array $params): void
    {
        $this->requireAuth(true);
        $user = Session::user();
        $uid = (int)$user['id'];
        \App\Models\NotificationPreference::save($uid, (array)($_POST['prefs'] ?? []), $user['role'] ?? null);

        $time = fn(string $k) => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)($_POST[$k] ?? '')) ? $_POST[$k] . ':00' : null;
        $start = $time('quiet_start'); $end = $time('quiet_end');
        if ($start === null || $end === null) $start = $end = null;   // les deux ou aucune
        \App\Core\Database::execute('UPDATE users SET quiet_hours_start = ?, quiet_hours_end = ? WHERE id = ?', [$start, $end, $uid]);

        Session::flash('success', 'Préférences de notification enregistrées.');
        header('Location: ' . BASE_URL . '/settings/notifications');
        exit;
    }

    /** Retire un appareil de la liste des notifications push (il n'en recevra plus). */
    public function removePushDevice(array $params): void
    {
        $this->requireAuth(true);
        $user = Session::user();
        \App\Core\Database::execute('DELETE FROM push_subscriptions WHERE id = ? AND user_id = ?', [(int)($params['id'] ?? 0), (int)$user['id']]);
        Session::flash('success', 'Appareil retiré des notifications push.');
        header('Location: ' . BASE_URL . '/settings/notifications#push-notifications-section');
        exit;
    }

    /** Enregistre le canal ntfy / Gotify de l'utilisateur (jeton chiffré ; laissé vide, le jeton existant est conservé). */
    public function saveChannel(array $params): void
    {
        $this->requireAuth(true);
        $uid = (int)Session::user()['id'];
        try {
            \App\Core\PushChannels::save($uid, (string)($_POST['kind'] ?? ''), (string)($_POST['server_url'] ?? ''), (string)($_POST['topic'] ?? ''), (string)($_POST['token'] ?? ''), true);
            Session::flash('success', 'Canal enregistré. Utilisez « Envoyer un test » pour vérifier.');
        } catch (\App\Core\ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }
        header('Location: ' . BASE_URL . '/settings/notifications#push-channel-section');
        exit;
    }

    public function testChannel(array $params): void
    {
        $this->requireAuth(true);
        $ok = \App\Core\PushChannels::enqueueTest((int)Session::user()['id']);
        Session::flash($ok ? 'success' : 'error', $ok ? 'Test mis en file : il part dans la minute qui suit.' : 'Aucun canal configuré.');
        header('Location: ' . BASE_URL . '/settings/notifications#push-channel-section');
        exit;
    }

    public function deleteChannel(array $params): void
    {
        $this->requireAuth(true);
        \App\Core\PushChannels::delete((int)Session::user()['id']);
        Session::flash('success', 'Canal supprimé.');
        header('Location: ' . BASE_URL . '/settings/notifications#push-channel-section');
        exit;
    }
}
