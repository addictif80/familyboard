<?php
namespace App\Controllers;

use App\Core\NavPreferences;
use App\Core\Session;

/** Préférences du menu principal : favoris (étoile) et sections repliées, mémorisés par utilisateur. */
class NavController extends BaseController
{
    /** POST /api/nav/favorites {"slugs": ["calendar", ...]} : liste complète et ordonnée. */
    public function saveFavorites(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $slugs = $this->jsonInput()['slugs'] ?? null;
            if (!is_array($slugs)) return ['success' => false, 'error' => 'Liste de favoris invalide.'];
            return ['success' => true, 'favorites' => NavPreferences::saveFavorites((int)Session::user()['id'], $slugs)];
        });
    }

    /** POST /api/nav/collapsed {"collapsed": ["finances", ...]} : liste complète des sections repliées. */
    public function saveCollapsed(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $keys = $this->jsonInput()['collapsed'] ?? null;
            if (!is_array($keys)) return ['success' => false, 'error' => 'Liste de sections invalide.'];
            return ['success' => true, 'collapsed' => NavPreferences::saveCollapsed((int)Session::user()['id'], $keys)];
        });
    }

    /** POST /api/nav/shortcuts {"enabled": true|false} : raccourcis clavier à une touche. */
    public function saveShortcuts(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $enabled = $this->jsonInput()['enabled'] ?? null;
            if (!is_bool($enabled)) return ['success' => false, 'error' => 'Valeur invalide.'];
            NavPreferences::saveShortcuts((int)Session::user()['id'], $enabled);
            return ['success' => true, 'enabled' => $enabled];
        });
    }
}
