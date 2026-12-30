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
 *   when     condition particulière : custody_access | vault_admin | vaultwarden | ai_ready | mail_ready (messagerie configurée)
 *   badge    compteur affiché dans le menu : dm_unread | mail_unread
 *   key      lettre du raccourci clavier « g puis lettre » (voir shortcuts())
 */
final class ModuleRegistry
{
    /** Sections repliables du menu, dans l'ordre d'affichage : clé => libellé. */
    public const SECTIONS = [
        'quotidien'      => 'Au quotidien',
        'echanges'       => 'Échanges',
        'souvenirs'      => 'Souvenirs & projets',
        'argent'         => 'Argent & papiers',
        'sante-securite' => 'Santé & sécurité',
        'maison-enfants' => 'Maison & enfants',
        'garde-partagee' => 'Garde partagée',
        'demarches'      => 'Démarches & litiges',
    ];

    public const ITEMS = [
        ['slug' => 'dashboard', 'label' => 'Tableau de bord', 'icon' => '🏠', 'section' => null, 'module' => null, 'route' => '/', 'exact' => true, 'key' => 'h'],
        ['slug' => 'family-wall', 'label' => 'Écran mural', 'icon' => '📺', 'section' => null, 'module' => 'family-wall', 'route' => '/family-wall'],
        ['slug' => 'ai_assistant', 'label' => 'Assistant IA', 'icon' => '🤖', 'section' => null, 'module' => 'ai_assistant', 'action' => 'toggleAiAssistantPanel()', 'when' => 'ai_ready'],
        ['slug' => 'calendar', 'label' => 'Calendrier', 'icon' => '📅', 'section' => 'quotidien', 'module' => 'calendar', 'route' => '/calendar', 'key' => 'c'],
        ['slug' => 'tasks', 'label' => 'Tâches & Courses', 'icon' => '✅', 'section' => 'quotidien', 'module' => 'tasks', 'route' => '/tasks', 'key' => 't'],
        ['slug' => 'meals', 'label' => 'Repas', 'icon' => '🍽️', 'section' => 'quotidien', 'module' => 'meals', 'route' => '/meals', 'key' => 'r'],
        ['slug' => 'stock', 'label' => 'Stock frigo/congélo', 'icon' => '🧊', 'section' => 'quotidien', 'module' => 'stock', 'route' => '/stock', 'key' => 'k'],
        ['slug' => 'notes', 'label' => 'Notes', 'icon' => '🗒️', 'section' => 'quotidien', 'module' => 'notes', 'route' => '/notes', 'key' => 'n'],
        ['slug' => 'wall', 'label' => 'Mur familial', 'icon' => '📸', 'section' => 'echanges', 'module' => 'wall', 'route' => '/wall', 'key' => 'w'],
        ['slug' => 'messages', 'label' => 'Messages privés', 'icon' => '✉️', 'section' => 'echanges', 'module' => 'wall', 'route' => '/messages', 'badge' => 'dm_unread', 'key' => 'm'],
        ['slug' => 'mail', 'label' => 'Messagerie', 'icon' => '📬', 'section' => 'echanges', 'module' => 'mail', 'route' => '/messagerie', 'when' => 'mail_ready', 'badge' => 'mail_unread'],
        ['slug' => 'chat', 'label' => 'Chat familial', 'icon' => '💬', 'section' => 'echanges', 'module' => 'chat', 'route' => '/chat'],
        ['slug' => 'contacts', 'label' => 'Répertoire', 'icon' => '📒', 'section' => 'echanges', 'module' => 'contacts', 'route' => '/contacts', 'key' => 'o'],
        ['slug' => 'links', 'label' => 'Portail de liens', 'icon' => '🔗', 'section' => 'echanges', 'module' => 'links', 'route' => '/links'],
        ['slug' => 'albums', 'label' => 'Albums photo', 'icon' => '🖼️', 'section' => 'souvenirs', 'module' => 'albums', 'route' => '/albums', 'key' => 'a'],
        ['slug' => 'annual_recap', 'label' => 'Récap annuel', 'icon' => '🎞️', 'section' => 'souvenirs', 'module' => 'albums', 'route' => '/annual-recap'],
        ['slug' => 'wishlist', 'label' => 'Liste de cadeaux', 'icon' => '🎁', 'section' => 'souvenirs', 'module' => 'wishlist', 'route' => '/wishlist'],
        ['slug' => 'polls', 'label' => 'Sondages', 'icon' => '🗳️', 'section' => 'souvenirs', 'module' => 'polls', 'route' => '/polls'],
        ['slug' => 'travels', 'label' => 'Voyages & réservations', 'icon' => '✈️', 'section' => 'souvenirs', 'module' => 'travels', 'route' => '/travels'],
        ['slug' => 'projects', 'label' => 'Projets', 'icon' => '📋', 'section' => 'souvenirs', 'module' => 'projects', 'route' => '/projects', 'key' => 'p'],
        ['slug' => 'budget', 'label' => 'Budget', 'icon' => '💰', 'section' => 'argent', 'module' => 'budget', 'route' => '/budget', 'key' => 'b'],
        ['slug' => 'deals', 'label' => 'Bons plans', 'icon' => '🏷️', 'section' => 'argent', 'module' => 'deals', 'route' => '/deals'],
        ['slug' => 'additions', 'label' => 'Additions', 'icon' => '🧾', 'section' => 'argent', 'module' => 'additions', 'route' => '/additions'],
        ['slug' => 'loyalty_cards', 'label' => 'Cartes de fidélité', 'icon' => '💳', 'section' => 'argent', 'module' => 'loyalty_cards', 'route' => '/loyalty-cards'],
        ['slug' => 'documents', 'label' => 'Documents', 'icon' => '🗂️', 'section' => 'argent', 'module' => 'documents', 'route' => '/documents', 'key' => 'd'],
        ['slug' => 'warranties', 'label' => 'Garanties', 'icon' => '🛡️', 'section' => 'argent', 'module' => 'warranties', 'route' => '/warranties'],
        ['slug' => 'letters', 'label' => 'Courriers', 'icon' => '✉️', 'section' => 'argent', 'module' => 'letters', 'route' => '/letters'],
        ['slug' => 'vault', 'label' => 'Coffre-fort numérique', 'icon' => '🔐', 'section' => 'argent', 'module' => 'vault', 'route' => '/vault', 'when' => 'vault_admin'],
        ['slug' => 'vault_passwords', 'label' => 'Gestionnaire de mots de passe', 'icon' => '🔑', 'section' => 'argent', 'module' => null, 'route' => '/vault-passwords', 'when' => 'vaultwarden'],
        ['slug' => 'health', 'label' => 'Santé', 'icon' => '🏥', 'section' => 'sante-securite', 'module' => 'health', 'route' => '/health'],
        ['slug' => 'medication', 'label' => 'Traitement médical', 'icon' => '💊', 'section' => 'sante-securite', 'module' => 'medication', 'route' => '/medication'],
        ['slug' => 'emergency', 'label' => 'Fiches urgence', 'icon' => '🚑', 'section' => 'sante-securite', 'module' => 'emergency', 'route' => '/emergency'],
        ['slug' => 'location', 'label' => 'Position', 'icon' => '📍', 'section' => 'sante-securite', 'module' => 'location', 'route' => '/location'],
        ['slug' => 'baby', 'label' => 'Bébé', 'icon' => '🍼', 'section' => 'maison-enfants', 'module' => 'baby', 'route' => '/baby'],
        ['slug' => 'pets', 'label' => 'Animaux', 'icon' => '🐾', 'section' => 'maison-enfants', 'module' => 'pets', 'route' => '/pets'],
        ['slug' => 'vehicles', 'label' => 'Véhicules', 'icon' => '🚗', 'section' => 'maison-enfants', 'module' => 'vehicles', 'route' => '/vehicles'],
        ['slug' => 'meters', 'label' => 'Compteurs', 'icon' => '📊', 'section' => 'maison-enfants', 'module' => 'meters', 'route' => '/meters'],
        ['slug' => 'school', 'label' => 'Suivi scolaire', 'icon' => '🎓', 'section' => 'maison-enfants', 'module' => 'school', 'route' => '/school'],
        ['slug' => 'nanny', 'label' => 'Suivi nounou', 'icon' => '🕒', 'section' => 'maison-enfants', 'module' => 'nanny', 'route' => '/nanny'],
        ['slug' => 'leave', 'label' => 'Congés familiaux', 'icon' => '🏖️', 'section' => 'maison-enfants', 'module' => 'leave', 'route' => '/leave'],
        ['slug' => 'custody', 'label' => 'Garde alternée', 'icon' => '👶', 'section' => 'garde-partagee', 'module' => 'custody', 'route' => '/custody'],
        ['slug' => 'coparent', 'label' => 'Garde partagée', 'icon' => '🔒', 'section' => 'garde-partagee', 'module' => null, 'route' => '/coparent', 'when' => 'custody_access'],
        ['slug' => 'comm_log', 'label' => 'Journal parental', 'icon' => '📝', 'section' => 'garde-partagee', 'module' => 'comm_log', 'route' => '/comm-log'],
        ['slug' => 'disputes', 'label' => 'Dossiers de litige', 'icon' => '⚖️', 'section' => 'demarches', 'module' => 'disputes', 'route' => '/disputes'],
        ['slug' => 'admin_procedures', 'label' => 'Démarches admin.', 'icon' => '🪪', 'section' => 'demarches', 'module' => 'admin_procedures', 'route' => '/admin-procedures'],
        ['slug' => 'employment', 'label' => 'Suivi salarié', 'icon' => '💼', 'section' => 'demarches', 'module' => 'employment', 'route' => '/employment'],
    ];

    /**
     * Actions rapides : bouton « + Créer » de la barre du haut, palette Ctrl K, raccourci « n ». Chacune ouvre la page du
     * module avec ?new=1 ; app.js clique alors sur le bouton marqué data-quick-add de la page (voir templates/<module>/).
     *   slug, label, icon, module (doit être activé et permis au rôle), route (sans BASE_URL), keywords (recherche)
     */
    public const ACTIONS = [
        ['slug' => 'task',     'label' => 'Ajouter une tâche',         'icon' => '✅', 'module' => 'tasks',     'route' => '/tasks?new=1',     'keywords' => 'tache todo liste courses'],
        ['slug' => 'event',    'label' => 'Nouvel événement',          'icon' => '📅', 'module' => 'calendar',  'route' => '/calendar?new=1',  'keywords' => 'evenement rendez-vous rdv agenda calendrier'],
        ['slug' => 'note',     'label' => 'Nouvelle note',             'icon' => '🗒️', 'module' => 'notes',     'route' => '/notes?new=1',     'keywords' => 'memo texte'],
        ['slug' => 'expense',  'label' => 'Ajouter une dépense',       'icon' => '💰', 'module' => 'budget',    'route' => '/budget?new=1',    'keywords' => 'depense recette transaction argent budget'],
        ['slug' => 'contact',  'label' => 'Nouveau contact',           'icon' => '📒', 'module' => 'contacts',  'route' => '/contacts?new=1',  'keywords' => 'repertoire personne telephone'],
        ['slug' => 'document', 'label' => 'Ajouter un document',       'icon' => '🗂️', 'module' => 'documents', 'route' => '/documents?new=1', 'keywords' => 'fichier papier scan'],
        ['slug' => 'recipe',   'label' => 'Nouvelle recette',          'icon' => '🍽️', 'module' => 'meals',     'route' => '/meals?new=1',     'keywords' => 'repas cuisine'],
        ['slug' => 'wish',     'label' => 'Ajouter un souhait',        'icon' => '🎁', 'module' => 'wishlist',  'route' => '/wishlist?new=1',  'keywords' => 'cadeau liste envie'],
        ['slug' => 'stock',    'label' => 'Ajouter un article au stock', 'icon' => '🧊', 'module' => 'stock',   'route' => '/stock?new=1',     'keywords' => 'frigo congelo produit'],
    ];

    /** Actions rapides utilisables par cet utilisateur (module actif, rôle non restreint). */
    public static function actions(array $disabledModules, string $role): array
    {
        return array_values(array_filter(
            self::ACTIONS,
            fn ($a) => self::moduleEnabled($a['module'], $disabledModules, $role)
        ));
    }

    /**
     * Raccourcis « g puis lettre » des entrées visibles : [[lettre, libellé, route], ...]. Le raccourci n'existe que si
     * l'entrée est visible pour l'utilisateur (module désactivé : pas de raccourci).
     */
    public static function shortcuts(array $nav): array
    {
        $out = [];
        foreach (self::flatten($nav) as $i) {
            if (isset($i['key'], $i['route'])) $out[] = [$i['key'], $i['label'], $i['route']];
        }
        return $out;
    }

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
     * $flags : custody_access (bool), vaultwarden (bool), ai_ready (bool), mail_ready (bool),
     *           locked_modules (string[] optionnel) — modules premium non inclus dans l'offre de cette
     *           famille (voir FamilySubscription::isEntitled()) : l'entrée reste visible (jamais masquée
     *           par cette liste, contrairement à moduleEnabled()) mais est marquée 'locked' => true, pour
     *           qu'elle s'affiche grisée avec un cadenas et mène vers /abonnement plutôt que sa page.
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
                'mail_ready'     => !empty($flags['mail_ready']),
                default          => false,
            };
        };
        $lockedModules = $flags['locked_modules'] ?? [];
        $nav = ['top' => [], 'sections' => []];
        foreach (self::ITEMS as $i) {
            if (!$visible($i)) continue;
            if ($i['module'] !== null && in_array($i['module'], $lockedModules, true)) {
                $i['locked'] = true;
            }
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

    /** Toutes les entrées visibles d'un menu produit par navigation(), à plat, dans l'ordre d'affichage. */
    public static function flatten(array $nav): array
    {
        $out = $nav['top'];
        foreach ($nav['sections'] as $section) {
            foreach ($section['items'] as $item) $out[] = $item;
        }
        return $out;
    }

    /**
     * Les entrées visibles (et ayant une page : pas l'Assistant IA, qui est un bouton) correspondant à ces slugs,
     * dans l'ordre demandé. Sert aux favoris, aux récents et à la barre du bas sur mobile : un slug qui n'existe pas,
     * ou qui n'est pas visible pour l'utilisateur (module désactivé depuis, rôle…), est simplement ignoré.
     */
    public static function pick(array $nav, array $slugs): array
    {
        $bySlug = [];
        foreach (self::flatten($nav) as $item) {
            if (isset($item['route'])) $bySlug[$item['slug']] = $item;
        }
        $out = [];
        foreach ($slugs as $slug) {
            if (isset($bySlug[$slug]) && !isset($out[$slug])) $out[$slug] = $bySlug[$slug];
        }
        return array_values($out);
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
