<?php
/**
 * Test du client abmailserver, du provisionnement d'une famille et des jetons de connexion unique, contre un
 * faux serveur HTTPS (tests/support/abmail_stub.php). Base JETABLE requise (voir MailScanIngestTest).
 * Usage : DB_NAME=… MAILSCAN_TEST_OK=1 php -d curl.cainfo=<cert.pem> tests/AbmailClientTest.php <cert.pem> <port>
 */
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});

use App\Core\Abmail;
use App\Core\Database;
use App\Core\FamilyMail;
use App\Models\AbmailSettings;
use App\Models\AppSetting;

if (getenv('MAILSCAN_TEST_OK') !== '1' || getenv('DB_NAME') === false) { fwrite(STDERR, "Refusé : base jetable requise.\n"); exit(2); }
[$_, $pem, $port] = $argv;
$log = sys_get_temp_dir() . '/abmail_stub_' . $port . '.log'; @unlink($log);
$proc = proc_open([PHP_BINARY, __DIR__ . '/support/abmail_stub.php', $port, $pem, $log], [], $pipes);
usleep(600000);

$fail = 0;
function check(string $label, $actual, $expected): void { global $fail; if ($actual !== $expected) { $fail++; echo "FAIL  $label — attendu " . var_export($expected, true) . ", obtenu " . var_export($actual, true) . "\n"; } }
function reqs(): array { global $log; return array_map(fn($l) => json_decode($l, true), file($log, FILE_IGNORE_NEW_LINES) ?: []); }

$secret = 'sso-secret-' . bin2hex(random_bytes(8));
AbmailSettings::save(true, "https://127.0.0.1:$port", 'abm_test', $secret);
check('configuré', AbmailSettings::configured(), true);
AbmailSettings::save(true, "http://127.0.0.1:$port", null, null);
check('HTTP refusé (non configuré)', AbmailSettings::configured(), false);
check('aucun appel réseau en HTTP', Abmail::request('GET', '/x')['error'] !== null, true);
AbmailSettings::save(true, "https://127.0.0.1:$port", null, null);
check('secret et jeton conservés (champ vide)', [AbmailSettings::apiToken(), AbmailSettings::webhookSecret()], ['abm_test', $secret]);

// Client brut
$r = Abmail::createFamily('dupont');
check('création → adresses', [$r['ok'], $r['addresses']], [true, ['family' => 'famille-dupont@mail.test', 'scan' => 'scan-dupont-k7q2x@mail.test']]);
check('création idempotente (200)', Abmail::createFamily('dupont')['ok'], true);
check('conflit 409 signalé', [Abmail::createFamily('pris')['ok'], Abmail::createFamily('pris')['conflict']], [false, true]);
check('slug invalide 422', Abmail::createFamily('A')['error'], 'Identifiant de messagerie invalide.');
check('non lus', Abmail::unread('dupont'), 3);
check('non lus d\'une famille inconnue → null', Abmail::unread('inconnue'), null);
$rm = Abmail::unreadMessages('dupont', 5);
check('liste : total non lus', $rm['unread'], 7);
check('liste : 5 au plus, entrées invalides écartées', array_column($rm['messages'], 'uid'), [101, 102, 104, 105, 106]);
check('liste : expéditeur objet → nom', $rm['messages'][0]['from'], 'EDF <b>Service</b>');
check('liste : sujet normalisé (texte brut conservé tel quel, échappé à l\'affichage)', $rm['messages'][0]['subject'], '<script>alert(1)</script> Facture mars');
check('liste : sujet vide', $rm['messages'][1]['subject'], '(sans objet)');
check('liste : expéditeur seulement adresse', $rm['messages'][3 - 1]['from'], 'a@b.fr');
check('liste : famille inconnue → route non supportée', Abmail::unreadMessages('inconnue')['messages'], null);
check('dossiers valides', [Abmail::validFolder('INBOX'), Abmail::validFolder('Archives/2026'), Abmail::validFolder('Boîte envoi'), Abmail::validFolder('a#b'), Abmail::validFolder(''), Abmail::validFolder("a\nb"), Abmail::validFolder(str_repeat('a', 81))], [true, true, true, false, false, false, false]);
check('suppression', Abmail::deleteFamily('dupont'), true);
$bad = AppSetting::get('abmail_api_token'); AppSetting::set('abmail_api_token', 'abm_mauvais');
check('jeton refusé → message clair', Abmail::createFamily('x-y-z')['error'], "Jeton d'API refusé par abmailserver.");
AppSetting::set('abmail_api_token', $bad);
check("jeton envoyé en Bearer", str_starts_with(reqs()[0]['auth'], 'Bearer abm_test'), true);
check('formes de réponse acceptées', [
    Abmail::extractAddresses(['addresses' => ['family' => 'famille-a@x.fr', 'scan' => 'scan-a-12345@x.fr']])['scan'],
    Abmail::extractAddresses(['family' => ['address' => 'famille-a@x.fr'], 'scan' => ['address' => 'scan-a-12345@x.fr']])['family'],
    Abmail::extractAddresses(['data' => ['family_address' => 'famille-a@x.fr', 'scan_address' => 'scan-a-12345@x.fr']])['family'],
    Abmail::extractAddresses(['family_address' => 'pas une adresse', 'scan_address' => 'scan@x.fr']),
], ['scan-a-12345@x.fr', 'famille-a@x.fr', 'famille-a@x.fr', null]);

// Test de connexion (/ping)
$p = Abmail::ping();
check('ping ok + détails sûrs', [$p['ok'], $p['details']], [true, ['domain' => 'mail.test', 'secret_configured' => 'oui', 'scan_address_ready' => 'oui']]);
file_put_contents($log . '.mode', 'disabled');
check('ping désactivé', Abmail::ping()['error'], "Intégration désactivée côté abmailserver (Console → Réglages → « Intégration FamilyBoard »).");
file_put_contents($log . '.mode', 'nodomain');
check('ping domaine non configuré', Abmail::ping()['error'], 'Domaine des familles non choisi (ou inactif) côté abmailserver.');
@unlink($log . '.mode');
AppSetting::set('abmail_api_token', 'abm_mauvais');
check('ping jeton refusé', Abmail::ping()['error'], 'Jeton refusé par abmailserver (droit familyboard:read requis).');
AppSetting::set('abmail_api_token', 'abm_test');

// Provisionnement d'une vraie famille (lazy) + conflit de slug
$f1 = Database::insert('INSERT INTO families (name, invite_code) VALUES (?,?)', ['Famille Pris', 'P' . bin2hex(random_bytes(4))]);
$res = FamilyMail::ensureProvisioned($f1);
check('slug en conflit → variante numérotée', [$res['ok'], $res['family']['mail_slug'] ?? null], [true, 'pris-2']);
check('adresses conservées', [$res['family']['mail_address'], $res['family']['mail_scan_address']], ['famille-pris-2@mail.test', 'scan-pris-2-k7q2x@mail.test']);
$n = count(reqs()); FamilyMail::ensureProvisioned($f1);
check('second appel sans réseau', count(reqs()), $n);
Database::execute('UPDATE families SET name = ? WHERE id = ?', ['Famille Renommée', $f1]);
check('slug figé après renommage', FamilyMail::ensureProvisioned($f1)['family']['mail_slug'], 'pris-2');
check('non lus mis en cache', [FamilyMail::unreadCached($res['family'], true), FamilyMail::unreadCached($res['family'])], [3, 3]);
$n = count(reqs()); FamilyMail::unreadCached($res['family']);
check('cache de 60 s', count(reqs()), $n);
$fam1 = Database::fetch('SELECT mail_slug, mail_provisioned_at FROM families WHERE id = ?', [$f1]);
unset($_SESSION['mail_unread']); $n = count(reqs());
check('menu : jamais de réseau sans cache', [FamilyMail::unreadCached($fam1, false, false), count(reqs())], [null, $n]);
$rc = FamilyMail::recentCached($fam1);
check('widget : liste + total + supporté', [count($rc['messages']), $rc['unread'], $rc['supported']], [5, 7, true]);
AbmailSettings::save(false, "https://127.0.0.1:$port", null, null);
check('désactivé → pas de provisionnement', FamilyMail::ensureProvisioned($f1 + 999)['ok'], false);
AbmailSettings::save(true, "https://127.0.0.1:$port", null, null);

// Connexion unique : vérificateur écrit d'après la spécification d'abmailserver
function verifySso(string $token, string $secret, array &$seen, int $now): string {
    $p = explode('.', $token); if (count($p) !== 3 || $p[0] !== 'v1') return 'format';
    if (!hash_equals(hash_hmac('sha256', 'v1.' . $p[1], $secret), $p[2])) return 'signature';
    $j = json_decode(base64_decode(strtr($p[1], '-_', '+/')), true);
    if (str_contains($p[1], '=') || ($j['aud'] ?? '') !== 'abmail-webmail') return 'aud';
    if ($j['exp'] - $j['iat'] > 120 || $now > $j['exp'] + 30 || $now < $j['iat'] - 30) return 'duree';
    if (!preg_match('/^[A-Za-z0-9_-]{16,64}$/', $j['jti'] ?? '')) return 'jti-format';
    if (isset($seen[$j['jti']])) return 'rejeu';
    $seen[$j['jti']] = true;
    return 'ok:' . $j['slug'] . ':' . $j['uid'];
}
$seen = []; $now = time();
$t = Abmail::ssoToken($secret, 'pris-2', 'u42', $now);
check('jeton SSO valide', verifySso($t, $secret, $seen, $now), 'ok:pris-2:u42');
check('jeton SSO rejoué refusé', verifySso($t, $secret, $seen, $now), 'rejeu');
check('jeton SSO mauvais secret', verifySso(Abmail::ssoToken('autre', 'x-y-z', 'u1', $now), $secret, $seen, $now), 'signature');
check('jeton SSO expiré', verifySso(Abmail::ssoToken($secret, 'x-y-z', 'u1', $now - 200), $secret, $seen, $now), 'duree');
$tOpen = Abmail::ssoToken($secret, 'pris-2', 'u42', $now, ['folder' => 'Archives/2026', 'uid' => 104]);
$pl = json_decode(base64_decode(strtr(explode('.', $tOpen)[1], '-_', '+/')), true);
check('jeton SSO : lien profond signé', [$pl['open'], verifySso($tOpen, $secret, $seen, $now)], [['folder' => 'Archives/2026', 'uid' => 104], 'ok:pris-2:u42']);
$pl2 = json_decode(base64_decode(strtr(explode('.', Abmail::ssoToken($secret, 'a-b-c', 'u1', $now, ['folder' => 'a#b', 'uid' => 5]))[1], '-_', '+/')), true);
check('jeton SSO : dossier invalide ignoré', isset($pl2['open']), false);
check('jeton SSO : sans lien profond par défaut', isset(json_decode(base64_decode(strtr(explode('.', $t)[1], '-_', '+/')), true)['open']), false);
check('jeton SSO jti uniques', Abmail::ssoToken($secret, 's-s-s', 'u1', $now) !== Abmail::ssoToken($secret, 's-s-s', 'u1', $now), true);
check('jeton SSO sans « = » ni « + / »', (bool)preg_match('/^v1\.[A-Za-z0-9_-]+\.[0-9a-f]{64}$/', $t), true);

Database::execute('DELETE FROM families WHERE id = ?', [$f1]);
proc_terminate($proc); @unlink($log); @unlink($log . '.mode');
echo $fail ? "$fail échec(s)\n" : "OK\n";
exit($fail ? 1 : 0);
