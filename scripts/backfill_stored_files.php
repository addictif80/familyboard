<?php
/**
 * Enveloppe CLI autour de App\Core\StorageBackfill (logique partagée avec le déclenchement
 * depuis le panneau admin, voir AdminController::runStorageBackfill — aucun accès SSH requis
 * pour exécuter ce rattrapage, seulement pratique pour qui préfère la ligne de commande).
 *
 * Usage :
 *   php scripts/backfill_stored_files.php            # simulation (rien n'est modifié)
 *   php scripts/backfill_stored_files.php --apply     # applique réellement
 *   php scripts/backfill_stored_files.php --apply --limit=20   # applique sur les 20 premiers fichiers seulement (lot de contrôle)
 *
 * Procédure complète et retour arrière : docs/MIGRATION_UPLOADS.md (manifeste lu par scripts/rollback_uploads_migration.php).
 */

require __DIR__ . '/../config/config.php';
require __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(function (string $class) {
    $prefix = 'App\\';
    $baseDir = __DIR__ . '/../src/';
    if (!str_starts_with($class, $prefix)) return;
    $relative = substr($class, strlen($prefix));
    $file = $baseDir . str_replace('\\', '/', $relative) . '.php';
    if (file_exists($file)) require $file;
});

$apply = in_array('--apply', $argv, true);
$limit = null;
foreach ($argv as $a) if (preg_match('/^--limit=(\d+)$/', $a, $m)) $limit = (int)$m[1];
$result = (new \App\Core\StorageBackfill($apply, $limit))->run();

foreach ($result['log'] as $line) {
    echo $line . "\n";
}

echo "\n=== Rapport ===\n";
echo "Fichiers enregistrés : {$result['stats']['registered']}\n";
echo "Déjà enregistrés (ignorés) : {$result['stats']['skipped_existing']}\n";
echo "Fichiers manquants sur disque (ignorés) : {$result['stats']['skipped_missing_file']}\n";
echo "Fichiers déplacés hors webroot : {$result['stats']['moved']}\n";
echo "Échecs annulés (fichier remis en place) : " . ($result['stats']['failed'] ?? 0) . "\n";
echo "Reportés (limite atteinte) : " . ($result['stats']['deferred'] ?? 0) . "\n";
if (!empty($result['manifest'])) echo "Manifeste de retour arrière : {$result['manifest']}\n";
echo "Volume total : " . round($result['stats']['bytes'] / 1024 / 1024, 1) . " Mo\n";

echo "\nPar module :\n";
foreach ($result['per_module'] as $module => $bytes) {
    echo "  - $module : " . round($bytes / 1024 / 1024, 1) . " Mo\n";
}

$excluded = \App\Core\FileStore::excludedModules();
echo "\nFamilles dépassant le quota familial (" . \App\Core\StorageQuota::familyQuotaGb() . " Go, modules exclus : " . implode(',', $excluded) . ") — non bloquées (grandfathering), à surveiller :\n";
if (empty($result['over_quota'])) {
    echo "  (aucune)\n";
} else {
    foreach ($result['over_quota'] as $fam) {
        echo "  ! famille #{$fam['family_id']} : " . round($fam['bytes'] / 1024 / 1024 / 1024, 2) . " Go\n";
    }
}

echo "\n" . ($apply ? "Terminé." : "Simulation terminée — relancez avec --apply pour appliquer.") . "\n";
