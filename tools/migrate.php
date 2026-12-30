<?php
/**
 * Migrations SQL en ligne de commande (App\Core\Migrator).
 *
 *   php tools/migrate.php --status   état : appliqués, en attente, en échec (erreur, essais, prochain essai)   [défaut]
 *   php tools/migrate.php --list     ordre d'application de tous les scripts de database/
 *   php tools/migrate.php --run      applique les scripts en attente MAINTENANT (ignore le délai d'attente des scripts en échec)
 *
 * Sert aussi au déploiement : avec AUTO_MIGRATE=0 (variable d'environnement) ou define('AUTO_MIGRATE', false) dans config.local.php,
 * l'application n'applique plus rien à chaque requête ; lancez alors « php tools/migrate.php --run » à chaque mise à jour.
 * Code de sortie : 0 si tout est appliqué, 1 s'il reste des scripts en échec ou en attente.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Accès refusé : ce script ne peut être exécuté qu\'en ligne de commande.');
}

require dirname(__DIR__) . '/config/config.php';   // définit BASE_PATH et les accès à la base
require_once dirname(__DIR__) . '/vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});

$mode = $argv[1] ?? '--status';
if (!in_array($mode, ['--status', '--list', '--run'], true)) {
    fwrite(STDERR, "Usage : php tools/migrate.php [--status|--list|--run]\n");
    exit(2);
}

try {
    $migrator = App\Core\Database::migrator(BASE_PATH . '/database');
} catch (Throwable $e) {
    fwrite(STDERR, "Connexion à la base impossible : " . $e->getMessage() . "\n");
    exit(2);
}

if ($mode === '--list') {
    foreach ($migrator->orderedFiles() as $i => $f) printf("%3d  %s\n", $i + 1, $f);
    exit(0);
}

if ($mode === '--run') {
    $r = $migrator->run(true);
    if ($r['busy']) { echo "Une autre exécution est déjà en cours.\n"; exit(1); }
    foreach ($r['applied'] as $f) echo "appliquée : $f\n";
    foreach ($migrator->warnings as $w) echo "avertissement : $w\n";
    foreach ($r['failed'] as $f => $e) echo "ÉCHEC : $f\n    $e\n";
    echo count($r['applied']) . " appliquée(s), " . count($r['failed']) . " en échec.\n";
}

$s = $migrator->status();
echo "Migrations : {$s['applied']} / {$s['total']} appliquées";
echo $s['pending'] ? ', ' . count($s['pending']) . " en attente\n" : "\n";
foreach ($s['pending'] as $f) {
    $x = $s['failed'][$f] ?? null;
    echo "  - $f" . ($x ? "  [échec, {$x['attempts']} essai(s), prochain : " . ($x['next_retry_at'] ?? '?') . " UTC]\n      " . $x['error'] : '  [jamais tentée]') . "\n";
}
exit($s['pending'] ? 1 : 0);
