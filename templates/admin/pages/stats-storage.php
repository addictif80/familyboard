<?php
use App\Core\AdminCharts as C;
$s = $statsData;
require BASE_PATH . '/templates/admin/components/stats-toolbar.php';
echo C::kpiGrid($s['kpis']);
$bucket = $statsPeriod['bucket'];
?>
<div class="viz-grid">
    <?= C::timeSeries('s-cum', 'Volume total de fichiers', $s['labels'], [['name' => 'Volume', 'values' => $s['cumulative'], 'slot' => 1, 'fmt' => 'bytes']], ['fmt' => 'bytes', 'bucket' => $bucket]) ?>
    <?= C::timeSeries('s-add', 'Volume ajouté', $s['labels'], [['name' => 'Ajouté', 'values' => $s['added'], 'slot' => 1, 'fmt' => 'bytes']], ['type' => 'column', 'fmt' => 'bytes', 'bucket' => $bucket]) ?>
</div>
<div class="viz-grid">
    <?= C::hbars('s-mod', 'Volume par module', array_map(fn($r) => [$r[0], $r[1], $r[2] . ' fichier(s)'], $s['by_module']), 'bytes', 1, 'Aucun fichier enregistré.') ?>
    <?= C::segmented('s-back', 'Volume par emplacement de stockage', array_map(fn($r) => [$r[0], $r[1]], $s['by_backend']), 'bytes') ?>
</div>
<?= C::hbars('s-top', 'Familles qui consomment le plus', array_map(fn($t) => [$t['name'], (int)$t['b'], (int)$t['n'] . ' fichier(s)'], $s['top']), 'bytes', 1, 'Aucun fichier enregistré.') ?>
<p class="viz-note">Détail par famille et quotas : <a href="<?= \App\Core\AdminPages::url('plateforme/stockage') ?>">Plateforme › Consommation de stockage</a>.</p>
