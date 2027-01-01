<?php
/**
 * Choix des modules à l'accueil (App\Core\ModuleChoice) : décision pure + câblage. Aucune base requise.
 * Lancer : php tests/ModuleChoiceTest.php
 */
define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/src/Core/ModuleRegistry.php';
require BASE_PATH . '/src/Core/ModuleChoice.php';
spl_autoload_register(function ($c) { $f = BASE_PATH . '/src/' . str_replace(['App\\', '\\'], ['', '/'], $c) . '.php'; if (is_file($f)) require $f; });

use App\Core\ModuleChoice;
use App\Models\Family;

$pass = 0; $fail = 0;
function check(string $label, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; } else { $fail++; echo "ÉCHEC : $label\n"; } }

$all = array_keys(Family::MODULES);
$free = ['calendar', 'tasks', 'wall', 'chat', 'contacts'];

// Offre gratuite : coché = actif, non coché = désactivé ; le reste (hors offre) n'est pas touché.
$off = ModuleChoice::disabledAfterChoice(['calendar', 'tasks'], $free, [], $all);
check('non cochés de l\'offre désactivés', !array_diff(['wall', 'chat', 'contacts'], $off));
check('cochés restent actifs', !array_intersect(['calendar', 'tasks'], $off));
check('hors offre non désactivé s\'il était actif (disponible au passage Premium)', !in_array('budget', $off, true));
$off = ModuleChoice::disabledAfterChoice(['calendar'], $free, ['budget'], $all);
check('hors offre déjà désactivé le reste', in_array('budget', $off, true));

// Le navigateur ne décide pas : un module hors offre coché est ignoré (pas de contournement), les inconnus et non-chaînes aussi.
$off = ModuleChoice::disabledAfterChoice(['budget', 'vault', 'inconnu', 7, ['x']], $free, ['budget'], $all);
check('module hors offre coché : état inchangé (reste désactivé)', in_array('budget', $off, true));
check('module hors offre coché : pas activé par le choix', in_array('vault', $off, true) === false);
check('tous les modules de l\'offre désactivés si rien coché', !array_diff($free, ModuleChoice::disabledAfterChoice([], $free, [], $all)));

// Premium : tout est choisissable, la liste désactivée est exactement le complément.
$off = ModuleChoice::disabledAfterChoice(['calendar', 'budget'], $all, [], $all);
check('premium : complément exact', count($off) === count($all) - 2 && !in_array('budget', $off, true));
check('aucun doublon', count($off) === count(array_unique($off)));

// Chaque module a une description et une famille de menu connue.
foreach ($all as $slug) {
    check("description pour $slug", isset(ModuleChoice::DESCRIPTIONS[$slug]) && strlen(ModuleChoice::DESCRIPTIONS[$slug]) > 15);
    check("famille de menu pour $slug", isset(ModuleChoice::sections()[ModuleChoice::sectionOf($slug)]));
}
check('pas de description orpheline', !array_diff(array_keys(ModuleChoice::DESCRIPTIONS), $all));
foreach (ModuleChoice::PROFILES as $k => $p) check("sélection « $k » : modules connus", !array_diff($p['modules'], $all));

// Câblage (statique) : route protégée, jeton CSRF, filtrage côté serveur, étapes suivantes liées aux modules actifs.
$idx = file_get_contents(BASE_PATH . '/index.php');
check('route GET /onboarding/modules', str_contains($idx, "'/onboarding/modules', [OnboardingController::class, 'modules']"));
check('route POST /onboarding/modules', str_contains($idx, "post('/onboarding/modules'"));
$ctl = file_get_contents(BASE_PATH . '/src/Controllers/OnboardingController.php');
check('saveModules vérifie le jeton', (bool)preg_match('/function saveModules.*?Csrf::verify\(\)/s', $ctl));
check('saveModules passe par ModuleChoice::apply', str_contains($ctl, 'ModuleChoice::apply'));
check('étapes liées aux modules actifs', str_contains($ctl, '$schoolOn') && str_contains($ctl, '$budgetOn'));
$tpl = file_get_contents(BASE_PATH . '/templates/onboarding/modules.php');
check('formulaire avec jeton', str_contains($tpl, 'Csrf::field()'));

echo "\n$pass vérification(s) réussie(s), $fail échec(s).\n";
exit($fail ? 1 : 0);
