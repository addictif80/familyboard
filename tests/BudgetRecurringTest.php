<?php
/** Budget : les récurrents annuels comptent pour 1/12 dans le total mensuel (chiffres de tête), de façon cohérente entre les calculs.
 *  Base de test requise (FB_TEST_DB_OK=1, nom contenant « test »). */
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});
use App\Core\Database;
use App\Models\Budget;

if (getenv('FB_TEST_DB_OK') !== '1' || stripos(DB_NAME, 'test') === false) { fwrite(STDERR, "Refus : base « " . DB_NAME . " » non déclarée jetable (FB_TEST_DB_OK=1 et nom contenant « test » requis).\n"); exit(2); }
$pass = 0; $fail = 0;
function check(string $l, bool $ok): void { global $pass, $fail; if ($ok) $pass++; else { $fail++; echo "ÉCHEC : $l\n"; } }
$near = fn($a, $b) => abs($a - $b) < 0.005;
$tag = bin2hex(random_bytes(4));
$fam = \App\Models\Family::create("BUD-$tag");
$fam2 = \App\Models\Family::create("BUD2-$tag");
$u = Database::insert("INSERT INTO users (family_id, name, email, password, role, color) VALUES (?,?,?,?, 'admin', '#123456')", [$fam, 'U', "bud-$tag@example.test", 'x']);
try {
    check('aucun récurrent : totaux à zéro', ($s = Budget::getRecurringSummary($fam))['income'] === 0.0 && $s['expenses'] === 0.0);
    Budget::createRecurring($fam, $u, ['title' => 'Loyer', 'amount' => 900, 'type' => 'expense', 'day_of_month' => 5, 'frequency' => 'monthly']);
    Budget::createRecurring($fam, $u, ['title' => 'Assurance habitation', 'amount' => 600, 'type' => 'expense', 'day_of_month' => 10, 'frequency' => 'yearly', 'renewal_month' => 3]);
    Budget::createRecurring($fam, $u, ['title' => 'Salaire', 'amount' => 2400, 'type' => 'income', 'day_of_month' => 28, 'frequency' => 'monthly']);
    Budget::createRecurring($fam, $u, ['title' => 'Prime annuelle', 'amount' => 1200, 'type' => 'income', 'day_of_month' => 15, 'frequency' => 'yearly', 'renewal_month' => 12]);
    $s = Budget::getRecurringSummary($fam);
    check('dépenses mensuelles = loyer + assurance/12 (950, pas 1500)', $near($s['expenses'], 900 + 600 / 12));
    check('revenus mensuels = salaire + prime/12 (2500, pas 3600)', $near($s['income'], 2400 + 1200 / 12));

    // Cohérence avec la règle 50/30/20, qui mensualisait déjà (aucune transaction ce mois-ci : seules les charges fixes comptent).
    $rule = Budget::getBudgetRuleExpenses($fam, date('Y-m'));
    check('cohérent avec la règle 50/30/20 (charges fixes mensualisées)', $near(array_sum($rule), $s['expenses']));

    // Éléments terminés ou inactifs : exclus.
    $ended = Budget::createRecurring($fam, $u, ['title' => 'Terminé', 'amount' => 500, 'type' => 'expense', 'day_of_month' => 1, 'frequency' => 'monthly']);
    Database::execute('UPDATE budget_recurring SET end_date = CURDATE() - INTERVAL 1 DAY WHERE id=?', [$ended]);
    $off = Budget::createRecurring($fam, $u, ['title' => 'Inactif', 'amount' => 700, 'type' => 'expense', 'day_of_month' => 1, 'frequency' => 'monthly']);
    Database::execute('UPDATE budget_recurring SET is_active=0 WHERE id=?', [$off]);
    check('terminés et inactifs exclus', $near(Budget::getRecurringSummary($fam)['expenses'], 950));

    // Filtre par compte et isolation entre familles.
    $acc = Database::insert('INSERT INTO budget_accounts (family_id, name, icon, color) VALUES (?,?,?,?)', [$fam, 'Compte joint', '🏦', '#123456']);
    Database::execute('UPDATE budget_recurring SET account_id=? WHERE title=?', [$acc, 'Assurance habitation']);
    $sa = Budget::getRecurringSummary($fam, $acc);
    check('filtre par compte : assurance seule, ramenée au mois', $near($sa['expenses'], 50) && $sa['income'] === 0.0);
    check('autre famille : totaux indépendants', Budget::getRecurringSummary($fam2)['expenses'] === 0.0);
    // Le calcul par compte (déjà en 1/12) donne le même résultat que le total filtré.
    check('cohérent avec getRecurringByAccount', $near(Budget::getRecurringByAccount($fam)[$acc]['expenses'], $sa['expenses']));
} finally {
    Database::execute('DELETE FROM families WHERE id IN (?,?)', [$fam, $fam2]);
}
echo "\n$pass vérification(s) réussie(s), $fail échec(s).\n";
exit($fail ? 1 : 0);
