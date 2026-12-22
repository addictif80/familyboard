<?php
namespace App\Core;

use App\Models\Family;

/**
 * Registre unique des entrées du menu principal de l'espace connecté.
 *
 * Avant ce registre, templates/layout.php contenait 45 blocs <li> écrits à la main (icône, libellé, route,
 * condition de visibilité, test d'état actif par str_contains) : impossible à tester, à réordonner ou à
 * réutiliser pour la barre mobile, la recherche ou les favoris. Désormais :
 *   - le menu est produit par templates/partials/sidebar_nav.php à partir de ce tableau ;
 *   - l'entrée active est déterminée par correspondance de préfixe de route à frontière de segment
 *     (« /stock » n'active plus « /stockage-xyz », « /wall » n'active pas « /family-wall », etc.) ;
 *   - les gardes (module désactivé par la famille, restriction du rôle ado, conditions particulières)
 *     sont déclarées sur chaque entrée et testées (tests/ModuleRegistryTest.php).
 *
 * Champs d'une entrée :
 *   slug     identifiant stable (= clé de Family::MODULES quand l'entrée correspond à un module activable)
 *   label    libellé affiché dans le menu
 *   icon     emoji
 *   section  clé de SECTIONS, ou null pour une entrée hors section (en tête de menu)
 *   module   clé de Family::MODULES qui doit être activée pour la famille, ou null
 *   route    chemin (sans BASE_URL) ; absent pour une entrée qui est un bouton (champ « action »)
 *   exact    true : n'est active que sur cette route exacte (« / »)
 *   also     routes supplémentaires qui doivent activer l'entrée
 *   when     condition particulière : custody_access | vault_admin | vaultwarden | ai_ready
 *   badge    compteur affiché dans le menu : dm_unread
 */
final class ModuleRegistry
{
    /** Sections repliables du menu, dans l'ordre d'affichage : clé => libellé. */
    public const SECTIONS = [
        'quotidien'               => 'Quotidien',
        'souvenirs'               => 'Souvenirs & famille',
        'garde-partagee'          => 'Garde partagée',
        'finances'                => 'Finances',
        'sante-securite'          => 'Santé & sécurité',
        'juridique-administratif' => 'Juridique & administratif',
        'biens-deplacements'      => 'Biens & déplacements',
    ];

    public const ITEMS = [
        ['slug' => 'dashboard', 'label' => 'Tableau de bord', 'icon' => '🏠', 'section' => null, 'module' => null, 'route' => '/', 'exact' => true],
        ['slug' => 'family-wall', 'label' => 'Écran mural', 'icon' => '📺', 'section' => null, 'module' => 'family-wall', 'route' => '/family-wall'],
        ['slug' => 'ai_assistant', 'label' => 'Assistant IA', 'icon' => '🤖', 'section' => null, 'module' => 'ai_assistant', 'action' => 'toggleAiAssistantPanel()', 'when' => 'ai_ready'],
        ['slug' => 'wall', 'label' => 'Mur familial', 'icon' => '📸', 'section' => 'quotidien', 'module' => 'wall', 'route' => '/wall'],
        ['slug' => 'messages', 'label' => 'Messages privés', 'icon' => '✉️', 'section' => 'quotidien', 'module' => 'wall', 'route' => '/messages', 'badge' => 'dm_unread'],
        ['slug' => 'chat', 'label' => 'Chat familial', 'icon' => '💬', 'section' => 'quotidien', 'module' => 'chat', 'route' => '/chat'],
        ['slug' => 'calendar', 'label' => 'Calendrier', 'icon' => '📅', 'section' => 'quotidien', 'module' => 'calendar', 'route' => '/calendar'],
        ['slug' => 'tasks', 'label' => 'Tâches & Courses', 'icon' => '✅', 'section' => 'quotidien', 'module' => 'tasks', 'route' => '/tasks'],
        ['slug' => 'notes', 'label' => 'Notes', 'icon' => '🗒️', 'section' => 'quotidien', 'module' => 'notes', 'route' => '/notes'],
        ['slug' => 'contacts', 'label' => 'Répertoire', 'icon' => '📒', 'section' => 'quotidien', 'module' => 'contacts', 'route' => '/contacts'],
        ['slug' => 'meals', 'label' => 'Repas', 'icon' => '🍽️', 'section' => 'quotidien', 'module' => 'meals', 'route' => '/meals'],
        ['slug' => 'stock', 'label' => 'Stock frigo/congélo', 'icon' => '🧊', 'section' => 'quotidien', 'module' => 'stock', 'route' => '/stock'],
        ['slug' => 'links', 'label' => 'Portail de liens', 'icon' => '🔗', 'section' => 'quotidien', 'module' => 'links', 'route' => '/links'],
        ['slug' => 'albums', 'label' => 'Albums photo', 'icon' => '🖼️', 'section' => 'souvenirs', 'module' => 'albums', 'route' => '/albums'],
        ['slug' => 'annual_recap', 'label' => 'Récap annuel', 'icon' => '🎞️', 'section' => 'souvenirs', 'module' => 'albums', 'route' => '/annual-recap'],
        ['slug' => 'wishlist', 'label' => 'Liste de cadeaux', 'icon' => '🎁', 'section' => 'souvenirs', 'module' => 'wishlist', 'route' => '/wishlist'],
        ['slug' => 'polls', 'label' => 'Sondages', 'icon' => '🗳️', 'section' => 'souvenirs', 'module' => 'polls', 'route' => '/polls'],
        ['slug' => 'baby', 'label' => 'Bébé', 'icon' => '🍼', 'section' => 'souvenirs', 'module' => 'baby', 'route' => '/baby'],
        ['slug' => 'custody', 'label' => 'Garde alternée', 'icon' => '👶', 'section' => 'garde-partagee', 'module' => 'custody', 'route' => '/custody'],
        ['slug' => 'coparent', 'label' => 'Garde partagée', 'icon' => '🔒', 'section' => 'garde-partagee', 'module' => null, 'route' => '/coparent', 'when' => 'custody_access'],
        ['slug' => 'comm_log', 'label' => 'Journal parental', 'icon' => '📝', 'section' => 'garde-partagee', 'module' => 'comm_log', 'route' => '/comm-log'],
        ['slug' => 'budget', 'label' => 'Budget', 'icon' => '💰', 'section' => 'finances', 'module' => 'budget', 'route' => '/budget'],
        ['slug' => 'deals', 'label' => 'Bons plans', 'icon' => '🏷️', 'section' => 'finances', 'module' => 'deals', 'route' => '/deals'],
        ['slug' => 'additions', 'label' => 'Additions', 'icon' => '🧾', 'section' => 'finances', 'module' => 'additions', 'route' => '/additions'],
        ['slug' => 'loyalty_cards', 'label' => 'Cartes de fidélité', 'icon' => '💳', 'section' => 'finances', 'module' => 'loyalty_cards', 'route' => '/loyalty-cards'],
        ['slug' => 'health', 'label' => 'Santé', 'icon' => '🏥', 'section' => 'sante-securite', 'module' => 'health', 'route' => '/health'],
        ['slug' => 'medication', 'label' => 'Traitement médical', 'icon' => '💊', 'section' => 'sante-securite', 'module' => 'medication', 'route' => '/medication'],
        ['slug' => 'emergency', 'label' => 'Fiches urgence', 'icon' => '🚑', 'section' => 'sante-securite', 'module' => 'emergency', 'route' => '/emergency'],
        ['slug' => 'location', 'label' => 'Position', 'icon' => '📍', 'section' => 'sante-securite', 'module' => 'location', 'route' => '/location'],
        ['slug' => 'documents', 'label' => 'Documents', 'icon' => '🗂️', 'section' => 'juridique-administratif', 'module' => 'documents', 'route' => '/documents'],
        ['slug' => 'warranties', 'label' => 'Garanties', 'icon' => '🛡️', 'section' => 'juridique-administratif', 'module' => 'warranties', 'route' => '/warranties'],
        ['slug' => 'letters', 'label' => 'Courriers', 'icon' => '✉️', 'section' => 'juridique-administratif', 'module' => 'letters', 'route' => '/letters'],
        ['slug' => 'disputes', 'label' => 'Dossiers de litige', 'icon' => '⚖️', 'section' => 'juridique-administratif', 'module' => 'disputes', 'route' => '/disputes'],
        ['slug' => 'admin_procedures', 'label' => 'Démarches admin.', 'icon' => '🪪', 'section' => 'juridique-administratif', 'module' => 'admin_procedures', 'route' => '/admin-procedures'],
        ['slug' => 'vault', 'label' => 'Coffre-fort numérique', 'icon' => '🔐', 'section' => 'juridique-administratif', 'module' => 'vault', 'route' => '/vault', 'when' => 'vault_admin'],
        ['slug' => 'vault_passwords', 'label' => 'Gestionnaire de mots de passe', 'icon' => '🔑', 'section' => 'juridique-administratif', 'module' => null, 'route' => '/vault-passwords', 'when' => 'vaultwarden'],
        ['slug' => 'school', 'label' => 'Suivi scolaire', 'icon' => '🎓', 'section' => 'juridique-administratif', 'module' => 'school', 'route' => '/school'],
        ['slug' => 'employment', 'label' => 'Suivi salarié', 'icon' => '💼', 'section' => 'juridique-administratif', 'module' => 'employment', 'route' => '/employment'],
        ['slug' => 'nanny', 'label' => 'Suivi nounou', 'icon' => '🕒', 'section' => 'juridique-administratif', 'module' => 'nanny', 'route' => '/nanny'],
        ['slug' => 'leave', 'label' => 'Congés familiaux', 'icon' => '🏖️', 'section' => 'juridique-administratif', 'module' => 'leave', 'route' => '/leave'],
        ['slug' => 'vehicles', 'label' => 'Véhicules', 'icon' => '🚗', 'section' => 'biens-deplacements', 'module' => 'vehicles', 'route' => '/vehicles'],
        ['slug' => 'pets', 'label' => 'Animaux', 'icon' => '🐾', 'section' => 'biens-deplacements', 'module' => 'pets', 'route' => '/pets'],
        ['slug' => 'meters', 'label' => 'Compteurs', 'icon' => '📊', 'section' => 'biens-deplacements', 'module' => 'meters', 'route' => '/meters'],
        ['slug' => 'travels', 'label' => 'Voyages & réservations', 'icon' => '✈️', 'section' => 'biens-deplacements', 'module' => 'travels', 'route' => '/travels'],
        ['slug' => 'projects', 'label' => 'Projets', 'icon' => '📋', 'section' => 'biens-deplacements', 'module' => 'projects', 'route' => '/projects'],
    ];

    /** Entrées d'une section donnée (null = hors section), dans l'ordre du menu. */
    public static function items(?string $section = null): array
    {
        return array_values(array_filter(self::ITEMS, fn ($i) => $i['section'] === $section));
    }

    public static function find(string $slug): ?array
    {
        foreach (self::ITEMS as $i) {
            if ($i['slug'] === $slug) return $i;
        }
        return null;
    }

    /**
     * Le module est-il utilisable par cet utilisateur ? Même règle que l'ancien $_navEnabled de layout.php :
     * désactivé par la famille, ou restreint au rôle « ado » (Family::ADO_RESTRICTED_MODULES).
     */
    public static function moduleEnabled(?string $module, array $disabledModules, string $role): bool
    {
        if ($module === null) return true;
        if (in_array($module, $disabledModules, true)) return false;
        return !($role === 'ado' && in_array($module, Family::ADO_RESTRICTED_MODULES, true));
    }

    /**
     * Le menu à afficher pour cet utilisateur : ['top' => [entrées hors section], 'sections' => [clé => ['label', 'items']]].
     * Une section sans entrée visible n'apparaît pas (l'ancien menu répétait cette règle à la main, avec une
     * condition par section qu'il fallait tenir à jour à chaque ajout de module).
     *
     * $flags : custody_access (bool), vaultwarden (bool), ai_ready (bool).
     */
    public static function navigation(array $disabledModules, string $role, array $flags = []): array
    {
        $visible = function (array $i) use ($disabledModules, $role, $flags): bool {
            if (!self::moduleEnabled($i['module'], $disabledModules, $role)) return false;
            return match ($i['when'] ?? null) {
                null            => true,
                'custody_access' => !empty($flags['custody_access']),
                'vault_admin'    => $role === 'admin',
                'vaultwarden'    => !empty($flags['vaultwarden']),
                'ai_ready'       => !empty($flags['ai_ready']),
                default          => false,
            };
        };
        $nav = ['top' => [], 'sections' => []];
        foreach (self::ITEMS as $i) {
            if (!$visible($i)) continue;
            if ($i['section'] === null) {
                $nav['top'][] = $i;
            } else {
                $nav['sections'][$i['section']]['items'][] = $i;
            }
        }
        // Ordre et libellés des sections tels que déclarés dans SECTIONS.
        $ordered = [];
        foreach (self::SECTIONS as $key => $label) {
            if (!empty($nav['sections'][$key]['items'])) {
                $ordered[$key] = ['label' => $label, 'items' => $nav['sections'][$key]['items']];
            }
        }
        $nav['sections'] = $ordered;
        return $nav;
    }

    /** Chemin de la requête sans BASE_URL, sans barre finale : « /familyboard/stock/ » => « /stock ». */
    public static function normalizePath(string $path, string $baseUrl = ''): string
    {
        $path = parse_url($path, PHP_URL_PATH) ?: '/';
        if ($baseUrl !== '' && ($path === $baseUrl || str_starts_with($path, $baseUrl . '/'))) {
            $path = substr($path, strlen($baseUrl));
        }
        $path = '/' . trim($path, '/');
        return $path;
    }

    /**
     * Slug de l'entrée qui correspond au chemin courant : préfixe de route à frontière de segment, le plus long gagne
     * (« /vault-passwords » ne tombe donc pas sur « /vault », ni « /family-wall » sur « /wall »).
     */
    public static function activeSlug(string $path, string $baseUrl = ''): ?string
    {
        $path = self::normalizePath($path, $baseUrl);
        $best = null;
        $bestLen = -1;
        foreach (self::ITEMS as $i) {
            foreach (array_merge([$i['route'] ?? null], $i['also'] ?? []) as $route) {
                if ($route === null) continue;
                $hit = $route === '/'
                    ? $path === '/'
                    : ($path === $route || (empty($i['exact']) && str_starts_with($path, $route . '/')));
                if ($hit && strlen($route) > $bestLen) {
                    $best = $i['slug'];
                    $bestLen = strlen($route);
                }
            }
        }
        return $best;
    }
}
