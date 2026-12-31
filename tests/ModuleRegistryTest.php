<?php
/**
 * Garde-fous du registre des entrées du menu (App\Core\ModuleRegistry), sans base de données :
 *  - structure : champs requis, slugs uniques, sections connues et toutes utilisées ;
 *  - chaque module référencé existe dans Family::MODULES ; chaque route est une vraie page (GET) de index.php ;
 *  - cohérence avec Family::QUICK_NAV_ROUTES (barre mobile, widget « Accès rapides ») : mêmes routes ;
 *  - visibilité : module désactivé, restriction du rôle ado, conditions particulières (garde partagée, coffre-fort, ...) ;
 *  - entrée active : préfixe à frontière de segment, plus long préfixe gagnant, BASE_URL ignoré.
 *
 * Usage : php tests/ModuleRegistryTest.php
 */
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});

use App\Core\ModuleRegistry as R;
use App\Models\Family;

$fail = 0;
$check = function (bool $ok, string $msg) use (&$fail) { if (!$ok) { echo "✗ $msg\n"; $fail++; } };

// ── Structure ──
$slugs = [];
$usedSections = [];
foreach (R::ITEMS as $i) {
    foreach (['slug', 'label', 'icon', 'section', 'module'] as $k) $check(array_key_exists($k, $i), ($i['slug'] ?? '?') . " : clé « $k » manquante");
    $check(isset($i['route']) xor isset($i['action']), "{$i['slug']} : route OU action (exactement une)");
    $check(!isset($slugs[$i['slug']]), "slug en double : {$i['slug']}");
    $slugs[$i['slug']] = true;
    if ($i['section'] !== null) {
        $check(isset(R::SECTIONS[$i['section']]), "{$i['slug']} : section inconnue « {$i['section']} »");
        $usedSections[$i['section']] = true;
    }
    if ($i['module'] !== null) $check(isset(Family::MODULES[$i['module']]), "{$i['slug']} : module « {$i['module']} » absent de Family::MODULES");
    if (isset($i['when'])) $check(in_array($i['when'], ['custody_access', 'vault_admin', 'vaultwarden', 'ai_ready', 'mail_ready'], true), "{$i['slug']} : condition « {$i['when']} » inconnue");
    if (isset($i['route'])) $check(str_starts_with($i['route'], '/'), "{$i['slug']} : route sans « / » initial");
}
foreach (array_keys(R::SECTIONS) as $s) $check(isset($usedSections[$s]), "section « $s » sans aucune entrée");

// ── Routes réelles ──
$src = file_get_contents(__DIR__ . '/../index.php');
preg_match_all('/\$router->get\(\'([^\']+)\'/', $src, $m);
$getRoutes = array_flip($m[1]);
foreach (R::ITEMS as $i) {
    foreach (array_merge([$i['route'] ?? null], $i['also'] ?? []) as $r) {
        if ($r !== null) $check(isset($getRoutes[$r]), "{$i['slug']} : la route « $r » n'est pas une page GET de index.php");
    }
}

// ── Cohérence avec la barre rapide ──
foreach (Family::QUICK_NAV_ROUTES as $slug => $route) {
    $item = R::find($slug);
    if ($item === null) { $check($slug === 'ai_assistant', "QUICK_NAV_ROUTES « $slug » absent du registre"); continue; }
    if (isset($item['route'])) $check($item['route'] === $route, "$slug : route du registre ({$item['route']}) ≠ QUICK_NAV_ROUTES ($route)");
}
foreach (array_keys(Family::MODULES) as $mod) {
    if (in_array($mod, ['sitter', 'kiosk'], true)) continue; // gérés par liens générés dans les réglages
    $found = false;
    foreach (R::ITEMS as $i) if ($i['module'] === $mod) $found = true;
    $check($found, "module « $mod » sans entrée de menu (ajoutez-le au registre ou à la liste d'exceptions)");
}

// ── Visibilité ──
$slugsOf = function (array $nav): array {
    $out = array_column($nav['top'], 'slug');
    foreach ($nav['sections'] as $s) $out = array_merge($out, array_column($s['items'], 'slug'));
    return $out;
};
$all = $slugsOf(R::navigation([], 'admin', ['custody_access' => true, 'vaultwarden' => true, 'ai_ready' => true, 'mail_ready' => true]));
$check(count($all) === count(R::ITEMS), 'admin avec tous les drapeaux : toutes les entrées visibles (' . count($all) . '/' . count(R::ITEMS) . ')');
$base = $slugsOf(R::navigation([], 'member', []));
$check(!in_array('coparent', $base, true) && !in_array('vault_passwords', $base, true) && !in_array('ai_assistant', $base, true), 'garde partagée / mots de passe / IA absents sans leur condition');
$check(!in_array('vault', $base, true), 'coffre-fort numérique réservé aux administrateurs famille');
$check(in_array('vault', $slugsOf(R::navigation([], 'admin', [])), true), 'coffre-fort visible pour un administrateur');
$check(in_array('coparent', $slugsOf(R::navigation([], 'member', ['custody_access' => true])), true), 'garde partagée visible avec un accès');
$ado = $slugsOf(R::navigation([], 'ado', ['custody_access' => true, 'vaultwarden' => true]));
foreach (Family::ADO_RESTRICTED_MODULES as $mod) {
    foreach (R::ITEMS as $i) if ($i['module'] === $mod) $check(!in_array($i['slug'], $ado, true), "ado : « {$i['slug']} » doit être masqué");
}
$check(in_array('tasks', $ado, true), 'ado : les modules non restreints restent visibles');
$off = $slugsOf(R::navigation(['tasks', 'wall'], 'member', []));
$check(!in_array('tasks', $off, true) && !in_array('wall', $off, true) && !in_array('messages', $off, true), 'module désactivé masqué (Messages privés dépendent du mur, comme avant)');
$nav = R::navigation(['albums', 'wishlist', 'polls', 'travels', 'projects'], 'member', []);
$check(!isset($nav['sections']['souvenirs']), 'une section sans entrée visible disparaît');
$check(array_keys(R::navigation([], 'admin', ['custody_access' => true])['sections']) === array_keys(R::SECTIONS), 'ordre des sections conservé');
$check(R::moduleEnabled(null, ['x'], 'ado') === true, 'entrée sans module : toujours disponible');

// ── Favoris / récents / barre du bas : pick() et flatten() ──
$navAll = R::navigation([], 'member', []);
$check(count(R::flatten($navAll)) === count($slugsOf($navAll)), 'flatten : toutes les entrées visibles, à plat');
$picked = array_column(R::pick($navAll, ['tasks', 'inconnu', 'calendar', 'tasks', 'ai_assistant', 'coparent']), 'slug');
$check($picked === ['tasks', 'calendar'], 'pick : ordre demandé, doublons / inconnus / boutons / entrées invisibles ignorés (' . implode(',', $picked) . ')');
$check(array_column(R::pick(R::navigation(['tasks'], 'member', []), ['tasks', 'calendar']), 'slug') === ['calendar'], 'pick : un module désactivé depuis disparaît des favoris');
// Arborescence : 6 univers de 4 à 18 entrées, chaque entrée dans exactement une section, rien hors section sauf l'accueil.
$sizes = [];
foreach (R::ITEMS as $i) if ($i['section'] !== null) $sizes[$i['section']] = ($sizes[$i['section']] ?? 0) + 1;
foreach ($sizes as $sec => $n) $check($n >= 4 && $n <= 18, "univers « $sec » : $n entrée(s) (4 à 18 attendues)");
$check(array_column(R::items(null), 'slug') === ['dashboard', 'family-wall', 'ai_assistant'], 'entrées hors section : accueil, écran mural, assistant');

// ── Actions rapides ──
$actionSlugs = [];
foreach (R::ACTIONS as $a) {
    foreach (['slug', 'label', 'icon', 'module', 'route', 'keywords'] as $k) $check(isset($a[$k]), "action " . ($a['slug'] ?? '?') . " : clé « $k » manquante");
    $check(!isset($actionSlugs[$a['slug']]), "action en double : {$a['slug']}");
    $actionSlugs[$a['slug']] = true;
    $check(isset(Family::MODULES[$a['module']]), "action {$a['slug']} : module « {$a['module']} » inconnu");
    $base = parse_url($a['route'], PHP_URL_PATH);
    $item = null;
    foreach (R::ITEMS as $i) if (($i['route'] ?? null) === $base) $item = $i;
    $check($item !== null && $item['module'] === $a['module'], "action {$a['slug']} : « $base » n'est pas la page du module {$a['module']}");
    $check(str_contains((string)parse_url($a['route'], PHP_URL_QUERY), 'new=1'), "action {$a['slug']} : la route doit porter ?new=1");
    // La page cible doit marquer son bouton d'ajout (data-quick-add), sinon ?new=1 n'ouvre rien.
    $tpl = __DIR__ . '/../templates/' . $a['module'] . '/index.php';
    $check(is_file($tpl) && str_contains(file_get_contents($tpl), 'data-quick-add'), "action {$a['slug']} : templates/{$a['module']}/index.php sans bouton data-quick-add");
}
$aSlugs = array_column(R::actions([], 'member'), 'slug');
$check(count($aSlugs) === count(R::ACTIONS), 'membre : toutes les actions visibles');
$check(!in_array('expense', array_column(R::actions([], 'ado'), 'slug'), true), 'ado : pas d\'action « dépense » (budget restreint)');
$check(!in_array('task', array_column(R::actions(['tasks'], 'member'), 'slug'), true), 'module désactivé : action masquée');

// ── Raccourcis clavier ──
$keys = [];
foreach (R::ITEMS as $i) {
    if (!isset($i['key'])) continue;
    $check(preg_match('/^[a-z]$/', $i['key']) === 1, "{$i['slug']} : raccourci « {$i['key']} » invalide");
    $check(!isset($keys[$i['key']]), "raccourci « {$i['key']} » en double ({$i['slug']})");
    $check($i['key'] !== 's', "raccourci « s » réservé aux paramètres ({$i['slug']})");
    $check(isset($i['route']), "{$i['slug']} : un raccourci exige une page");
    $keys[$i['key']] = true;
}
$sc = R::shortcuts(R::navigation(['calendar'], 'member', []));
$check(!in_array('c', array_column($sc, 0), true) && in_array('t', array_column($sc, 0), true), 'raccourci absent si le module est désactivé');

// ── Entrée active ──
$cases = [
    ['/', null, 'dashboard'], ['/wall', null, 'wall'], ['/family-wall', null, 'family-wall'], ['/family-wall/x', null, 'family-wall'],
    ['/vault', null, 'vault'], ['/vault-passwords', null, 'vault_passwords'], ['/vault-passwords/a/b', null, 'vault_passwords'],
    ['/messages/12', null, 'messages'], ['/annual-recap', null, 'annual_recap'], ['/albums/3', null, 'albums'],
    ['/stockx', null, null], ['/api/tasks', null, null], ['/comm-log', null, 'comm_log'], ['/coparent', null, 'coparent'],
    ['/familyboard/stock/', '/familyboard', 'stock'], ['/familyboard', '/familyboard', 'dashboard'], ['/familyboardx/stock', '/familyboard', null],
    ['/tasks?x=1', null, 'tasks'], ['/inconnu', null, null],
];
foreach ($cases as [$path, $base, $want]) {
    $got = R::activeSlug($path, $base ?? '');
    $check($got === $want, "activeSlug($path" . ($base ? ", $base" : '') . ') = ' . var_export($got, true) . ' (attendu ' . var_export($want, true) . ')');
}

printf("%d entrée(s) de menu, %d section(s), %d échec(s)\n", count(R::ITEMS), count(R::SECTIONS), $fail);
exit($fail ? 1 : 0);
