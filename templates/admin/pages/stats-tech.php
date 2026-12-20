<?php
use App\Core\AdminCharts as C;
$t = $statsData;
require BASE_PATH . '/templates/admin/components/stats-toolbar.php';
echo C::kpiGrid($t['kpis']);
$bucket = $statsPeriod['bucket'];
?>
<?= C::timeSeries('t-mail', 'E-mails envoyés', $t['labels'], [
    ['name' => 'Envoyés', 'values' => $t['sent'], 'slot' => 1],
    ['name' => 'En échec', 'values' => $t['failed'], 'critical' => true],
], ['type' => 'column', 'stack' => true, 'bucket' => $bucket, 'wide' => true]) ?>
<div class="viz-grid">
    <?= C::timeSeries('t-err', 'Erreurs techniques', $t['labels'], [['name' => 'Erreurs techniques', 'values' => $t['errors'], 'slot' => 1]], ['type' => 'column', 'bucket' => $bucket]) ?>
    <?= C::timeSeries('t-tick', 'Tickets de support ouverts', $t['labels'], [['name' => 'Tickets', 'values' => $t['opened'], 'slot' => 1]], ['type' => 'column', 'bucket' => $bucket]) ?>
</div>
<div class="viz-grid">
    <?= C::timeSeries('t-login', 'Tentatives de connexion échouées', $t['labels'], [['name' => 'Tentatives', 'values' => $t['logins'], 'slot' => 1]], ['type' => 'column', 'bucket' => $bucket, 'note' => 'Pics inhabituels = tentative de force brute ; voir Sécurité › IP bloquées.']) ?>
    <?= C::segmented('t-status', 'Tickets par statut (tous)', $t['by_status']) ?>
</div>
