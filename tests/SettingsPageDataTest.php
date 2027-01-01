<?php
/**
 * Garde-fous des paramètres client (App\Core\SettingsPages / SettingsPageData), sans base de données :
 *  - chaque page du registre a un template, des fournisseurs de données qui existent, des rôles valides ;
 *  - chaque variable fournie par un fournisseur et utilisée par un template (hors variables locales) fait
 *    partie des fournisseurs déclarés pour CETTE page — sinon la page ne casse qu'à l'exécution ;
 *  - aucun template de page orphelin ; les anciennes ancres (#tab-…) mènent à une page existante ;
 *  - matrice de visibilité par rôle (le co-parent ne voit que son compte, un membre ne voit pas la facturation…).
 *
 * Usage : php tests/SettingsPageDataTest.php
 */
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});
if (!defined('BASE_URL')) define('BASE_URL', '');

use App\Core\SettingsPages;

$root = __DIR__ . '/..';
$source = file_get_contents($root . '/src/Core/SettingsPageData.php');
$providerKeys = [];
preg_match_all('/private function (\w+)\(\): array\s*\{(.*?)\n    \}\n/s', $source, $methods, PREG_SET_ORDER);
foreach ($methods as [, $name, $body]) {
    preg_match_all('/\'(\w+)\'\s*=>/', $body, $keys);
    $providerKeys[$name] = array_values(array_unique($keys[1]));
}
$baseVars = ['user', 'isCoparentSettings', 'settingsPage', 'settingsGroups'];
$allKeys = array_unique(array_merge(...array_values($providerKeys)));

$fail = 0; $checked = 0; $seen = [];
$err = function (string $m) use (&$fail) { echo "✗ $m\n"; $fail++; };
$validRoles = ['admin', 'member', 'ado', 'coparent'];

foreach (SettingsPages::groups() as $gKey => $g) {
    foreach ($g['pages'] as $id => $page) {
        if (!preg_match('/^[a-z0-9-]+$/', $id)) $err("$id : identifiant invalide");
        foreach (['title', 'icon', 'desc', 'keywords', 'template', 'data', 'roles'] as $req) if (!isset($page[$req])) $err("$id : clé « $req » manquante");
        if (array_diff($page['roles'], $validRoles) || !$page['roles']) $err("$id : rôles invalides");
        $tplFile = "$root/templates/settings/pages/{$page['template']}.php";
        if (!is_file($tplFile)) { $err("$id : template {$page['template']}.php introuvable"); continue; }
        $seen[$page['template']] = true;
        $available = $baseVars;
        foreach ($page['data'] as $p) {
            if (!isset($providerKeys[$p])) { $err("$id : fournisseur « $p » inexistant"); continue; }
            $available = array_merge($available, $providerKeys[$p]);
        }
        $tpl = file_get_contents($tplFile);
        preg_match_all('/\$(\w+)/', $tpl, $used);
        preg_match_all('/\$(\w+)\s*=[^=>]/', $tpl, $assigned);
        preg_match_all('/as\s+\$(\w+)(?:\s*=>\s*\$(\w+))?/', $tpl, $loop);
        preg_match_all('/\[((?:\s*\$\w+\s*,?)+)\]\s+as\b/', $tpl, $destr);
        preg_match_all('/fn\(([^)]*)\)/', $tpl, $arrow);
        $local = array_merge($assigned[1], $loop[1], array_filter($loop[2]));
        foreach ($destr[1] as $grp) { preg_match_all('/\$(\w+)/', $grp, $d); $local = array_merge($local, $d[1]); }
        foreach ($arrow[1] as $params) { preg_match_all('/\$(\w+)/', $params, $d); $local = array_merge($local, $d[1]); }
        foreach (array_unique($used[1]) as $var) {
            if (!in_array($var, $allKeys, true) || in_array($var, $local, true)) continue;
            if (!in_array($var, $available, true)) $err("$id : \$$var utilisée mais fournie par aucun fournisseur déclaré");
        }
        $checked++;
    }
}
foreach (glob("$root/templates/settings/pages/*.php") as $f) {
    if (!isset($seen[basename($f, '.php')])) $err('template pages/' . basename($f) . ' non référencé par le registre');
}

// Anciennes ancres.
foreach (SettingsPages::LEGACY_ANCHORS as $anchor => $target) {
    if (SettingsPages::find(explode('#', $target)[0]) === null) $err("ancre « $anchor » → page inconnue « $target »");
}
$t = [['/settings#tab-abonnement', '/settings/offre'], ['/settings?x=1#tab-stockage', '/settings/stockage?x=1'], ['/settings#pwa-install-section', '/settings/apparence#pwa-install-section'], ['/settings/profil', '/settings/profil'], ['/admin', '/admin']];
foreach ($t as [$in, $out]) if (SettingsPages::translatePath($in) !== $out) $err("translatePath($in) = " . SettingsPages::translatePath($in) . " (attendu $out)");

// Rôles : visibilité (hors dépendance base de données : la disponibilité du stockage est testée à part).
$visible = function (string $role): array {
    $out = [];
    foreach (SettingsPages::groups() as $g) foreach ($g['pages'] as $id => $p) if (in_array($role, $p['roles'], true)) $out[] = $id;
    return $out;
};
$expect = [
    'coparent' => ['profil', 'securite', 'notifications', 'apparence', 'donnees'],
    'admin'    => ['profil', 'securite', 'notifications', 'apparence', 'donnees', 'famille', 'membres', 'modules', 'partage', 'integrations', 'offre', 'stockage'],
    'member'   => ['profil', 'securite', 'notifications', 'apparence', 'donnees', 'membres', 'partage', 'stockage'],
    'ado'      => ['profil', 'securite', 'notifications', 'apparence', 'donnees', 'membres', 'partage', 'stockage'],
];
foreach ($expect as $role => $pages) {
    $got = $visible($role);
    if (array_diff($pages, $got) || array_diff($got, $pages)) $err("rôle $role : pages " . implode(',', $got) . ' (attendu ' . implode(',', $pages) . ')');
}

printf("%d page(s) de paramètres vérifiée(s), %d échec(s)\n", $checked, $fail);
exit($fail ? 1 : 0);
