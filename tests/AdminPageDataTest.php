<?php
/**
 * Garde-fou du chargement par onglet de /admin (voir App\Core\AdminPageData) : pour chaque
 * template templates/admin/tabs/<tab>.php, toute variable fournie par un fournisseur de données
 * (et pas assignée localement par le template) doit faire partie des fournisseurs déclarés pour
 * cet onglet dans AdminPageData::PROVIDERS. Sans ça, un onglet qui oublie un fournisseur n'échoue
 * qu'à l'exécution (variable indéfinie) sur la page concernée.
 *
 * Analyse statique (aucune base de données requise).
 * Usage : php tests/AdminPageDataTest.php
 */

spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});

$source = file_get_contents(__DIR__ . '/../src/Core/AdminPageData.php');
// Clés retournées par chaque fournisseur : toute clé 'nom' => dans le corps de la méthode.
$providerKeys = [];
preg_match_all('/private function (\w+)\([^)]*\): array\s*\{(.*?)\n    \}\n/s', $source, $methods, PREG_SET_ORDER);
foreach ($methods as [, $name, $body]) {
    preg_match_all('/\'(\w+)\'\s*=>/', $body, $keys);
    $providerKeys[$name] = array_values(array_unique($keys[1]));
}
// Fournisseurs qui en appellent un autre (stripeKeys → stripePublic).
$providerKeys['stripeKeys'] = array_merge($providerKeys['stripeKeys'], $providerKeys['stripePublic']);
$allKeys = array_unique(array_merge(...array_values($providerKeys)));

$fail = 0;
$checked = 0;
foreach (glob(__DIR__ . '/../templates/admin/tabs/*.php') as $file) {
    $tab = basename($file, '.php');
    $tpl = file_get_contents($file);
    $declared = \App\Core\AdminPageData::PROVIDERS[$tab] ?? null;
    if ($declared === null) {
        if ($tab !== 'impersonation') { echo "✗ onglet $tab : absent de AdminPageData::PROVIDERS\n"; $fail++; }
        $declared = [];
    }
    $available = ['provisioningPermanentlyFailed'];
    foreach ($declared as $p) {
        if (!isset($providerKeys[$p])) { echo "✗ onglet $tab : fournisseur $p inexistant\n"; $fail++; continue; }
        $available = array_merge($available, $providerKeys[$p]);
    }
    preg_match_all('/\$(\w+)/', $tpl, $used);
    preg_match_all('/\$(\w+)\s*=[^=>]/', $tpl, $assigned);
    preg_match_all('/as\s+\$(\w+)(?:\s*=>\s*\$(\w+))?/', $tpl, $loop);
    $local = array_merge($assigned[1], $loop[1], array_filter($loop[2]));
    foreach (array_unique($used[1]) as $var) {
        if (!in_array($var, $allKeys, true) || in_array($var, $local, true)) continue;
        if (!in_array($var, $available, true)) {
            echo "✗ onglet $tab : \$$var utilisée mais fournie par aucun fournisseur déclaré\n"; $fail++;
        }
    }
    $checked++;
}
printf("%d onglet(s) vérifié(s), %d échec(s)\n", $checked, $fail);
exit($fail ? 1 : 0);
