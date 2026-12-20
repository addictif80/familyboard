<?php
use App\Core\AdminCharts as C;
$r = $statsData;
require BASE_PATH . '/templates/admin/components/stats-toolbar.php';
if ($r['snap_start'] === null) {
    echo C::notice("L'historique du MRR se construit à partir d'un instantané quotidien (cron) : la courbe apparaîtra dans les prochains jours. Les chiffres ci-dessous sont calculés en direct.");
}
echo C::kpiGrid($r['kpis']);
?>
<?= C::timeSeries('r-mrr', 'MRR (€ par mois)', $r['snap_labels'], [['name' => 'MRR', 'values' => $r['snap_mrr'], 'slot' => 1, 'fmt' => 'eur_units']], ['fmt' => 'eur_units', 'wide' => true, 'bucket' => 'day', 'note' => $r['snap_start'] ? 'Instantanés quotidiens depuis le ' . date('d/m/Y', strtotime($r['snap_start'])) . '.' : null]) ?>
<div class="viz-grid">
    <?= C::segmented('r-mix', 'Familles payantes par offre', $r['mix']) ?>
    <figure class="viz">
        <figcaption class="viz-title">À venir et à surveiller</figcaption>
        <dl class="viz-facts">
            <dt>Renouvellements dans les 30 jours</dt><dd><?= $r['renewals']['count'] ?> · <?= C::fmt($r['renewals']['amount'], 'eur') ?></dd>
            <dt>Litiges commerciaux ouverts</dt><dd><?= $r['disputes']['open'] ?></dd>
            <dt>Litiges ouverts sur la période</dt><dd><?= $r['disputes']['period'] ?></dd>
            <dt>Part « add-ons stockage » du MRR</dt><dd><?= C::fmt($r['mrr']['storage'], 'eur') ?></dd>
        </dl>
        <p class="viz-note">Montants calculés depuis les prix des plans et des paliers : ce ne sont pas les encaissements Stripe (remises, taxes, échecs de paiement non inclus).</p>
    </figure>
</div>
