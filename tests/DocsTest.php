<?php
/** Documentation : le README présente une application web, ses liens internes existent, et plus aucune trace de l'ancien client. */
define('BASE_PATH', dirname(__DIR__));
$pass = 0; $fail = 0;
function check(string $l, bool $ok): void { global $pass, $fail; if ($ok) $pass++; else { $fail++; echo "ÉCHEC : $l\n"; } }

$readme = file_get_contents(BASE_PATH . '/README.md');
check('présenté comme application web / PWA', stripos($readme, 'PWA') !== false && stripos($readme, 'application web') !== false || stripos($readme, 'web') !== false);
foreach (['Kotlin + Jetpack', 'Room Database', 'GitHub Releases', 'foreground service', './gradlew'] as $old) {
    check("plus de trace de « $old »", stripos($readme, $old) === false);
}
preg_match_all('/\]\(((?:docs|archive)\/[^)#]+)/', $readme, $m);
check('le README renvoie vers des documents', count($m[1]) >= 8);
foreach (array_unique($m[1]) as $path) check("lien interne existant : $path", file_exists(BASE_PATH . '/' . $path));
foreach (['docs/INSTALLATION.md', 'docs/ROADMAP.md', 'docs/RGPD.md', 'docs/JOURNAL_INTEGRITE.md', 'docs/INTEGRATIONS.md', 'docs/MONETISATION.md', 'docs/WEBHOOKS.md', 'docs/CSP.md', 'docs/PACKS.md', 'docs/NOTIFICATIONS_NTFY_GOTIFY.md', 'docs/MIGRATION_UPLOADS.md'] as $f) check("$f présent", is_file(BASE_PATH . '/' . $f));
check('config.local.php.example documente APP_URL', str_contains(file_get_contents(BASE_PATH . '/config/config.local.php.example'), 'APP_URL'));

echo "\n$pass vérification(s) réussie(s), $fail échec(s).\n";
exit($fail ? 1 : 0);
