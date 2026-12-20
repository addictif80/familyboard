<?php
use App\Core\AdminCharts as C;
$h = fn($v) => htmlspecialchars((string)$v);
$states = [
    'ok'    => ['admin-badge-ok', 'OK'],
    'late'  => ['admin-badge-warn', 'En retard'],
    'error' => ['admin-badge-danger', 'Dernier passage en erreur'],
    'never' => ['', 'Jamais exécutée'],
];
$count = fn($s) => count(array_filter($cronJobsList, fn($j) => $j['state'] === $s));
$dur = fn(int $ms): string => $ms < 1000 ? $ms . ' ms' : C::fmt($ms / 1000, 'dec') . ' s';
$ago = function (?int $sec): string {
    if ($sec === null) return '—';
    if ($sec < 90) return $sec . ' s';
    if ($sec < 5400) return round($sec / 60) . ' min';
    if ($sec < 172800) return round($sec / 3600, 1) . ' h';
    return round($sec / 86400) . ' j';
};
echo C::kpiGrid([
    ['label' => 'Passage de cron.php', 'value' => $cronStatus['minutes_ago'] ?? -1, 'fmt' => 'minutes_ago', 'delta' => null, 'prev' => 0, 'up_good' => false, 'hint' => $cronStatus['stale'] ? 'En retard : vérifiez la crontab' : 'Heartbeat normal'],
    ['label' => 'Tâches OK', 'value' => $count('ok'), 'fmt' => 'int', 'delta' => null, 'prev' => 0, 'up_good' => true, 'hint' => 'sur ' . count($cronJobsList)],
    ['label' => 'En erreur', 'value' => $count('error'), 'fmt' => 'int', 'delta' => null, 'prev' => 0, 'up_good' => false, 'hint' => null],
    ['label' => 'En retard ou jamais lancées', 'value' => $count('late') + $count('never'), 'fmt' => 'int', 'delta' => null, 'prev' => 0, 'up_good' => false, 'hint' => 'Une tâche sans effet (fonction désactivée) apparaît quand même comme exécutée'],
]);
?>
<table class="admin-table">
    <thead><tr><th>Tâche</th><th>Cadence</th><th>État</th><th>Dernier passage</th><th>Durée</th><th>24 h</th><th>Résultat</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($cronJobsList as $j): [$cls, $txt] = $states[$j['state']]; ?>
        <tr class="<?= $j['state'] === 'error' ? 'row-blocked' : '' ?>">
            <td><strong><?= $h($j['label']) ?></strong><br><small><?= $h($j['desc']) ?></small></td>
            <td style="white-space:nowrap"><?= $h($j['cadence']) ?></td>
            <td><span class="admin-badge <?= $cls ?>"><?= $txt ?></span></td>
            <td style="white-space:nowrap"><?= $j['last'] ? \App\Core\DateHelper::fromUtc($j['last']['started_at'], 'd/m H:i:s') . '<br><small>il y a ' . $ago($j['age']) . '</small>' : '—' ?></td>
            <td style="white-space:nowrap"><?= $j['last'] ? $dur((int)$j['last']['duration_ms']) : '—' ?><?= $j['max_ms'] ? '<br><small>max ' . $dur((int)$j['max_ms']) . '</small>' : '' ?></td>
            <td style="white-space:nowrap"><?= $j['runs24'] ?> exéc.<?= $j['errors24'] ? ' · <span class="viz-delta viz-delta-bad">' . $j['errors24'] . ' erreur(s)</span>' : '' ?></td>
            <td style="max-width:280px"><small><?= $h($j['last']['summary'] ?? '') ?><?= !empty($j['last']['error']) ? '<span class="viz-delta viz-delta-bad">' . $h($j['last']['error']) . '</span>' : '' ?></small></td>
            <td><a class="btn btn-secondary btn-sm" href="<?= $adminPageUrl ?>?job=<?= $h($j['key']) ?>#detail">Historique</a></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<p class="viz-note">Historique conservé 30 jours. Les tâches « throttlées » (toutes les 3, 15 ou 30 minutes) ne sont enregistrées que lorsqu'elles s'exécutent réellement.</p>

<?php if ($cronDetailKey): ?>
<section class="admin-section" id="detail" style="margin-top:1.5rem">
    <h3>Historique — <?= $h(\App\Core\CronJobs::JOBS[$cronDetailKey][0]) ?></h3>
    <table class="admin-table">
        <thead><tr><th>Début (UTC)</th><th>Durée</th><th>Statut</th><th>Détail</th></tr></thead>
        <tbody>
        <?php foreach ($cronDetailRuns as $r): ?>
            <tr class="<?= $r['status'] === 'error' ? 'row-blocked' : '' ?>">
                <td style="white-space:nowrap"><?= $h($r['started_at']) ?></td>
                <td><?= $dur((int)$r['duration_ms']) ?></td>
                <td><span class="admin-badge <?= $r['status'] === 'ok' ? 'admin-badge-ok' : 'admin-badge-danger' ?>"><?= $r['status'] === 'ok' ? 'OK' : 'Erreur' ?></span></td>
                <td><small><?= $h($r['error'] ?: $r['summary']) ?></small></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$cronDetailRuns): ?><tr><td colspan="4" class="empty-state">Aucune exécution enregistrée.</td></tr><?php endif; ?>
        </tbody>
    </table>
</section>
<?php endif; ?>
