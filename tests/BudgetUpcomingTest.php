<?php
/** Échéances à venir du budget : Budget::nextDueDate() (pur, sans base) et Budget::getUpcoming() (base de test). */
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});
use App\Models\Budget;
use App\Core\Database;

$pass = 0; $fail = 0;
function check(string $l, bool $ok): void { global $pass, $fail; if ($ok) $pass++; else { $fail++; echo "ÉCHEC : $l\n"; } }
$d = fn(string $s) => new DateTimeImmutable($s);
$nd = fn(array $i, string $today) => Budget::nextDueDate($i + ['is_active' => 1], $d($today))?->format('Y-m-d');

// Mensuel
check('mensuel : jour encore à venir ce mois-ci', $nd(['day_of_month' => 20], '2026-03-10') === '2026-03-20');
check('mensuel : le jour même compte (aujourd\'hui inclus)', $nd(['day_of_month' => 10], '2026-03-10') === '2026-03-10');
check('mensuel : jour passé → mois suivant', $nd(['day_of_month' => 5], '2026-03-10') === '2026-04-05');
check('mensuel : passage d\'année', $nd(['day_of_month' => 5], '2026-12-10') === '2027-01-05');
check('mensuel : jour 31 saisi → plafonné à 28 (comme le cron)', $nd(['day_of_month' => 31], '2026-02-10') === '2026-02-28');
// Annuel
check('annuel : mois de renouvellement à venir cette année', $nd(['frequency' => 'yearly', 'renewal_month' => 9, 'day_of_month' => 15], '2026-03-10') === '2026-09-15');
check('annuel : déjà passé → année suivante', $nd(['frequency' => 'yearly', 'renewal_month' => 2, 'day_of_month' => 15], '2026-03-10') === '2027-02-15');
check('annuel : mois non renseigné → janvier', $nd(['frequency' => 'yearly', 'renewal_month' => null, 'day_of_month' => 3], '2026-03-10') === '2027-01-03');
check('annuel : le jour même compte', $nd(['frequency' => 'yearly', 'renewal_month' => 3, 'day_of_month' => 10], '2026-03-10') === '2026-03-10');
// Fin et inactivité
check('inactif → aucune échéance', Budget::nextDueDate(['is_active' => 0, 'day_of_month' => 20], $d('2026-03-10')) === null);
check('date de fin dépassée avant l\'échéance → aucune', $nd(['day_of_month' => 20, 'end_date' => '2026-03-15'], '2026-03-10') === null);
check('date de fin le jour même de l\'échéance → conservée', $nd(['day_of_month' => 20, 'end_date' => '2026-03-20'], '2026-03-10') === '2026-03-20');

// getUpcoming sur base de test
if (getenv('FB_TEST_DB_OK') === '1' && stripos(DB_NAME, 'test') !== false) {
    $tag = bin2hex(random_bytes(4));
    $fid = \App\Models\Family::create("UPC-$tag"); $fid2 = \App\Models\Family::create("UPC2-$tag");
    $uid = Database::insert("INSERT INTO users (family_id, name, email, password, role, color) VALUES (?,?,?,?, 'admin', '#123456')", [$fid, 'U', "upc-$tag@example.test", 'x']);
    $uid2 = Database::insert("INSERT INTO users (family_id, name, email, password, role, color) VALUES (?,?,?,?, 'admin', '#123456')", [$fid2, 'V', "upc2-$tag@example.test", 'x']);
    $ins = fn($f, $u, $title, $amt, $type, $day, $freq = 'monthly', $rm = null, $active = 1) => Database::insert(
        'INSERT INTO budget_recurring (family_id, user_id, title, amount, type, day_of_month, frequency, renewal_month, is_active) VALUES (?,?,?,?,?,?,?,?,?)', [$f, $u, $title, $amt, $type, $day, $freq, $rm, $active]);
    try {
        $ins($fid, $uid, 'Loyer', 800, 'expense', 12);
        $ins($fid, $uid, 'Salaire', 2000, 'income', 25);
        $ins($fid, $uid, 'Assurance auto', 400, 'expense', 14, 'yearly', 3);
        $ins($fid, $uid, 'Cantine', 60, 'expense', 3);           // le 3 est passé → 3 avril, dans les 30 jours
        $ins($fid, $uid, 'Ancien', 99, 'expense', 15, 'monthly', null, 0);
        $ins($fid2, $uid2, 'Autre famille', 5000, 'expense', 11);
        $u = Budget::getUpcoming($fid, null, 30, $d('2026-03-10'));
        $titles = array_column($u['items'], 'title');
        check('échéances triées par date', $titles === ['Loyer', 'Assurance auto', 'Salaire', 'Cantine']);
        check('inactif exclu', !in_array('Ancien', $titles, true));
        check('autre famille exclue (isolation)', !in_array('Autre famille', $titles, true));
        check('totaux : à payer = loyer + assurance annuelle complète + cantine', abs($u['expense'] - 1260) < 0.001);
        check('total à recevoir = salaire', abs($u['income'] - 2000) < 0.001);
        check('jours restants : loyer dans 2 jours', $u['items'][0]['days_left'] === 2);
        $short = Budget::getUpcoming($fid, null, 5, $d('2026-03-10'));
        check('fenêtre de 5 jours : loyer (le 12) et assurance (le 14), pas le salaire du 25', array_column($short['items'], 'title') === ['Loyer', 'Assurance auto']);
        $none = Budget::getUpcoming($fid2, null, 1, $d('2026-03-10'));
        check('fenêtre d\'1 jour : l\'échéance de demain est exclue (borne haute exclusive)', $none['items'] === []);
    } finally {
        Database::execute('DELETE FROM families WHERE id IN (?, ?)', [$fid, $fid2]);
    }
} else { echo "(partie base de données ignorée : FB_TEST_DB_OK non défini)\n"; }
echo "\n$pass vérification(s) réussie(s), $fail échec(s).\n";
exit($fail ? 1 : 0);
