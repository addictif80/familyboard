<?php
/**
 * Centre de notifications (App\Models\Notification + App\Core\NotificationTypes) : pagination par curseur, filtres
 * lues / non lues / type, lue ↔ non lue, suppression, isolation entre utilisateurs. Base de données requise.
 *
 * Usage : php tests/NotificationCenterTest.php
 */
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});

use App\Core\Database;
use App\Core\NotificationTypes;
use App\Models\Notification as N;

Database::autoMigrate(__DIR__ . '/../database');
$fail = 0;
$check = function (bool $ok, string $msg) use (&$fail) { if (!$ok) { echo "✗ $msg\n"; $fail++; } };

$check(NotificationTypes::for('calendar')['icon'] === '📅' && NotificationTypes::for('inconnu') === NotificationTypes::DEFAULT, 'types : aspect connu et repli par défaut');
foreach (NotificationTypes::TYPES as $k => $t) $check(isset($t['icon'], $t['color'], $t['level']) && preg_match('/^[a-z_]+$/', $k), "type $k : champs requis");

$fid = Database::insert("INSERT INTO families (name, invite_code) VALUES ('Famille test notifs', ?)", ['C' . bin2hex(random_bytes(3))]);
$mk = fn () => Database::insert("INSERT INTO users (family_id, name, email, password, role) VALUES (?, 'U', ?, 'x', 'member')", [$fid, 'nc_' . bin2hex(random_bytes(3)) . '@example.com']);
$a = $mk(); $b = $mk();
$add = fn (int $u, string $type, string $title) => Database::insert('INSERT INTO notifications (user_id, type, title, message) VALUES (?,?,?,?)', [$u, $type, $title, 'm']);
try {
    $ids = [];
    for ($i = 1; $i <= 7; $i++) $ids[] = $add($a, $i % 2 ? 'calendar' : 'task', "n$i");
    $other = $add($b, 'calendar', 'autre utilisateur');
    $check(N::getUnreadCount($a) === 7, '7 non lues');

    $p1 = N::getPage($a, 'all', null, null, 3);
    $check(array_column($p1['items'], 'title') === ['n7', 'n6', 'n5'] && $p1['has_more'] === true, 'page 1 : les plus récentes, il en reste');
    $p2 = N::getPage($a, 'all', null, (int)$p1['items'][2]['id'], 3);
    $check(array_column($p2['items'], 'title') === ['n4', 'n3', 'n2'] && $p2['has_more'] === true, 'page 2 : curseur sur le dernier id');
    $p3 = N::getPage($a, 'all', null, (int)$p2['items'][2]['id'], 3);
    $check(array_column($p3['items'], 'title') === ['n1'] && $p3['has_more'] === false, 'page 3 : fin de liste');
    $check(count(N::getPage($a, 'all', null, null, 500)['items']) === 7, 'limite plafonnée sans casser la requête');

    N::markRead($ids[6], $a); N::markRead($ids[5], $a);
    $unread = N::getPage($a, 'unread', null, null, 20)['items'];
    $check(count($unread) === 5 && !in_array('n7', array_column($unread, 'title'), true), 'filtre non lues');
    $check(array_column(N::getPage($a, 'all', 'task', null, 20)['items'], 'title') === ['n6', 'n4', 'n2'], 'filtre par type');
    $check(array_column(N::getPage($a, 'unread', 'task', null, 20)['items'], 'title') === ['n4', 'n2'], 'filtres combinés (type + non lues)');

    N::markUnread($ids[6], $a);
    $check(N::getUnreadCount($a) === 6, 'marquer comme non lue');
    N::markUnread($ids[0], $b); // appartient à $a : sans effet
    N::markRead($ids[0], $b);
    N::delete($ids[1], $b);
    $check(N::getUnreadCount($a) === 6 && count(N::getPage($a, 'all', null, null, 20)['items']) === 7, 'un autre utilisateur ne peut ni lire, ni marquer, ni supprimer');

    N::delete($ids[1], $a);
    $check(count(N::getPage($a, 'all', null, null, 20)['items']) === 6, 'suppression d\'une notification');
    $removed = N::deleteRead($a);
    $left = N::getPage($a, 'all', null, null, 20)['items'];
    $check($removed === 1 && count($left) === 5 && array_sum(array_column($left, 'is_read')) === 0, 'effacer les lues : seules les lues partent (' . $removed . ')');
    $check(count(N::getPage($b, 'all', null, null, 20)['items']) === 1, 'les notifications des autres ne sont pas touchées');

    $types = array_column(N::typeCounts($a), null, 'type');
    $check((int)$types['calendar']['total'] === 4 && (int)$types['task']['total'] === 1 && (int)$types['task']['unread'] === 1, 'comptes par type pour les filtres');
} finally {
    Database::execute('DELETE FROM notifications WHERE user_id IN (?, ?)', [$a, $b]);
    Database::execute('DELETE FROM users WHERE family_id = ?', [$fid]);
    Database::execute('DELETE FROM families WHERE id = ?', [$fid]);
}
printf("Centre de notifications : %d échec(s)\n", $fail);
exit($fail ? 1 : 0);
