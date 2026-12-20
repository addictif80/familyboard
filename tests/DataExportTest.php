<?php
/**
 * L'export RGPD (App\Models\DataExport, utilisé par « Mes données » côté famille ET par l'export admin
 * d'une famille) ne doit référencer que des tables qui existent encore : une migration qui supprime une
 * table (ex. nanny_children, letter_sends) sans mettre à jour la liste fait échouer tout l'export avec
 * une erreur SQL. Base de données requise (même convention que StorageBillingTest).
 *
 * Usage : php tests/DataExportTest.php
 */

require __DIR__ . '/../config/config.php';
require __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});

use App\Core\Database;
use App\Models\DataExport;

Database::autoMigrate(__DIR__ . '/../database');
$rc = new ReflectionClass(DataExport::class);
$tables = array_values($rc->getReflectionConstant('FAMILY_TABLES')->getValue());
foreach ($rc->getReflectionConstant('FAMILY_JOIN_TABLES')->getValue() as [$child, $parent]) { $tables[] = $child; $tables[] = $parent; }
$have = array_map('current', Database::fetchAll('SHOW TABLES'));
$missing = array_values(array_diff(array_unique($tables), $have));

$fail = 0;
if ($missing) { echo '✗ tables de l\'export absentes de la base : ' . implode(', ', $missing) . "\n"; $fail++; }

// Export complet d'une famille existante (le premier utilisateur trouvé) : ne doit pas lever d'exception.
$u = Database::fetch('SELECT id, family_id FROM users ORDER BY id LIMIT 1');
if ($u) {
    try {
        $data = DataExport::collect((int)$u['id'], (int)$u['family_id'], true);
        if (empty($data['membres'])) { echo "✗ export famille : aucun membre\n"; $fail++; }
    } catch (\Throwable $e) {
        echo '✗ export famille : ' . $e->getMessage() . "\n"; $fail++;
    }
}
printf("Export RGPD : %d échec(s)\n", $fail);
exit($fail ? 1 : 0);
