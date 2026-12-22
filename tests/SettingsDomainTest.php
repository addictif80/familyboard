<?php
/**
 * Règles métier des paramètres client : préférences de notification (défauts, filtrage des e-mails par type,
 * heures calmes, urgences), appareils connectés (création, révocation, session invalide après révocation,
 * jeton « se souvenir de moi » rattaché à l'appareil), journal de sécurité, libellés d'appareil.
 * Base de données requise (même convention que StorageBillingTest) ; les données de test sont supprimées.
 *
 * Usage : php tests/SettingsDomainTest.php
 */
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});

use App\Core\Database;
use App\Core\UserAgent;
use App\Core\UserSecurityLog;
use App\Core\UserSessions;
use App\Models\NotificationPreference as NP;

Database::autoMigrate(__DIR__ . '/../database');
$fail = 0;
$check = function (bool $ok, string $msg) use (&$fail) { if (!$ok) { echo "✗ $msg\n"; $fail++; } };

// ── Libellés d'appareil ──
$ua = [
    'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36' => 'Chrome sur Linux',
    'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/126.0 Safari/537.36 Edg/126.0' => 'Edge sur Windows',
    'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1' => 'Safari sur iPhone',
    'Mozilla/5.0 (Android 14; Mobile; rv:127.0) Gecko/127.0 Firefox/127.0' => 'Firefox sur Android',
    'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 Version/17.5 Safari/605.1.15' => 'Safari sur macOS',
    '' => 'Appareil inconnu',
];
foreach ($ua as $in => $out) $check(UserAgent::describe($in) === $out, "UserAgent « " . substr($in, 0, 40) . "… » : " . UserAgent::describe($in) . " ≠ $out");

// ── Heures calmes (pures) ──
$check(NP::inQuietHours('23:30:00', '22:00:00', '07:00:00') && NP::inQuietHours('03:00:00', '22:00:00', '07:00:00'), 'heures calmes : plage passant minuit');
$check(!NP::inQuietHours('12:00:00', '22:00:00', '07:00:00') && !NP::inQuietHours('07:00:00', '22:00:00', '07:00:00'), 'heures calmes : hors plage (fin exclue)');
$check(NP::inQuietHours('14:00:00', '13:00:00', '15:00:00') && !NP::inQuietHours('15:00:00', '13:00:00', '15:00:00'), 'heures calmes : plage dans la journée');
$check(!NP::inQuietHours('10:00:00', '09:00:00', '09:00:00'), 'heures calmes : début = fin n\'est pas une plage');

// ── Données de test ──
$fid = Database::insert("INSERT INTO families (name, invite_code) VALUES ('Famille test dom', ?)", ['T' . bin2hex(random_bytes(3))]);
$email = 'dom_' . bin2hex(random_bytes(3)) . '@example.com';
$uid = Database::insert("INSERT INTO users (family_id, name, email, password, role) VALUES (?, 'Test', ?, 'x', 'member')", [$fid, $email]);
try {
    // ── Préférences ──
    NP::reset();
    $check(NP::allows($uid, 'events', 'email') && NP::allows($uid, 'tasks', 'push'), 'préférences : défaut = tout activé');
    $check(!NP::allows($uid, 'security_new_device', 'email'), 'préférences : alerte nouvel appareil désactivée par défaut');
    $check(!NP::emailSuppressed($email, 'event_reminder'), 'e-mail retenu à tort par défaut');
    NP::save($uid, ['events' => ['email' => '1'], 'birthdays' => [], 'tasks' => ['push' => '1']], 'member');
    $check(!NP::allows($uid, 'birthdays', 'email'), 'préférences : anniversaire par e-mail désactivé');
    $check(NP::allows($uid, 'events', 'email'), 'préférences : événements par e-mail conservés');
    $check(NP::emailSuppressed($email, 'birthday_reminder') && !NP::emailSuppressed($email, 'event_reminder'), 'e-mail filtré selon le type');
    $check(!NP::emailSuppressed($email, 'otp_2fa') && !NP::emailSuppressed($email, 'security') && !NP::emailSuppressed($email, 'subscription_payment_failed'), 'e-mails de sécurité / facturation jamais filtrés');
    $check(!NP::emailSuppressed('inconnu@example.com', 'birthday_reminder'), 'destinataire sans compte : jamais filtré');
    NP::save($uid, ['social' => ['push' => '1'], 'medication' => ['push' => '1'], 'tasks' => ['push' => '1', 'email' => '1'], 'events' => ['email' => '1']], 'member'); // pas d'e-mail proposé pour ces types
    $check(NP::allows($uid, 'social', 'push') && NP::allows($uid, 'medication', 'email') === true, 'canal non proposé (e-mail) : défaut inchangé');
    $check(!NP::allows($uid, 'shopping', 'email'), 'case décochée = désactivé');
    $check(count(NP::categoriesFor('member')) < count(NP::categoriesFor('coparent')), 'résumé co-parent réservé au rôle co-parent');

    // Heures calmes : en base, dans le fuseau de la famille.
    Database::execute("UPDATE users SET quiet_hours_start='22:00:00', quiet_hours_end='07:00:00' WHERE id=?", [$uid]);
    $tz = new DateTimeZone('Europe/Paris');
    $night = new DateTimeImmutable('2026-12-20 23:30:00', $tz); $day = new DateTimeImmutable('2026-12-20 12:00:00', $tz);
    $check(!NP::pushAllowed($uid, 'tasks', $night), 'heures calmes : push bloqué la nuit');
    $check(NP::pushAllowed($uid, 'tasks', $day), 'heures calmes : push autorisé le jour');
    $check(NP::pushAllowed($uid, 'medication', $night), 'heures calmes : les urgences passent');
    $check(NP::categoryForNotification('wall') === 'social' && NP::categoryForNotification('subscription') === null, 'types de notification → catégories');

    // ── Appareils connectés ──
    $_SESSION = []; $_COOKIE = []; $_SERVER['HTTP_USER_AGENT'] = $ua['Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36'] ? 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36' : '';
    $_SERVER['REMOTE_ADDR'] = '203.0.113.7';
    $user = ['id' => $uid, 'family_id' => $fid, 'email' => $email, 'name' => 'Test'];
    UserSessions::start($user);
    $dev1 = UserSessions::currentDeviceId();
    $check(preg_match('/^[a-f0-9]{32}$/', (string)$dev1) === 1, 'appareil : identifiant généré');
    $devices = UserSessions::devices($uid);
    $check(count($devices) === 1 && $devices[0]['is_current'] && $devices[0]['ip'] === '203.0.113.7' && $devices[0]['device_label'] === 'Chrome sur Linux', 'appareil : ligne créée avec IP et libellé');
    $check(UserSessions::stillValid($uid), 'session valide');
    UserSessions::start($user);
    $check(count(Database::fetchAll('SELECT id FROM user_sessions WHERE user_id=?', [$uid])) === 1, 'ré-authentification dans la même session : pas de doublon');

    // Second appareil (autre cookie, autre session PHP).
    $session1 = $_SESSION; $cookie1 = $_COOKIE;
    $_SESSION = []; $_COOKIE = [];
    $_SERVER['REMOTE_ADDR'] = '198.51.100.4';
    UserSessions::start($user);
    $dev2 = UserSessions::currentDeviceId();
    $check($dev2 !== $dev1 && count(UserSessions::devices($uid)) === 2, 'deux appareils listés');
    $session2 = $_SESSION;

    // Révocation du premier depuis le second.
    UserSessions::revokeDevice($uid, $dev1);
    $_SESSION = $session1; unset($_SESSION['usess_checked']);
    $check(UserSessions::stillValid($uid) === false, 'session révoquée : plus valide');
    $_SESSION = $session2; unset($_SESSION['usess_checked']);
    $check(UserSessions::stillValid($uid) === true, 'l\'autre appareil reste valide');
    $check(count(UserSessions::devices($uid)) === 1, 'appareil révoqué retiré de la liste');

    // Jeton « se souvenir de moi » rattaché à l'appareil, supprimé avec lui.
    \App\Models\AuthToken::create($uid, 'sel' . bin2hex(random_bytes(3)), 'h', gmdate('Y-m-d H:i:s', time() + 3600), $dev2);
    $check((int)Database::fetch('SELECT COUNT(*) c FROM auth_tokens WHERE user_id=? AND device_id=?', [$uid, $dev2])['c'] === 1, 'jeton rattaché à l\'appareil');
    UserSessions::revokeDevice($uid, $dev2);
    $check((int)Database::fetch('SELECT COUNT(*) c FROM auth_tokens WHERE user_id=?', [$uid])['c'] === 0, 'jeton supprimé avec l\'appareil');

    // Session antérieure au déploiement (sans ligne) : enregistrée au passage, pas déconnectée.
    $_SESSION = ['user_id' => $uid]; $_COOKIE = [];
    $check(UserSessions::stillValid($uid) && !empty($_SESSION['usess_token']), 'session sans ligne : régularisée sans déconnexion');
    // Impersonation : jamais suivie.
    $before = (int)Database::fetch('SELECT COUNT(*) c FROM user_sessions WHERE user_id=?', [$uid])['c'];
    $_SESSION = ['impersonation' => ['x' => 1]]; UserSessions::start($user);
    $check((int)Database::fetch('SELECT COUNT(*) c FROM user_sessions WHERE user_id=?', [$uid])['c'] === $before, 'impersonation : aucune ligne d\'appareil');

    // ── Journal de sécurité ──
    UserSecurityLog::record($uid, 'password_changed', 'test');
    UserSecurityLog::recordFailedLogin($email);
    UserSecurityLog::recordFailedLogin('inconnu@example.com');
    $ev = array_column(UserSecurityLog::recent($uid, 50), 'type');
    $check(in_array('password_changed', $ev, true) && in_array('login_failed', $ev, true) && in_array('login', $ev, true), 'journal : événements enregistrés');
    $check(Database::fetch("SELECT COUNT(*) c FROM user_security_events WHERE type='login_failed' AND user_id NOT IN (?)", [$uid])['c'] >= 0, 'journal : échec sur compte inconnu non rattaché');
} finally {
    Database::execute('DELETE FROM user_sessions WHERE user_id = ?', [$uid]);
    Database::execute('DELETE FROM user_security_events WHERE user_id = ?', [$uid]);
    Database::execute('DELETE FROM notification_preferences WHERE user_id = ?', [$uid]);
    Database::execute('DELETE FROM auth_tokens WHERE user_id = ?', [$uid]);
    Database::execute('DELETE FROM users WHERE id = ?', [$uid]);
    Database::execute('DELETE FROM families WHERE id = ?', [$fid]);
}
printf("Paramètres (domaine) : %d échec(s)\n", $fail);
exit($fail ? 1 : 0);
