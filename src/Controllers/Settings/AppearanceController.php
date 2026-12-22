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

class AppearanceController extends SettingsBaseController
{
    /** Barre de navigation rapide (mobile/PWA) — préférence personnelle, pas un réglage
     *  d'administrateur familial : n'importe quel membre/admin choisit la sienne. */
    public function updateQuickNav(array $params): void
    {
        $this->requireAuth();
        $user = Session::user();
        $valid = array_keys(\App\Models\Family::MODULES);
        $selected = array_slice((array)($_POST['quick_nav'] ?? []), 0, 3);
        $slugs = array_values(array_intersect($selected, $valid));
        User::updateQuickNav((int)$user['id'], $slugs ?: null);
        Session::flash('success', 'Barre rapide mise à jour.');
        header('Location: ' . BASE_URL . '/settings/apparence');
        exit;
    }

    /** Thème du compte (auto / clair / sombre) : le même sur tous les appareils, en plus du choix local du navigateur. */
    public function setTheme(array $params): void
    {
        $this->requireAuth(true);
        $this->json(function () {
            $theme = (string)($this->jsonInput()['theme'] ?? '');
            if (!in_array($theme, ['auto', 'light', 'dark'], true)) return ['success' => false, 'error' => 'Thème inconnu.'];
            \App\Core\Database::execute('UPDATE users SET theme = ? WHERE id = ?', [$theme, (int)Session::user()['id']]);
            return ['success' => true];
        });
    }
}
