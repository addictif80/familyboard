<?php $subsByFamily = []; foreach ($familySubscriptions ?? [] as $fs) { $subsByFamily[$fs['family_id']] = $fs; } ?>
<div class="viz-toolbar">
    <input type="search" id="fam-filter" placeholder="Filtrer par nom…" aria-label="Filtrer les familles" style="min-width:240px">
    <span class="viz-range"><?= count($families) ?> famille(s)</span>
</div>
<table class="admin-table" id="fam-table">
    <thead><tr><th>#</th><th>Nom</th><th>Membres</th><th>Créée le</th><th>Offre</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($families as $f): $fs = $subsByFamily[$f['id']] ?? null; $url = \App\Core\AdminPages::url('clients/fiche-famille') . '?id=' . (int)$f['id']; ?>
        <tr data-name="<?= htmlspecialchars(mb_strtolower($f['name'])) ?>">
            <td><?= (int)$f['id'] ?></td>
            <td><a href="<?= $url ?>"><strong><?= htmlspecialchars($f['name']) ?></strong></a></td>
            <td><?= (int)$f['member_count'] ?></td>
            <td><?= \App\Core\DateHelper::fromUtc($f['created_at'], 'd/m/Y') ?></td>
            <td>
                <?php if ($fs): ?>
                    <span class="admin-badge <?= in_array($fs['status'], ['active', 'trialing'], true) ? 'admin-badge-ok' : 'admin-badge-warn' ?>"><?= htmlspecialchars($fs['plan_name'] ?? '—') ?> · <?= htmlspecialchars($fs['status']) ?><?= $fs['manual'] ? ' (manuel)' : '' ?></span>
                <?php else: ?><span class="viz-hint">Gratuit</span><?php endif; ?>
            </td>
            <td><a class="btn btn-secondary btn-sm" href="<?= $url ?>">Ouvrir la fiche</a></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<script nonce="<?= \App\Core\Csp::nonce() ?>">
(function () {
    var input = document.getElementById('fam-filter'), rows = document.querySelectorAll('#fam-table tbody tr');
    input.addEventListener('input', function () {
        var q = input.value.trim().toLowerCase();
        rows.forEach(function (tr) { tr.hidden = q !== '' && tr.dataset.name.indexOf(q) === -1; });
    });
})();
</script>
