<?php
use App\Core\AdminCharts as C;
$m = $statsData;
require BASE_PATH . '/templates/admin/components/stats-toolbar.php';
$top = array_slice(array_values(array_filter($m['modules'], fn($x) => $x['families'] > 0)), 0, 15);
?>
<p class="admin-page-sub" style="margin:-.25rem 0 1rem">Une famille est « active » sur un module si elle y a créé au moins un contenu pendant la période. Calcul mis en cache 15 minutes.</p>
<?= C::hbars('m-top', 'Modules les plus utilisés (familles actives sur la période)', array_map(fn($x) => [$x['label'], $x['families'], $x['adoption'] . ' % des familles · ' . $x['cur'] . ' contenu(s)'], $top), 'int', 1, 'Aucun contenu créé sur la période.') ?>
<figure class="viz">
    <figcaption class="viz-title">Tous les modules</figcaption>
    <div class="viz-table-wrap">
    <table class="admin-table">
        <thead><tr><th>Module</th><th>Familles actives</th><th>Adoption</th><th>Contenus (période)</th><th>Tendance</th><th>Contenus (total)</th></tr></thead>
        <tbody>
        <?php foreach ($m['modules'] as $x): ?>
            <tr>
                <td><?= htmlspecialchars($x['label']) ?></td>
                <td><?= $x['families'] ?></td>
                <td><?= $x['adoption'] ?> %</td>
                <td><?= $x['cur'] ?></td>
                <td><?php if ($x['trend'] === null): ?><span class="viz-hint">—</span><?php else: ?><span class="viz-delta <?= $x['trend'] > 0 ? 'viz-delta-good' : ($x['trend'] < 0 ? 'viz-delta-bad' : 'viz-delta-flat') ?>"><?= $x['trend'] > 0 ? '▲' : ($x['trend'] < 0 ? '▼' : '＝') ?> <?= abs($x['trend']) ?> %</span><?php endif; ?></td>
                <td><?= number_format($x['total'], 0, ',', "\u{202F}") ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</figure>
<?php if ($m['unused']): ?>
<p class="viz-note"><strong>Jamais utilisés :</strong> <?= htmlspecialchars(implode(', ', array_column($m['unused'], 'label'))) ?>. Candidats à la simplification ou à une meilleure mise en avant.</p>
<?php endif; ?>
