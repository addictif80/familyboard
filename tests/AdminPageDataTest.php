<?php
/**
 * Garde-fou du chargement par page de /admin (voir App\Core\AdminPageData et AdminPages) :
 *  - toute page du registre a un template, des fournisseurs de données qui existent, un slug valide ;
 *  - toute variable fournie par un fournisseur (et pas assignée localement par le template) que le
 *    template utilise fait partie des fournisseurs déclarés pour CETTE page — sans ça, une page qui
 *    oublie un fournisseur n'échoue qu'à l'exécution (variable indéfinie) ;
 *  - tous les anciens liens ?tab=…&sub=… mènent à une page existante.
 * Analyse statique (aucune base de données requise).
 * Usage : php tests/AdminPageDataTest.php
 */

spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});
if (!defined('BASE_URL')) define('BASE_URL', '');

$root = __DIR__ . '/..';
$source = file_get_contents($root . '/src/Core/AdminPageData.php');
$providerKeys = [];
preg_match_all('/private function (\w+)\([^)]*\): array\s*\{(.*?)\n    \}\n/s', $source, $methods, PREG_SET_ORDER);
foreach ($methods as [, $name, $body]) {
    preg_match_all('/\'(\w+)\'\s*=>/', $body, $keys);
    $providerKeys[$name] = array_values(array_unique($keys[1]));
}
// Fournisseurs qui en réutilisent un autre.
$providerKeys['stripeKeys'] = array_merge($providerKeys['stripeKeys'], $providerKeys['stripePublic']);
$providerKeys['maintenance'] = array_merge($providerKeys['maintenance'], $providerKeys['ldapReports']);
$allKeys = array_unique(array_merge(...array_values($providerKeys)));

$fail = 0; $checked = 0; $seenTemplates = [];
$err = function (string $m) use (&$fail) { echo "✗ $m\n"; $fail++; };

foreach (\App\Core\AdminPages::sections() as $sKey => $section) {
    if (!preg_match('/^[a-z0-9-]+$/', $sKey)) $err("section $sKey : identifiant invalide");
    foreach ($section['pages'] as $slug => $page) {
        $id = "$sKey/$slug";
        if (!preg_match('/^[a-z0-9-]+$/', $slug)) $err("$id : slug invalide");
        foreach (['title', 'desc', 'template', 'data'] as $req) if (!isset($page[$req])) $err("$id : clé « $req » manquante");
        if (!in_array(\App\Core\AdminPages::permFor($page + ['section' => $sKey]), \App\Core\AdminAuth::PERMISSIONS, true)) $err("$id : permission inconnue");
        $tplFile = "$root/templates/admin/pages/{$page['template']}.php";
        if (!is_file($tplFile)) { $err("$id : template {$page['template']}.php introuvable"); continue; }
        $seenTemplates[$page['template']] = true;
        $available = ['provisioningPermanentlyFailed'];
        foreach ($page['data'] as $p) {
            if (!isset($providerKeys[$p])) { $err("$id : fournisseur « $p » inexistant"); continue; }
            $available = array_merge($available, $providerKeys[$p]);
        }
        // Le template + ses partiels directs (templates/admin/pages/<dir>/…, components/…).
        $tpl = file_get_contents($tplFile);
        if ($page['template'] === 'maintenance') {
            foreach (glob("$root/templates/admin/pages/maintenance/*.php") as $part) $tpl .= "\n" . file_get_contents($part);
        }
        preg_match_all('/\$(\w+)/', $tpl, $used);
        preg_match_all('/\$(\w+)\s*=[^=>]/', $tpl, $assigned);
        preg_match_all('/as\s+\$(\w+)(?:\s*=>\s*\$(\w+))?/', $tpl, $loop);
        preg_match_all('/\[((?:\s*\$\w+\s*,?)+)\]\s+as\b/', $tpl, $destr);
        $local = array_merge($assigned[1], $loop[1], array_filter($loop[2]));
        foreach ($destr[1] as $grp) { preg_match_all('/\$(\w+)/', $grp, $d); $local = array_merge($local, $d[1]); }
        foreach (array_unique($used[1]) as $var) {
            if (!in_array($var, $allKeys, true) || in_array($var, $local, true)) continue;
            if (!in_array($var, $available, true)) $err("$id : \$$var utilisée mais fournie par aucun fournisseur déclaré");
        }
        $checked++;
    }
}

// Anciennes URL.
$legacyTabs = ['dashboard','health','families','users','ldap-directory','deleted-accounts','subscriptions','referrals','disputes','storage','tickets','impersonation','ips','notifications','newsletter','smtp','email','history','announcements','modals','testimonials','namedays','highlights','links','legal','roadmap'];
foreach ($legacyTabs as $t) {
    $id = \App\Core\AdminPages::fromLegacy($t);
    if ($id === null || \App\Core\AdminPages::find($id) === null) $err("ancien onglet « $t » ne mène à aucune page");
}
foreach (['sub-reglages','sub-stripe','sub-plans','sub-families','sub-purges','sub-urssaf'] as $s) {
    if (\App\Core\AdminPages::find(\App\Core\AdminPages::fromLegacy('subscriptions', $s) ?? '') === null) $err("subscriptions&sub=$s : page introuvable");
}
foreach (['storage-reglages','storage-produits','storage-consommation','storage-rattrapage','storage-nextcloud-migration','storage-infra'] as $s) {
    if (\App\Core\AdminPages::find(\App\Core\AdminPages::fromLegacy('storage', $s) ?? '') === null) $err("storage&sub=$s : page introuvable");
}
if (\App\Core\AdminPages::translatePath('/admin?tab=users&msg=blocked') !== '/admin/clients/utilisateurs?msg=blocked') $err('translatePath(users) incorrect');
if (\App\Core\AdminPages::translatePath('/admin?tab=families&family=3') !== '/admin/clients/familles?family=3') $err('translatePath(families) incorrect');

// Templates orphelins (présents mais jamais référencés par le registre).
foreach (glob("$root/templates/admin/pages/*.php") as $f) {
    $n = basename($f, '.php');
    if (!isset($seenTemplates[$n])) $err("template pages/$n.php non référencé par le registre");
}

printf("%d page(s) vérifiée(s), %d échec(s)\n", $checked, $fail);
exit($fail ? 1 : 0);
