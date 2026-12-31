<?php
/** Entonnoir admin (AdminStats::funnel) : inscription → configuration → retour J+1..J+7 → essai → payante, avec dénominateurs propres.
 *  Mesuré par différence avant/après sur des familles créées ici. Base de test requise (FB_TEST_DB_OK=1, nom contenant « test »). */
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});
use App\Core\AdminStats;
use App\Core\Database;

if (getenv('FB_TEST_DB_OK') !== '1' || stripos(DB_NAME, 'test') === false) { fwrite(STDERR, "Refus : base « " . DB_NAME . " » non déclarée jetable (FB_TEST_DB_OK=1 et nom contenant « test » requis).\n"); exit(2); }
$pass = 0; $fail = 0;
function check(string $l, bool $ok): void { global $pass, $fail; if ($ok) $pass++; else { $fail++; echo "ÉCHEC : $l\n"; } }
$tag = bin2hex(random_bytes(4));
$p = AdminStats::period('30d');
$stage = fn(array $f, string $k) => array_values(array_filter($f['stages'], fn($s) => $s['key'] === $k))[0];
$before = AdminStats::funnel($p);
$ids = []; $users = [];
$mk = function (string $label, int $ageDays, bool $onboarded) use ($tag, &$ids, &$users) {
    $fid = \App\Models\Family::create("FUN-$label-$tag");
    Database::execute('UPDATE families SET created_at = UTC_TIMESTAMP() - INTERVAL ? DAY, onboarding_completed_at = ' . ($onboarded ? 'created_at' : 'NULL') . ' WHERE id=?', [$ageDays, $fid]);
    $uid = Database::insert("INSERT INTO users (family_id, name, email, password, role, color) VALUES (?,?,?,?, 'admin', '#123456')", [$fid, $label, "fun-$label-$tag@example.test", 'x']);
    $ids[$label] = $fid; $users[$label] = $uid;
    return $fid;
};
$seedDay = gmdate('Y-m-d', strtotime('-25 days'));
try {
    // Un repère de début de collecte antérieur aux familles de test (sinon elles ne seraient pas « mesurables »).
    $seedUser = Database::insert("INSERT INTO users (family_id, name, email, password, role, color) VALUES (?,?,?,?, 'admin', '#123456')", [\App\Models\Family::create("FUNSEED-$tag"), 'S', "funseed-$tag@example.test", 'x']);
    $seedFam = (int)Database::fetch('SELECT family_id f FROM users WHERE id=?', [$seedUser])['f'];
    Database::execute('INSERT IGNORE INTO user_activity_daily (day, user_id, family_id) VALUES (?,?,?)', [$seedDay, $seedUser, $seedFam]);
    $before = AdminStats::funnel($p);

    $a = $mk('A', 20, true);   // configurée, revenue à J+2, essai, payante
    $b = $mk('B', 20, true);   // configurée, jamais revenue
    $c = $mk('C', 20, false);  // pas configurée
    $d = $mk('D', 20, true);   // abonnement manuel (geste commercial) : pas « payante »
    $e = $mk('E', 3, true);    // trop récente pour mesurer le retour à J+7
    $day = fn($n) => gmdate('Y-m-d', strtotime("-20 days +$n days"));
    Database::execute('INSERT IGNORE INTO user_activity_daily (day, user_id, family_id) VALUES (?,?,?)', [$day(2), $users['A'], $a]);   // J+2 : retour
    Database::execute('INSERT IGNORE INTO user_activity_daily (day, user_id, family_id) VALUES (?,?,?)', [$day(0), $users['B'], $b]);   // J+0 seulement : pas un retour
    Database::execute('INSERT IGNORE INTO user_activity_daily (day, user_id, family_id) VALUES (?,?,?)', [$day(12), $users['C'], $c]);  // J+12 : hors fenêtre
    foreach ([$a, $d, $e] as $f) \App\Models\FamilySubscription::ensureRow($f);
    Database::execute("UPDATE family_subscriptions SET status='active', trial_used=1, manual=0 WHERE family_id=?", [$a]);
    Database::execute("UPDATE family_subscriptions SET status='active', trial_used=0, manual=1 WHERE family_id=?", [$d]);
    Database::execute("UPDATE family_subscriptions SET status='trialing', trial_used=1, manual=0 WHERE family_id=?", [$e]);

    $after = AdminStats::funnel($p);
    $delta = fn(string $k, string $f = 'count') => $stage($after, $k)[$f] - $stage($before, $k)[$f];
    check('inscrites : +5', $delta('signup') === 5 && $after['base'] - $before['base'] === 5);
    check('configuration terminée : +4 (A, B, D, E)', $delta('onboarded') === 4);
    check('mesurables (≥ 8 j, après début de collecte) : +4 (A, B, C, D ; pas E)', $delta('returned', 'of') === 4);
    check('de retour entre J+1 et J+7 : +1 seulement (A) — J+0 et J+12 ne comptent pas', $delta('returned') === 1);
    check('essai démarré ou abonnée : +3 (A, D abonnée, E essai)', $delta('trial') === 3);
    check('payantes : +1 (A) — l\'abonnement manuel (D) et l\'essai (E) sont exclus', $delta('paying') === 1);
    check('chaque étape a un libellé, un dénominateur et une explication', count(array_filter($after['stages'], fn($s) => $s['label'] && $s['hint'] !== '' && isset($s['of']))) === 5);
    check('pourcentage jamais au-dessus de 100 et nul sans effectif', count(array_filter($after['stages'], fn($s) => $s['pct'] === null || ($s['pct'] >= 0 && $s['pct'] <= 100))) === 5);
    // Période sans inscription : aucun pourcentage inventé.
    $empty = AdminStats::funnel(['from_ts' => '2000-01-01 00:00:00', 'to_ts' => '2000-01-02 00:00:00']);
    check('période vide : base 0, aucun pourcentage', $empty['base'] === 0 && count(array_filter($empty['stages'], fn($s) => $s['pct'] !== null)) === 0);
    // Rendu de la page d'admin (sans erreur PHP, étapes présentes).
    $html = (function () use ($after, $p) {
        $g = ['funnel' => $after]; $statsPeriod = $p + ['label' => '30 jours'];
        ob_start();
        $src = file_get_contents(BASE_PATH . '/templates/admin/pages/stats-growth.php');
        $part = substr($src, strpos($src, '<figure class="viz viz-wide">'));
        eval('?>' . $part);
        return ob_get_clean();
    })();
    check('rendu : toutes les étapes affichées', substr_count($html, '<tr>') >= 6 && str_contains($html, 'Payantes aujourd') && str_contains($html, 'De retour entre J+1 et J+7'));
} finally {
    Database::execute('DELETE FROM user_activity_daily WHERE user_id IN (' . implode(',', array_merge([(int)($seedUser ?? 0)], array_map('intval', $users)) ?: [0]) . ')');
    Database::execute('DELETE FROM families WHERE id IN (' . implode(',', array_merge([(int)($seedFam ?? 0)], array_map('intval', $ids)) ?: [0]) . ')');
}
echo "\n$pass vérification(s) réussie(s), $fail échec(s).\n";
exit($fail ? 1 : 0);
