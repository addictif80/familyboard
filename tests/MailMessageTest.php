<?php
/**
 * Client SMTP et messages (App\Core\Mail) : conformité du message, authentification facultative, AUTH PLAIN / LOGIN.
 *
 * Défauts constatés avant correction (messages capturés) : pas d'en-têtes Date ni Message-ID, pas de version texte brut,
 * corps UTF-8 envoyé tel quel (sans Content-Transfer-Encoding), nom du destinataire non encodé, AUTH LOGIN toujours tenté
 * (impossible d'utiliser un relais local sans authentification), aucune ligne de corps n'était coupée.
 *
 * Partie 1 (sans réseau) : construction du message. Partie 2 : vrai client SMTP contre tests/support/smtp_fake.php sur
 * 127.0.0.1. Sans base de données.
 *
 * Usage : php tests/MailMessageTest.php
 */
$root = dirname(__DIR__);
spl_autoload_register(function (string $class) use ($root) {
    if (str_starts_with($class, 'App\\')) { $f = $root . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php'; if (is_file($f)) require $f; }
});
use App\Core\Mail;

$fail = 0; $pass = 0;
$check = function (bool $ok, string $msg) use (&$fail, &$pass) { if ($ok) { $pass++; } else { echo "✗ $msg\n"; $fail++; } };
$settings = ['host' => '127.0.0.1', 'port' => 0, 'username' => '', 'password' => '', 'from_email' => 'noreply@board.example', 'from_name' => 'FamilyBoard', 'encryption' => 'none'];

// ── 1. Texte brut dérivé du HTML ──
$html = '<html><head><style>p{color:red}</style></head><body><h1>Réinitialisation</h1><p>Bonjour Chloé,<br>cliquez ci-dessous.</p>'
      . '<p><a href="https://board.example/reset-password/abc123">Réinitialiser mon mot de passe</a></p><ul><li>Un</li><li>Deux &amp; trois</li></ul>'
      . '<p><a href="https://board.example/x">https://board.example/x</a></p></body></html>';
$text = Mail::htmlToText($html);
$check(!str_contains($text, '<') && !str_contains($text, 'color:red'), 'texte brut : plus de balises ni de CSS');
$check(str_contains($text, 'Réinitialiser mon mot de passe (https://board.example/reset-password/abc123)'), 'texte brut : le lien reste utilisable (« texte (adresse) »)');
$check(substr_count($text, 'https://board.example/x') === 1, 'texte brut : une adresse déjà affichée n\'est pas répétée');
$check(str_contains($text, "- Un\n- Deux & trois"), 'texte brut : listes et entités décodées');
$check(str_contains($text, "Bonjour Chloé,\ncliquez ci-dessous."), 'texte brut : <br> => saut de ligne');
$check(!preg_match("/\n{3,}/", $text), 'texte brut : jamais plus d\'une ligne vide');

// ── 2. Structure du message ──
$msg = Mail::buildMessage($settings, 'chloe@example.test', 'Chloé "la Grande" O\'Brien', 'Réinitialisation de votre mot de passe — FamilyBoard', $html);
[$head, $bodyPart] = explode("\r\n\r\n", $msg, 2);
$check(preg_match('/^Date: (.+)$/m', $head, $m) === 1 && strtotime($m[1]) !== false && abs(strtotime($m[1]) - time()) < 120, 'en-tête Date valide (RFC 5322) et à l\'heure');
$check(preg_match('/^Message-ID: <[0-9a-f]{32}@board\.example>\r?$/m', $head) === 1, 'en-tête Message-ID unique au domaine de l\'expéditeur');
$check(str_contains($head, 'MIME-Version: 1.0'), 'MIME-Version présent');
$check(!preg_match('/[\x80-\xff]/', $msg), 'message 7 bits : aucun octet non ASCII (UTF-8 encodé)');
$lines = explode("\r\n", $msg);
$check(max(array_map('strlen', $lines)) <= 78, 'aucune ligne de plus de 78 caractères (obtenu ' . max(array_map('strlen', $lines)) . ')');
$check(!preg_match('/(?<!\r)\n/', $msg) && !preg_match('/\r(?!\n)/', $msg), 'fins de ligne CRLF uniquement');
$check(str_contains($head, 'Subject: =?UTF-8?B?') && iconv_mime_decode('Subject: ' . substr(preg_replace('/\r\n /', ' ', explode('Subject: ', $head, 2)[1]), 0, strpos(preg_replace('/\r\n /', ' ', explode('Subject: ', $head, 2)[1]), "\r\n") ?: null), 0, 'UTF-8') === 'Subject: Réinitialisation de votre mot de passe — FamilyBoard', 'sujet encodé RFC 2047 et relu à l\'identique');
$toLine = preg_replace('/\r\n /', ' ', explode('To: ', $head, 2)[1]); $toLine = substr($toLine, 0, strpos($toLine, "\r\n"));
$check(str_contains($toLine, '<chloe@example.test>') && iconv_mime_decode($toLine, 0, 'UTF-8') === 'Chloé "la Grande" O\'Brien <chloe@example.test>' || str_starts_with($toLine, '=?UTF-8?B?'), 'nom du destinataire non ASCII encodé (' . substr($toLine, 0, 40) . '…)');
$ascii = Mail::buildMessage($settings, 'a@example.test', 'Jean "Jo" Dupont', 'Sujet', '<p>x</p>');
$check(str_contains($ascii, 'To: "Jean \\"Jo\\" Dupont" <a@example.test>'), 'nom ASCII : entre guillemets, guillemets échappés');
$check(str_contains(Mail::buildMessage($settings, 'a@example.test', '', 'S', '<p>x</p>'), "To: a@example.test\r\n"), 'sans nom : adresse seule');

// multipart/alternative : texte puis HTML, QP, aller-retour exact
$check(preg_match('/boundary="(fbalt_[0-9a-f]+)"/', $msg, $bm) === 1, 'multipart/alternative');
$parts = preg_split('/--' . preg_quote($bm[1] ?? 'x', '/') . '(?:--)?\r\n/', $bodyPart);
$plain = $parts[1] ?? ''; $htmlPart = $parts[2] ?? '';
$check(str_contains($plain, 'text/plain; charset=UTF-8') && str_contains($plain, 'quoted-printable'), 'première partie : text/plain en quoted-printable');
$check(str_contains($htmlPart, 'text/html; charset=UTF-8') && str_contains($htmlPart, 'quoted-printable'), 'seconde partie : text/html en quoted-printable');
$decode = fn (string $part) => quoted_printable_decode(explode("\r\n\r\n", $part, 2)[1] ?? '');
$check(rtrim($decode($htmlPart), "\r\n") === $html, 'HTML restitué à l\'identique après décodage');
$check(str_contains($decode($plain), 'Réinitialiser mon mot de passe (https://board.example/reset-password/abc123)'), 'texte brut restitué après décodage');

// Ligne très longue (un seul « mot » de 5 000 caractères) : coupée, et caractères accentués intacts
$long = '<p>' . str_repeat('é', 5000) . '</p>';
$lm = Mail::buildMessage($settings, 'a@example.test', 'A', 'S', $long);
$check(max(array_map('strlen', explode("\r\n", $lm))) <= 78, 'ligne de 5 000 caractères : coupée (quoted-printable)');
preg_match('/boundary="(fbalt_[0-9a-f]+)"/', $lm, $b2); $p2 = preg_split('/--' . preg_quote($b2[1], '/') . '(?:--)?\r\n/', $lm);
$check(rtrim($decode($p2[2]), "\r\n") === $long, 'ligne très longue restituée à l\'identique');

// Pièces jointes
$att = [['filename' => 'facture "janvier"\r\nBcc: x@evil.test.pdf', 'content' => str_repeat("\x00\x01binaire", 300), 'mime' => 'application/pdf']];
$am = Mail::buildMessage($settings, 'a@example.test', 'A', 'S', '<p>x</p>', $att);
$check(str_contains($am, 'multipart/mixed') && str_contains($am, 'multipart/alternative'), 'avec pièce jointe : multipart/mixed contenant l\'alternative');
$check(!str_contains($am, "\r\nBcc:"), 'nom de pièce jointe : pas d\'injection d\'en-tête');
$check(max(array_map('strlen', explode("\r\n", $am))) <= 998, 'pièce jointe : lignes ≤ 998');
preg_match('/Content-Transfer-Encoding: base64\r\nContent-Disposition:[^\r]*\r\n\r\n(.*?)\r\n--fbmix/s', $am, $ab);
$check(isset($ab[1]) && base64_decode(str_replace("\r\n", '', $ab[1])) === $att[0]['content'], 'pièce jointe restituée à l\'identique');

// En-têtes supplémentaires et injection
$xm = Mail::buildMessage($settings, 'a@example.test', "Nom\r\nBcc: x@evil.test", "Sujet\r\nBcc: y@evil.test", '<p>x</p>', [], ['List-Unsubscribe' => "<https://board.example/u?t=1>\r\nBcc: z@evil.test", 'Bad Header' => 'x', 'X-Ok' => '1']);
$xhead = explode("\r\n\r\n", $xm, 2)[0];
$check(str_contains($xhead, 'List-Unsubscribe: <https://board.example/u?t=1>') && !preg_match('/^Bcc:/m', $xhead), 'List-Unsubscribe présent, aucune injection de Bcc (nom, sujet, valeur)');
$check(!str_contains($xhead, 'Bad Header') && str_contains($xhead, 'X-Ok: 1'), 'nom d\'en-tête invalide ignoré');

// Dot-stuffing
$check(Mail::dotStuff("a\r\n.b\r\n..c\r\n.\r\nd") === "a\r\n..b\r\n...c\r\n..\r\nd", 'dot-stuffing : toute ligne commençant par un point est doublée');

// ── 3. Vrai client SMTP contre un faux serveur ──
$send = function (string $mode, array $over = [], string $html = '<p>Bonjour</p>', int $limit = 998) use ($root, $settings): array {
    $port = 19300 + random_int(0, 500);
    $out = sys_get_temp_dir() . '/fbsmtp_' . bin2hex(random_bytes(4)) . '.json';
    $proc = proc_open([PHP_BINARY, $root . '/tests/support/smtp_fake.php', (string)$port, $out, $mode, (string)$limit], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    for ($i = 0; $i < 50; $i++) { $s = @fsockopen('127.0.0.1', $port, $e, $m, 0.1); if ($s) { fclose($s); break; } usleep(100000); }
    $m = new ReflectionMethod(Mail::class, 'sendViaSMTP'); $m->setAccessible(true);
    [$ok, $err] = $m->invoke(null, array_replace($settings, ['port' => $port], $over), 'chloe@example.test', 'Chloé', 'Sujet accentué é', $html, [], ['List-Unsubscribe' => '<https://x.example/u>']);
    for ($i = 0; $i < 30 && !is_file($out); $i++) usleep(100000);
    proc_terminate($proc);
    $log = is_file($out) ? json_decode((string)file_get_contents($out), true) : [];
    @unlink($out);
    return [$ok, $err, $log];
};

[$ok, $err, $log] = $send('none');
$check($ok && !array_filter($log['commands'] ?? [], fn ($c) => str_starts_with($c, 'AUTH')), 'sans identifiant : aucune authentification tentée (relais local) ' . $err);
[$ok, $err, $log] = $send('plain', ['username' => 'alice', 'password' => 's3cret!']);
$check($ok && ($log['auth_mech'] ?? '') === 'PLAIN' && ($log['auth_user'] ?? '') === 'alice', 'serveur AUTH PLAIN : AUTH PLAIN utilisé (' . ($log['auth_mech'] ?? '?') . ')');
[$ok, $err, $log] = $send('login', ['username' => 'bob', 'password' => 'x']);
$check($ok && ($log['auth_mech'] ?? '') === 'LOGIN' && ($log['auth_user'] ?? '') === 'bob', 'serveur AUTH LOGIN seul : AUTH LOGIN utilisé');
[$ok, $err, $log] = $send('both', ['username' => 'carl', 'password' => 'x']);
$check($ok && ($log['auth_mech'] ?? '') === 'PLAIN', 'serveur PLAIN + LOGIN : PLAIN préféré (un aller-retour)');

// Le message reçu est conforme, y compris avec une ligne de 5 000 caractères et une ligne commençant par un point
$hostile = "<p>" . str_repeat('x', 5000) . "</p>\n.commence par un point\n..deux points\n";
[$ok, $err, $log] = $send('none', [], $hostile, 998);
$check($ok, 'ligne de 5 000 caractères acceptée par un serveur qui refuse au-delà de 998 : ' . $err);
$got = $log['message'] ?? '';
$check($got !== '' && max(array_map('strlen', explode("\r\n", $got))) <= 78, 'message reçu : aucune ligne de plus de 78 caractères');
preg_match('/boundary="(fbalt_[0-9a-f]+)"/', $got, $b3); $p3 = preg_split('/--' . preg_quote($b3[1] ?? 'x', '/') . '(?:--)?\r\n/', $got);
$check(isset($p3[2]) && rtrim($decode($p3[2]), "\r\n") === rtrim(str_replace("\n", "\r\n", $hostile), "\r\n"), 'lignes commençant par un point : restituées à l\'identique de bout en bout (dot-stuffing)');
$check(str_contains($got, 'List-Unsubscribe: <https://x.example/u>') && preg_match('/^Date: /m', $got) && preg_match('/^Message-ID: </m', $got), 'message reçu : Date, Message-ID et en-têtes supplémentaires');
$check(!preg_match('/[\x80-\xff]/', $got), 'message reçu : 7 bits');

echo "Messages e-mail : $pass vérification(s) réussie(s), $fail échec(s)\n";
exit($fail ? 1 : 0);
