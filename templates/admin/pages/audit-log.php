<?php
use App\Core\AdminUi;
$h = fn($v) => htmlspecialchars((string)$v);
$f = $auditFilters;
$pages = max(1, (int)ceil($auditTotal / $auditLimit));
$q = fn(array $extra) => http_build_query(array_merge($_GET, $extra));
?>
<form method="GET" action="<?= $adminPageUrl ?>" class="card" style="padding:.8rem 1rem;margin-bottom:1rem;display:flex;gap:.6rem;flex-wrap:wrap;align-items:flex-end">
    <div class="form-group" style="margin:0"><label for="au-admin">Administrateur</label>
        <select id="au-admin" name="admin"><option value="">Tous</option>
            <?php foreach ($auditAdmins as $a): ?><option value="<?= (int)$a['admin_id'] ?>"<?= (int)($f['admin_id'] ?? 0) === (int)$a['admin_id'] ? ' selected' : '' ?>><?= $h($a['admin_username']) ?></option><?php endforeach; ?>
        </select></div>
    <div class="form-group" style="margin:0"><label for="au-res">Résultat</label>
        <select id="au-res" name="result"><option value="">Tous</option>
            <?php foreach (['ok' => 'Réussi', 'denied' => 'Refusé', 'failed' => 'Échec'] as $k => $l): ?><option value="<?= $k ?>"<?= ($f['result'] ?? '') === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
        </select></div>
    <div class="form-group" style="margin:0"><label for="au-from">Du</label><input type="date" id="au-from" name="from" value="<?= $h($f['from'] ?? '') ?>"></div>
    <div class="form-group" style="margin:0"><label for="au-to">Au</label><input type="date" id="au-to" name="to" value="<?= $h($f['to'] ?? '') ?>"></div>
    <div class="form-group" style="margin:0;flex:1;min-width:180px"><label for="au-q">Recherche</label><input type="search" id="au-q" name="q" value="<?= $h($f['q'] ?? '') ?>" placeholder="action, détail, identifiant cible…" style="width:100%"></div>
    <button type="submit" class="btn btn-primary btn-sm">Filtrer</button>
    <a class="btn btn-secondary btn-sm" href="<?= $adminPageUrl ?>">Réinitialiser</a>
    <a class="btn btn-secondary btn-sm" href="<?= $adminPageUrl ?>?<?= $h($q(['export' => 'csv', 'page' => null])) ?>">Exporter en CSV</a>
</form>
<p class="viz-note" style="margin:-.25rem 0 .75rem"><?= number_format($auditTotal, 0, ',', "\u{202F}") ?> entrée(s). Les mots de passe, clés d'API, jetons et codes sont masqués ; l'ancienne valeur d'un réglage n'est pas conservée. Conservation : <?= \App\Core\AdminAudit::RETENTION_MONTHS ?> mois.</p>

<table class="admin-table">
    <thead><tr><th>Date</th><th>Administrateur</th><th>Action</th><th>Cible</th><th>IP</th><th>Résultat</th></tr></thead>
    <tbody>
    <?php foreach ($auditEntries as $e): ?>
        <tr class="<?= $e['result'] !== 'ok' ? 'row-blocked' : '' ?>">
            <td style="white-space:nowrap"><?= \App\Core\DateHelper::fromUtc($e['created_at'], 'd/m/Y H:i:s') ?></td>
            <td><?= $e['admin_username'] !== '' ? $h($e['admin_username']) : '<span class="viz-hint">—</span>' ?><?= $e['role'] ? ' <small>(' . $h($e['role']) . ')</small>' : '' ?></td>
            <td>
                <?= $h($e['summary']) ?>
                <?php if ($e['details']): ?>
                    <details><summary class="viz-hint" style="cursor:pointer">Détails</summary><pre style="white-space:pre-wrap;font-size:.74rem;max-width:520px;margin:.3rem 0 0"><?= $h($e['details']) ?></pre></details>
                <?php endif; ?>
            </td>
            <td><?= $e['target_type'] ? $h($e['target_type'] . ($e['target_id'] ? ' #' . $e['target_id'] : '')) : '—' ?></td>
            <td><code><?= $h($e['ip']) ?></code></td>
            <td><?= match ($e['result']) { 'ok' => '<span class="admin-badge admin-badge-ok">Réussi</span>', 'denied' => '<span class="admin-badge admin-badge-warn">Refusé</span>', default => '<span class="admin-badge admin-badge-danger">Échec</span>' } ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$auditEntries): ?><tr><td colspan="6" class="empty-state">Aucune entrée pour ces filtres.</td></tr><?php endif; ?>
    </tbody>
</table>
<?php if ($pages > 1): ?>
<div style="display:flex;gap:.4rem;margin-top:1rem;align-items:center">
    <?php if ($auditPage > 1): ?><a class="btn btn-secondary btn-sm" href="<?= $adminPageUrl ?>?<?= $h($q(['page' => $auditPage - 1])) ?>">← Précédent</a><?php endif; ?>
    <span class="viz-hint">Page <?= $auditPage ?> / <?= $pages ?></span>
    <?php if ($auditPage < $pages): ?><a class="btn btn-secondary btn-sm" href="<?= $adminPageUrl ?>?<?= $h($q(['page' => $auditPage + 1])) ?>">Suivant →</a><?php endif; ?>
</div>
<?php endif; ?>
