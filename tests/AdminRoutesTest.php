<?php
/**
 * Garde-fou de la refonte de /admin : chaque route déclarée dans index.php (/admin*) doit
 * pointer vers une classe et une méthode publique qui existent. Évite qu'un déplacement de
 * méthode entre contrôleurs ne laisse une route cassée jusqu'au premier clic.
 * Même convention que les autres tests (pas de framework) : code de sortie non nul en cas d'échec.
 *
 * Usage : php tests/AdminRoutesTest.php
 */

spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});

$src = file_get_contents(__DIR__ . '/../index.php');
// Alias "use App\Controllers\X;" → classe pleinement qualifiée.
preg_match_all('/^use (App\\\\Controllers\\\\(\w+));/m', $src, $uses, PREG_SET_ORDER);
$alias = [];
foreach ($uses as $u) $alias[$u[2]] = $u[1];

preg_match_all('/\$router->(get|post)\(\'(\/admin[^\']*)\',\s*\[\\\\?([\w\\\\]+)::class,\s*\'(\w+)\'\]\)/', $src, $routes, PREG_SET_ORDER);
$fail = 0;
foreach ($routes as [, $verb, $path, $class, $method]) {
    $fqcn = str_contains($class, '\\') ? $class : ($alias[$class] ?? $class);
    if (!class_exists($fqcn)) { echo "✗ $verb $path : classe $fqcn introuvable\n"; $fail++; continue; }
    if (!method_exists($fqcn, $method) || !(new ReflectionMethod($fqcn, $method))->isPublic()) {
        echo "✗ $verb $path : $fqcn::$method() absente ou non publique\n"; $fail++;
    }
}
// Garde de sécurité : toute action publique d'un contrôleur /admin appelle requireSuperAdmin() (session,
// permission, CSRF, audit) — sauf le parcours de connexion, qui s'authentifie lui-même.
$open = ['AdminController' => ['showLogin', 'login', 'showTwoFactor', 'verifyTwoFactor', 'logout']];
$classes = array_map(fn($f) => 'App\\Controllers\\Admin\\' . basename($f, '.php'), glob(__DIR__ . '/../src/Controllers/Admin/*Controller.php'));
$classes[] = 'App\\Controllers\\AdminController';
$guarded = 0;
foreach ($classes as $cls) {
    $rc = new ReflectionClass($cls);
    foreach ($rc->getMethods(ReflectionMethod::IS_PUBLIC) as $m) {
        if ($m->getDeclaringClass()->getName() !== $cls) continue;
        if (in_array($m->getName(), $open[$rc->getShortName()] ?? [], true)) continue;
        $body = implode('', array_slice(file($m->getFileName()), $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1));
        if (!str_contains($body, 'requireSuperAdmin(')) { echo "✗ {$rc->getShortName()}::{$m->getName()}() n'appelle pas requireSuperAdmin()\n"; $fail++; }
        $guarded++;
    }
}
printf("%d action(s) de contrôleur vérifiée(s) pour requireSuperAdmin()\n", $guarded);
printf("%d route(s) /admin vérifiée(s), %d échec(s)\n", count($routes), $fail);
if (count($routes) < 100) { echo "✗ moins de routes que prévu : regex à revoir\n"; $fail++; }
exit($fail ? 1 : 0);
