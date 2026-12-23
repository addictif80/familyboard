<?php
/**
 * Garde-fou des paramètres client : chaque route /settings* ou liée aux paramètres déclarée dans index.php pointe
 * vers une classe et une méthode publique qui existent, et chaque action publique d'un contrôleur
 * App\Controllers\Settings\* commence par requireAuth() ou requireAdmin() (aucune page ni action de paramètres sans connexion).
 * Sans base de données.
 *
 * Usage : php tests/SettingsRoutesTest.php
 */
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});

$src = file_get_contents(__DIR__ . '/../index.php');
preg_match_all('/\$router->(get|post)\(\'([^\']+)\',\s*\[\\\\App\\\\Controllers\\\\Settings\\\\(\w+)::class,\s*\'(\w+)\'\]\)/', $src, $routes, PREG_SET_ORDER);
$fail = 0;
foreach ($routes as [, $verb, $path, $class, $method]) {
    $fqcn = "App\\Controllers\\Settings\\$class";
    if (!class_exists($fqcn)) { echo "✗ $verb $path : classe $fqcn introuvable\n"; $fail++; continue; }
    if (!method_exists($fqcn, $method) || !(new ReflectionMethod($fqcn, $method))->isPublic()) { echo "✗ $verb $path : $fqcn::$method() absente ou non publique\n"; $fail++; }
}
if (count($routes) < 35) { echo "✗ moins de routes que prévu (" . count($routes) . ") : regex à revoir\n"; $fail++; }
if (str_contains($src, 'SettingsController::class')) { echo "✗ index.php référence encore l'ancien SettingsController\n"; $fail++; }

$guarded = 0;
foreach (glob(__DIR__ . '/../src/Controllers/Settings/*Controller.php') as $f) {
    $cls = 'App\\Controllers\\Settings\\' . basename($f, '.php');
    $rc = new ReflectionClass($cls);
    if ($rc->isAbstract()) continue;
    foreach ($rc->getMethods(ReflectionMethod::IS_PUBLIC) as $m) {
        if ($m->getDeclaringClass()->getName() !== $cls) continue;
        $body = implode('', array_slice(file($m->getFileName()), $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1));
        if (!str_contains($body, 'requireAuth(') && !str_contains($body, 'requireAdmin(')) { echo "✗ {$rc->getShortName()}::{$m->getName()}() n'appelle pas requireAuth()/requireAdmin()\n"; $fail++; }
        $guarded++;
    }
}
printf("%d route(s) de paramètres, %d action(s) protégée(s), %d échec(s)\n", count($routes), $guarded, $fail);
exit($fail ? 1 : 0);
