<?php
/**
 * ClientIp : résolution de l'IP réelle derrière nginx proxy manager, sans se laisser tromper par un
 * X-Forwarded-For forgé par le visiteur. Sans base de données.
 *
 * Usage : php tests/ClientIpTest.php
 */
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});
use App\Core\ClientIp;

$fail = 0;
$case = function (string $name, array $server, ?string $expected) use (&$fail) {
    foreach (['REMOTE_ADDR', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP'] as $k) unset($_SERVER[$k]);
    foreach ($server as $k => $v) $_SERVER[$k] = $v;
    $got = ClientIp::resolve();
    if ($got !== $expected) { echo "✗ $name : attendu " . var_export($expected, true) . ', obtenu ' . var_export($got, true) . "\n"; $fail++; }
};

// Montage de l'utilisateur : nginx proxy manager sur le Tailnet (100.x) devant l'application.
$case('NPM, client normal', ['REMOTE_ADDR' => '100.101.102.103', 'HTTP_X_FORWARDED_FOR' => '82.65.12.34', 'HTTP_X_REAL_IP' => '82.65.12.34'], '82.65.12.34');
$case('NPM, XFF forgé par le client (faux, vraie)', ['REMOTE_ADDR' => '100.101.102.103', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4, 82.65.12.34'], '82.65.12.34');
$case('NPM, XFF forgé multiple', ['REMOTE_ADDR' => '100.101.102.103', 'HTTP_X_FORWARDED_FOR' => '1.1.1.1, 2.2.2.2, 82.65.12.34'], '82.65.12.34');
$case('NPM, X-Real-IP seul', ['REMOTE_ADDR' => '100.101.102.103', 'HTTP_X_REAL_IP' => '82.65.12.34'], '82.65.12.34');
$case('NPM, XFF avec le proxy à la fin', ['REMOTE_ADDR' => '100.101.102.103', 'HTTP_X_FORWARDED_FOR' => '82.65.12.34, 100.101.102.103'], '82.65.12.34');
$case('NPM + second proxy Tailnet', ['REMOTE_ADDR' => '100.101.102.103', 'HTTP_X_FORWARDED_FOR' => '82.65.12.34, 100.64.0.9'], '82.65.12.34');
$case('NPM, client IPv6', ['REMOTE_ADDR' => '100.101.102.103', 'HTTP_X_FORWARDED_FOR' => '2a01:e0a:1:2::3'], '2a01:e0a:1:2::3');
$case('NPM, XFF avec valeur invalide', ['REMOTE_ADDR' => '100.101.102.103', 'HTTP_X_FORWARDED_FOR' => 'pas-une-ip, 82.65.12.34'], '82.65.12.34');
$case('NPM, XFF entièrement invalide', ['REMOTE_ADDR' => '100.101.102.103', 'HTTP_X_FORWARDED_FOR' => 'n’importe quoi'], '100.101.102.103');
$case('proxy Docker (172.18)', ['REMOTE_ADDR' => '172.18.0.2', 'HTTP_X_FORWARDED_FOR' => '82.65.12.34'], '82.65.12.34');
$case('proxy en boucle locale', ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '82.65.12.34'], '82.65.12.34');
$case('chaîne entièrement interne', ['REMOTE_ADDR' => '100.101.102.103', 'HTTP_X_FORWARDED_FOR' => '100.64.0.5'], '100.101.102.103');

// Connexion directe : les en-têtes sont ignorés, même bien formés.
$case('accès direct, XFF forgé ignoré', ['REMOTE_ADDR' => '82.65.12.34', 'HTTP_X_FORWARDED_FOR' => '9.9.9.9', 'HTTP_X_REAL_IP' => '9.9.9.9'], '82.65.12.34');
$case('visiteur du LAN (192.168) : en-têtes ignorés', ['REMOTE_ADDR' => '192.168.1.50', 'HTTP_X_FORWARDED_FOR' => '9.9.9.9'], '192.168.1.50');
$case('visiteur 10.x : en-têtes ignorés', ['REMOTE_ADDR' => '10.0.0.7', 'HTTP_X_REAL_IP' => '9.9.9.9'], '10.0.0.7');
$case('CLI sans REMOTE_ADDR', [], null);

// Plages CIDR.
$cidr = [
    ['100.64.0.1', '100.64.0.0/10', true], ['100.127.255.254', '100.64.0.0/10', true], ['100.128.0.1', '100.64.0.0/10', false],
    ['172.31.255.255', '172.16.0.0/12', true], ['172.32.0.1', '172.16.0.0/12', false], ['10.1.2.3', '10.1.2.3', true], ['10.1.2.4', '10.1.2.3', false],
    ['fd7a:115c:a1e0::1', 'fd7a:115c:a1e0::/48', true], ['fd7b::1', 'fd7a:115c:a1e0::/48', false], ['1.2.3.4', 'fd7a::/48', false], ['::1', '::1/128', true],
    ['192.168.1.1', '192.168.0.0/23', true], ['192.168.2.1', '192.168.0.0/23', false],
];
foreach ($cidr as [$ip, $range, $exp]) if (ClientIp::inRange($ip, $range) !== $exp) { echo "✗ inRange($ip, $range) devrait valoir " . var_export($exp, true) . "\n"; $fail++; }

// Configuration personnalisée : TRUSTED_PROXIES.
putenv('TRUSTED_PROXIES=192.168.1.10, 10.9.0.0/16'); ClientIp::reset();
$case('proxy configuré (IP exacte)', ['REMOTE_ADDR' => '192.168.1.10', 'HTTP_X_FORWARDED_FOR' => '82.65.12.34'], '82.65.12.34');
$case('proxy configuré (CIDR)', ['REMOTE_ADDR' => '10.9.3.4', 'HTTP_X_FORWARDED_FOR' => '82.65.12.34'], '82.65.12.34');
$case('Tailnet plus de confiance quand la liste est remplacée', ['REMOTE_ADDR' => '100.101.102.103', 'HTTP_X_FORWARDED_FOR' => '9.9.9.9'], '100.101.102.103');
putenv('TRUSTED_PROXIES=none'); ClientIp::reset();
$case('« none » : jamais confiance', ['REMOTE_ADDR' => '100.101.102.103', 'HTTP_X_FORWARDED_FOR' => '82.65.12.34'], '100.101.102.103');
putenv('TRUSTED_PROXIES'); ClientIp::reset();

// ── GeoIp : sans base ni en-têtes, « Lieu inconnu » ; IP privées/Tailnet = « Réseau local » ──
require_once __DIR__ . '/../config/config.php';
// Une constante TRUSTED_PROXIES (config.local.php) l'emporte sur la variable d'environnement et change quels proxys sont crus : ces
// cas supposent la liste par défaut (boucle locale, Tailnet, Docker). Sur un serveur configuré autrement, on ne les exécute pas.
if (defined('TRUSTED_PROXIES')) {
    echo "(cas GeoIp ignorés : TRUSTED_PROXIES est défini par la configuration, la liste par défaut ne s'applique pas)\n";
    printf("ClientIp : %d échec(s)\n", $fail);
    exit($fail ? 1 : 0);
}
use App\Core\GeoIp;
$g = function (string $name, array $server, string $ip, string $expectLabel) use (&$fail) {
    foreach (['REMOTE_ADDR', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CF_IPCOUNTRY', 'HTTP_CF_IPCITY', 'HTTP_X_GEO_COUNTRY', 'HTTP_X_GEO_CITY'] as $k) unset($_SERVER[$k]);
    foreach ($server as $k => $v) $_SERVER[$k] = $v;
    $got = GeoIp::lookup($ip)['label'];
    if ($got !== $expectLabel) { echo "✗ GeoIp $name : attendu « $expectLabel », obtenu « $got »\n"; $fail++; }
};
$g('IP privée', ['REMOTE_ADDR' => '100.101.102.103'], '192.168.1.5', 'Réseau local');
$g('IP Tailnet', ['REMOTE_ADDR' => '100.101.102.103'], '100.64.1.1', 'Réseau local');
$g('IP publique sans source', ['REMOTE_ADDR' => '100.101.102.103', 'HTTP_X_FORWARDED_FOR' => '82.65.12.34'], '82.65.12.34', 'Lieu inconnu');
$g('IP invalide', [], 'abc', 'Lieu inconnu');
$g('en-têtes Cloudflare via proxy de confiance', ['REMOTE_ADDR' => '100.101.102.103', 'HTTP_X_FORWARDED_FOR' => '82.65.12.34', 'HTTP_CF_IPCOUNTRY' => 'FR', 'HTTP_CF_IPCITY' => 'Lyon'], '82.65.12.34', 'Lyon, ' . GeoIp::countryName('FR'));
$g('en-têtes X-Geo (pays seul)', ['REMOTE_ADDR' => '100.101.102.103', 'HTTP_X_FORWARDED_FOR' => '82.65.12.34', 'HTTP_X_GEO_COUNTRY' => 'be'], '82.65.12.34', GeoIp::countryName('BE'));
$g('en-têtes ignorés sans proxy de confiance', ['REMOTE_ADDR' => '82.65.12.34', 'HTTP_CF_IPCOUNTRY' => 'FR'], '82.65.12.34', 'Lieu inconnu');
$g('en-têtes pour une autre IP que le client', ['REMOTE_ADDR' => '100.101.102.103', 'HTTP_X_FORWARDED_FOR' => '82.65.12.34', 'HTTP_CF_IPCOUNTRY' => 'FR'], '8.8.8.8', 'Lieu inconnu');
$g('pays inconnu Cloudflare (XX)', ['REMOTE_ADDR' => '100.101.102.103', 'HTTP_X_FORWARDED_FOR' => '82.65.12.34', 'HTTP_CF_IPCOUNTRY' => 'XX'], '82.65.12.34', 'Lieu inconnu');

printf("ClientIp : %d échec(s)\n", $fail);
exit($fail ? 1 : 0);
