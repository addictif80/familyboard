<?php
use App\Core\AdminUi;
$h = fn($v) => htmlspecialchars((string)$v);
$f = $uaFilters;
$pages = max(1, (int)ceil($uaTotal / $uaLimit));
$q = fn(array $extra) => http_build_query(array_merge($_GET, $extra));
?>
<form method="GET" action="<?= $adminPageUrl ?>" class="card" style="padding:.8rem 1rem;margin-bottom:1rem;display:flex;gap:.6rem;flex-wrap:wrap;align-items:flex-end">
    <div class="form-group" style="margin:0"><label for="ua-family">Famille</label>
        <select id="ua-family" name="family" onchange="this.form.submit()"><option value="">Toutes</option>
            <?php foreach ($uaFamilies as $fam): ?><option value="<?= (int)$fam['id'] ?>"<?= (int)($f['family_id'] ?? 0) === (int)$fam['id'] ? ' selected' : '' ?>><?= $h($fam['name']) ?></option><?php endforeach; ?>
        </select></div>
    <?php if (!empty($uaFamilyMembers)): ?>
    <div class="form-group" style="margin:0"><label for="ua-user">Membre</label>
        <select id="ua-user" name="user"><option value="">Tous</option>
            <?php foreach ($uaFamilyMembers as $m): ?><option value="<?= (int)$m['id'] ?>"<?= (int)($f['user_id'] ?? 0) === (int)$m['id'] ? ' selected' : '' ?>><?= $h($m['name']) ?></option><?php endforeach; ?>
        </select></div>
    <?php endif; ?>
    <div class="form-group" style="margin:0"><label for="ua-res">Résultat</label>
        <select id="ua-res" name="result"><option value="">Tous</option>
            <?php foreach (['ok' => 'Réussi', 'denied' => 'Refusé', 'failed' => 'Échec'] as $k => $l): ?><option value="<?= $k ?>"<?= ($f['result'] ?? '') === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
        </select></div>
    <div class="form-group" style="margin:0"><label for="ua-from">Du</label><input type="date" id="ua-from" name="from" value="<?= $h($f['from'] ?? '') ?>"></div>
    <div class="form-group" style="margin:0"><label for="ua-to">Au</label><input type="date" id="ua-to" name="to" value="<?= $h($f['to'] ?? '') ?>"></div>
    <div class="form-group" style="margin:0;flex:1;min-width:180px"><label for="ua-q">Recherche</label><input type="search" id="ua-q" name="q" value="<?= $h($f['q'] ?? '') ?>" placeholder="membre, action, détail, identifiant cible…" style="width:100%"></div>
    <button type="submit" class="btn btn-primary btn-sm">Filtrer</button>
    <a class="btn btn-secondary btn-sm" href="<?= $adminPageUrl ?>">Réinitialiser</a>
    <a class="btn btn-secondary btn-sm" href="<?= $adminPageUrl ?>?<?= $h($q(['export' => 'csv', 'page' => null])) ?>">Exporter en CSV</a>
</form>
<p class="viz-note" style="margin:-.25rem 0 .75rem"><?= number_format($uaTotal, 0, ',', "\u{202F}") ?> entrée(s). Toutes les requêtes POST des membres dans l'appli (création, modification, suppression…), mots de passe/clés/jetons/codes masqués. Conservation : <?= \App\Core\UserActivityLog::RETENTION_MONTHS ?> mois.</p>

<table class="admin-table">
    <thead><tr><th>Date</th><th>Membre</th><th>Action</th><th>Cible</th><th>IP</th><th>Résultat</th></tr></thead>
    <tbody>
    <?php foreach ($uaEntries as $e): ?>
        <tr class="<?= $e['result'] !== 'ok' ? 'row-blocked' : '' ?>">
            <td style="white-space:nowrap"><?= \App\Core\DateHelper::fromUtc($e['created_at'], 'd/m/Y H:i:s') ?></td>
            <td><?= $e['user_name'] !== '' ? $h($e['user_name']) : '<span class="viz-hint">—</span>' ?><?= $e['role'] ? ' <small>(' . $h($e['role']) . ')</small>' : '' ?></td>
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
    <?php if (!$uaEntries): ?><tr><td colspan="6" class="empty-state">Aucune entrée pour ces filtres.</td></tr><?php endif; ?>
    </tbody>
</table>
<?php if ($pages > 1): ?>
<div style="display:flex;gap:.4rem;margin-top:1rem;align-items:center">
    <?php if ($uaPage > 1): ?><a class="btn btn-secondary btn-sm" href="<?= $adminPageUrl ?>?<?= $h($q(['page' => $uaPage - 1])) ?>">← Précédent</a><?php endif; ?>
    <span class="viz-hint">Page <?= $uaPage ?> / <?= $pages ?></span>
    <?php if ($uaPage < $pages): ?><a class="btn btn-secondary btn-sm" href="<?= $adminPageUrl ?>?<?= $h($q(['page' => $uaPage + 1])) ?>">Suivant →</a><?php endif; ?>
</div>
<?php endif; ?>
