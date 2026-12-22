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

class ProfileController extends SettingsBaseController
{
    public function updateProfile(array $params): void
    {
        $this->requireAuth(true);
        $user = Session::user();
        $name = trim($_POST['name'] ?? '');
        $color = $this->safeColor($_POST['color'] ?? null);
        $avatar = $this->uploadFamilyImage('avatar', 'avatar');
        // Un envoi d'avatar rejeté (format non supporté, fichier trop lourd…) ne doit pas passer
        // pour une mise à jour réussie — sans quoi rien ne prévient l'utilisateur que sa photo
        // n'a en réalité pas changé.
        $avatarError = $this->lastUploadError;

        $data = ['name' => $name ?: $user['name'], 'color' => $color];
        if ($avatar) {
            if ($user['avatar']) \App\Core\FileStore::deleteByRoute($user['avatar']);
            $data['avatar'] = $avatar;
        }
        // User::update() ignore un champ valant null (isset() sur $data) : une chaîne vide plutôt
        // que null permet de bien effacer le téléphone si le champ est vidé, pas seulement de le
        // renseigner.
        $data['phone'] = trim($_POST['phone'] ?? '');
        $birthday = trim($_POST['birthday'] ?? '');
        if ($birthday !== '') {
            $d = \DateTime::createFromFormat('Y-m-d', $birthday);
            $data['birthday'] = ($d && $d->format('Y-m-d') === $birthday && $d < new \DateTime()) ? $birthday : null;
        } else {
            $data['birthday'] = null;
        }
        User::update($user['id'], $data);

        if ($avatarError) {
            Session::flash('error', 'Profil mis à jour, mais la photo n\'a pas pu être changée : ' . $avatarError);
        } else {
            Session::flash('success', 'Profil mis à jour.');
        }
        header('Location: ' . BASE_URL . '/settings/profil');
        exit;
    }
}
