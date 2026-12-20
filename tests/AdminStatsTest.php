<?php
/**
 * Statistiques de /admin (App\Core\AdminStats) : chaque jeu de statistiques se calcule sans erreur
 * SQL sur chaque période, a la forme attendue par les pages (KPI, séries de même longueur que les
 * libellés, jeu CSV cohérent), et la collecte d'activité est idempotente. Nécessite la base de données
 * (même convention que StorageBillingTest) ; n'écrit qu'une ligne fictive dans user_activity_daily (supprimée en fin d'exécution)
 * et met à jour l'instantané du jour de platform_stats_daily (idempotent).
 *
 * Usage : php tests/AdminStatsTest.php
 */

require __DIR__ . '/../config/config.php';
require __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});

use App\Core\AdminCharts;
use App\Core\AdminStats;
use App\Core\Database;

Database::autoMigrate(__DIR__ . '/../database');

$fail = 0;
$check = function (bool $ok, string $msg) use (&$fail) { if (!$ok) { echo "✗ $msg\n"; $fail++; } };

foreach (array_keys(AdminStats::PERIODS) as $key) {
    $p = AdminStats::period($key);
    $n = count(AdminStats::buckets($p));
    $check($n === ($key === '12m' ? 12 : (int)$key), "période $key : $n x attendus");
    $check($p['prev_from'] < $p['from'] && $p['prev_to'] < $p['from'], "période $key : période précédente mal bornée");

    foreach (['growth', 'engagement', 'modules', 'revenue', 'storage', 'tech'] as $set) {
        try {
            $d = AdminStats::$set($p);
        } catch (\Throwable $e) {
            $check(false, "$set($key) : " . $e->getMessage());
            continue;
        }
        $check(!empty($d['csv']['header']) && isset($d['csv']['rows']), "$set($key) : jeu CSV absent");
        foreach ($d['csv']['rows'] as $row) {
            if (count($row) !== count($d['csv']['header'])) { $check(false, "$set($key) : ligne CSV de mauvaise largeur"); break; }
        }
        if (isset($d['labels'])) {
            foreach ($d as $k => $series) {
                if (is_array($series) && $k !== 'labels' && array_is_list($series) && $series && is_numeric($series[0]) && count($series) !== count($d['labels'])) {
                    $check(false, "$set($key) : série « $k » de longueur " . count($series) . " ≠ " . count($d['labels']) . ' libellés');
                }
            }
        }
        foreach ($d['kpis'] ?? [] as $k) {
            $check(isset($k['label'], $k['value'], $k['fmt']), "$set($key) : KPI incomplet");
            $check(AdminCharts::fmt($k['value'], $k['fmt']) !== '', "$set($key) : format {$k['fmt']} vide");
        }
    }
}

// Collecte d'activité : une seule ligne par utilisateur et par jour, même appelée plusieurs fois.
// Utilisateur fictif (id hors plage réelle) : aucune ligne réelle n'est touchée.
$user = ['id' => 2147483001, 'family_id' => 0];
if ($user) {
    $_SESSION = [];
    Database::execute('DELETE FROM user_activity_daily WHERE day = ? AND user_id = ?', [gmdate('Y-m-d'), $user['id']]);
    AdminStats::recordActivity($user);
    unset($_SESSION['stats_activity_day']);        // nouvelle session le même jour
    AdminStats::recordActivity($user);
    $c = (int)Database::fetch('SELECT COUNT(*) c FROM user_activity_daily WHERE day = ? AND user_id = ?', [gmdate('Y-m-d'), $user['id']])['c'];
    $check($c === 1, "activité : $c ligne(s) au lieu de 1");
    // Impersonation : l'utilisateur n'est pas réellement actif.
    Database::execute('DELETE FROM user_activity_daily WHERE day = ? AND user_id = ?', [gmdate('Y-m-d'), $user['id']]);
    $_SESSION = ['impersonation' => ['original_user_id' => 1]];
    AdminStats::recordActivity($user);
    $c = (int)Database::fetch('SELECT COUNT(*) c FROM user_activity_daily WHERE day = ? AND user_id = ?', [gmdate('Y-m-d'), $user['id']])['c'];
    $check($c === 0, "activité enregistrée pendant une impersonation");
    Database::execute('DELETE FROM user_activity_daily WHERE user_id = ?', [$user['id']]);
}

// Instantané : idempotent (une seule ligne par jour).
AdminStats::snapshot(); AdminStats::snapshot();
$c = (int)Database::fetch('SELECT COUNT(*) c FROM platform_stats_daily WHERE day = ?', [gmdate('Y-m-d')])['c'];
$check($c === 1, "instantané : $c ligne(s) pour aujourd'hui");

// Formats.
$check(AdminCharts::fmt(1234, 'int') === "1\u{202F}234", 'format int');
$check(AdminCharts::fmt(1250, 'eur') === "12,50 €", 'format eur : ' . AdminCharts::fmt(1250, 'eur'));
$check(AdminCharts::fmt(-1, 'days') === '—', 'format days négatif');
$check(AdminCharts::fmt(45, 'minutes') === '45 min', 'format minutes');

// Rendu d'un graphique : échappement du titre et des noms de série.
$html = AdminCharts::timeSeries('t', '<b>x</b>', ['2026-01-01', '2026-01-02'], [['name' => '"><script>', 'values' => [1, 2]]]);
$check(!str_contains($html, '<script>') && !str_contains($html, '<b>x</b>'), 'rendu : titre ou série non échappé');

printf("Statistiques admin : %d échec(s)\n", $fail);
exit($fail ? 1 : 0);
