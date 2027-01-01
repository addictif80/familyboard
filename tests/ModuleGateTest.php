<?php
/**
 * Garde de module (App\Core\ModuleAccess, ModuleRoutes, ModuleGate) : aucune route d'un module n'échappe au contrôle.
 *
 * Défaut constaté : seule la page principale de chaque module appelait requireModule() ; une famille en offre gratuite, un module
 * désactivé ou un compte « ado » atteignaient les modules Premium / interdits en appelant directement leur API JSON (budget,
 * documents, position, journal parental…). Ce test verrouille la correction par analyse statique des routes de index.php :
 *   1. tout contrôleur routé est classé (CONTROLLER_MODULE ou UNGATED, avec raison) : un nouveau module ne peut plus être
 *      livré sans garde ;
 *   2. les routes à jeton / de partage ne sont jamais gardées ; les contrôleurs Admin\ et Settings\ non plus (leurs propres gardes) ;
 *   3. la garde suit le menu : la page d'une entrée de ModuleRegistry est protégée par le MÊME module que celui qui la grise ;
 *   4. la décision (désactivé / ado / hors offre / abonnement illisible) ;
 *   5. le routeur appelle bien la garde.
 * Sans base de données. Le comportement réel (HTTP, comptes gratuit / premium / ado) est vérifié par tests/e2e/module_gate.js.
 *
 * Usage : php tests/ModuleGateTest.php
 */
$root = dirname(__DIR__);
define('BASE_PATH', $root);
define('BASE_URL', '');
spl_autoload_register(function (string $class) use ($root) {
    if (str_starts_with($class, 'App\\')) { $f = $root . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php'; if (is_file($f)) require $f; }
});
use App\Core\ModuleAccess;
use App\Core\ModuleRegistry;
use App\Core\ModuleRoutes;
use App\Models\Family;

$fail = 0; $pass = 0;
$check = function (bool $ok, string $msg) use (&$fail, &$pass) { if ($ok) { $pass++; } else { echo "✗ $msg\n"; $fail++; } };

// ── Routes de index.php ──
$idx = (string)file_get_contents($root . '/index.php');
preg_match_all('/^use\s+App\\\\Controllers\\\\([A-Za-z\\\\]+)(?:\s+as\s+(\w+))?;/m', $idx, $uses, PREG_SET_ORDER);
$alias = [];
foreach ($uses as $m) { $short = $m[2] ?? substr(strrchr('\\' . $m[1], '\\'), 1); $alias[$short] = 'App\\Controllers\\' . $m[1]; }
preg_match_all("/\\\$router->(get|post|put|delete)\('([^']+)',\s*\[([\\\\A-Za-z]+)::class,\s*'(\w+)'\]/", $idx, $rm, PREG_SET_ORDER);
$routes = [];   // [verbe, motif, classe complète, méthode]
foreach ($rm as [, $verb, $path, $cls, $method]) $routes[] = [$verb, $path, $alias[$cls] ?? ltrim($cls, '\\'), $method];
$check(count($routes) > 600, 'routes de index.php lues (' . count($routes) . ')');

// ── 1. Classement exhaustif ──
$classes = array_values(array_unique(array_column($routes, 2)));
$gatedNs = fn (string $c) => str_starts_with($c, 'App\\Controllers\\Admin\\') || str_starts_with($c, 'App\\Controllers\\Settings\\');
$unclassified = [];
foreach ($classes as $c) {
    if ($gatedNs($c)) continue;
    $short = substr(strrchr('\\' . $c, '\\'), 1);
    $inA = isset(ModuleRoutes::CONTROLLER_MODULE[$short]); $inB = isset(ModuleRoutes::UNGATED[$short]);
    if (!$inA && !$inB) $unclassified[] = $short;
    $check(!($inA && $inB), "$short est classé deux fois (module ET non gardé)");
}
$check(!$unclassified, 'contrôleurs routés non classés dans ModuleRoutes (à déclarer : module protecteur ou UNGATED avec raison) : ' . implode(', ', $unclassified));
$known = array_map(fn ($c) => substr(strrchr('\\' . $c, '\\'), 1), $classes);
$stale = array_filter(array_merge(array_keys(ModuleRoutes::CONTROLLER_MODULE), array_keys(ModuleRoutes::UNGATED)), fn ($k) => !in_array($k, $known, true));
$check(!$stale, 'entrées de ModuleRoutes sans contrôleur routé (à retirer) : ' . implode(', ', $stale));
foreach (ModuleRoutes::UNGATED as $k => $reason) $check(strlen(trim($reason)) >= 8, "UNGATED[$k] : la raison doit être renseignée");
foreach (ModuleRoutes::CONTROLLER_MODULE as $k => $slug) $check(isset(Family::MODULES[$slug]), "$k => « $slug » n'est pas un module de Family::MODULES");

// ── 2. Routes à jeton, espaces Admin / Settings ──
$cm = fn (string $short, string $pattern) => ModuleRoutes::moduleFor('App\\Controllers\\' . $short, $pattern);
$check($cm('BudgetController', '/api/budget/data') === 'budget', '/api/budget/data est protégée par « budget » (route d\'API, pas seulement la page)');
$check($cm('BudgetController', '/api/budget/transaction/:id/delete') === 'budget', 'route d\'API avec paramètre protégée');
$check($cm('AlbumController', '/album/:token') === null, 'album partagé par jeton : jamais gardé');
$check($cm('TaskController', '/share/list/:token/toggle/:taskId') === null, 'liste partagée : jamais gardée');
$check($cm('KioskController', '/kiosk/:token/data') === null, 'kiosque par jeton : jamais gardé');
$check($cm('EmergencyController', '/emergency/public/:token') === null, 'fiche d\'urgence publique : jamais gardée');
$check($cm('KioskController', '/api/kiosk/links') === 'kiosk', 'gestion des liens de kiosque : gardée');
$check($cm('CoparentController', '/api/coparent/documents') === null, 'espace co-parent : non gardé par le module de SA famille');
$check(ModuleRoutes::moduleFor('App\\Controllers\\Admin\\BillingController', '/admin/facturation') === null, 'espace Admin : non géré par ModuleGate');
$check(ModuleRoutes::moduleFor('App\\Controllers\\Settings\\FamilyController', '/settings/modules') === null, 'espace Settings : non géré par ModuleGate');
$check($cm('SubscriptionController', '/abonnement') === null, 'l\'abonnement reste accessible hors offre');

// Couverture : toutes les routes (hors jeton / Admin / Settings) d'un contrôleur de module sont gardées
$gated = 0; $holes = [];
foreach ($routes as [$verb, $path, $cls, $method]) {
    $short = substr(strrchr('\\' . $cls, '\\'), 1);
    if (!isset(ModuleRoutes::CONTROLLER_MODULE[$short]) || preg_match(ModuleRoutes::PUBLIC_PATTERN, $path)) continue;
    if (ModuleRoutes::moduleFor($cls, $path) === null) $holes[] = "$verb $path"; else $gated++;
}
$check(!$holes && $gated > 300, "toutes les routes d'un module sont gardées ($gated routes gardées)" . ($holes ? ' ; non gardées : ' . implode(', ', array_slice($holes, 0, 5)) : ''));

// ── 3. La garde suit le menu ──
$byPath = [];
foreach ($routes as [$verb, $path, $cls]) if ($verb === 'get') $byPath[$path] = $cls;
$compared = 0;
foreach (ModuleRegistry::ITEMS as $item) {
    if (empty($item['route']) || $item['module'] === null) continue;
    $cls = $byPath[$item['route']] ?? null;
    if ($cls === null) { $check(false, "{$item['slug']} : route {$item['route']} introuvable dans index.php"); continue; }
    $check(ModuleRoutes::moduleFor($cls, $item['route']) === $item['module'], "{$item['slug']} : la page {$item['route']} doit être protégée par « {$item['module']} » comme dans le menu (obtenu " . (ModuleRoutes::moduleFor($cls, $item['route']) ?? 'aucun') . ')');
    $compared++;
}
$check($compared >= 35, "pages du menu comparées à leur garde ($compared)");

// ── 4. Décision ──
$ev = fn (string $slug, array $dis, string $role, ?bool $ent) => ModuleAccess::evaluate($slug, $dis, $role, $ent);
$check($ev('budget', [], 'admin', true) === null, 'module activé, dans l\'offre : autorisé');
$check($ev('budget', ['budget'], 'admin', true) === ModuleAccess::DISABLED, 'module désactivé par la famille : refusé');
$check($ev('budget', [], 'ado', true) === ModuleAccess::ADO, 'budget pour un compte ado : refusé (module réservé aux adultes)');
$check($ev('calendar', [], 'ado', true) === null, 'calendrier pour un compte ado : autorisé');
$check($ev('budget', [], 'member', false) === ModuleAccess::LOCKED, 'hors offre gratuite : refusé (402)');
$check($ev('budget', [], 'member', null) === ModuleAccess::UNAVAILABLE, 'abonnement illisible : refusé (fermé), pas ouvert');
$check($ev('budget', ['budget'], 'ado', false) === ModuleAccess::DISABLED, 'désactivé prime sur le reste');

// ── 5. Câblage ──
$router = (string)file_get_contents($root . '/src/Core/Router.php');
$check(str_contains($router, 'ModuleGate::enforce($class, $pattern)') && substr_count($router, '$this->call(') >= 2, 'le routeur appelle ModuleGate::enforce avant chaque contrôleur');
$base = (string)file_get_contents($root . '/src/Controllers/BaseController.php');
$check(str_contains($base, 'ModuleAccess::check($slug, $user)'), 'requireModule() utilise la même règle (ModuleAccess)');

echo "Garde de module : $pass vérification(s) réussie(s), $fail échec(s)\n";
exit($fail ? 1 : 0);
