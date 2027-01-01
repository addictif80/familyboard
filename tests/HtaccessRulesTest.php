<?php
/**
 * Règles d'interdiction du .htaccess racine : les chemins sensibles (config, code, SQL, dépendances, outillage…) sont
 * refusés [F], les pages et ressources publiques ne le sont pas, et ces règles passent AVANT « fichier existant → servir
 * tel quel » (sinon elles ne protégeraient rien). Émule les RewriteRule [F] avec preg_match (PCRE, comme Apache et
 * OpenLiteSpeed). Sans base de données.
 *
 * Usage : php tests/HtaccessRulesTest.php
 */
$lines = file(__DIR__ . '/../.htaccess', FILE_IGNORE_NEW_LINES);
$deny = []; $firstDeny = null; $serveExisting = null;
foreach ($lines as $i => $line) {
    if (preg_match('/^RewriteRule\s+(\S+)\s+-\s+\[F,L\]$/', trim($line), $m)) { $deny[] = $m[1]; $firstDeny ??= $i; }
    if ($serveExisting === null && str_contains($line, 'REQUEST_FILENAME} -f')) $serveExisting = $i;
}
$fail = 0;
$check = function (bool $ok, string $msg) use (&$fail) { if (!$ok) { echo "✗ $msg\n"; $fail++; } };
$check(count($deny) >= 3, 'règles de refus présentes (' . count($deny) . ')');
$check($firstDeny !== null && $serveExisting !== null && $firstDeny < $serveExisting, 'les refus passent avant « fichier existant → servir tel quel »');
$blocked = fn (string $path) => array_filter($deny, fn ($re) => preg_match('~' . str_replace('~', '\~', $re) . '~', $path) === 1) !== [];

foreach ([
    'config/config.php', 'config/config.local.php', 'database/schema.sql', 'database/add_user_nav.sql', 'src/Core/Database.php',
    'templates/layout.php', 'storage/app_key.bin', 'tools/reset-admin-credentials.php', 'tests/UiTest.php', 'docs/abmailserver-scan-contract.md',
    'vendor/autoload.php', 'vendor/maxmind-db/reader/composer.json', 'app/build.gradle.kts', 'archive/android/app/build.gradle.kts', 'archive/android/gradlew', 'design/maquette.png', 'scripts/build.sh',
    'cron.php', 'composer.json', 'composer.lock', 'composer.phar', 'gradlew', 'gradlew.bat', 'build.gradle.kts', 'settings.gradle.kts',
    'README.md', '.git/config', '.gitignore', '.user.ini', '.htaccess', '.github/workflows/x.yml', 'database', 'config/',
    'public/notes.sql', 'dump.sql', 'backup.bak', 'debug.log', '.env',
] as $path) $check($blocked($path), "« $path » doit être refusé");

foreach ([
    '', 'index.php', 'sw.js', 'login', 'tasks', 'tasks/list/3/pdf', 'admin/storage/ldap/test', 'admin/databases', 'api/search',
    'public/css/app.css', 'public/js/app.js', 'public/js/vendor/qrcode.min.js', 'public/icons/icon.svg', 'public/uploads/photo.jpg',
    'public/manifest.json', '.well-known/acme-challenge/token', '.well-known/security.txt', 'storage-info', 'configuration', 'sources',
    'docsify', 'appli-mobile', 'settings/securite', 'notifications', 'share/list/abc',
] as $path) $check(!$blocked($path), "« $path » ne doit pas être refusé");

printf(".htaccess racine : %d règle(s) de refus, %d échec(s)\n", count($deny), $fail);
exit($fail ? 1 : 0);
