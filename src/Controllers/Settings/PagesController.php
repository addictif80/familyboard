<?php
namespace App\Controllers\Settings;

use App\Core\Session;
use App\Core\SettingsPageData;
use App\Core\SettingsPages;

/**
 * Affichage des paramètres client : page d'accueil « Paramètres » (liste des sections + recherche) et
 * pages /settings/<page> (voir App\Core\SettingsPages pour le registre, les rôles et les anciennes ancres).
 */
class PagesController extends SettingsBaseController
{
    public function hub(array $params): void
    {
        // Le co-parent (accès restreint) a aussi accès à ses paramètres de compte.
        $this->requireAuth(true);
        $user = Session::user();
        $groups = SettingsPages::visibleGroups($user);
        $searchIndex = SettingsPages::searchIndex($user);
        require BASE_PATH . '/templates/settings/hub.php';
    }

    public function page(array $params): void
    {
        $this->requireAuth(true);
        $user = Session::user();
        $page = SettingsPages::find((string)($params['page'] ?? ''));
        if ($page === null) {
            http_response_code(404);
            require BASE_PATH . '/templates/404.php';
            return;
        }
        if (!SettingsPages::canAccess($page, $user)) {
            // Page réservée à un autre rôle, ou fonction indisponible (ex. stockage non activé) : retour à l'accueil.
            Session::flash('error', 'Cette page n\'est pas disponible pour votre compte.');
            header('Location: ' . BASE_URL . '/settings');
            exit;
        }
        extract(SettingsPageData::forPage($page, $user), EXTR_SKIP);
        $settingsPage = $page;
        $settingsGroups = SettingsPages::visibleGroups($user);
        require BASE_PATH . '/templates/settings/page.php';
    }
}
