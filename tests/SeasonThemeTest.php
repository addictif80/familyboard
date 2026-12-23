<?php
/**
 * Thèmes de saison (App\Core\SeasonTheme) : état en fichier, rendu des balises, cohérence avec
 * seasons.css / seasons.js (chaque thème a sa palette claire + sombre et sa config de décoration).
 * Usage : php tests/SeasonThemeTest.php
 */
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});
$tmp = sys_get_temp_dir() . '/fb-season-' . getmypid();
mkdir($tmp . '/storage', 0777, true);
define('BASE_PATH', $tmp);
define('ASSETS_URL', '/public');
define('APP_VERSION', 't');

use App\Core\SeasonTheme;
$fail = 0; $n = 0;
$ok = function (bool $c, string $m) use (&$fail, &$n) { $n++; if (!$c) { $fail++; echo "ÉCHEC : $m\n"; } };

$ok(SeasonTheme::current() === null, 'aucun thème par défaut');
$ok(SeasonTheme::htmlAttr() === '' && SeasonTheme::headTags() === '', 'rien à injecter sans thème');
$ok(SeasonTheme::logo('🏠') === '🏠', 'logo par défaut conservé');

SeasonTheme::set('halloween', 'tester');
$ok(SeasonTheme::current() === 'halloween', 'thème activé');
$ok(SeasonTheme::htmlAttr() === ' data-season="halloween"', 'attribut html');
$ok(str_contains(SeasonTheme::headTags(), 'seasons.css') && str_contains(SeasonTheme::headTags(), 'seasons.js'), 'balises head');
$ok(SeasonTheme::logo('🏠') === '🎃', 'emoji de logo du thème');

$threw = false;
try { SeasonTheme::set('inconnu', 'x'); } catch (\InvalidArgumentException) { $threw = true; }
$ok($threw && SeasonTheme::current() === 'halloween', 'thème inconnu refusé sans effacer l\'actif');

file_put_contents($tmp . '/storage/season-theme.json', json_encode(['theme' => 'plop']));
$ref = new ReflectionProperty(SeasonTheme::class, 'cache'); $ref->setValue(null, null);
$ok(SeasonTheme::current() === null, 'fichier avec thème invalide ignoré');

SeasonTheme::set('christmas', 'tester'); SeasonTheme::set(null, 'tester');
$ok(SeasonTheme::current() === null && !is_file($tmp . '/storage/season-theme.json'), 'désactivation');

$css = file_get_contents(__DIR__ . '/../public/css/seasons.css');
$js = file_get_contents(__DIR__ . '/../public/js/seasons.js');
foreach (SeasonTheme::THEMES as $k => $_) {
    $ok(str_contains($css, ":root[data-season=\"$k\"] {"), "palette claire de $k");
    $ok(str_contains($css, ":root[data-season=\"$k\"][data-theme=\"dark\"] {"), "palette sombre de $k");
    $ok(preg_match('/\b' . $k . ':\s*\{/', $js) === 1, "décoration JS de $k");
}
array_map('unlink', glob($tmp . '/storage/*')); rmdir($tmp . '/storage'); rmdir($tmp);
echo "$n vérification(s), $fail échec(s)\n";
exit($fail ? 1 : 0);
