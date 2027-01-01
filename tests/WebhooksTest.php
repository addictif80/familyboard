<?php
/**
 * Webhooks sortants (App\Core\Webhooks) : signature, adresses refusées (SSRF), secret chiffré, mise en file filtrée par événement / famille / abonnement,
 * envoi avec tentatives espacées et désactivation, et requête HTTP réelle contre un serveur local (connexion fixée sur l'IP, sans redirection, réponse limitée).
 * Base de test requise (FB_TEST_DB_OK=1, nom contenant « test »).
 */
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});
use App\Core\Crypto;
use App\Core\Database;
use App\Core\ValidationException;
use App\Core\Webhooks;
use App\Models\AppSetting;
use App\Models\Family;

if (getenv('FB_TEST_DB_OK') !== '1' || stripos(DB_NAME, 'test') === false) { fwrite(STDERR, "Refus : base « " . DB_NAME . " » non déclarée jetable (FB_TEST_DB_OK=1 et nom contenant « test » requis).\n"); exit(2); }
$pass = 0; $fail = 0;
function check(string $l, bool $ok): void { global $pass, $fail; if ($ok) $pass++; else { $fail++; echo "ÉCHEC : $l\n"; } }

// ── Signature ──
$sig = Webhooks::sign('whsec_abc', 1700000000, '{"a":1}');
check('signature = sha256=HMAC(secret, horodatage.corps)', $sig === 'sha256=' . hash_hmac('sha256', '1700000000.{"a":1}', 'whsec_abc'));
check('signature change avec le corps, l\'horodatage et le secret',
    $sig !== Webhooks::sign('whsec_abc', 1700000000, '{"a":2}') && $sig !== Webhooks::sign('whsec_abc', 1700000001, '{"a":1}') && $sig !== Webhooks::sign('whsec_xyz', 1700000000, '{"a":1}'));

// ── Adresses refusées ──
foreach ([
    'http://93.184.216.34/h' => 'http (pas https)', 'https://user:pw@93.184.216.34/h' => 'identifiants dans l\'URL', 'https://127.0.0.1/h' => 'loopback',
    'https://localhost/h' => 'localhost', 'https://10.0.0.5/h' => 'réseau privé 10/8', 'https://192.168.1.10/h' => 'réseau privé 192.168/16', 'https://172.16.0.1/h' => 'réseau privé 172.16/12',
    'https://169.254.169.254/latest/meta-data' => 'métadonnées cloud (lien local)', 'https://[::1]/h' => 'loopback IPv6', 'https://0.0.0.0/h' => 'adresse nulle', '' => 'vide', 'ftp://93.184.216.34/h' => 'autre schéma',
    'https://' . str_repeat('a', 520) . '.example/h' => 'trop long', 'https://introuvable.invalid/h' => 'hôte introuvable',
] as $u => $why) check("adresse refusée : $why", Webhooks::checkUrl($u) !== null);
check('adresse publique acceptée (IP littérale, sans DNS)', Webhooks::checkUrl('https://93.184.216.34/hooks/fb') === null);

// ── Création, secret chiffré, limites ──
$tag = bin2hex(random_bytes(4));
$fid = Family::create("WH-$tag"); $fid2 = Family::create("WH2-$tag"); $fid3 = Family::create("WH3-$tag");
$uid = Database::insert("INSERT INTO users (family_id, name, email, password, role, color) VALUES (?,?,?,?, 'admin', '#123456')", [$fid, 'U', "wh-$tag@example.test", 'x']);
$billing = AppSetting::get('sub_billing_enabled');
$mkErr = function (callable $f): ?string { try { $f(); return null; } catch (ValidationException $e) { return $e->getMessage(); } };
try {
    AppSetting::set('sub_billing_enabled', '0');   // facturation désactivée : tout est « premium » (voir FamilySubscription::isPremium)
    check('nom vide refusé', $mkErr(fn() => Webhooks::create($fid, $uid, ' ', 'https://93.184.216.34/h', ['event.created'])) !== null);
    check('URL privée refusée à la création', $mkErr(fn() => Webhooks::create($fid, $uid, 'x', 'https://10.0.0.1/h', ['event.created'])) !== null);
    check('aucun événement refusé', $mkErr(fn() => Webhooks::create($fid, $uid, 'x', 'https://93.184.216.34/h', [])) !== null);
    check('événement inconnu seul refusé', $mkErr(fn() => Webhooks::create($fid, $uid, 'x', 'https://93.184.216.34/h', ['health.record'])) !== null);
    check('rien n\'a été créé par les refus', (int)Database::fetch('SELECT COUNT(*) c FROM webhook_endpoints WHERE family_id=?', [$fid])['c'] === 0);

    [$idA, $secA] = Webhooks::create($fid, $uid, 'Tout', 'https://93.184.216.34/a', ['event.created', 'task.created', 'shopping.item_added', 'document.added', 'task.completed', 'event.updated', 'event.deleted']);
    [$idB, $secB] = Webhooks::create($fid, $uid, 'Calendrier', 'https://93.184.216.34/b', ['event.created']);
    [$idC, ] = Webhooks::create($fid, $uid, 'En pause', 'https://93.184.216.34/c', ['event.created']);
    Webhooks::setActive($idC, $fid, false);
    [$idD, ] = Webhooks::create($fid2, $uid, 'Autre famille', 'https://93.184.216.34/d', ['event.created', 'task.created']);
    $row = Database::fetch('SELECT * FROM webhook_endpoints WHERE id=?', [$idA]);
    check('secret au format whsec_ + 48 hexadécimaux', (bool)preg_match('/^whsec_[0-9a-f]{48}$/', $secA));
    check('secret stocké chiffré (jamais en clair)', $row['secret_enc'] !== $secA && !str_contains($row['secret_enc'], $secA) && Crypto::decrypt($row['secret_enc']) === $secA);
    check('secrets différents d\'un point d\'accès à l\'autre', $secA !== $secB);
    $newSec = Webhooks::regenerateSecret($idA, $fid);
    check('régénération : nouveau secret, ancien invalide', $newSec !== $secA && Crypto::decrypt(Database::fetch('SELECT secret_enc FROM webhook_endpoints WHERE id=?', [$idA])['secret_enc']) === $newSec);
    check('régénération refusée pour une autre famille', Webhooks::regenerateSecret($idA, $fid2) === null);
    check('lecture par une autre famille impossible', Webhooks::findForFamily($idA, $fid2) === null && Webhooks::findForFamily($idD, $fid) === null);
    $secA = $newSec;
    for ($i = 0; $i < 2; $i++) Webhooks::create($fid, $uid, "x$i", 'https://93.184.216.34/x', ['event.created']);
    check('limite de 5 points d\'accès par famille', $mkErr(fn() => Webhooks::create($fid, $uid, 'de trop', 'https://93.184.216.34/y', ['event.created'])) !== null);

    // ── Mise en file ──
    $count = fn(int $ep) => (int)Database::fetch('SELECT COUNT(*) c FROM webhook_deliveries WHERE endpoint_id=?', [$ep])['c'];
    Webhooks::emit($fid, 'event.created', ['id' => 1, 'title' => 'Dentiste']);
    check('émis vers les points d\'accès actifs abonnés (A et B)', $count($idA) === 1 && $count($idB) === 1);
    check('pas vers un point d\'accès en pause', $count($idC) === 0);
    check('pas vers une autre famille (isolation)', $count($idD) === 0);
    Webhooks::emit($fid, 'task.created', ['id' => 2, 'title' => 'T']);
    check('filtré par événement : B n\'a pas choisi task.created', $count($idA) === 2 && $count($idB) === 1);
    Webhooks::emit($fid, 'health.record', ['id' => 3]);
    check('événement non listé : jamais émis', $count($idA) === 2);
    $p = json_decode(Database::fetch("SELECT payload FROM webhook_deliveries WHERE endpoint_id=? ORDER BY id LIMIT 1", [$idA])['payload'], true);
    check('enveloppe : id, event, created_at, family_id, data', isset($p['id'], $p['event'], $p['created_at'], $p['data']) && $p['event'] === 'event.created' && $p['family_id'] === $fid && $p['data']['title'] === 'Dentiste');

    // Aides par type
    $n0 = $count($idA);
    Webhooks::emitCalendarEvent('event.created', ['id' => 9, 'family_id' => $fid, 'title' => 'Garde', 'custody_schedule_ids' => '3,4', 'start_datetime' => '2026-01-01 10:00:00', 'end_datetime' => '2026-01-01 11:00:00']);
    check('événement lié à une garde partagée : jamais émis', $count($idA) === $n0);
    Webhooks::emitCalendarEvent('event.created', ['id' => 10, 'family_id' => $fid, 'title' => 'Anniv', 'custody_schedule_ids' => '', 'start_datetime' => '2026-01-01 10:00:00', 'end_datetime' => '2026-01-01 11:00:00', 'description' => 'SECRET-NOTE']);
    check('événement ordinaire émis', $count($idA) === $n0 + 1);
    $last = Database::fetch('SELECT payload FROM webhook_deliveries WHERE endpoint_id=? ORDER BY id DESC LIMIT 1', [$idA])['payload'];
    check('la description (notes) ne part jamais', !str_contains($last, 'SECRET-NOTE'));
    Webhooks::emitTask('task.created', ['id' => 5, 'title' => 'Lait', 'due_date' => null], ['id' => 7, 'family_id' => $fid, 'type' => 'shopping', 'name' => 'Courses']);
    check('article de courses → shopping.item_added', str_contains(Database::fetch('SELECT payload FROM webhook_deliveries WHERE endpoint_id=? ORDER BY id DESC LIMIT 1', [$idA])['payload'], '"shopping.item_added"'));
    $n1 = $count($idA);
    Webhooks::emitTask('task.completed', ['id' => 5, 'title' => 'Lait', 'due_date' => null], ['id' => 7, 'family_id' => $fid, 'type' => 'shopping', 'name' => 'Courses']);
    check('« terminé » sur une liste de courses : pas d\'événement', $count($idA) === $n1);
    Webhooks::emitTask('task.completed', ['id' => 6, 'title' => 'Ménage', 'due_date' => null], ['id' => 8, 'family_id' => $fid, 'type' => 'tasks', 'name' => 'Maison']);
    check('tâche terminée émise', $count($idA) === $n1 + 1);
    Webhooks::emitDocument($fid, 11, 'Facture', [3]);
    check('document lié à une garde partagée : jamais émis', $count($idA) === $n1 + 1);
    Webhooks::emitDocument($fid, 12, 'Facture', []);
    check('document ordinaire émis', $count($idA) === $n1 + 2);

    // Hors abonnement : rien n'est mis en file
    AppSetting::set('sub_billing_enabled', '1');
    $n2 = $count($idA);
    Webhooks::emit($fid, 'event.created', ['id' => 20, 'title' => 'Sans abonnement']);
    check('famille sans Premium (facturation activée, aucun abonnement) : rien n\'est mis en file', $count($idA) === $n2);
    AppSetting::set('sub_billing_enabled', '0');

    // ── Envoi (transport simulé) ──
    Database::execute("DELETE FROM webhook_deliveries WHERE family_id IN (?,?)", [$fid, $fid2]);   // repart d'une file vide (les x0/x1 ci-dessus en ont reçu aussi)
    $calls = [];
    Webhooks::$transport = function (string $url, string $ip, array $headers, string $body) use (&$calls, &$respond) { $calls[] = compact('url', 'ip', 'headers', 'body'); return $respond($url); };
    $respond = fn($u) => ['code' => 200, 'error' => null];
    $did = Webhooks::enqueue($idB, $fid, 'event.created', ['id' => 30, 'title' => 'Envoi']);
    check('processDue envoie la livraison due', Webhooks::processDue() === 1 && count($calls) === 1);
    $h = []; foreach ($calls[0]['headers'] as $line) { [$k, $v] = explode(': ', $line, 2); $h[strtolower($k)] = $v; }
    check('en-têtes : événement, identifiant, horodatage, signature, JSON',
        $h['x-familyboard-event'] === 'event.created' && $h['x-familyboard-delivery'] !== '' && ctype_digit($h['x-familyboard-timestamp']) && $h['content-type'] === 'application/json' && str_starts_with($h['x-familyboard-signature'], 'sha256='));
    $secretB = Crypto::decrypt(Database::fetch('SELECT secret_enc FROM webhook_endpoints WHERE id=?', [$idB])['secret_enc']);
    check('un destinataire peut vérifier la signature avec le secret', hash_equals(Webhooks::sign($secretB, (int)$h['x-familyboard-timestamp'], $calls[0]['body']), $h['x-familyboard-signature']));
    check('l\'adresse vérifiée est celle utilisée pour la connexion', $calls[0]['ip'] === '93.184.216.34');
    $d = Database::fetch('SELECT * FROM webhook_deliveries WHERE id=?', [$did]);
    check('livraison marquée envoyée (HTTP 200, 1 tentative)', $d['status'] === 'sent' && (int)$d['response_code'] === 200 && (int)$d['attempts'] === 1 && $d['delivered_at'] !== null);
    check('envoyée une seule fois', Webhooks::processDue() === 0 && count($calls) === 1);

    // Échec : nouvelle tentative espacée, pas de renvoi immédiat
    $respond = fn($u) => ['code' => 500, 'error' => null];
    $d2 = Webhooks::enqueue($idB, $fid, 'event.created', ['id' => 31, 'title' => 'Échec']);
    Webhooks::processDue();
    $r = Database::fetch('SELECT *, TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), next_attempt_at) AS wait FROM webhook_deliveries WHERE id=?', [$d2]);
    check('échec HTTP 500 : reste en attente, 1 tentative, prochaine dans ≈ 60 s', $r['status'] === 'pending' && (int)$r['attempts'] === 1 && (int)$r['wait'] > 30 && (int)$r['wait'] <= 60 && (int)$r['response_code'] === 500);
    $before = count($calls);
    check('pas de renvoi immédiat', Webhooks::processDue() === 0 && count($calls) === $before);
    // 5 tentatives au total, délais croissants, puis abandon
    for ($i = 2; $i <= Webhooks::MAX_ATTEMPTS; $i++) {
        Database::execute('UPDATE webhook_deliveries SET next_attempt_at = UTC_TIMESTAMP() - INTERVAL 1 SECOND WHERE id=?', [$d2]);
        Webhooks::processDue();
    }
    $r = Database::fetch('SELECT * FROM webhook_deliveries WHERE id=?', [$d2]);
    check('après 5 tentatives : abandonné (failed)', $r['status'] === 'failed' && (int)$r['attempts'] === Webhooks::MAX_ATTEMPTS);
    check('un envoi abandonné compte pour le point d\'accès', (int)Database::fetch('SELECT consecutive_failures c FROM webhook_endpoints WHERE id=?', [$idB])['c'] === 1);
    // Désactivation après échecs répétés
    for ($k = 0; $k < Webhooks::DISABLE_AFTER_FAILURES - 1; $k++) {
        $x = Webhooks::enqueue($idB, $fid, 'event.created', ['id' => 40 + $k, 'title' => 'x']);
        for ($i = 1; $i <= Webhooks::MAX_ATTEMPTS; $i++) { Database::execute('UPDATE webhook_deliveries SET next_attempt_at = UTC_TIMESTAMP() - INTERVAL 1 SECOND WHERE id=?', [$x]); Webhooks::processDue(); }
    }
    $ep = Database::fetch('SELECT * FROM webhook_endpoints WHERE id=?', [$idB]);
    check('désactivé après ' . Webhooks::DISABLE_AFTER_FAILURES . ' envois abandonnés d\'affilée', (int)$ep['is_active'] === 0 && $ep['disabled_reason'] !== null);
    Webhooks::emit($fid, 'event.created', ['id' => 50, 'title' => 'après désactivation']);
    check('plus rien n\'est mis en file pour un point d\'accès désactivé', $count($idB) === 1 + 1 + (Webhooks::DISABLE_AFTER_FAILURES - 1));
    Webhooks::setActive($idB, $fid, true);
    check('réactivation : compteur d\'échecs remis à zéro', (int)Database::fetch('SELECT consecutive_failures c FROM webhook_endpoints WHERE id=?', [$idB])['c'] === 0);
    // Un succès remet le compteur à zéro
    Database::execute('UPDATE webhook_endpoints SET consecutive_failures = 3 WHERE id=?', [$idB]);
    $respond = fn($u) => ['code' => 204, 'error' => null];
    Webhooks::enqueue($idB, $fid, 'event.created', ['id' => 60, 'title' => 'ok']);
    Webhooks::processDue();
    check('succès (HTTP 204) : compteur d\'échecs remis à zéro', (int)Database::fetch('SELECT consecutive_failures c FROM webhook_endpoints WHERE id=?', [$idB])['c'] === 0);
    // Erreur du transport : traitée comme un échec, sans exception
    Webhooks::$transport = function () { throw new RuntimeException('boum'); };
    $x = Webhooks::enqueue($idB, $fid, 'event.created', ['id' => 61, 'title' => 'ex']);
    $threw = false; try { Webhooks::processDue(); } catch (\Throwable $e) { $threw = true; }
    $r = Database::fetch('SELECT * FROM webhook_deliveries WHERE id=?', [$x]);
    check('exception du transport : échec noté, pas de plantage du cron', !$threw && $r['status'] === 'pending' && (int)$r['attempts'] === 1 && str_contains((string)$r['error'], 'boum'));
    // Adresse devenue privée (modifiée en base) : aucune requête n'est faite
    Webhooks::$transport = function () use (&$calls) { $calls[] = 'APPEL'; return ['code' => 200, 'error' => null]; };
    Database::execute("UPDATE webhook_endpoints SET url='https://127.0.0.1/h' WHERE id=?", [$idB]);
    $x = Webhooks::enqueue($idB, $fid, 'event.created', ['id' => 62, 'title' => 'privé']);
    $n = count($calls); Webhooks::processDue();
    check('URL privée relue en base : aucune requête émise, échec noté', count($calls) === $n && Database::fetch('SELECT status FROM webhook_deliveries WHERE id=?', [$x])['status'] === 'pending'
        && str_contains((string)Database::fetch('SELECT error FROM webhook_deliveries WHERE id=?', [$x])['error'], 'privée'));
    // Suppression en cascade
    Webhooks::delete($idB, $fid2);
    check('suppression refusée pour une autre famille', Webhooks::findForFamily($idB, $fid) !== null);
    Webhooks::delete($idB, $fid);
    check('suppression : le point d\'accès et son journal disparaissent', Webhooks::findForFamily($idB, $fid) === null && $count($idB) === 0);
    // Purge
    $x = Webhooks::enqueue($idA, $fid, 'event.created', ['id' => 70, 'title' => 'vieux']);
    Database::execute("UPDATE webhook_deliveries SET status='sent', created_at = UTC_TIMESTAMP() - INTERVAL 40 DAY WHERE id=?", [$x]);
    $y = Webhooks::enqueue($idA, $fid, 'event.created', ['id' => 71, 'title' => 'en attente ancienne']);
    Database::execute("UPDATE webhook_deliveries SET created_at = UTC_TIMESTAMP() - INTERVAL 40 DAY WHERE id=?", [$y]);
    Webhooks::purgeOld();
    check('purge : l\'envoyé ancien disparaît, l\'en attente est conservé', Database::fetch('SELECT id FROM webhook_deliveries WHERE id=?', [$x]) === null && Database::fetch('SELECT id FROM webhook_deliveries WHERE id=?', [$y]) !== null);
    Webhooks::$transport = null;

    // ── Requête HTTP réelle contre un serveur local ──
    $dir = sys_get_temp_dir() . '/fbwh-' . $tag; mkdir($dir);
    file_put_contents("$dir/router.php", <<<'PHP'
<?php
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
file_put_contents(__DIR__ . '/last.json', json_encode(['method' => $_SERVER['REQUEST_METHOD'], 'path' => $p, 'host' => $_SERVER['HTTP_HOST'] ?? '', 'h' => getallheaders(), 'body' => file_get_contents('php://input')]));
if ($p === '/redirect') { header('Location: http://127.0.0.1:1/zz', true, 302); exit; }
if ($p === '/big') { echo str_repeat('x', 300000); exit; }
if ($p === '/err') { http_response_code(503); echo 'down'; exit; }
echo 'ok';
PHP);
    $port = random_int(20000, 29000);
    $proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$dir/router.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, $dir);
    $up = false; for ($i = 0; $i < 40 && !$up; $i++) { $s = @fsockopen('127.0.0.1', $port, $en, $es, 0.2); if ($s) { fclose($s); $up = true; } else usleep(100000); }
    check('serveur de test local démarré', $up);
    if ($up) {
        $hdr = ['Content-Type: application/json', 'X-FamilyBoard-Event: event.created', 'X-FamilyBoard-Signature: sha256=abc'];
        $res = Webhooks::post("http://127.0.0.1:$port/hook", '127.0.0.1', $hdr, '{"x":1}');
        $got = json_decode(file_get_contents("$dir/last.json"), true);
        check('POST réel : HTTP 200, méthode POST, corps et en-têtes reçus', $res['code'] === 200 && $res['error'] === null && $got['method'] === 'POST' && $got['body'] === '{"x":1}' && ($got['h']['X-FamilyBoard-Signature'] ?? '') === 'sha256=abc');
        $res = Webhooks::post("http://pinned-host.invalid:$port/hook", '127.0.0.1', $hdr, '{}');
        $got = json_decode(file_get_contents("$dir/last.json"), true);
        check('connexion fixée sur l\'IP vérifiée : un nom sans DNS joint quand même 127.0.0.1, avec son en-tête Host', $res['code'] === 200 && str_starts_with($got['host'], 'pinned-host.invalid'));
        $res = Webhooks::post("http://127.0.0.1:$port/redirect", '127.0.0.1', $hdr, '{}');
        check('redirection non suivie (HTTP 302 rendu tel quel)', $res['code'] === 302);
        $res = Webhooks::post("http://127.0.0.1:$port/big", '127.0.0.1', $hdr, '{}');
        check('réponse de 300 Ko : coupée sans erreur, code 200 conservé', $res['code'] === 200 && $res['error'] === null);
        $res = Webhooks::post("http://127.0.0.1:$port/err", '127.0.0.1', $hdr, '{}');
        check('HTTP 503 rendu tel quel', $res['code'] === 503);
    }
    $res = Webhooks::post('http://127.0.0.1:1/x', '127.0.0.1', [], '{}');
    check('connexion refusée : code 0 et message d\'erreur', $res['code'] === 0 && !empty($res['error']));
    if (is_resource($proc)) { proc_terminate($proc); proc_close($proc); }
    foreach (glob("$dir/*") ?: [] as $f) @unlink($f); @rmdir($dir);
} finally {
    Webhooks::$transport = null;
    AppSetting::set('sub_billing_enabled', (string)($billing ?? '0'));
    Database::execute('DELETE FROM families WHERE id IN (?, ?, ?)', [$fid, $fid2, $fid3]);
}
echo "\n$pass vérification(s) réussie(s), $fail échec(s).\n";
exit($fail ? 1 : 0);
