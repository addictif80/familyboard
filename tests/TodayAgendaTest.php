<?php
/**
 * « À faire aujourd'hui » (App\Core\TodayAgenda) : sources, tri par urgence, règles de visibilité (modules désactivés,
 * rôle ado), responsable des tâches, échéances récurrentes. Base de données requise ; données de test supprimées.
 *
 * Usage : php tests/TodayAgendaTest.php
 */
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});

use App\Core\Database;
use App\Core\TodayAgenda as T;

Database::autoMigrate(__DIR__ . '/../database');
$fail = 0;
$check = function (bool $ok, string $msg) use (&$fail) { if (!$ok) { echo "✗ $msg\n"; $fail++; } };

// ── Tri (pur) ──
$r = T::rank([
    ['urgency' => 'soon',    'sort' => '2026-12-24 00:00', 'title' => 'c'],
    ['urgency' => 'today',   'sort' => '2026-12-23 14:00', 'title' => 'b2'],
    ['urgency' => 'overdue', 'sort' => '2026-12-20 00:00', 'title' => 'a'],
    ['urgency' => 'today',   'sort' => '2026-12-23 09:00', 'title' => 'b1'],
]);
$check(array_column($r['items'], 'title') === ['a', 'b1', 'b2', 'c'], 'tri : retards, puis aujourd\'hui par heure, puis bientôt');
$check($r['overdue'] === 1 && $r['total'] === 4, 'compteurs : retards et total');
$many = array_map(fn ($i) => ['urgency' => 'today', 'sort' => sprintf('2026-12-23 %02d:00', $i % 24), 'title' => "t$i"], range(1, 20));
$check(count(T::rank($many)['items']) === T::MAX_ITEMS && T::rank($many)['total'] === 20, 'liste plafonnée, total complet conservé');

// ── Échéances récurrentes (pur) ──
$d = fn (string $now, array $r) => T::nextRecurringDate($r, new DateTimeImmutable($now))?->format('Y-m-d');
$check($d('2026-12-23 10:00', ['day_of_month' => 25, 'frequency' => 'monthly']) === '2026-12-25', 'mensuel : ce mois-ci');
$check($d('2026-12-23 10:00', ['day_of_month' => 23, 'frequency' => 'monthly']) === '2026-12-23', 'mensuel : aujourd\'hui compte');
$check($d('2026-12-23 10:00', ['day_of_month' => 5, 'frequency' => 'monthly']) === '2027-01-05', 'mensuel : passage à l\'année suivante');
$check($d('2026-02-10 10:00', ['day_of_month' => 31, 'frequency' => 'monthly']) === '2026-02-28', 'mensuel : jour 31 ramené à la fin du mois court');
$check($d('2026-12-23 10:00', ['day_of_month' => 24, 'frequency' => 'yearly', 'renewal_month' => 12]) === '2026-12-24', 'annuel : cette année');
$check($d('2026-12-23 10:00', ['day_of_month' => 10, 'frequency' => 'yearly', 'renewal_month' => 3]) === '2027-03-10', 'annuel : l\'an prochain');
$check($d('2026-12-23 10:00', ['day_of_month' => 0, 'frequency' => 'monthly']) === null && $d('2026-12-23 10:00', ['day_of_month' => 5, 'frequency' => 'yearly', 'renewal_month' => 0]) === null, 'échéance mal renseignée : ignorée');

// ── Base ──
$now = new DateTimeImmutable('now');
$today = $now->format('Y-m-d'); $yesterday = $now->modify('-1 day')->format('Y-m-d'); $tomorrow = $now->modify('+1 day')->format('Y-m-d');
$fid = Database::insert("INSERT INTO families (name, invite_code) VALUES ('Famille test agenda', ?)", ['A' . bin2hex(random_bytes(3))]);
$mk = fn (string $role) => Database::insert("INSERT INTO users (family_id, name, email, password, role) VALUES (?, ?, ?, 'x', ?)", [$fid, "U $role", 'ag_' . bin2hex(random_bytes(3)) . '@example.com', $role]);
$me = $mk('member'); $other = $mk('member'); $ado = $mk('ado');
$list = Database::insert("INSERT INTO task_lists (family_id, user_id, name, type) VALUES (?, ?, 'Maison', 'tasks')", [$fid, $me]);
$shop = Database::insert("INSERT INTO task_lists (family_id, user_id, name, type) VALUES (?, ?, 'Courses', 'shopping')", [$fid, $me]);
$task = fn (int $l, string $title, ?string $due, ?int $assigned, int $done = 0) => Database::insert('INSERT INTO tasks (list_id, user_id, title, due_date, assigned_to, is_completed) VALUES (?,?,?,?,?,?)', [$l, $me, $title, $due, $assigned, $done]);
$task($list, 'En retard libre', $yesterday, null);
$task($list, 'Aujourd\'hui à moi', $today, $me);
$task($list, 'Aujourd\'hui à l\'autre', $today, $other);
$task($list, 'Demain', $tomorrow, null);
$task($list, 'Déjà faite', $today, null, 1);
$task($list, 'Sans échéance', null, null);
$task($shop, 'Lait', $today, null);
Database::execute("INSERT INTO stock_items (family_id, user_id, name, expiry_date, quantity) VALUES (?, ?, 'Yaourts', ?, 1)", [$fid, $me, $today]);
Database::execute("INSERT INTO budget_recurring (family_id, user_id, title, amount, type, day_of_month, is_active, frequency) VALUES (?, ?, 'Loyer', 800, 'expense', ?, 1, 'monthly')", [$fid, $me, (int)$now->format('j')]);
try {
    $userRow = fn (int $id, string $role) => ['id' => $id, 'family_id' => $fid, 'role' => $role];
    $res = T::forUser($userRow($me, 'member'), []);
    $titles = array_column($res['items'], 'title');
    $check(in_array('En retard libre', $titles, true) && in_array("Aujourd'hui à moi", $titles, true), 'tâches : retard et aujourd\'hui');
    $check(!in_array("Aujourd'hui à l'autre", $titles, true), 'tâches : celles assignées à quelqu\'un d\'autre exclues');
    $check(!in_array('Demain', $titles, true) && !in_array('Déjà faite', $titles, true) && !in_array('Sans échéance', $titles, true) && !in_array('Lait', $titles, true), 'tâches : ni futures, ni terminées, ni sans échéance, ni courses');
    $check($res['items'][0]['title'] === 'En retard libre' && $res['items'][0]['urgency'] === 'overdue', 'le retard passe en premier');
    $check(in_array('Yaourts', $titles, true) && in_array('Loyer', $titles, true), 'stock qui périme et dépense du jour');
    $check($res['overdue'] >= 1, 'compteur de retards');

    // Visibilité
    $off = array_column(T::forUser($userRow($me, 'member'), ['tasks', 'stock'])['items'], 'title');
    $check(!in_array('En retard libre', $off, true) && !in_array('Yaourts', $off, true) && in_array('Loyer', $off, true), 'modules désactivés : leurs éléments disparaissent');
    $adoTitles = array_column(T::forUser($userRow($ado, 'ado'), [])['items'], 'title');
    $check(!in_array('Loyer', $adoTitles, true) && in_array('Yaourts', $adoTitles, true), 'ado : pas de budget, le reste visible');
    $otherTitles = array_column(T::forUser($userRow($other, 'member'), [])['items'], 'title');
    $check(in_array("Aujourd'hui à l'autre", $otherTitles, true) && !in_array("Aujourd'hui à moi", $otherTitles, true), 'chacun voit ses propres tâches');
    $empty = T::forUser($userRow($ado, 'ado'), ['tasks', 'stock', 'calendar', 'medication', 'budget', 'warranties', 'documents', 'wall']);
    $check($empty['total'] === 0 && $empty['items'] === [], 'tout désactivé : liste vide');
} finally {
    Database::execute('DELETE FROM tasks WHERE list_id IN (?, ?)', [$list, $shop]);
    Database::execute('DELETE FROM task_lists WHERE family_id = ?', [$fid]);
    Database::execute('DELETE FROM stock_items WHERE family_id = ?', [$fid]);
    Database::execute('DELETE FROM budget_recurring WHERE family_id = ?', [$fid]);
    Database::execute('DELETE FROM users WHERE family_id = ?', [$fid]);
    Database::execute('DELETE FROM families WHERE id = ?', [$fid]);
}
printf("À faire aujourd'hui : %d échec(s)\n", $fail);
exit($fail ? 1 : 0);
