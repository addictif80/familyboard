<?php
/**
 * Faux serveur SMTP pour les tests (tests/MailMessageTest.php). Un seul client, puis il s'arrête.
 *
 * Usage : php smtp_fake.php PORT TRANSCRIPT_JSON MODE [LIMIT]
 *   MODE : none (aucun AUTH annoncé) | plain (AUTH PLAIN) | login (AUTH LOGIN) | both (AUTH PLAIN LOGIN) | xoauth (XOAUTH2 seul)
 *   LIMIT : longueur maximale d'une ligne de données acceptée (défaut 998, RFC 5322) : au-delà, « 500 Line too long ».
 * Le transcript (JSON) contient les commandes reçues SANS les secrets d'authentification, et le message reçu.
 */
if (PHP_SAPI !== 'cli') exit(1);
[$_, $port, $out, $mode] = $argv + [null, 0, '/dev/null', 'none'];
$limit = (int)($argv[4] ?? 998);
$srv = stream_socket_server("tcp://127.0.0.1:$port", $errno, $errstr);
if (!$srv) { fwrite(STDERR, "bind: $errstr\n"); exit(1); }
$log = ['commands' => [], 'message' => null, 'auth_user' => null, 'auth_mech' => null];
$mechs = ['none' => '', 'plain' => 'PLAIN', 'login' => 'LOGIN', 'both' => 'PLAIN LOGIN', 'xoauth' => 'XOAUTH2'][$mode] ?? '';
// Les connexions qui se ferment sans envoyer de commande (sonde « le port est-il ouvert ? » du test) sont ignorées.
while ($conn = @stream_socket_accept($srv, 20)) {
    $send = fn (string $l) => fwrite($conn, $l . "\r\n");
    $send('220 fake ESMTP');
    while (($line = fgets($conn)) !== false) {
        $cmd = rtrim($line, "\r\n");
        $up = strtoupper($cmd);
        if (str_starts_with($up, 'EHLO')) {
            $log['commands'][] = 'EHLO';
            fwrite($conn, "250-fake\r\n" . ($mechs !== '' ? "250-AUTH $mechs\r\n" : '') . "250 8BITMIME\r\n");
        } elseif (str_starts_with($up, 'AUTH PLAIN')) {
            $log['commands'][] = 'AUTH PLAIN'; $log['auth_mech'] = 'PLAIN';
            $log['auth_user'] = explode("\0", base64_decode(trim(substr($cmd, 11))))[1] ?? '';
            $send('235 2.7.0 ok');
        } elseif ($up === 'AUTH LOGIN') {
            $log['commands'][] = 'AUTH LOGIN'; $log['auth_mech'] = 'LOGIN';
            $send('334 ' . base64_encode('Username:'));
            $log['auth_user'] = base64_decode(trim((string)fgets($conn)));
            $send('334 ' . base64_encode('Password:'));
            fgets($conn);
            $send('235 2.7.0 ok');
        } elseif (str_starts_with($up, 'AUTH')) {
            $log['commands'][] = 'AUTH ?'; $send('504 mechanism not supported');
        } elseif (str_starts_with($up, 'MAIL FROM')) { $log['commands'][] = $cmd; $send('250 ok');
        } elseif (str_starts_with($up, 'RCPT TO')) { $log['commands'][] = $cmd; $send('250 ok');
        } elseif ($up === 'DATA') {
            $log['commands'][] = 'DATA'; $send('354 go');
            $data = ''; $tooLong = false;
            while (($l = fgets($conn)) !== false) {
                if ($l === ".\r\n") break;
                if (strlen(rtrim($l, "\r\n")) > $limit) $tooLong = true;
                if (str_starts_with($l, '..')) $l = substr($l, 1);        // dé-doublement du point (RFC 5321 §4.5.2)
                $data .= $l;
            }
            if ($tooLong) { $send('500 Line too long (see RFC5321 4.5.3.1.6)'); }
            else { $log['message'] = $data; $send('250 queued'); }
        } elseif ($up === 'QUIT') { $send('221 bye'); break;
        } else { $log['commands'][] = $cmd; $send('250 ok'); }
    }
    fclose($conn);
    if ($log['commands']) break;
}
file_put_contents($out, json_encode($log));
