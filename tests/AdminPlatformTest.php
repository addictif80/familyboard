<?php
/**
 * Plateforme de /admin : suivi des tâches de cron (isolement des erreurs, états), mode maintenance
 * (fichier d'état, expiration, routes toujours ouvertes), résumés d'opérations de maintenance,
 * vérification de configuration, centre de connectivité. Base de données requise.
 *
 * Usage : php tests/AdminPlatformTest.php
 */

require __DIR__ . '/../config/config.php';
require __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});

use App\Core\ConfigCheck;
use App\Core\CronJobs;
use App\Core\Database;
use App\Core\IntegrationChecks;
use App\Core\MaintenanceMode;
use App\Core\OperationRuns;

Database::autoMigrate(__DIR__ . '/../database');
$fail = 0;
$check = function (bool $ok, string $msg) use (&$fail) { if (!$ok) { echo "✗ $msg\n"; $fail++; } };

// ── CronJobs : une tâche en échec n'arrête pas les suivantes et est enregistrée ──
$key = 'test_job_' . bin2hex(random_bytes(3));
CronJobs::run($key, function () { throw new \RuntimeException('boom'); });
CronJobs::run($key . '_b', fn() => 'résumé ok');
CronJobs::run($key . '_skip', fn() => false);
$rows = Database::fetchAll('SELECT job_key, status, error, summary FROM cron_job_runs WHERE job_key LIKE ?', [$key . '%']);
$by = array_column($rows, null, 'job_key');
$check(isset($by[$key]) && $by[$key]['status'] === 'error' && str_contains($by[$key]['error'], 'boom'), 'cron : erreur non enregistrée');
$check(isset($by[$key . '_b']) && $by[$key . '_b']['status'] === 'ok' && $by[$key . '_b']['summary'] === 'résumé ok', 'cron : succès/résumé non enregistré');
$check(!isset($by[$key . '_skip']), 'cron : une tâche ignorée (false) est enregistrée');
Database::execute('DELETE FROM cron_job_runs WHERE job_key LIKE ?', [$key . '%']);
$ov = CronJobs::overview();
$check(count($ov) === count(CronJobs::JOBS), 'cron : aperçu incomplet');
foreach ($ov as $j) $check(in_array($j['state'], ['ok', 'late', 'error', 'never'], true), "cron : état invalide pour {$j['key']}");

// ── Mode maintenance ──
$flag = BASE_PATH . '/storage/maintenance.json';
if (is_file($flag)) {
    echo "(mode maintenance déjà actif sur cette machine : test ignoré pour ne pas l'écraser)\n";
} else {
    try {
        $check(MaintenanceMode::state() === null, 'maintenance : état initial non nul');
        MaintenanceMode::enable('Retour à 14 h', null, 'tester');
        $s = MaintenanceMode::state();
        $check($s !== null && $s['message'] === 'Retour à 14 h' && $s['by'] === 'tester', 'maintenance : état non relu');
        $_SESSION = [];
        $path = fn(string $p) => $_SERVER['REQUEST_URI'] = $p;
        // « / » pour un visiteur non connecté est la page d'accueil publique : elle reste visible volontairement (voir
        // MaintenanceMode::blocksCurrentRequest()) ; pour un utilisateur connecté, « / » est son tableau de bord : bloqué.
        foreach (['/', '/admin/login', '/admin/pilotage/tableau-de-bord', '/public/css/app.css', '/stripe/webhook', '/sw.js'] as $open) {
            $path($open); $check(MaintenanceMode::blocksCurrentRequest() === false, "maintenance : $open devrait rester ouvert (visiteur)");
        }
        foreach (['/login', '/calendar', '/api/events', '/administration'] as $closed) {
            $path($closed); $check(MaintenanceMode::blocksCurrentRequest() === true, "maintenance : $closed devrait être bloqué");
        }
        $_SESSION = ['user_id' => 1];
        $path('/'); $check(MaintenanceMode::blocksCurrentRequest() === true, 'maintenance : « / » (tableau de bord) devrait être bloqué pour un utilisateur connecté');
        $_SESSION = [];
        MaintenanceMode::disable();
        $path('/login'); $check(MaintenanceMode::blocksCurrentRequest() === false, 'maintenance : encore bloqué après désactivation');
        // Fin prévue dépassée : levée automatique.
        MaintenanceMode::enable('x', gmdate('Y-m-d H:i:s', time() - 5), 'tester');
        $check(MaintenanceMode::state() === null && !is_file($flag), 'maintenance : fin prévue dépassée non levée');
    } finally {
        MaintenanceMode::disable();
    }
}

// ── Résumé des opérations de maintenance ──
[$sum, $err] = OperationRuns::summarize(['apply' => false, 'stats' => ['registered' => 12, 'failed' => 2, 'bytes' => 100], 'over_quota' => [['family_id' => 1]]]);
$check(str_contains($sum, 'registered : 12') && $err === true, 'opérations : résumé / détection d\'erreurs');
[$sum, $err] = OperationRuns::summarize(['count' => 5, 'errors' => []]);
$check($err === false && str_contains($sum, 'count : 5'), 'opérations : rapport sans erreur');

// ── Vérification de configuration ──
$rows = ConfigCheck::run();
$check(count($rows) >= 15, 'config : trop peu de contrôles');
foreach ($rows as $r) {
    $check(in_array($r['status'], [ConfigCheck::OK, ConfigCheck::WARN, ConfigCheck::FAIL], true) && $r['label'] !== '' && $r['detail'] !== '', "config : ligne invalide « {$r['label']} »");
}

// ── Centre de connectivité : rien de configuré → rien à tester ; statut cohérent ──
$status = IntegrationChecks::status();
$check(count($status) === count(IntegrationChecks::definitions()), 'connectivité : statuts incomplets');
foreach ($status as $s) {
    $check(in_array($s['state'], ['ok', 'stale', 'fail', 'untested', 'off'], true), "connectivité : état invalide {$s['key']}");
    $check(!($s['state'] === 'off' && $s['configured']), "connectivité : {$s['key']} configurée mais « off »");
}
$check(IntegrationChecks::runOne('inconnue', 'test')['ok'] === false, 'connectivité : intégration inconnue acceptée');
Database::execute("DELETE FROM integration_checks WHERE check_key = 'inconnue'");

printf("Plateforme admin : %d échec(s)\n", $fail);
exit($fail ? 1 : 0);
