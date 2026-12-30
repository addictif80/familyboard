<?php
/**
 * App\Core\Url : adresse publique de l'application pour les liens absolus (e-mails, partages, flux ICS, retours Stripe).
 *
 * Verrouille deux défauts constatés :
 *  - derrière un proxy TLS, les liens commençaient par « http:// » ;
 *  - l'en-tête Host choisi par le client servait à construire le lien d'un e-mail de réinitialisation de mot de passe
 *    (détournement de compte : « Host: attaquant.example » => lien vers l'attaquant avec le jeton valide).
 * Vérifie aussi, par analyse statique, qu'aucun code ne relit plus $_SERVER['HTTPS'] / HTTP_HOST en dehors de Url, ClientIp
 * et Session, et que les URL de retour Stripe sont absolues. Sans base de données.
 *
 * Usage : php tests/UrlTest.php
 */
$root = dirname(__DIR__);

if (($argv[1] ?? '') === '--child') {
    // Sous-processus : BASE_URL est une constante, on en teste plusieurs valeurs dans des processus séparés.
    define('BASE_URL', $argv[2] ?? '');
    spl_autoload_register(function (string $class) use ($root) {
        if (str_starts_with($class, 'App\\')) { $f = $root . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php'; if (is_file($f)) require $f; }
    });
    putenv('APP_URL=' . ($argv[3] ?? ''));
    $_SERVER['HTTP_HOST'] = 'board.example';
    echo \App\Core\Url::absolute('/invite/abc');
    exit(0);
}

define('BASE_URL', '');
spl_autoload_register(function (string $class) use ($root) {
    if (str_starts_with($class, 'App\\')) { $f = $root . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php'; if (is_file($f)) require $f; }
});
use App\Core\ClientIp;
use App\Core\Url;

$fail = 0; $pass = 0;
$check = function (bool $ok, string $msg) use (&$fail, &$pass) { if ($ok) { $pass++; } else { echo "✗ $msg\n"; $fail++; } };
$req = function (array $server, ?string $appUrl = null): string {
    foreach (['HTTPS', 'HTTP_HOST', 'HTTP_X_FORWARDED_PROTO', 'HTTP_X_FORWARDED_HOST', 'REMOTE_ADDR'] as $k) unset($_SERVER[$k]);
    foreach ($server as $k => $v) $_SERVER[$k] = $v;
    putenv($appUrl === null ? 'APP_URL' : 'APP_URL=' . $appUrl);
    ClientIp::reset();
    return Url::origin();
};
putenv('TRUSTED_PROXIES');   // liste par défaut : boucle locale, Tailnet, réseaux Docker

// ── Adresse fixée (APP_URL) : autoritaire, jamais le client ──
$check($req(['HTTP_HOST' => 'attaquant.example', 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_HOST' => 'attaquant.example'], 'https://board.example') === 'https://board.example', 'APP_URL l\'emporte sur Host et X-Forwarded-Host (lien de réinitialisation non détournable)');
$check($req(['HTTP_HOST' => 'board.example', 'REMOTE_ADDR' => '203.0.113.9'], 'http://board.example') === 'http://board.example', 'APP_URL en http reste en http (installation locale)');
$check(Url::configured() === 'http://board.example' && Url::isPinned(), 'isPinned() vrai quand APP_URL est définie');
putenv('APP_URL=https://Board.Example:8443/familyboard/');
$check(Url::configured() === 'https://board.example:8443', 'APP_URL normalisée (casse, port, chemin ignoré)');
foreach (['javascript:alert(1)', 'ftp://board.example', 'board.example', 'https://', 'https://a b.example', "https://x.test\r\nBcc: z@z.test"] as $bad) {
    putenv('APP_URL=' . $bad);
    $check(Url::configured() === null, 'APP_URL invalide ignorée : ' . json_encode($bad));
}

// ── Sans APP_URL : repli sur la requête, avec confiance limitée aux proxys ──
$check($req(['HTTP_HOST' => 'board.test', 'REMOTE_ADDR' => '203.0.113.9']) === 'http://board.test', 'connexion directe en HTTP => http://');
$check($req(['HTTP_HOST' => 'board.test', 'REMOTE_ADDR' => '203.0.113.9', 'HTTPS' => 'on']) === 'https://board.test', 'connexion directe en HTTPS => https://');
$check($req(['HTTP_HOST' => 'board.test', 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_PROTO' => 'https']) === 'https://board.test', 'proxy de confiance + X-Forwarded-Proto: https => https:// (plus de lien « http:// » derrière nginx proxy manager)');
$check($req(['HTTP_HOST' => 'board.test', 'REMOTE_ADDR' => '100.101.102.103', 'HTTP_X_FORWARDED_PROTO' => 'https']) === 'https://board.test', 'proxy sur le Tailnet (100.64.0.0/10) de confiance par défaut');
$check($req(['HTTP_HOST' => 'board.test', 'REMOTE_ADDR' => '203.0.113.9', 'HTTP_X_FORWARDED_PROTO' => 'https']) === 'http://board.test', 'X-Forwarded-Proto d\'un client quelconque ignoré');
$check($req(['HTTP_HOST' => 'a.test', 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_HOST' => 'public.example, a.test']) === 'http://public.example', 'X-Forwarded-Host d\'un proxy de confiance : premier élément');
$check($req(['HTTP_HOST' => 'a.test', 'REMOTE_ADDR' => '203.0.113.9', 'HTTP_X_FORWARDED_HOST' => 'attaquant.example']) === 'http://a.test', 'X-Forwarded-Host d\'un client quelconque ignoré');
putenv('TRUSTED_PROXIES=none'); ClientIp::reset();
$check($req(['HTTP_HOST' => 'board.test', 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_PROTO' => 'https']) === 'http://board.test', 'TRUSTED_PROXIES=none : aucun en-tête de transfert cru');
putenv('TRUSTED_PROXIES');

// ── Validation de l'hôte ──
foreach (['evil.example/path', 'a b.example', 'user@evil.example', "x.example\r\nBcc: z", '-bad.example', 'bad-.example', str_repeat('a', 300) . '.example', 'a..example', 'ex.ample:99999999', '<script>'] as $h) {
    $o = $req(['HTTP_HOST' => $h, 'REMOTE_ADDR' => '203.0.113.9']);
    $check($o === 'http://localhost', 'hôte invalide refusé : ' . json_encode(substr($h, 0, 30)) . ' => ' . $o);
}
foreach (['board.test', 'board.test:8080', 'a-b.c-d.example', 'localhost', '127.0.0.1:8080', '[::1]:8080', 'BOARD.Test'] as $h) {
    $o = $req(['HTTP_HOST' => $h, 'REMOTE_ADDR' => '203.0.113.9']);
    $check($o === 'http://' . strtolower($h), 'hôte valide accepté : ' . $h . ' => ' . $o);
}

// En ligne de commande, un Host vide signifie « pas de requête » : repli historique (en web, ce serait « localhost »).
$check($req(['HTTP_HOST' => '', 'REMOTE_ADDR' => '203.0.113.9']) === Url::CLI_FALLBACK, 'Host vide en ligne de commande => repli historique');

// ── Contexte sans requête (cron) ──
foreach (['HTTPS', 'HTTP_HOST', 'HTTP_X_FORWARDED_PROTO', 'HTTP_X_FORWARDED_HOST', 'REMOTE_ADDR'] as $k) unset($_SERVER[$k]);
putenv('APP_URL');
$check(Url::origin() === Url::CLI_FALLBACK, 'sans requête ni APP_URL : repli historique');
putenv('APP_URL=https://board.example');
$check(Url::origin() === 'https://board.example', 'sans requête avec APP_URL : APP_URL');

// ── BASE_URL (processus séparés, la constante ne se redéfinit pas) ──
$child = fn (string $base, string $appUrl) => trim((string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --child ' . escapeshellarg($base) . ' ' . escapeshellarg($appUrl) . ' 2>&1'));
$check($child('', 'https://board.example') === 'https://board.example/invite/abc', 'absolute() à la racine');
$check($child('/familyboard', 'https://board.example') === 'https://board.example/familyboard/invite/abc', 'absolute() avec BASE_URL en sous-dossier');
$check($child('https://ancien.example', '') === 'https://ancien.example/invite/abc', 'BASE_URL contenant déjà le domaine : pas de duplication');
$check($child('', '') === 'http://board.example/invite/abc', 'sans APP_URL : repli sur la requête');
$check(Url::absolute() === 'https://board.example', 'absolute() sans chemin = base');

// ── Analyse statique ──
$allowed = ['src/Core/Url.php', 'src/Core/ClientIp.php', 'src/Core/Session.php'];
$iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/src", FilesystemIterator::SKIP_DOTS));
$offenders = [];
foreach (array_merge(iterator_to_array($iter), iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/templates", FilesystemIterator::SKIP_DOTS)))) as $f) {
    if ($f->getExtension() !== 'php') continue;
    $rel = substr($f->getPathname(), strlen($root) + 1);
    if (in_array($rel, $allowed, true)) continue;
    if (preg_match('/\$_SERVER\[\s*[\'"](HTTPS|HTTP_HOST|HTTP_X_FORWARDED_(?:PROTO|HOST))[\'"]\s*\]/', (string)file_get_contents($f->getPathname()))) $offenders[] = $rel;
}
$check(!$offenders, 'aucun code ne relit HTTPS / HTTP_HOST / X-Forwarded-* en dehors de Url, ClientIp et Session : ' . implode(', ', $offenders));
$check(!preg_match('/getenv\(\s*[\'"]APP_URL/', (string)file_get_contents("$root/src/Controllers/Admin/CommunicationController.php") . (string)file_get_contents("$root/src/Core/EmailLayout.php") . (string)file_get_contents("$root/src/Core/UserSessions.php")), 'plus de lecture directe de getenv(\'APP_URL\') dans les e-mails');
$stripe = (string)file_get_contents("$root/src/Controllers/SubscriptionController.php") . (string)file_get_contents("$root/src/Controllers/MemberStorageController.php");
$check(!preg_match('/_url\'\s*=>\s*BASE_URL/', $stripe) && substr_count($stripe, "Url::absolute('") >= 6, 'les URL de retour Stripe (success/cancel/return) sont absolues');

echo "Url : $pass vérification(s) réussie(s), $fail échec(s)\n";
exit($fail ? 1 : 0);
