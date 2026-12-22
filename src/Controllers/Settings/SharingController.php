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

class SharingController extends SettingsBaseController
{
    public function createTimer(array $params): void
    {
        $this->requireAuth();
        $user = Session::user();
        if ($user['role'] === 'admin') {
            $label = trim($_POST['label'] ?? '');
            $minutes = (int)($_POST['duration_minutes'] ?? 0);
            if ($label && $minutes > 0 && $minutes <= 1440) {
                FamilyTimer::create($user['family_id'], $label, $minutes, !empty($_POST['show_on_wall']), (int)$user['id']);
            }
        }
        header('Location: ' . BASE_URL . '/settings/partage');
        exit;
    }

    public function deleteTimer(array $params): void
    {
        $this->requireAuth();
        $user = Session::user();
        if ($user['role'] === 'admin') {
            FamilyTimer::delete((int)$params['id'], $user['family_id']);
        }
        header('Location: ' . BASE_URL . '/settings/partage');
        exit;
    }
}
