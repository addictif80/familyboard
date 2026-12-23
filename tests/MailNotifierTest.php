<?php
/**
 * Logique de décision des notifications de la messagerie (pure, sans base) puis, si une base JETABLE est
 * fournie (DB_NAME + MAILSCAN_TEST_OK=1) et un faux serveur (arguments : cert.pem port), passage complet.
 * Usage : php tests/MailNotifierTest.php  |  php -d curl.cainfo=<cert> tests/MailNotifierTest.php <cert.pem> <port>
 */
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});
use App\Core\MailNotifier as N;

$fail = 0;
function check(string $label, $actual, $expected): void { global $fail; if ($actual !== $expected) { $fail++; echo "FAIL  $label — attendu " . var_export($expected, true) . ", obtenu " . var_export($actual, true) . "\n"; } }
$m = fn(int $uid, string $subj = 'S', string $from = 'Expéditeur', string $folder = 'INBOX') => ['folder' => $folder, 'uid' => $uid, 'subject' => $subj, 'from' => $from, 'date' => null];

// Avec la liste des messages
$d = N::decide(null, null, 3, [$m(10), $m(11)]);
check('premier relevé : silencieux, état initialisé', [$d['notify'], $d['unread'], $d['max_uid']], [null, 3, 11]);
$d = N::decide(null, null, 0, []);
check('premier relevé sans non lu : max_uid = 0', [$d['notify'], $d['max_uid']], [null, 0]);
$d = N::decide(2, 11, 2, [$m(10), $m(11)]);
check('rien de nouveau', [$d['notify'], $d['max_uid']], [null, 11]);
$d = N::decide(2, 11, 3, [$m(12, 'Facture mars', 'EDF'), $m(10), $m(11)]);
check('un nouveau message', $d['notify'], ['title' => 'Nouveau message de EDF', 'message' => 'Facture mars']);
check('un nouveau message : état mis à jour', [$d['unread'], $d['max_uid']], [3, 12]);
$d = N::decide(1, 11, 3, [$m(13, 'Dernier', 'Ecole'), $m(12, 'Avant', 'EDF'), $m(11)]);
check('deux nouveaux', $d['notify'], ['title' => '2 nouveaux messages', 'message' => 'Dernier : Dernier — Ecole']);
$d = N::decide(2, 11, 20, [$m(30), $m(29), $m(28), $m(27), $m(26)]);
check('liste tronquée : total déduit du compteur', $d['notify']['title'], '18 nouveaux messages');
$d = N::decide(5, 40, 4, [$m(10), $m(11)]);
check('lecture de messages : pas de notification', $d['notify'], null);
check('uid ne recule jamais', $d['max_uid'], 40);
$d = N::decide(1, 11, 2, [$m(50, 'Archivé', 'X', 'Archives')]);
check('autre dossier ignoré pour la détection', $d['notify'], null);
$d = N::decide(1, 11, 2, [$m(12, 'Sans expéditeur', '')]);
check('expéditeur vide', $d['notify']['title'], 'Nouveau message de un expéditeur inconnu');
$d = N::decide(2, 11, 3, [$m(12, str_repeat('é', 300), str_repeat('x', 300))]);
check('titres bornés', [mb_strlen($d['notify']['title']) <= 80, mb_strlen($d['notify']['message']) <= 120], [true, true]);

// Sans liste (serveur plus ancien) : compteur seul
$d = N::decide(null, null, 4, null);
check('sans liste, premier relevé silencieux', [$d['notify'], $d['unread']], [null, 4]);
$d = N::decide(4, null, 5, null);
check('sans liste, +1', $d['notify'], ['title' => 'Nouveau message', 'message' => 'La messagerie de la famille compte 5 messages non lus.']);
$d = N::decide(1, null, 4, null);
check('sans liste, +3', $d['notify']['title'], '3 nouveaux messages');
check('sans liste, baisse : rien', N::decide(5, null, 2, null)['notify'], null);
check('sans liste, 1 non lu : singulier', N::decide(0, null, 1, null)['notify']['message'], 'La messagerie de la famille compte 1 message non lu.');

// Relevé inutilisable
$d = N::decide(3, 11, null, null);
check('injoignable : rien enregistré', [$d['notify'], $d['unread'], $d['max_uid']], [null, null, 11]);

// Passage complet
if (isset($argv[2])) {
    if (getenv('MAILSCAN_TEST_OK') !== '1' || getenv('DB_NAME') === false) { fwrite(STDERR, "Refusé : base jetable requise.\n"); exit(2); }
    [$_, $pem, $port] = $argv;
    $log = sys_get_temp_dir() . '/abmail_stub_' . $port . '.log'; @unlink($log);
    $proc = proc_open([PHP_BINARY, __DIR__ . '/support/abmail_stub.php', $port, $pem, $log], [], $pipes); usleep(600000);
    App\Models\AbmailSettings::save(true, "https://127.0.0.1:$port", 'abm_test', 'secret');
    $fid = App\Core\Database::insert('INSERT INTO families (name, invite_code) VALUES (?,?)', ['Famille Notif', 'N' . bin2hex(random_bytes(4))]);
    $adult = App\Models\User::create($fid, 'Maman', 'n1-' . bin2hex(random_bytes(3)) . '@example.org', 'x', 'admin');
    $kid = App\Models\User::create($fid, 'Ado', 'n2-' . bin2hex(random_bytes(3)) . '@example.org', 'x', 'ado');
    $cop = App\Models\User::create($fid, 'Co', 'n3-' . bin2hex(random_bytes(3)) . '@example.org', 'x', 'coparent');
    check('provisionnement', App\Core\FamilyMail::ensureProvisioned($fid)['ok'], true);
    $cnt = fn(int $u) => (int)App\Core\Database::fetch("SELECT COUNT(*) c FROM notifications WHERE user_id = ? AND type = 'mail'", [$u])['c'];

    check('relevé 1 : initialisation', substr((string)N::run(), 0, 28) !== '', true);
    $st = App\Core\Database::fetch('SELECT mail_notify_unread u, mail_notify_max_uid m FROM families WHERE id = ?', [$fid]);
    check('état initialisé (7 non lus, max uid 107 → liste de 5 : 106)', [$st['u'], $st['m']], [7, 106]);
    check('aucune notification au premier relevé', [$cnt($adult), $cnt($kid), $cnt($cop)], [0, 0, 0]);
    N::run();
    check('relevé 2 identique : rien', $cnt($adult), 0);
    App\Core\Database::execute('UPDATE families SET mail_notify_max_uid = 103, mail_notify_unread = 5 WHERE id = ?', [$fid]);
    N::run();
    check('nouveaux messages (INBOX seulement : 105 et 106) : adulte notifié, ado et co-parent non', [$cnt($adult), $cnt($kid), $cnt($cop)], [1, 0, 0]);
    $n = App\Core\Database::fetch("SELECT title, link FROM notifications WHERE user_id = ? AND type = 'mail'", [$adult]);
    check('notification : titre et lien', [$n['title'], $n['link']], ['2 nouveaux messages', BASE_URL . '/messagerie']);
    N::run();
    check('pas de répétition au relevé suivant', $cnt($adult), 1);
    App\Models\AbmailSettings::save(false, "https://127.0.0.1:$port", null, null);
    check('désactivé : tâche ignorée', N::run(), false);

    App\Core\Database::execute('DELETE FROM families WHERE id = ?', [$fid]);
    proc_terminate($proc); @unlink($log);
}
echo $fail ? "$fail échec(s)\n" : "OK\n";
exit($fail ? 1 : 0);
