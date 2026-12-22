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

class StorageController extends SettingsBaseController
{
    /**
     * Connecte l'espace de stockage personnel du membre : obtient un mot de passe d'application
     * Nextcloud en s'authentifiant avec son identité réelle (voir
     * NextcloudService::mintAppPassword()), pour que les modules Documents/Albums/Calendrier/
     * Contacts agissent désormais avec SON compte plutôt qu'avec le compte admin partagé.
     * Redemande le mot de passe FamilyBoard courant (jamais stocké en clair au-delà de cet appel)
     * plutôt que de réutiliser une éventuelle session déjà ouverte, pour rester fiable même
     * longtemps après la connexion initiale.
     */
    public function connectNextcloudStorage(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $password = (string)($this->jsonInput()['password'] ?? '');
            if (!$password) return ['success' => false, 'error' => 'Mot de passe requis.'];

            $fresh = User::findById((int)$user['id']);
            if (!$fresh || !password_verify($password, $fresh['password'])) {
                return ['success' => false, 'error' => 'Mot de passe incorrect.'];
            }
            if (!$fresh['ldap_username']) {
                return ['success' => false, 'error' => "Votre espace de stockage n'est pas encore prêt — réessayez dans quelques minutes."];
            }

            $error = null;
            $appPassword = \App\Core\NextcloudService::mintAppPassword($fresh['ldap_username'], $password, $error);
            if (!$appPassword) {
                return ['success' => false, 'error' => $error ?: 'Connexion à Nextcloud refusée.'];
            }
            User::setNextcloudAppPassword((int)$user['id'], $appPassword);
            return ['success' => true];
        });
    }
}
