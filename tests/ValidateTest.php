<?php
/** Validation des saisies (App\Core\Validate) : règles pures et câblage des routes qui répondaient 500 sur un champ manquant. */
define('BASE_PATH', dirname(__DIR__));
spl_autoload_register(function ($c) { $f = BASE_PATH . '/src/' . str_replace(['App\\', '\\'], ['', '/'], $c) . '.php'; if (is_file($f)) require $f; });
use App\Core\Validate;
use App\Core\ValidationException;
$pass = 0; $fail = 0;
function check(string $l, bool $ok): void { global $pass, $fail; if ($ok) $pass++; else { $fail++; echo "ÉCHEC : $l\n"; } }
$thrown = function (array $data, array $rules): ?ValidationException { try { Validate::fields($data, $rules); return null; } catch (ValidationException $e) { return $e; } };

$ev = ['title' => ['Le titre', 'required'], 'start_datetime' => ['La date de début', 'required', 'datetime'], 'end_datetime' => ['La date de fin', 'required', 'datetime']];
check('événement complet accepté', $thrown(['title' => 'RDV', 'start_datetime' => '2026-12-31 10:00:00', 'end_datetime' => '2026-12-31 11:00:00'], $ev) === null);
check('format « T » sans secondes accepté', $thrown(['title' => 'RDV', 'start_datetime' => '2026-12-31T10:00', 'end_datetime' => '2026-12-31T11:00'], $ev) === null);
$e = $thrown(['title' => 'RDV', 'end_datetime' => '2026-12-31 11:00:00'], $ev);
check('début manquant : erreur 422 lisible', $e && $e->getCode() === 422 && $e->fields === ['start_datetime'] && str_contains($e->getMessage(), 'date de début'));
check('titre vide ou espaces : refusé', $thrown(['title' => '   ', 'start_datetime' => '2026-12-31 10:00', 'end_datetime' => '2026-12-31 11:00'], $ev)?->fields === ['title']);
check('date absurde refusée', $thrown(['title' => 'x', 'start_datetime' => 'demain', 'end_datetime' => '2026-12-31 11:00'], $ev)?->fields === ['start_datetime']);
check('plusieurs champs fautifs listés ensemble', ($thrown([], $ev)?->fields ?? []) === ['title', 'start_datetime', 'end_datetime']);

$cal = ['name' => ['Le nom', 'required'], 'url' => ['L\'adresse', 'required', 'url:http,https,webcal,webcals']];
check('URL https acceptée', $thrown(['name' => 'n', 'url' => 'https://exemple.test/cal.ics'], $cal) === null);
check('webcal accepté', $thrown(['name' => 'n', 'url' => 'webcal://exemple.test/cal.ics'], $cal) === null);
check('URL manquante : refusée', $thrown(['name' => 'n'], $cal)?->fields === ['url']);
foreach (['file:///etc/passwd', 'javascript:alert(1)', 'gopher://x/', 'pas une url', 'http://'] as $bad) check("URL refusée : $bad", $thrown(['name' => 'n', 'url' => $bad], $cal)?->fields === ['url']);

$tx = ['title' => ['Le libellé', 'required'], 'amount' => ['Le montant', 'required', 'number'], 'type' => ['Le type', 'required', 'in:income,expense'], 'date' => ['La date', 'required', 'date']];
check('dépense valide, virgule décimale', $thrown(['title' => 'Courses', 'amount' => '12,50', 'type' => 'expense', 'date' => '2026-12-31'], $tx) === null);
check('montant numérique accepté', $thrown(['title' => 'Courses', 'amount' => 12.5, 'type' => 'income', 'date' => '2026-12-31'], $tx) === null);
check('montant 0 accepté (pas « vide »)', $thrown(['title' => 'x', 'amount' => 0, 'type' => 'income', 'date' => '2026-12-31'], $tx) === null);
check('type absent refusé', $thrown(['title' => 'x', 'amount' => 1, 'date' => '2026-12-31'], $tx)?->fields === ['type']);
check('type inconnu refusé', $thrown(['title' => 'x', 'amount' => 1, 'type' => 'virement', 'date' => '2026-12-31'], $tx)?->fields === ['type']);
check('montant texte refusé', $thrown(['title' => 'x', 'amount' => 'beaucoup', 'type' => 'income', 'date' => '2026-12-31'], $tx)?->fields === ['amount']);
check('valeur non scalaire refusée', $thrown(['title' => ['a'], 'amount' => 1, 'type' => 'income', 'date' => '2026-12-31'], $tx)?->fields === ['title']);

// Câblage : chaque route concernée valide avant d'appeler le modèle, et json() répond 422.
$r = fn($f) => file_get_contents(BASE_PATH . '/' . $f);
$cal = $r('src/Controllers/CalendarController.php'); $bud = $r('src/Controllers/BudgetController.php'); $cop = $r('src/Controllers/CoparentController.php'); $base = $r('src/Controllers/BaseController.php');
check('json() : ValidationException → 422', (bool)preg_match('/catch \(\\\\App\\\\Core\\\\ValidationException.*?http_response_code\(422\)/s', $base));
check('calendrier : création et mise à jour validées', substr_count($cal, "'start_datetime' => ['La date de début'") === 2);
check('calendrier : CalDAV validé (schémas autorisés)', str_contains($cal, "'url:http,https,webcal,webcals'"));
check('co-parent : événement validé', str_contains($cop, "'start_datetime' => ['La date de début'"));
check('budget : transactions, objectifs, récurrents validés', substr_count($bud, "Validate::fields(") === 6);
echo "\n$pass vérification(s) réussie(s), $fail échec(s).\n";
exit($fail ? 1 : 0);
