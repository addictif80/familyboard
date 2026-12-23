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

class FamilyController extends SettingsBaseController
{
    public function updateFamily(array $params): void
    {
        $this->requireAdmin();
        $user = Session::user();
        $name = trim($_POST['family_name'] ?? '');
        $tz   = $_POST['timezone'] ?? '';
        if (!$tz || !in_array($tz, \DateTimeZone::listIdentifiers())) $tz = null;
        if ($name) Family::update($user['family_id'], $name, [
            'timezone'             => $tz,
            'weather_city'         => trim($_POST['weather_city']         ?? ''),
            'school_zone'          => trim($_POST['school_zone']          ?? ''),
            'caldav_sync_interval' => trim($_POST['caldav_sync_interval'] ?? ''),
            'dark_mode_type'       => trim($_POST['dark_mode_type']       ?? 'off'),
            'dark_mode_start'      => trim($_POST['dark_mode_start']      ?? ''),
            'dark_mode_end'        => trim($_POST['dark_mode_end']        ?? ''),
            'sender_address'       => trim($_POST['sender_address']       ?? ''),
            'sender_postal_city'   => trim($_POST['sender_postal_city']   ?? ''),
        ]);
        Session::flash('success', 'Famille mise à jour.');
        header('Location: ' . BASE_URL . '/settings/famille');
        exit;
    }

    public function regenerateCode(array $params): void
    {
        $this->requireAdmin();
        $user = Session::user();
        $code = Family::regenerateCode($user['family_id']);
        Session::flash('success', 'Nouveau code : ' . $code);
        header('Location: ' . BASE_URL . '/settings/famille');
        exit;
    }

    public function updateModules(array $params): void
    {
        $this->requireAdmin();
        $user    = Session::user();
        $all     = array_keys(\App\Models\Family::MODULES);
        $enabled = $_POST['modules'] ?? [];
        $disabled = array_values(array_diff($all, $enabled));
        Family::setDisabledModules($user['family_id'], $disabled);
        Session::flash('success', 'Modules mis à jour.');
        header('Location: ' . BASE_URL . '/settings/modules');
        exit;
    }

    public function updateHomeLocation(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            if ($user['role'] !== 'admin') {
                return ['success' => false, 'error' => 'Réservé à l\'administrateur de famille.'];
            }
            $data = $this->jsonInput();
            $lat = $data['lat'] ?? null;
            $lng = $data['lng'] ?? null;
            if ($lat === null || $lng === null) {
                return ['success' => false, 'error' => 'Position manquante.'];
            }
            \App\Core\Database::execute(
                'UPDATE families SET home_lat=?, home_lng=? WHERE id=?',
                [(float)$lat, (float)$lng, $user['family_id']]
            );
            return ['success' => true];
        });
    }

    public function clearHomeLocation(array $params): void
    {
        $this->requireAuth();
        $user = Session::user();
        if ($user['role'] === 'admin') {
            \App\Core\Database::execute(
                'UPDATE families SET home_lat=NULL, home_lng=NULL WHERE id=?',
                [$user['family_id']]
            );
        }
        header('Location: ' . BASE_URL . '/settings/famille');
        exit;
    }
}
