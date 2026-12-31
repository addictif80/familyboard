<?php
/**
 * Cohérence du contenu public : fiches « Comment ça marche » (landing + info-bulles) et guide d'utilisation (/aide).
 *  - chaque fiche ModuleGuide (sauf « global ») appartient à un univers de la landing ;
 *  - chaque module activable de la famille (Family::MODULES) a une fiche de landing ET un chapitre d'aide,
 *    sauf exceptions explicites ci-dessous ;
 *  - tous les chapitres listés dans le sommaire de l'aide existent, et tous les chapitres existants sont listés.
 * Usage : php tests/ModuleGuideTest.php
 */
define('BASE_PATH', dirname(__DIR__)); define('BASE_URL', ''); define('APP_NAME', 'FamilyBoard');
spl_autoload_register(function (string $c) {
    if (!str_starts_with($c, 'App\\')) return;
    $f = BASE_PATH . '/src/' . str_replace('\\', '/', substr($c, 4)) . '.php';
    if (is_file($f)) require $f;
});
use App\Core\{ModuleGuide, HelpGuide};
use App\Models\Family;

$fail = 0; $n = 0;
$ok = function (bool $c, string $m) use (&$fail, &$n) { $n++; if (!$c) { $fail++; echo "ÉCHEC : $m\n"; } };

$cats = ModuleGuide::byCategory();
$inCat = array_merge([], ...array_map('array_keys', array_values($cats)));
foreach (array_keys(ModuleGuide::all()) as $k) {
    if ($k !== 'global') $ok(in_array($k, $inCat, true), "fiche « $k » sans univers (ModuleGuide::CATEGORY_OF)");
}
foreach (ModuleGuide::all() as $k => $g) {
    $ok(!empty($g['title']) && !empty($g['tagline']) && count($g['points']) >= 3, "fiche « $k » incomplète (titre, accroche, 3 points minimum)");
}

// La landing et le menu de l'application utilisent les mêmes univers : mêmes clés, mêmes libellés, et chaque fiche est rangée dans
// l'univers où le menu place son module.
foreach (\App\Core\ModuleRegistry::SECTIONS as $sk => $label) {
    $ok(isset(ModuleGuide::CATEGORIES[$sk]) && ModuleGuide::CATEGORIES[$sk][1] === $label, "univers « $sk » absent ou libellé différent entre le menu et la landing");
}
$ok(array_keys(ModuleGuide::CATEGORIES) === array_merge(array_keys(\App\Core\ModuleRegistry::SECTIONS), ['ecrans']), 'univers de la landing : ordre du menu puis « ecrans »');
$guideToSlug = ['commlog' => 'comm_log', 'familywall' => 'family-wall', 'coparent' => 'coparent', 'annual_recap' => 'annual_recap'];
foreach (\App\Core\ModuleRegistry::ITEMS as $i) {
    if (empty($i['section'])) continue;
    $gk = array_search($i['slug'], $guideToSlug, true) ?: $i['slug'];
    if (ModuleGuide::get($gk) === null) continue;
    $ok(ModuleGuide::categoryOf($gk) === $i['section'], "fiche « $gk » : univers « " . ModuleGuide::categoryOf($gk) . " » sur la landing, « {$i['section']} » dans le menu");
}

// Module activable de la famille => clé de fiche de landing (quand elle diffère).
$guideKey = ['comm_log' => 'commlog', 'family-wall' => 'familywall', 'location' => 'location'];
$noLanding = [];            // modules sans fiche de landing volontairement
$noHelp = [];               // modules sans chapitre d'aide volontairement
foreach (array_keys(Family::MODULES) as $m) {
    $gk = $guideKey[$m] ?? $m;
    if (!in_array($m, $noLanding, true)) $ok(ModuleGuide::get($gk) !== null, "module « $m » sans fiche ModuleGuide (« $gk »)");
    if (!in_array($m, $noHelp, true)) $ok(HelpGuide::exists($m), "module « $m » sans chapitre d'aide templates/help/content/$m.php");
}

$listed = [];
foreach (HelpGuide::groups() as $g) foreach ($g['items'] as $slug) {
    $listed[] = $slug;
    $ok(HelpGuide::exists($slug), "chapitre « $slug » listé dans le sommaire mais sans fichier");
}
foreach (glob(BASE_PATH . '/templates/help/content/*.php') as $f) {
    $slug = basename($f, '.php');
    $ok(in_array($slug, $listed, true), "chapitre « $slug » existe mais n'est pas listé dans HelpGuide::groups()");
    $c = HelpGuide::load($slug);
    $ok(is_array($c) && !empty($c['summary']) && !empty($c['sections']), "chapitre « $slug » invalide (summary / sections)");
}
echo "$n vérification(s), $fail échec(s)\n";
exit($fail ? 1 : 0);
