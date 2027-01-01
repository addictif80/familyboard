<?php
/**
 * App\Core\Migrator : ordre, découpage des instructions, plusieurs passes, échecs notés une fois, reprise d'un script appliqué en
 * partie, chemin rapide, verrou, mise à niveau de l'ancienne table de suivi.
 *
 * Défauts constatés avant (Database::autoMigrate) : 3 requêtes pour converger sur une base vide, un script en échec retenté à
 * CHAQUE requête pour toujours (1 642 lignes de journal), « Duplicate column » sans fin après une application partielle,
 * listage du dossier et lecture de toute la table de suivi à chaque requête.
 *
 * Utilise la base configurée (comme les autres tests) mais seulement des tables à nom aléatoire, supprimées à la fin.
 * Usage : php tests/MigratorTest.php
 */
$root = dirname(__DIR__);
require $root . '/config/config.php';
spl_autoload_register(function (string $class) use ($root) {
    if (str_starts_with($class, 'App\\')) { $f = $root . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php'; if (is_file($f)) require $f; }
});
use App\Core\Database;
use App\Core\Migrator;

$fail = 0; $pass = 0;
$check = function (bool $ok, string $msg) use (&$fail, &$pass) { if ($ok) { $pass++; } else { echo "✗ $msg\n"; $fail++; } };

// ── Fonctions pures (sans base) ──
$check(Migrator::order(['add_b.sql', 'schema.sql', 'add_a.sql', '20261231_x.sql', '20261230_y.sql', 'z_last.sql'])
    === ['schema.sql', 'add_a.sql', 'add_b.sql', 'z_last.sql', '20261230_y.sql', '20261231_x.sql'], 'ordre : schema.sql, scripts historiques (alphabétique), puis scripts datés par date (« 2… » ne passe pas avant « a… »)');
$check(Migrator::order(['add_a.sql']) === ['add_a.sql'], 'ordre sans schema.sql');

$split = fn (string $s) => Migrator::splitStatements($s);
$check($split("SELECT 1; SELECT 2;") === ['SELECT 1', 'SELECT 2'], 'découpage : deux instructions');
$check($split("INSERT INTO t VALUES ('a;b'); SELECT 2") === ["INSERT INTO t VALUES ('a;b')", 'SELECT 2'], 'découpage : « ; » dans une chaîne ignoré, dernière instruction sans « ; »');
$check($split("INSERT INTO t VALUES ('l''été; fin'); SELECT 2") === ["INSERT INTO t VALUES ('l''été; fin')", 'SELECT 2'], 'découpage : guillemet doublé');
$check($split("INSERT INTO t VALUES ('a\\'b;c'); SELECT 2") === ["INSERT INTO t VALUES ('a\\'b;c')", 'SELECT 2'], 'découpage : guillemet échappé par un antislash');
$check($split("-- un; commentaire\nSELECT 1; # autre; commentaire\nSELECT 2; /* bloc; */ SELECT 3") === ['SELECT 1', 'SELECT 2', 'SELECT 3'], 'découpage : commentaires --, # et /* */ ignorés (avec des « ; » dedans)');
$check($split("SELECT 1 -- fin de ligne ; SELECT 9\n; SELECT 2") === ['SELECT 1', 'SELECT 2'], 'découpage : commentaire en fin de ligne');
$check($split("SELECT `a;b` FROM t; SELECT 2") === ['SELECT `a;b` FROM t', 'SELECT 2'], 'découpage : identifiant entre accents graves');
$check($split("/*!40101 SET NAMES utf8 */; SELECT 1") === ['/*!40101 SET NAMES utf8 */', 'SELECT 1'], 'découpage : commentaire conditionnel MariaDB conservé');
$check($split("\xEF\xBB\xBFSELECT 1;;;  ;SELECT 2") === ['SELECT 1', 'SELECT 2'], 'découpage : BOM et instructions vides ignorés');
$check($split("SELECT 'a--b'; SELECT 2") === ["SELECT 'a--b'", 'SELECT 2'], 'découpage : « -- » dans une chaîne n\'est pas un commentaire');

// Tous les scripts réels se découpent sans reste suspect (aucune instruction qui contiendrait encore un « ; » hors chaîne)
$bad = [];
foreach (glob($root . '/database/*.sql') as $f) {
    foreach ($split((string)file_get_contents($f)) as $stmt) {
        $noStrings = preg_replace("/'(?:[^'\\\\]|\\\\.|'')*'|\"(?:[^\"\\\\]|\\\\.)*\"|`[^`]*`/s", '', $stmt);
        if (str_contains($noStrings, ';')) $bad[] = basename($f);
    }
    if (preg_match('/^\s*DELIMITER\b/mi', (string)file_get_contents($f))) $bad[] = basename($f) . ' (DELIMITER)';
}
$check(!$bad, 'les scripts réels se découpent correctement (aucun « ; » restant, aucun DELIMITER) : ' . implode(', ', array_unique($bad)));

// ── Avec la base ──
try {
    $pdo = Database::getInstance();
} catch (Throwable $e) {
    echo "(ignoré : base indisponible)\n"; echo "Migrator : $pass vérification(s) réussie(s), $fail échec(s)\n"; exit($fail ? 1 : 0);
}
$rand = bin2hex(random_bytes(3));
$p = "mt{$rand}";                       // préfixe des tables de test
$track = "_mt_{$rand}";
$dir = sys_get_temp_dir() . "/fbmig_$rand";
mkdir($dir, 0700, true);
$state = "$dir/state.json";
$put = fn (string $name, string $sql) => file_put_contents("$dir/$name", $sql);
$logs = [];
$mk = function (?int $now = null) use ($pdo, $dir, $track, $state, &$logs) { return new Migrator($pdo, $dir, $track, $state, function ($m) use (&$logs) { $logs[] = $m; }, $now); };
$tables = [];
$cleanup = function () use ($pdo, $p, $track, $dir) {
    foreach ($pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND (table_name LIKE '{$p}\\_%' OR table_name = '$track')")->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec("DROP TABLE IF EXISTS `$t`");
    foreach (glob("$dir/*") ?: [] as $f) @unlink($f);
    @rmdir($dir);
};
register_shutdown_function($cleanup);

// 3. Dépendances entre scripts : « a_… » a besoin de la table créée par « b_… » (nom qui passe APRÈS) — une seule exécution
$put('a_child.sql', "INSERT INTO `{$p}_parent` (id, label) VALUES (1, 'x');");
$put('b_parent.sql', "CREATE TABLE `{$p}_parent` (id INT PRIMARY KEY, label VARCHAR(20)) ENGINE=InnoDB;");
$r = $mk()->run();
$check(count($r['applied']) === 2 && !$r['failed'], 'dépendance inversée : les deux scripts sont appliqués dans la MÊME exécution (plusieurs passes) — obtenu ' . json_encode($r['applied']) . ' / échecs ' . json_encode($r['failed']));
$check((int)$pdo->query("SELECT COUNT(*) FROM `{$p}_parent`")->fetchColumn() === 1, 'le script dépendant a bien écrit ses données');
$check(is_file($state), 'état mémorisé après convergence');

// 6. Chemin rapide
$logs = [];
$r = $mk()->run();
$check($r['skipped'] === true && !$r['applied'], 'dossier inchangé : chemin rapide, aucune migration lancée');
$put('c_new.sql', "CREATE TABLE IF NOT EXISTS `{$p}_new` (id INT) ENGINE=InnoDB;");
$r = $mk()->run();
$check(!$r['skipped'] && $r['applied'] === ['c_new.sql'], 'nouveau script : détecté et appliqué seul');
// base restaurée plus ancienne que le code : une ligne de suivi manque
$pdo->exec("DELETE FROM `$track` WHERE filename = 'c_new.sql'");
$pdo->exec("DROP TABLE `{$p}_new`");
$r = $mk()->run();
$check(!$r['skipped'] && $r['applied'] === ['c_new.sql'] && (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '{$p}_new'")->fetchColumn() === 1, 'base restaurée plus ancienne que le code : détectée (nombre appliqué ≠ état mémorisé), script réappliqué');

// 4. Échec noté UNE fois, délai croissant, reprise après correction
$put('d_bad.sql', "INSERT INTO `{$p}_inexistante` (id) VALUES (1);");
$t0 = 1_800_000_000;
$logs = [];
$r = $mk($t0)->run();
$check(array_keys($r['failed']) === ['d_bad.sql'], 'script en échec détecté');
$row = $pdo->query("SELECT status, attempts, last_error, next_retry_at FROM `$track` WHERE filename = 'd_bad.sql'")->fetch(PDO::FETCH_ASSOC);
$check($row && $row['status'] === 'failed' && (int)$row['attempts'] === 1 && str_contains((string)$row['last_error'], 'inexistante'), 'échec noté une fois : statut, 1 essai, message');
$check(strtotime($row['next_retry_at'] . ' UTC') === $t0 + 60, 'prochain essai dans 1 minute');
$check(count(array_filter($logs, fn ($l) => str_contains($l, 'd_bad.sql'))) === 1, 'une seule ligne de journal pour l\'échec (obtenu : ' . json_encode($logs) . ')');
$logs = [];
for ($i = 1; $i <= 5; $i++) $r = $mk($t0 + $i * 5)->run();
$row = $pdo->query("SELECT attempts FROM `$track` WHERE filename = 'd_bad.sql'")->fetch(PDO::FETCH_ASSOC);
$check((int)$row['attempts'] === 1 && $r['waiting'] === ['d_bad.sql'] && !$logs, '5 requêtes pendant le délai : aucun nouvel essai, aucune ligne de journal (avant : une erreur par requête)');
$r = $mk($t0 + 120)->run();
$row = $pdo->query("SELECT attempts, next_retry_at FROM `$track` WHERE filename = 'd_bad.sql'")->fetch(PDO::FETCH_ASSOC);
$check((int)$row['attempts'] === 2 && strtotime($row['next_retry_at'] . ' UTC') === $t0 + 120 + 300, 'délai écoulé : nouvel essai (2), prochain dans 5 minutes');
$mig = $mk($t0 + 130);
$st = $mig->status();
$check(isset($st['failed']['d_bad.sql']) && $st['failed']['d_bad.sql']['attempts'] === 2 && in_array('d_bad.sql', $st['pending'], true), 'status() expose l\'échec (essais, erreur)');
$put('d_bad.sql', "CREATE TABLE IF NOT EXISTS `{$p}_fixed` (id INT) ENGINE=InnoDB;");
$r = $mig->run(true);
$row = $pdo->query("SELECT status, attempts, last_error FROM `$track` WHERE filename = 'd_bad.sql'")->fetch(PDO::FETCH_ASSOC);
$check($r['applied'] === ['d_bad.sql'] && $row['status'] === 'applied' && (int)$row['attempts'] === 0 && $row['last_error'] === null, 'script corrigé : --force le rejoue malgré le délai, statut « applied », compteur remis à zéro');

// 5. Script appliqué en partie (relance après interruption, ou appliqué à la main)
$put('e_partial.sql', "CREATE TABLE `{$p}_e1` (id INT) ENGINE=InnoDB;\nALTER TABLE `{$p}_e1` ADD COLUMN x INT;\nCREATE TABLE `{$p}_e2` (id INT) ENGINE=InnoDB;");
$pdo->exec("CREATE TABLE `{$p}_e1` (id INT, x INT) ENGINE=InnoDB");   // instructions 1 et 2 déjà faites
$m5 = $mk(); $r = $m5->run();
$check($r['applied'] === ['e_partial.sql'] && !$r['failed'], 'script appliqué en partie : terminé (les erreurs « déjà fait » ne bloquent plus) — ' . json_encode($r['failed']));
$check(count($m5->warnings) === 2, '2 instructions signalées « déjà appliquée » (obtenu ' . count($m5->warnings) . ')');
$check((int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '{$p}_e2'")->fetchColumn() === 1, 'la suite du script (instruction 3) a bien été exécutée');
// Une vraie erreur (table absente) n'est PAS tenue pour « déjà fait »
$put('f_real_error.sql', "ALTER TABLE `{$p}_absente` ADD COLUMN y INT;");
$r = $mk()->run();
$check(array_keys($r['failed']) === ['f_real_error.sql'], 'une vraie erreur (table absente) reste un échec');
$put('f_real_error.sql', "SELECT 1;");   // se corrige pour la suite
$mk()->run(true);

// Instruction qui renvoie des lignes (SELECT, EXECUTE) : pas de curseur laissé ouvert
$put('g_select.sql', "SET @x = 1;\nSELECT @x;\nPREPARE s FROM 'SELECT 1';\nEXECUTE s;\nDEALLOCATE PREPARE s;\nCREATE TABLE IF NOT EXISTS `{$p}_g` (id INT) ENGINE=InnoDB;");
$r = $mk()->run();
$check($r['applied'] === ['g_select.sql'] && !$r['failed'], 'instructions renvoyant des lignes (SELECT, EXECUTE) : pas de curseur ouvert, la suite s\'exécute — ' . json_encode($r['failed']));

// 7. Verrou : un autre processus migre déjà
$other = new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME), DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$lockName = 'fbmigrate_' . substr(sha1($dir . $track), 0, 16);
$other->query('SELECT GET_LOCK(' . $other->quote($lockName) . ', 0)')->fetchColumn();
$put('h_waiting.sql', "SELECT 1;");
$r = $mk()->run();
$check($r['busy'] === true && !$r['applied'], 'verrou déjà pris par un autre processus : rien n\'est appliqué (busy)');
$other->query('SELECT RELEASE_LOCK(' . $other->quote($lockName) . ')')->fetchColumn();
$r = $mk()->run();
$check($r['applied'] === ['h_waiting.sql'], 'verrou libéré : le script est appliqué');

// 8. Ancienne table de suivi (filename, applied_at) mise à niveau, lignes conservées
$old = "_mt_{$rand}_old";
$pdo->exec("CREATE TABLE `$old` (filename VARCHAR(255) PRIMARY KEY, applied_at DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("INSERT INTO `$old` (filename) VALUES ('a_child.sql'), ('b_parent.sql')");
$dir2 = "$dir/legacy"; mkdir($dir2); file_put_contents("$dir2/a_child.sql", 'SELECT 1;'); file_put_contents("$dir2/b_parent.sql", 'SELECT 1;'); file_put_contents("$dir2/z_new.sql", 'SELECT 1;');
$stLegacy = (new Migrator($pdo, $dir2, $old, null))->status();
$check($stLegacy['applied'] === 2 && $stLegacy['pending'] === ['z_new.sql'], 'status() sur l\'ancienne table de suivi : 2 appliqués, 1 en attente (et non « tout en attente »)');
$r = (new Migrator($pdo, $dir2, $old, null))->run();
$cols = $pdo->query("SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = '$old'")->fetchAll(PDO::FETCH_COLUMN);
$check($r['applied'] === ['z_new.sql'] && count(array_intersect(['status', 'attempts', 'last_error', 'next_retry_at', 'updated_at'], array_map('strtolower', $cols))) === 5, 'ancienne table de suivi : colonnes ajoutées, anciennes lignes tenues pour appliquées, seul le nouveau script est exécuté');
$pdo->exec("DROP TABLE `$old`");
@unlink("$dir2/a_child.sql"); @unlink("$dir2/b_parent.sql"); @unlink("$dir2/z_new.sql"); @rmdir($dir2);

// Interrupteur
$src = (string)file_get_contents($root . '/src/Core/Database.php');
$check(str_contains($src, 'AUTO_MIGRATE') && str_contains($src, 'new Migrator('), 'Database::autoMigrate délègue au Migrator et reste désactivable (AUTO_MIGRATE)');

$cleanup();
echo "Migrator : $pass vérification(s) réussie(s), $fail échec(s)\n";
exit($fail ? 1 : 0);
