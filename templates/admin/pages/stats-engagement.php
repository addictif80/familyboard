<?php
use App\Core\AdminCharts as C;
$e = $statsData;
require BASE_PATH . '/templates/admin/components/stats-toolbar.php';
if ($e['start'] === null) {
    echo C::notice("La collecte de l'activité vient de démarrer : les courbes se rempliront à partir de maintenant (l'application ne gardait que la dernière connexion de chaque utilisateur). En attendant : "
        . $e['seen7'] . ' utilisateur(s) connecté(s) sur 7 jours, ' . $e['seen30'] . ' sur 30 jours.');
} elseif (strtotime($e['start']) > strtotime($statsPeriod['from'])) {
    echo C::notice("L'activité est enregistrée depuis le " . date('d/m/Y', strtotime($e['start'])) . " : le début de la période n'a pas de données.");
}
echo C::kpiGrid($e['kpis']);
?>
<?= C::timeSeries('e-active', $statsPeriod['bucket'] === 'month' ? 'Utilisateurs actifs par mois' : 'Utilisateurs actifs par jour', $e['labels'], [['name' => 'Utilisateurs actifs', 'values' => $e['active'], 'slot' => 1]], ['bucket' => $statsPeriod['bucket'], 'wide' => true]) ?>
<div class="viz-grid">
    <?= C::hbars('e-adopt', 'Adoption (part des comptes)', array_map(fn($a) => [$a[0], $a[1], $a[2]], $e['adoption']), 'pct', 1, 'Aucune donnée.', 100) ?>
    <?= C::segmented('e-roles', 'Répartition des utilisateurs par rôle', $e['roles']) ?>
</div>
<?= C::hbars('e-top', 'Familles les plus actives (jours d\'activité sur la période)', array_map(fn($t) => [$t['name'], (int)$t['days_active'], (int)$t['members'] . ' membre(s) actif(s)'], $e['top']), 'int', 1, "Aucune activité enregistrée sur la période.") ?>
