<?php
$h = fn($v) => htmlspecialchars((string)$v);
use App\Core\AdminCharts as C;
$ico = ['ok' => ['admin-badge-ok', '✓ OK'], 'warn' => ['admin-badge-warn', '! À surveiller'], 'fail' => ['admin-badge-danger', '✕ À corriger']];
echo C::kpiGrid([
    ['label' => 'À corriger', 'value' => $configCounts['fail'], 'fmt' => 'int', 'delta' => null, 'prev' => 0, 'up_good' => false, 'hint' => null],
    ['label' => 'À surveiller', 'value' => $configCounts['warn'], 'fmt' => 'int', 'delta' => null, 'prev' => 0, 'up_good' => false, 'hint' => null],
    ['label' => 'Conformes', 'value' => $configCounts['ok'], 'fmt' => 'int', 'delta' => null, 'prev' => 0, 'up_good' => true, 'hint' => null],
]);
$groups = [];
foreach ($configRows as $r) $groups[$r['group']][] = $r;
?>
<?php foreach ($groups as $g => $rows): ?>
<section class="admin-section">
    <h3><?= $h($g) ?></h3>
    <table class="admin-table">
        <tbody>
        <?php foreach ($rows as $r): [$cls, $txt] = $ico[$r['status']]; ?>
            <tr class="<?= $r['status'] === 'fail' ? 'row-blocked' : '' ?>">
                <td style="width:190px"><strong><?= $h($r['label']) ?></strong></td>
                <td style="width:140px"><span class="admin-badge <?= $cls ?>"><?= $txt ?></span></td>
                <td><?= $h($r['detail']) ?><?= $r['fix'] ? '<br><small>→ ' . $h($r['fix']) . '</small>' : '' ?></td>
                <td style="width:110px"><?php if ($r['url']): ?><a class="btn btn-secondary btn-sm" href="<?= $h($r['url']) ?>">Ouvrir</a><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
<?php endforeach; ?>
<p class="viz-note">Lecture seule, sans appel réseau. Pour tester la connexion réelle aux services, utilisez le <a href="<?= \App\Core\AdminPages::url('integrations/apercu') ?>">centre de connectivité</a>.</p>
