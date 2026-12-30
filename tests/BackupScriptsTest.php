<?php
/**
 * Scripts de sauvegarde et de restauration (scripts/backup.sh, restore.sh, restore-drill.sh, backup-lib.sh).
 *
 * 1. Contrôles statiques (toujours) : syntaxe bash, shellcheck s'il est installé, aucune lecture de mot de passe sur une ligne
 *    de commande, chiffrement obligatoire, garde-fous de --production.
 * 2. Essai complet (seulement si FB_BACKUP_TEST_OK=1, FB_BACKUP_TEST_ADMIN_DEFAULTS=<fichier d'options client d'un compte
 *    pouvant créer des bases> et si la base configurée s'appelle « …test… ») : sauvegarde réelle, relecture, exercice de
 *    restauration (nombres de lignes EXACTS), refus d'une mauvaise phrase secrète, d'une archive altérée et de l'écrasement de
 *    la base en service, rotation. N'utilise que des dossiers temporaires et des bases jetables.
 *
 * Usage : php tests/BackupScriptsTest.php
 *         FB_BACKUP_TEST_OK=1 FB_BACKUP_TEST_ADMIN_DEFAULTS=/chemin/root.cnf php tests/BackupScriptsTest.php
 */
$root = dirname(__DIR__);
$fail = 0; $pass = 0; $skipped = [];
$check = function (bool $ok, string $msg) use (&$fail, &$pass) { if ($ok) { $pass++; } else { echo "✗ $msg\n"; $fail++; } };
$run = function (string $cmd, array $env = []) use ($root): array {
    $full = 'cd ' . escapeshellarg($root) . ' && env ' . implode(' ', array_map(fn ($k, $v) => $k . '=' . escapeshellarg($v), array_keys($env), $env)) . ' ' . $cmd . ' 2>&1';
    exec($full, $out, $rc);
    return [$rc, implode("\n", $out)];
};

// ── 1. Statique ──
$scripts = ['scripts/backup-lib.sh', 'scripts/backup.sh', 'scripts/restore.sh', 'scripts/restore-drill.sh'];
foreach ($scripts as $s) {
    $check(is_file("$root/$s"), "$s existe");
    [$rc, $out] = $run('bash -n ' . escapeshellarg($s));
    $check($rc === 0, "$s : syntaxe bash valide ($out)");
    $src = (string)file_get_contents("$root/$s");
    $check(!preg_match('/--password\b|\s-p[^\s=]*\$|MYSQL_PWD=/', $src), "$s : aucun mot de passe de base sur une ligne de commande");
}
foreach (['scripts/backup.sh', 'scripts/restore.sh', 'scripts/restore-drill.sh'] as $s) {
    $check(is_executable("$root/$s"), "$s est exécutable");
}
$lib = (string)file_get_contents("$root/scripts/backup-lib.sh");
$check(str_contains($lib, 'set -euo pipefail') && str_contains($lib, 'umask 077'), 'backup-lib.sh : set -euo pipefail et umask 077');
$check(str_contains($lib, 'defaults-extra-file') || str_contains($lib, '[client]'), 'identifiants de la base transmis par fichier d\'options (mode 600)');
$check(str_contains($lib, 'doit être en mode 600'), 'la phrase secrète doit être en mode 600');
$backup = (string)file_get_contents("$root/scripts/backup.sh");
$check(str_contains($backup, 'fb_require_encryption'), 'backup.sh exige le chiffrement (ou BACKUP_ALLOW_PLAINTEXT=1 explicite)');
$check(str_contains($backup, 'relecture'), 'backup.sh relit l\'archive qu\'il vient de créer');
$check(str_contains($backup, 'trap cleanup EXIT') && str_contains($backup, 'maintenance:mode --off'), 'backup.sh lève toujours le mode maintenance de Nextcloud (piège EXIT)');
$restore = (string)file_get_contents("$root/scripts/restore.sh");
$check(str_contains($restore, 'refus d\'écraser la base en service sans --production'), 'restore.sh refuse d\'écraser la base en service sans --production');
$check(str_contains($restore, 'confirmation incorrecte'), 'restore.sh --production exige la saisie du nom de la base');
$check(str_contains($restore, 'sha256sum -c'), 'restore.sh vérifie la somme de contrôle');
if (shell_exec('command -v shellcheck 2>/dev/null')) {
    [$rc, $out] = $run('shellcheck -x ' . implode(' ', array_map('escapeshellarg', $scripts)));
    $check($rc === 0, "shellcheck : $out");
} else {
    $skipped[] = 'shellcheck non installé';
}

// ── 2. Essai complet ──
$admin = getenv('FB_BACKUP_TEST_ADMIN_DEFAULTS') ?: '';
if (getenv('FB_BACKUP_TEST_OK') !== '1' || $admin === '' || !is_file($admin)) {
    $skipped[] = 'essai complet (définir FB_BACKUP_TEST_OK=1 et FB_BACKUP_TEST_ADMIN_DEFAULTS)';
} elseif (!trim((string)shell_exec('command -v gpg')) || !trim((string)shell_exec('command -v mariadb-dump || command -v mysqldump'))) {
    $skipped[] = 'essai complet (gpg ou mysqldump absent)';
} else {
    $dbName = trim((string)shell_exec('php -d display_errors=0 -r ' . escapeshellarg('require "' . $root . '/config/config.php"; echo DB_NAME;')));
    if (stripos($dbName, 'test') === false) {
        echo "Refusé : l'essai complet exige une base jetable dont le nom contient « test » (configurée : « $dbName »).\n";
        exit(2);
    }
    $tmp = sys_get_temp_dir() . '/fbbackuptest_' . bin2hex(random_bytes(4));
    mkdir($tmp . '/archives', 0700, true);
    file_put_contents("$tmp/pass", "phrase-secrete-de-test\n"); chmod("$tmp/pass", 0600);
    file_put_contents("$tmp/bad", "autre-phrase\n"); chmod("$tmp/bad", 0600);
    $env = ['FB_BACKUP_ENV' => '/nonexistent', 'FB_APP_DIR' => $root, 'BACKUP_DIR' => "$tmp/archives", 'BACKUP_PASSPHRASE_FILE' => "$tmp/pass",
            'STATUS_FILE' => "$tmp/status.json", 'RESTORE_DB_DEFAULTS_FILE' => $admin, 'DRILL_TOLERANCE_PCT' => '0',
            'NEXTCLOUD_DB' => '', 'NEXTCLOUD_DATA_DIR' => '', 'NEXTCLOUD_OCC' => '', 'VAULTWARDEN_DATA_DIR' => '', 'LDAP_BACKUP' => '0', 'OFFSITE_CMD' => ''];

    [$rc, $out] = $run('scripts/backup.sh', $env);
    $check($rc === 0, "sauvegarde réelle réussie ($out)");
    $archives = glob("$tmp/archives/familyboard-2*.tar.gz.gpg") ?: [];
    $check(count($archives) === 1 && is_file($archives[0] . '.sha256'), 'une archive chiffrée et sa somme de contrôle créées');
    $check($archives && !str_contains((string)file_get_contents($archives[0]), 'CREATE TABLE'), 'le contenu de l\'archive n\'est pas lisible en clair');
    $st = json_decode((string)@file_get_contents("$tmp/status.json"), true) ?: [];
    $check(($st['last_ok'] ?? null) === true && !empty($st['last_success_at']) && ($st['encrypted'] ?? null) === true, 'fichier d\'état écrit (last_ok, last_success_at, encrypted)');
    $check(($st['key_source'] ?? 'none') !== 'none', 'la clé de chiffrement applicative est dans la sauvegarde');

    [$rc, $out] = $run('scripts/restore-drill.sh', $env);
    $check($rc === 0 && str_contains($out, 'EXERCICE RÉUSSI'), "exercice de restauration réussi, lignes exactes ($out)");
    $st = json_decode((string)@file_get_contents("$tmp/status.json"), true) ?: [];
    $check(($st['last_drill_ok'] ?? null) === true, 'l\'exercice est enregistré dans le fichier d\'état');
    $left = trim((string)shell_exec('mariadb --defaults-extra-file=' . escapeshellarg($admin) . ' -N -e "SHOW DATABASES LIKE \'fbdrill%\'" 2>/dev/null || mysql --defaults-extra-file=' . escapeshellarg($admin) . ' -N -e "SHOW DATABASES LIKE \'fbdrill%\'" 2>/dev/null'));
    $check($left === '', 'la base jetable de l\'exercice est supprimée');

    [$rc, $out] = $run('scripts/restore.sh ' . escapeshellarg($archives[0]) . ' --target-dir ' . escapeshellarg("$tmp/x1"), array_replace($env, ['BACKUP_PASSPHRASE_FILE' => "$tmp/bad"]));
    $check($rc !== 0 && str_contains($out, 'déchiffrement impossible'), 'mauvaise phrase secrète refusée');
    $copy = "$tmp/alt.tar.gz.gpg"; copy($archives[0], $copy);
    file_put_contents("$copy.sha256", str_replace(basename($archives[0]), 'alt.tar.gz.gpg', (string)file_get_contents($archives[0] . '.sha256')));
    $fh = fopen($copy, 'r+b'); fseek($fh, 3000); fwrite($fh, 'X'); fclose($fh);
    [$rc, $out] = $run('scripts/restore.sh ' . escapeshellarg($copy) . ' --target-dir ' . escapeshellarg("$tmp/x2"), $env);
    $check($rc !== 0 && str_contains($out, 'somme de contrôle incorrecte'), 'archive altérée refusée (somme de contrôle)');
    [$rc, $out] = $run('scripts/restore.sh ' . escapeshellarg($archives[0]) . ' --target-db ' . escapeshellarg($dbName) . ' --target-dir ' . escapeshellarg("$tmp/x3"), $env);
    $check($rc !== 0 && str_contains($out, 'sans --production'), 'écrasement de la base en service sans --production refusé');
    [$rc, $out] = $run('scripts/restore.sh ' . escapeshellarg($archives[0]) . ' --production --target-dir ' . escapeshellarg("$tmp/x4"), array_replace($env, ['FB_RESTORE_CONFIRM' => 'autre']));
    $check($rc !== 0 && str_contains($out, 'confirmation incorrecte'), '--production avec une mauvaise confirmation refusé');

    // Rotation : 40 archives factices anciennes, conservation 3 / 2 / 2, noms inattendus intouchés
    $rot = "$tmp/rot"; mkdir($rot);
    for ($i = 1; $i <= 40; $i++) { $d = gmdate('Ymd', strtotime("2026-11-20 -$i days")); touch("$rot/familyboard-{$d}T030000Z.tar.gz"); file_put_contents("$rot/familyboard-{$d}T030000Z.tar.gz.sha256", 'x'); }
    touch("$rot/notes.txt");
    $renv = ['FB_BACKUP_ENV' => '/nonexistent', 'FB_APP_DIR' => $root, 'BACKUP_DIR' => $rot, 'BACKUP_ALLOW_PLAINTEXT' => '1', 'STATUS_FILE' => "$tmp/rot.json",
             'RETENTION_DAILY' => '3', 'RETENTION_WEEKLY' => '2', 'RETENTION_MONTHLY' => '2', 'NEXTCLOUD_DB' => '', 'NEXTCLOUD_DATA_DIR' => '', 'NEXTCLOUD_OCC' => '',
             'VAULTWARDEN_DATA_DIR' => '', 'LDAP_BACKUP' => '0', 'OFFSITE_CMD' => ''];
    [$rc, $out] = $run('scripts/backup.sh', $renv);
    $kept = array_values(array_filter(scandir($rot), fn ($f) => str_starts_with($f, 'familyboard-2') && !str_ends_with($f, '.sha256')));
    $check($rc === 0 && count($kept) >= 4 && count($kept) <= 3 + 2 + 2, 'rotation : de 4 à 7 archives conservées sur 41 (obtenu ' . count($kept) . ')');
    $check(is_file("$rot/notes.txt"), 'rotation : un fichier inattendu n\'est jamais supprimé');
    $orphans = array_filter(glob("$rot/*.sha256") ?: [], fn ($f) => !is_file(substr($f, 0, -7)));
    $check(!$orphans, 'rotation : aucune somme de contrôle orpheline');
    $check(count(array_filter($kept, fn ($f) => str_contains($f, gmdate('Ymd')))) === 1, 'rotation : la sauvegarde du jour est conservée');

    if (str_starts_with($tmp, sys_get_temp_dir() . '/fbbackuptest_')) exec('rm -rf ' . escapeshellarg($tmp));
}

foreach ($skipped as $s) echo "(ignoré : $s)\n";
echo "Scripts de sauvegarde : $pass vérification(s) réussie(s), $fail échec(s)\n";
exit($fail ? 1 : 0);
