<?php
/**
 * Faux abmailserver pour les tests (HTTPS, certificat jetable). Usage : php abmail_stub.php <port> <cert.pem> <log>
 * Simule les routes /api/v1/familyboard/… du contrat. Les formes de réponse sont CELLES SUPPOSÉES par
 * FamilyBoard (le contrat ne les précise pas) — à confirmer contre le vrai serveur.
 */
[$_, $port, $pem, $log] = $argv;
$ctx = stream_context_create(['ssl' => ['local_cert' => $pem, 'verify_peer' => false]]);
$srv = stream_socket_server("tls://127.0.0.1:$port", $e, $es, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $ctx);
$families = [];
while ($c = @stream_socket_accept($srv, 300)) {
    stream_set_timeout($c, 5);
    $head = '';
    while (($line = fgets($c)) !== false && $line !== "\r\n") $head .= $line;
    preg_match('#^(\w+) (\S+)#', $head, $m);
    [$method, $path] = [$m[1] ?? '', $m[2] ?? ''];
    preg_match('/Content-Length: (\d+)/i', $head, $cl);
    $body = isset($cl[1]) ? stream_get_contents($c, (int)$cl[1]) : '';
    file_put_contents($log, json_encode(['m' => $method, 'p' => $path, 'auth' => (preg_match('/Authorization: (.+)\r/i', $head, $a) ? $a[1] : null), 'body' => $body]) . "\n", FILE_APPEND);
    $send = function (int $code, $json) use ($c) { $b = json_encode($json); fwrite($c, "HTTP/1.1 $code X\r\nContent-Type: application/json\r\nContent-Length: " . strlen($b) . "\r\nConnection: close\r\n\r\n$b"); };
    if (!preg_match('/Authorization: Bearer abm_test\r/i', $head)) { $send(401, ['error' => 'unauthorized']); fclose($c); continue; }
    if ($method === 'GET' && $path === '/api/v1/familyboard/ping') {
        $mode = @file_get_contents($log . '.mode') ?: 'ok';
        match ($mode) {
            'disabled' => $send(503, ['error' => 'disabled']),
            'nodomain' => $send(409, ['error' => 'domain_not_configured']),
            default => $send(200, ['ok' => true, 'domain' => 'mail.test', 'secret_configured' => true, 'scan_address_ready' => true, 'secret_value' => 'NE-PAS-AFFICHER']),
        };
    } elseif ($method === 'POST' && $path === '/api/v1/familyboard/families') {
        $slug = json_decode($body, true)['slug'] ?? '';
        if (!preg_match('/^[a-z0-9][a-z0-9-]{1,30}[a-z0-9]$/', $slug)) $send(422, ['error' => 'invalid slug']);
        elseif ($slug === 'pris') $send(409, ['error' => 'exists']);
        else {
            $new = !isset($families[$slug]);
            $families[$slug] ??= ['family_address' => "famille-$slug@mail.test", 'scan_address' => "scan-$slug-k7q2x@mail.test"];
            $send($new ? 201 : 200, $families[$slug]);
        }
    } elseif ($method === 'GET' && preg_match('#/families/([^/]+)/unread/messages\?limit=(\d+)$#', $path, $mm)) {
        if (!isset($families[$mm[1]])) { $send(404, ['error' => 'unknown']); }
        else $send(200, ['unread' => 7, 'messages' => [
            ['folder' => 'INBOX', 'uid' => 101, 'subject' => '<script>alert(1)</script>  Facture   mars', 'from' => ['name' => 'EDF <b>Service</b>', 'address' => 'noreply@edf.fr'], 'date' => '2026-12-23T08:00:00+01:00'],
            ['folder' => 'INBOX', 'uid' => 102, 'subject' => '', 'from' => 'ecole@exemple.fr'],
            ['folder' => 'INBOX#evil', 'uid' => 103, 'subject' => 'dossier invalide', 'from' => 'x@y.fr'],
            ['folder' => 'INBOX', 'uid' => 0, 'subject' => 'uid invalide', 'from' => 'x@y.fr'],
            ['folder' => 'Archives/2026', 'uid' => 104, 'subject' => 'Quatrième', 'from' => ['address' => 'a@b.fr']],
            ['folder' => 'INBOX', 'uid' => 105, 'subject' => 'Cinquième', 'from' => 'c@d.fr'],
            ['folder' => 'INBOX', 'uid' => 106, 'subject' => 'Sixième', 'from' => 'c@d.fr'],
            ['folder' => 'INBOX', 'uid' => 107, 'subject' => 'Septième', 'from' => 'c@d.fr'],
        ]]);
    } elseif ($method === 'GET' && preg_match('#/families/([^/]+)/unread$#', $path, $mm)) {
        isset($families[$mm[1]]) ? $send(200, ['unread' => 3]) : $send(404, ['error' => 'unknown']);
    } elseif ($method === 'DELETE' && preg_match('#/families/([^/]+)$#', $path, $mm)) {
        unset($families[$mm[1]]); $send(200, ['ok' => true]);
    } else $send(404, ['error' => 'not found']);
    fclose($c);
}
