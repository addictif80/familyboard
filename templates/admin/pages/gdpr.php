<?php
$h = fn($v) => htmlspecialchars((string)$v);
$types = ['access' => 'Accès / export', 'erasure' => 'Effacement', 'rectification' => 'Rectification', 'other' => 'Autre'];
$today = gmdate('Y-m-d');
$open = array_filter($gdprList, fn($r) => !$r['handled_at']);
$overdue = array_filter($open, fn($r) => $r['due_at'] < $today);
echo \App\Core\AdminCharts::kpiGrid([
    ['label' => 'Demandes en attente', 'value' => count($open), 'fmt' => 'int', 'delta' => null, 'prev' => 0, 'up_good' => false, 'hint' => null],
    ['label' => 'En retard (échéance dépassée)', 'value' => count($overdue), 'fmt' => 'int', 'delta' => null, 'prev' => 0, 'up_good' => false, 'hint' => 'Le délai légal de réponse est d\'un mois'],
]);
?>
<div class="viz-grid">
<section class="card">
    <h3>Enregistrer une demande</h3>
    <form method="POST" action="<?= BASE_URL ?>/admin/gdpr">
        <?= \App\Core\Csrf::field() ?>
        <div class="form-row">
            <div class="form-group"><label for="g-type">Type</label>
                <select id="g-type" name="type"><?php foreach ($types as $k => $l): ?><option value="<?= $k ?>"><?= $h($l) ?></option><?php endforeach; ?></select></div>
            <div class="form-group"><label for="g-recv">Reçue le</label><input type="date" id="g-recv" name="received_at" value="<?= $today ?>" required></div>
        </div>
        <div class="form-group"><label for="g-req">Demandeur (nom, e-mail)</label><input type="text" id="g-req" name="requester" required maxlength="190"></div>
        <div class="form-group"><label for="g-fam">Famille concernée</label>
            <select id="g-fam" name="family_id"><option value="">— Non identifiée —</option>
                <?php foreach ($gdprFamilies as $f): ?><option value="<?= (int)$f['id'] ?>"><?= $h($f['name']) ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label for="g-notes">Notes</label><textarea id="g-notes" name="notes" rows="2"></textarea></div>
        <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
    </form>
</section>
<section class="card">
    <h3>Comment traiter une demande</h3>
    <ul style="margin:0;padding-left:1.1rem;font-size:.86rem;line-height:1.7">
        <li><strong>Accès / export</strong> : ouvrez la fiche de la famille, bouton « Exporter les données (RGPD) » — archive ZIP avec les données et les fichiers.</li>
        <li><strong>Effacement</strong> : Clients › Utilisateurs › « Supprimer le compte » pour chaque membre (rapport envoyé par e-mail). Le compte du fondateur de la famille doit être traité depuis son propre compte.</li>
        <li>L'export et la suppression sont inscrits au journal d'audit.</li>
    </ul>
</section>
</div>

<table class="admin-table" style="margin-top:1rem">
    <thead><tr><th>Reçue</th><th>Échéance</th><th>Type</th><th>Demandeur</th><th>Famille</th><th>Statut</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($gdprList as $r): $late = !$r['handled_at'] && $r['due_at'] < $today; $soon = !$r['handled_at'] && !$late && $r['due_at'] <= gmdate('Y-m-d', strtotime('+7 days')); ?>
        <tr class="<?= $late ? 'row-blocked' : ($r['handled_at'] ? 'row-muted' : '') ?>">
            <td><?= date('d/m/Y', strtotime($r['received_at'])) ?></td>
            <td><?= date('d/m/Y', strtotime($r['due_at'])) ?><?= $late ? ' <span class="admin-badge admin-badge-danger">En retard</span>' : ($soon ? ' <span class="admin-badge admin-badge-warn">Bientôt</span>' : '') ?></td>
            <td><?= $h($types[$r['type']] ?? $r['type']) ?></td>
            <td><?= $h($r['requester']) ?><?= $r['notes'] ? '<br><small>' . $h($r['notes']) . '</small>' : '' ?></td>
            <td><?= $r['family_id'] ? '<a href="' . \App\Core\AdminPages::url('clients/fiche-famille') . '?id=' . (int)$r['family_id'] . '">' . $h($r['family_name']) . '</a>' : '—' ?></td>
            <td><?= $r['handled_at'] ? '<span class="admin-badge admin-badge-ok">Traitée</span><br><small>' . \App\Core\DateHelper::fromUtc($r['handled_at'], 'd/m/Y') . ' · ' . $h($r['handled_by']) . '</small>' : '<span class="admin-badge admin-badge-warn">En attente</span>' ?></td>
            <td><?php if (!$r['handled_at']): ?><form method="POST" action="<?= BASE_URL ?>/admin/gdpr/<?= (int)$r['id'] ?>/handled"><?= \App\Core\Csrf::field() ?><button class="btn btn-secondary btn-sm">Marquer traitée</button></form><?php endif; ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$gdprList): ?><tr><td colspan="7" class="empty-state">Aucune demande enregistrée.</td></tr><?php endif; ?>
    </tbody>
</table>
