<?php
/**
 * Retour arrière de la migration des images legacy (scripts/backfill_stored_files.php --apply) à partir de son manifeste
 * (storage/backfill-manifests/uploads-AAAAMMJJ-HHMMSS.jsonl, une ligne par fichier déplacé).
 *
 * Pour chaque ligne, en ordre inverse : remet le fichier dans public/uploads/, rétablit l'ancienne valeur de la colonne et retire la
 * ligne stored_files. Une ligne n'est défaite que si l'état actuel est exactement celui laissé par la migration (colonne = route
 * créée, fichier présent, emplacement d'origine libre) ; sinon elle est signalée et laissée telle quelle.
 *
 * Usage :
 *   php scripts/rollback_uploads_migration.php <manifeste>            # simulation
 *   php scripts/rollback_uploads_migration.php <manifeste> --apply    # applique
 */
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});

use App\Core\Database;
use App\Models\StoredFile;

$args = array_values(array_filter(array_slice($argv, 1), fn($a) => !str_starts_with($a, '--')));
$apply = in_array('--apply', $argv, true);
$manifest = $args[0] ?? '';
if ($manifest === '' || !is_file($manifest)) { fwrite(STDERR, "Manifeste introuvable. Usage : php scripts/rollback_uploads_migration.php <manifeste> [--apply]\n"); exit(2); }

$entries = array_values(array_filter(array_map(fn($l) => json_decode($l, true), file($manifest, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES))));
echo ($apply ? "=== MODE APPLICATION ===" : "=== MODE SIMULATION (rien n'est modifié) ===") . "\n";
$done = 0; $skipped = 0;
foreach (array_reverse($entries) as $e) {
    $label = "{$e['table']}#{$e['row']} ({$e['old']})";
    $table = $e['table']; $col = $e['col'];
    if (!preg_match('/^[a-z_]+$/', $table) || !preg_match('/^[a-z_]+$/', $col) || !preg_match('#^/public/uploads/[A-Za-z0-9._-]+$#', (string)$e['old'])) { echo "  ! ligne de manifeste invalide, ignorée : $label\n"; $skipped++; continue; }
    $row = Database::fetch("SELECT `$col` AS v FROM `$table` WHERE id = ?", [(int)$e['row']]);
    $src = BASE_PATH . $e['path']; $dst = BASE_PATH . $e['old'];
    if (!$row || $row['v'] !== $e['new']) { echo "  ! référence modifiée depuis la migration, laissée telle quelle : $label\n"; $skipped++; continue; }
    if (!is_file($src)) { echo "  ! fichier déplacé introuvable ({$e['path']}), laissé tel quel : $label\n"; $skipped++; continue; }
    if (file_exists($dst)) { echo "  ! emplacement d'origine déjà occupé, laissé tel quel : $label\n"; $skipped++; continue; }
    if (!$apply) { echo "  -> restaurerait $label\n"; $done++; continue; }
    if (!@rename($src, $dst)) { echo "  ! déplacement impossible : $label\n"; $skipped++; continue; }
    try {
        Database::execute("UPDATE `$table` SET `$col` = ? WHERE id = ? AND `$col` = ?", [$e['old'], (int)$e['row'], $e['new']]);
        StoredFile::deleteById((int)$e['stored_file_id']);
    } catch (Throwable $ex) {
        @rename($dst, $src);
        echo "  ! annulé pour $label : " . $ex->getMessage() . "\n"; $skipped++; continue;
    }
    echo "  <- restauré : $label\n"; $done++;
}
echo "\n" . ($apply ? "Restaurés" : "À restaurer") . " : $done · laissés tels quels : $skipped\n";
exit($skipped ? 1 : 0);
