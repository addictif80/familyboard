<?php
/**
 * Content-Security-Policy (App\Core\Csp) : script-src sans 'unsafe-inline' mais avec un nonce ; chaque <script> en ligne des gabarits porte le nonce ;
 * en-tête réellement envoyé par l'application (serveur PHP intégré), nonce différent à chaque requête et identique entre l'en-tête et les balises.
 * La partie HTTP exige FB_TEST_DB_OK=1 (et la base de test configurée) ; la partie statique tourne toujours.
 */
$root = dirname(__DIR__);
require $root . '/src/Core/Csp.php';
use App\Core\Csp;
$pass = 0; $fail = 0;
function check(string $l, bool $ok): void { global $pass, $fail; if ($ok) $pass++; else { $fail++; echo "ÉCHEC : $l\n"; } }

// ── Politique ──
$p = Csp::policy();
preg_match("/script-src ([^;]*);/", $p, $m); $scriptSrc = $m[1] ?? '';
check("script-src : 'self' + nonce, sans 'unsafe-inline' ni 'unsafe-eval'", str_contains($scriptSrc, "'self'") && str_contains($scriptSrc, "'nonce-") && !str_contains($scriptSrc, 'unsafe'));
check("script-src-attr : 'none' (plus aucun gestionnaire en ligne, voir InlineHandlersTest)", str_contains($p, "script-src-attr 'none'") && !str_contains($p, "script-src-attr 'unsafe-inline'"));
check('objets et base interdits, formulaires limités à l\'origine', str_contains($p, "object-src 'none'") && str_contains($p, "base-uri 'self'") && str_contains($p, "form-action 'self'") && str_contains($p, "frame-ancestors 'self'"));
check('aucun domaine tiers de script', !preg_match('#script-src[^;]*https?://#', $p));
check('nonce : 22 caractères base64url, stable dans une requête', preg_match('/^[A-Za-z0-9_-]{22}$/', Csp::nonce()) === 1 && Csp::nonce() === Csp::nonce());

// ── Gabarits et sources : tout <script> en ligne porte le nonce ──
$bare = []; $inlineTotal = 0;
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/templates", FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if ($f->getExtension() !== 'php') continue;
    $t = (string)file_get_contents($f->getPathname());
    preg_match_all('/<script\b([^>]*)>/i', $t, $mm);
    foreach ($mm[1] as $attrs) {
        if (preg_match('/\bsrc\s*=/i', $attrs)) continue;                          // script externe : couvert par 'self'
        if (preg_match('/type\s*=\s*["\'](application\/(ld\+)?json|text\/template)/i', $attrs)) continue;   // bloc de données, jamais exécuté
        $inlineTotal++;
        if (!str_contains($attrs, 'Csp::nonce()')) $bare[] = str_replace("$root/", '', $f->getPathname());
    }
}
check('au moins 60 scripts en ligne repérés (le contrôle regarde bien quelque chose)', $inlineTotal >= 60);
check('aucun <script> en ligne sans nonce dans templates/' . ($bare ? ' : ' . implode(', ', array_unique($bare)) : ''), !$bare);
$srcBare = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/src", FilesystemIterator::SKIP_DOTS)) as $f) {
    if ($f->getExtension() !== 'php' || str_ends_with($f->getPathname(), 'Csp.php')) continue;
    if (preg_match('/<script>(?!\s*<\/script>)/', (string)file_get_contents($f->getPathname()))) $srcBare[] = basename($f->getPathname());
}
check('aucun <script> nu émis par src/' . ($srcBare ? ' : ' . implode(', ', $srcBare) : ''), !$srcBare);
check('index.php n\'écrit plus la politique à la main', !str_contains((string)file_get_contents("$root/index.php"), "script-src 'self' 'unsafe-inline'"));

// ── En-tête réel (serveur intégré) ──
if (getenv('FB_TEST_DB_OK') === '1') {
    $sock = stream_socket_server('tcp://127.0.0.1:0'); $port = (int)parse_url(stream_socket_get_name($sock, false), PHP_URL_PORT); fclose($sock);
    $proc = proc_open([PHP_BINARY, '-d', 'display_errors=0', '-S', "127.0.0.1:$port", '-t', $root, "$root/index.php"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, $root, getenv());
    register_shutdown_function(function () use (&$proc) { if (is_resource($proc)) { proc_terminate($proc); proc_close($proc); } });
    for ($i = 0; $i < 40; $i++) { if (@fsockopen('127.0.0.1', $port)) break; usleep(100000); }
    $get = function (string $path) use ($port): array {
        $ctx = stream_context_create(['http' => ['timeout' => 10, 'ignore_errors' => true, 'follow_location' => 0]]);
        $body = (string)@file_get_contents("http://127.0.0.1:$port$path", false, $ctx);
        return [$http_response_header ?? [], $body];
    };
    $nonces = [];
    foreach (['/login', '/register', '/'] as $path) {
        [$h, $body] = $get($path);
        $csp = ''; foreach ($h as $line) if (stripos($line, 'Content-Security-Policy:') === 0) $csp = $line;
        preg_match("/'nonce-([A-Za-z0-9_-]+)'/", $csp, $n);
        check("$path : en-tête CSP avec nonce, sans unsafe-inline dans script-src", !empty($n[1]) && !preg_match("/script-src [^;]*unsafe/", $csp));
        if (!empty($n[1])) {
            $nonces[] = $n[1];
            preg_match_all('/<script\b([^>]*)>/i', $body, $mm);
            $bad = 0; $withNonce = 0;
            foreach ($mm[1] as $a) {
                if (preg_match('/\bsrc\s*=/i', $a) || preg_match('/type\s*=\s*["\']application\//i', $a)) continue;
                if (str_contains($a, 'nonce="' . $n[1] . '"')) $withNonce++; else $bad++;
            }
            check("$path : tous les <script> en ligne portent le nonce de l'en-tête ($withNonce)", $bad === 0);
        }
    }
    check('le nonce change à chaque requête', count($nonces) >= 2 && count(array_unique($nonces)) === count($nonces));
} else { echo "(partie HTTP ignorée : FB_TEST_DB_OK non défini)\n"; }
echo "\n$pass vérification(s) réussie(s), $fail échec(s).\n";
exit($fail ? 1 : 0);
