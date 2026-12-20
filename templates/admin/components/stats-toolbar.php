<?php
/** Barre de filtre des statistiques : une ligne au-dessus des graphiques (période + export). Attendu : $statsPeriod, $adminPageUrl, $adminPage. */
use App\Core\AdminStats;
$sp = $statsPeriod['key'];
?>
<div class="viz-toolbar">
    <div class="viz-periods" role="group" aria-label="Période">
        <?php foreach (AdminStats::PERIODS as $k => $label): ?>
            <a href="<?= $adminPageUrl ?>?period=<?= $k ?>" class="viz-period<?= $k === $sp ? ' active' : '' ?>"<?= $k === $sp ? ' aria-current="true"' : '' ?>><?= htmlspecialchars($label) ?></a>
        <?php endforeach; ?>
    </div>
    <span class="viz-range">Du <?= date('d/m/Y', strtotime($statsPeriod['from'])) ?> au <?= date('d/m/Y', strtotime($statsPeriod['to'])) ?> · comparé aux <?= htmlspecialchars(AdminStats::PERIODS[$sp]) ?> précédents</span>
    <?php if (!empty($adminPage['csv'])): ?>
        <a class="btn btn-secondary btn-sm viz-export" href="<?= $adminPageUrl ?>?period=<?= $sp ?>&export=csv">Exporter en CSV</a>
    <?php endif; ?>
</div>
