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
    public function getNotifications(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $notifications = Notification::getByUser($user['id'], 20);
            $unread = Notification::getUnreadCount($user['id']);
            return ['notifications' => $notifications, 'unread' => $unread];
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
}
