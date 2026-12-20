<?php
use App\Core\AdminCharts as C;
$g = $statsData;
require BASE_PATH . '/templates/admin/components/stats-toolbar.php';
echo C::kpiGrid($g['kpis']);
$bucket = $statsPeriod['bucket'];
?>
<div class="viz-grid">
    <?= C::timeSeries('g-new-fam', 'Nouvelles familles', $g['labels'], [['name' => 'Nouvelles familles', 'values' => $g['new_families'], 'slot' => 1]], ['type' => 'column', 'bucket' => $bucket]) ?>
    <?= C::timeSeries('g-new-usr', 'Nouveaux utilisateurs', $g['labels'], [['name' => 'Nouveaux utilisateurs', 'values' => $g['new_users'], 'slot' => 1]], ['type' => 'column', 'bucket' => $bucket]) ?>
</div>
<?= C::timeSeries('g-cum', 'Totaux cumulés', $g['labels'], [
    ['name' => 'Familles', 'values' => $g['cum_families'], 'slot' => 1],
    ['name' => 'Utilisateurs', 'values' => $g['cum_users'], 'slot' => 2],
], ['bucket' => $bucket, 'area' => false, 'wide' => true]) ?>
<div class="viz-grid">
    <?= C::segmented('g-age', 'Ancienneté des comptes famille', $g['age']) ?>
    <figure class="viz">
        <figcaption class="viz-title">Cohortes : familles encore actives (30 derniers jours)</figcaption>
        <?php if ($g['activity_start'] === null): ?>
            <p class="viz-empty">La collecte de l'activité n'a pas encore enregistré de données.</p>
        <?php else: ?>
        <table class="admin-table viz-cohorts">
            <thead><tr><th>Créées en</th><th>Familles</th><th>Actives</th><th>Part</th></tr></thead>
            <tbody>
            <?php foreach ($g['cohorts'] as $c): ?>
                <tr>
                    <td><?= htmlspecialchars(date('m/Y', strtotime($c['month']))) ?></td>
                    <td><?= $c['size'] ?></td>
                    <td><?= $c['active'] ?? '—' ?></td>
                    <td><?php if ($c['pct'] !== null): ?><span class="viz-heat" style="--v:<?= (int)round($c['pct'] * .55) ?>%"><?= (int)$c['pct'] ?> %</span><?php else: ?>—<?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="viz-note">Activité enregistrée depuis le <?= date('d/m/Y', strtotime($g['activity_start'])) ?> : une famille créée avant cette date n'est comptée active que si elle s'est reconnectée depuis.</p>
        <?php endif; ?>
    </figure>
</div>
