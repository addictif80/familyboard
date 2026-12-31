<?php
/**
 * Migration des images legacy (public/uploads/ → storage/images/…, App\Core\StorageBackfill) et son retour arrière
 * (scripts/rollback_uploads_migration.php) : simulation sans effet, déplacement + route /files/{id}, manifeste, lot limité,
 * chemin altéré ignoré, retour arrière exact, référence modifiée jamais écrasée. Base de test requise (FB_TEST_DB_OK=1, nom contenant « test »).
 *
 * Usage : FB_TEST_DB_OK=1 php tests/UploadsMigrationTest.php
 */
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});

use App\Core\Database;
use App\Core\StorageBackfill;

if (getenv('FB_TEST_DB_OK') !== '1' || stripos(DB_NAME, 'test') === false) { fwrite(STDERR, "Refus : base « " . DB_NAME . " » non déclarée jetable (FB_TEST_DB_OK=1 et nom contenant « test »).\n"); exit(2); }

$pass = 0; $fail = 0;
function check(string $l, bool $ok): void { global $pass, $fail; if ($ok) $pass++; else { $fail++; echo "ÉCHEC : $l\n"; } }
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
$tag = bin2hex(random_bytes(4));
$up = BASE_PATH . '/public/uploads'; if (!is_dir($up)) mkdir($up, 0755, true);
$created = [];
$mk = function (string $name) use ($up, $png, &$created) { file_put_contents("$up/$name", $png); $created[] = "$up/$name"; return "/public/uploads/$name"; };

$famId = \App\Models\Family::create("UPL-$tag");
$userId = Database::insert("INSERT INTO users (family_id, name, email, password, role, color) VALUES (?,?,?,?, 'admin', '#123456')", [$famId, 'U', "upl-$tag@example.test", password_hash('x', PASSWORD_DEFAULT)]);  // sans User::create : pas de file d'attente LDAP
$albId = Database::insert('INSERT INTO albums (family_id, user_id, title) VALUES (?,?,?)', [$famId, $userId, 'Album']);
$p1 = $mk("zz{$tag}a.png"); $p2 = $mk("zz{$tag}b.png"); $p3 = $mk("zz{$tag}c.png");
$ph1 = Database::insert('INSERT INTO album_photos (album_id, user_id, image_path, caption) VALUES (?,?,?,?)', [$albId, $userId, $p1, '']);
$ph2 = Database::insert('INSERT INTO album_photos (album_id, user_id, image_path, caption) VALUES (?,?,?,?)', [$albId, $userId, $p2, '']);
$evil = Database::insert('INSERT INTO album_photos (album_id, user_id, image_path, caption) VALUES (?,?,?,?)', [$albId, $userId, '/public/uploads/../../config/config.php', '']);
Database::execute('UPDATE users SET avatar = ? WHERE id = ?', [$p3, $userId]);
$col = fn($t, $c, $id) => Database::fetch("SELECT `$c` v FROM `$t` WHERE id = ?", [$id])['v'];
$ours = fn($sql) => (int)Database::fetch($sql, [$famId])['n'];
$moved = [];

try {
    // 1. Simulation : aucun effet.
    $r = (new StorageBackfill(false))->run();
    check('simulation : fichiers toujours en place', is_file(BASE_PATH . $p1) && is_file(BASE_PATH . $p3));
    check('simulation : références inchangées', $col('album_photos', 'image_path', $ph1) === $p1 && $col('users', 'avatar', $userId) === $p3);
    check('simulation : rien dans stored_files', $ours('SELECT COUNT(*) n FROM stored_files WHERE family_id = ?') === 0);
    check('simulation : pas de manifeste', $r['manifest'] === null);

    // 2. Lot limité à 1 : un seul fichier déplacé, le reste reporté.
    $bf = new StorageBackfill(true, 1); $r = $bf->run();
    check('lot limité : 1 fichier déplacé', $r['stats']['moved'] === 1);
    check('lot limité : les autres reportés', ($r['stats']['deferred'] ?? 0) >= 2);
    $manifest1 = $bf->manifestPath();
    check('lot limité : manifeste écrit', $manifest1 && count(file($manifest1)) === 1);

    // 3. Application complète : le reste est migré, le chemin altéré ignoré.
    $bf2 = new StorageBackfill(true); $r = $bf2->run(); $manifest2 = $bf2->manifestPath();
    $ph1v = $col('album_photos', 'image_path', $ph1); $ph2v = $col('album_photos', 'image_path', $ph2); $av = $col('users', 'avatar', $userId);
    foreach ([$ph1v, $ph2v, $av] as $v) check("référence devenue /files/{id} : $v", (bool)preg_match('#^/files/\d+$#', $v));
    check('anciens fichiers retirés de public/uploads', !is_file(BASE_PATH . $p1) && !is_file(BASE_PATH . $p2) && !is_file(BASE_PATH . $p3));
    check('stored_files : 3 lignes pour la famille', $ours('SELECT COUNT(*) n FROM stored_files WHERE family_id = ?') === 3);
    foreach ([$ph1v, $ph2v, $av] as $v) { $path = \App\Core\FileStore::resolveLocalPath($v); check("résolu hors webroot : $v", $path && str_contains($path, '/storage/images/') && is_file($path)); $moved[] = $path; }
    check('chemin altéré ignoré et référence intacte', $col('album_photos', 'image_path', $evil) === '/public/uploads/../../config/config.php');
    check('fichier de configuration intact', is_file(BASE_PATH . '/config/config.php'));
    check('idempotent : une 2e application ne déplace rien', (new StorageBackfill(true))->run()['stats']['moved'] === 0);

    // 4. Retour arrière : un manifeste contient 1 fichier (lot limité), l'autre 2.
    $rb = fn($m, $apply) => shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(BASE_PATH . '/scripts/rollback_uploads_migration.php') . ' ' . escapeshellarg($m) . ($apply ? ' --apply' : '') . ' 2>&1');
    $before = [$col('album_photos', 'image_path', $ph1), $col('album_photos', 'image_path', $ph2), $col('users', 'avatar', $userId)];
    $out = $rb($manifest2, false);
    check('retour arrière : simulation sans effet', $before === [$col('album_photos', 'image_path', $ph1), $col('album_photos', 'image_path', $ph2), $col('users', 'avatar', $userId)] && str_contains($out, 'restaurerait'));
    // Une référence modifiée depuis la migration n'est jamais écrasée.
    $mEntries = array_map(fn($l) => json_decode($l, true), file($manifest2, FILE_IGNORE_NEW_LINES));
    $victim = $mEntries[0];
    Database::execute("UPDATE `{$victim['table']}` SET `{$victim['col']}` = ? WHERE id = ?", ['/files/999999', $victim['row']]);
    $out = $rb($manifest2, true);
    check('référence modifiée : laissée telle quelle et signalée', str_contains($out, 'référence modifiée'));
    check('référence modifiée : valeur conservée', $col($victim['table'], $victim['col'], $victim['row']) === '/files/999999');
    $out = $rb($manifest1, true);
    $restored = 0;
    foreach (array_merge($mEntries, array_map(fn($l) => json_decode($l, true), file($manifest1, FILE_IGNORE_NEW_LINES))) as $e) {
        if ($e === $victim) continue;
        if ($col($e['table'], $e['col'], $e['row']) === $e['old'] && is_file(BASE_PATH . $e['old'])) $restored++;
    }
    check('retour arrière : les autres sont remis à leur place', $restored === 2);
    check('retour arrière : stored_files nettoyé pour les restaurés', $ours('SELECT COUNT(*) n FROM stored_files WHERE family_id = ?') === 1);
} finally {
    Database::execute('DELETE FROM album_photos WHERE album_id = ?', [$albId]);
    Database::execute('DELETE FROM albums WHERE id = ?', [$albId]);
    Database::execute('DELETE FROM stored_files WHERE family_id = ?', [$famId]);
    Database::execute('DELETE FROM users WHERE id = ?', [$userId]);
    Database::execute('DELETE FROM families WHERE id = ?', [$famId]);
    foreach (array_merge($created, array_filter($moved)) as $f) @unlink($f);
    foreach (glob(BASE_PATH . '/storage/backfill-manifests/uploads-*.jsonl') ?: [] as $m) @unlink($m);
    foreach (glob(BASE_PATH . "/storage/images/*/$famId") ?: [] as $d) { foreach (glob("$d/*") ?: [] as $f) @unlink($f); @rmdir($d); }
}
echo "\n$pass vérification(s) réussie(s), $fail échec(s).\n";
exit($fail ? 1 : 0);
