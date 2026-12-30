<?php
/**
 * Web Push : le serveur doit chiffrer en « aes128gcm » (RFC 8291) — seul format accepté par Safari / iOS — sauf si le
 * navigateur n'annonce que l'ancien « aesgcm ». Jusqu'ici la bibliothèque retombait sur « aesgcm » car l'abonnement ne précisait rien.
 *
 * Le test envoie une vraie notification (minishlink/web-push, VAPID) à un faux « service de push » local, vérifie l'en-tête
 * Content-Encoding et le DÉCHIFFRE comme le ferait un navigateur, avec ses clés. Sans base de données.
 *
 * Usage : php tests/PushEncodingTest.php
 */
$root = dirname(__DIR__);
if (!is_file($root . '/vendor/autoload.php')) { echo "(ignoré : vendor/ absent, lancer composer install)\n"; exit(0); }
require $root . '/vendor/autoload.php';
spl_autoload_register(function (string $class) use ($root) {
    if (str_starts_with($class, 'App\\')) { $f = $root . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php'; if (is_file($f)) require $f; }
});

use App\Core\Push;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;

$fail = 0; $pass = 0;
$check = function (bool $ok, string $msg) use (&$fail, &$pass) { if ($ok) { $pass++; } else { echo "✗ $msg\n"; $fail++; } };
$b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');

// ── 1. Choix du format ──
$base = ['endpoint' => 'https://push.example/abc', 'p256dh' => 'x', 'auth_key' => 'y'];
$enc = fn (array $sub) => Push::subscriptionFor($sub)->getContentEncoding();
$check($enc($base) === 'aes128gcm', 'abonnement sans format enregistré (ancien) => aes128gcm');
$check($enc($base + ['content_encoding' => null]) === 'aes128gcm', 'format NULL => aes128gcm');
$check($enc($base + ['content_encoding' => 'aes128gcm']) === 'aes128gcm', 'format aes128gcm conservé');
$check($enc($base + ['content_encoding' => 'aesgcm']) === 'aesgcm', 'navigateur qui n\'annonce que aesgcm => aesgcm');
$check($enc($base + ['content_encoding' => 'rot13']) === 'aes128gcm', 'valeur inconnue => aes128gcm (liste blanche)');

// ── 2. Envoi réel et déchiffrement côté « navigateur » ──
$port = 18900 + random_int(0, 99);
$captured = sys_get_temp_dir() . '/fbpush_' . bin2hex(random_bytes(4)) . '.json';
$router = sys_get_temp_dir() . '/fbpush_router_' . bin2hex(random_bytes(4)) . '.php';
file_put_contents($router, '<?php file_put_contents(' . var_export($captured, true) . ', json_encode(["headers" => array_change_key_case(getallheaders(), CASE_LOWER), "body" => base64_encode(file_get_contents("php://input"))])); http_response_code(201);');
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", $router], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
for ($i = 0; $i < 40; $i++) { $s = @fsockopen('127.0.0.1', $port, $e, $m, 0.1); if ($s) { fclose($s); break; } usleep(100000); }

$vapid = VAPID::createVapidKeys();
$decryptWith = function (string $encoding) use ($port, $captured, $vapid, $b64) {
    $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    $d = openssl_pkey_get_details($key);
    $pub = "\x04" . str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT);
    $auth = random_bytes(16);
    @unlink($captured);
    $webPush = new WebPush(['VAPID' => ['subject' => 'https://board.example', 'publicKey' => $vapid['publicKey'], 'privateKey' => $vapid['privateKey']]]);
    $sub = Push::subscriptionFor(['endpoint' => "http://127.0.0.1:$port/push", 'p256dh' => $b64($pub), 'auth_key' => $b64($auth), 'content_encoding' => $encoding]);
    $report = $webPush->sendOneNotification($sub, json_encode(['title' => 'Rappel', 'body' => 'Médicament à 18h']));
    $r = is_file($captured) ? json_decode((string)file_get_contents($captured), true) : null;
    if (!$r) return [null, null, $report->isSuccess()];
    $body = base64_decode($r['body']);
    if ($encoding === 'aes128gcm') {
        $salt = substr($body, 0, 16); $idLen = ord($body[20]); $asPub = substr($body, 21, $idLen); $cipher = substr($body, 21 + $idLen);
        $peer = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d03010703420004') . substr($asPub, 1)), 64) . "-----END PUBLIC KEY-----\n");
        $secret = openssl_pkey_derive($peer, $key, 32);
        $hk = fn ($salt, $ikm, $info, $len) => hash_hkdf('sha256', $ikm, $len, $info, $salt);
        $ikm = $hk($auth, $secret, "WebPush: info\0" . $pub . $asPub, 32);
        $plain = openssl_decrypt(substr($cipher, 0, -16), 'aes-128-gcm', $hk($salt, $ikm, "Content-Encoding: aes128gcm\0", 16), OPENSSL_RAW_DATA, $hk($salt, $ikm, "Content-Encoding: nonce\0", 12), substr($cipher, -16));
        $plain = $plain === false ? null : rtrim($plain, "\x02\0");
    } else {
        $plain = 'non déchiffré (format hérité)';
    }
    return [$r['headers'], $plain, $report->isSuccess()];
};

[$h, $plain, $ok] = $decryptWith('aes128gcm');
$check($h !== null && ($h['content-encoding'] ?? '') === 'aes128gcm', 'en-tête Content-Encoding: aes128gcm (reçu : ' . ($h['content-encoding'] ?? 'aucune requête') . ')');
$check(isset($h['authorization']) && str_starts_with($h['authorization'], 'vapid '), 'en-tête Authorization VAPID au format RFC 8292 (« vapid t=…,k=… ») (reçu : ' . substr($h['authorization'] ?? 'aucun', 0, 20) . ')');
$decoded = json_decode((string)$plain, true);
$check(is_array($decoded) && ($decoded['body'] ?? '') === 'Médicament à 18h', 'la notification se déchiffre avec les clés du navigateur (RFC 8291)');

[$h2, , ] = $decryptWith('aesgcm');
$check($h2 !== null && ($h2['content-encoding'] ?? '') === 'aesgcm', 'format hérité aesgcm toujours émis quand le navigateur ne supporte que lui');

proc_terminate($proc);
@unlink($captured); @unlink($router);

// ── 3. Contact VAPID ──
$src = (string)file_get_contents($root . '/src/Core/Push.php');
$check(str_contains($src, 'vapidSubject()') && str_contains($src, 'Url::configured()'), 'le contact VAPID vient de l\'adresse publique configurée');

echo "Web Push : $pass vérification(s) réussie(s), $fail échec(s)\n";
exit($fail ? 1 : 0);
