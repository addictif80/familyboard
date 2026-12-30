<?php
namespace App\Core;

/**
 * Garde appliquée par le routeur AVANT d'appeler un contrôleur : si la route appartient à un module (ModuleRoutes), l'utilisateur
 * connecté doit pouvoir l'utiliser (ModuleAccess). Les contrôleurs gardent leurs propres requireAuth() / requireModule() ; cette
 * garde garantit en plus qu'aucune route d'un module, API incluse, n'échappe au contrôle.
 */
final class ModuleGate
{
    public static function enforce(string $class, string $pattern): void
    {
        if (!Session::isLoggedIn()) return;                    // les contrôleurs répondent eux-mêmes aux visiteurs
        $slug = ModuleRoutes::moduleFor($class, $pattern);
        if ($slug === null) return;
        $user = Session::user();
        if (!$user) return;
        $reason = ModuleAccess::check($slug, $user);
        if ($reason !== null) ModuleAccess::deny($reason, $slug);
    }
}
