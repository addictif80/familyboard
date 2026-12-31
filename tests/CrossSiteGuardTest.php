<?php
/**
 * App\Core\CrossSiteGuard : les écritures venant d'un autre site sont refusées, tout le reste passe.
 * Sans base. Usage : php tests/CrossSiteGuardTest.php
 */
$root = dirname(__DIR__);
require_once $root . '/src/Core/CrossSiteGuard.php';
use App\Core\CrossSiteGuard as G;

$fail = 0; $pass = 0;
$check = function (bool $ok, string $msg) use (&$fail, &$pass) { if ($ok) { $pass++; } else { echo "✗ $msg\n"; $fail++; } };
$hosts = ['board.example'];
$req = fn (string $method, array $h = []) => array_merge(['REQUEST_METHOD' => $method], $h);

// Lectures : jamais bloquées, quelle que soit l'origine
foreach (['GET', 'HEAD', 'OPTIONS'] as $m) $check(!G::isCrossSiteWrite($req($m, ['HTTP_SEC_FETCH_SITE' => 'cross-site']), $hosts), "$m inter-sites : non concerné");

foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $m) {
    $check(G::isCrossSiteWrite($req($m, ['HTTP_SEC_FETCH_SITE' => 'cross-site']), $hosts), "$m cross-site : refusé");
    $check(G::isCrossSiteWrite($req($m, ['HTTP_SEC_FETCH_SITE' => 'same-site']), $hosts), "$m same-site (autre sous-domaine) : refusé");
    $check(!G::isCrossSiteWrite($req($m, ['HTTP_SEC_FETCH_SITE' => 'same-origin']), $hosts), "$m same-origin : accepté");
    $check(!G::isCrossSiteWrite($req($m, ['HTTP_SEC_FETCH_SITE' => 'none']), $hosts), "$m action directe de l'utilisateur : accepté");
}
$check(G::isCrossSiteWrite($req('post', ['HTTP_SEC_FETCH_SITE' => 'cross-site']), $hosts), 'méthode en minuscules : reconnue');
$check(G::isCrossSiteWrite($req('POST', ['HTTP_SEC_FETCH_SITE' => 'Cross-Site']), $hosts), 'valeur en majuscules : reconnue');

// Sec-Fetch-Site prime sur Origin (un Origin favorable ne rattrape pas un cross-site)
$check(G::isCrossSiteWrite($req('POST', ['HTTP_SEC_FETCH_SITE' => 'cross-site', 'HTTP_ORIGIN' => 'https://board.example']), $hosts), 'cross-site avec Origin de l\'application : refusé (Sec-Fetch-Site prime)');
$check(!G::isCrossSiteWrite($req('POST', ['HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_ORIGIN' => 'https://evil.example']), $hosts), 'same-origin : l\'en-tête non falsifiable du navigateur prime');

// Anciens navigateurs : Origin puis Referer
$check(!G::isCrossSiteWrite($req('POST', ['HTTP_ORIGIN' => 'https://board.example']), $hosts), 'Origin de l\'application : accepté');
$check(!G::isCrossSiteWrite($req('POST', ['HTTP_ORIGIN' => 'http://BOARD.example:8080']), $hosts), 'Origin avec port et casse différente : accepté (hôte comparé)');
$check(G::isCrossSiteWrite($req('POST', ['HTTP_ORIGIN' => 'https://evil.example']), $hosts), 'Origin étranger : refusé');
$check(G::isCrossSiteWrite($req('POST', ['HTTP_ORIGIN' => 'https://board.example.evil.example']), $hosts), 'Origin qui commence par l\'hôte : refusé');
$check(G::isCrossSiteWrite($req('POST', ['HTTP_ORIGIN' => 'https://evil.example/board.example']), $hosts), 'hôte dans le chemin : refusé');
$check(G::isCrossSiteWrite($req('POST', ['HTTP_ORIGIN' => 'null']), $hosts), 'Origin « null » (iframe isolée, redirection) : refusé');
$check(G::isCrossSiteWrite($req('POST', ['HTTP_ORIGIN' => 'not a url']), $hosts), 'Origin illisible : refusé');
$check(!G::isCrossSiteWrite($req('POST', ['HTTP_REFERER' => 'https://board.example/settings']), $hosts), 'Referer de l\'application : accepté');
$check(G::isCrossSiteWrite($req('POST', ['HTTP_REFERER' => 'https://evil.example/page']), $hosts), 'Referer étranger : refusé');
$check(G::isCrossSiteWrite($req('POST', ['HTTP_ORIGIN' => 'https://evil.example', 'HTTP_REFERER' => 'https://board.example/']), $hosts), 'Origin étranger avec Referer favorable : refusé (Origin prime)');
$check(!G::isCrossSiteWrite($req('POST', ['HTTP_ORIGIN' => '', 'HTTP_REFERER' => 'https://board.example/']), $hosts), 'Origin vide : on regarde le Referer');

// Clients sans navigateur (webhooks Stripe, scan de courrier, cron) : aucun en-tête, acceptés
$check(!G::isCrossSiteWrite($req('POST'), $hosts), 'appel serveur à serveur sans en-tête de navigateur : accepté (webhook Stripe, scan)');
$check(!G::isCrossSiteWrite($req('POST', ['HTTP_USER_AGENT' => 'Stripe/1.0']), $hosts), 'webhook avec User-Agent : accepté');

// Plusieurs hôtes autorisés (APP_URL et hôte de la requête)
$check(!G::isCrossSiteWrite($req('POST', ['HTTP_ORIGIN' => 'https://alias.example']), ['board.example', 'alias.example']), 'second hôte autorisé : accepté');

// Câblage
$router = (string)file_get_contents($root . '/src/Core/Router.php');
$check(str_contains($router, 'CrossSiteGuard::enforce()') && strpos($router, 'CrossSiteGuard::enforce()') < strpos($router, '$routes = $this->routes'), 'le routeur applique la garde avant toute route');
$idx = (string)file_get_contents($root . '/index.php');
$check(str_contains($idx, "\$router->post('/admin/logout'"), '/admin/logout accepte le POST');
$shell = (string)file_get_contents($root . '/templates/admin/shell_start.php');
$check(!str_contains($shell, 'href="<?= BASE_URL ?>/admin/logout"') && str_contains($shell, 'action="<?= BASE_URL ?>/admin/logout"'), 'le menu admin déconnecte par un formulaire POST, plus par un lien');

echo "Garde inter-sites : $pass vérification(s) réussie(s), $fail échec(s)\n";
exit($fail ? 1 : 0);
