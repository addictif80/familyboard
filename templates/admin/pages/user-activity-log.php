<?php
use App\Core\AdminUi;
$h = fn($v) => htmlspecialchars((string)$v);
$f = $uaFilters;
$pages = max(1, (int)ceil($uaTotal / $uaLimit));
$q = fn(array $extra) => http_build_query(array_merge($_GET, $extra));
?>
<details class="card" style="padding:.8rem 1rem;margin-bottom:1rem">
    <summary style="cursor:pointer;font-weight:600">Reconstituer les actions antérieures à la mise en place de ce journal</summary>
    <p style="color:var(--text-muted);font-size:.85rem;margin:.6rem 0">
        Reconstitue, approximativement, des entrées à partir des dates de création/modification déjà
        présentes dans l'appli (tâches, événements, documents…) — <strong>partiel</strong> : ni IP, ni
        contenu de formulaire, ni suppressions, ni membre depuis supprimé. Lancez d'abord la simulation.
        Idempotent : relancer l'outil ne duplique jamais une entrée déjà reconstituée.
    </p>
    <div style="display:flex;gap:.6rem;margin-bottom:1rem">
        <form method="POST" action="<?= BASE_URL ?>/admin/users/activity-backfill"><?= \App\Core\Csrf::field() ?>
            <button type="submit" class="btn btn-secondary btn-sm">▶️ Lancer en simulation</button>
        </form>
        <form method="POST" action="<?= BASE_URL ?>/admin/users/activity-backfill" data-on-submit="" data-confirm="Appliquer la reconstitution ? Des entrées approximatives seront ajoutées au journal (dates de création/modification existantes, sans IP ni contenu). Action idempotente, sans suppression de données."><?= \App\Core\Csrf::field() ?>
            <input type="hidden" name="apply" value="1">
            <button type="submit" class="btn btn-primary btn-sm">✅ Appliquer</button>
        </form>
    </div>
    <?php if ($uaBackfillReport): ?>
    <div class="card" style="padding:1rem">
        <h4 style="margin-top:0"><?= $uaBackfillReport['apply'] ? 'Rapport — appliqué' : 'Rapport — simulation' ?></h4>
        <ul style="margin:0 0 1rem;padding-left:1.2rem;font-size:.9rem">
            <li>Entrées reconstituées : <?= $uaBackfillReport['stats']['inserted'] ?></li>
            <li>Déjà reconstituées (ignorées) : <?= $uaBackfillReport['stats']['skipped_existing'] ?></li>
            <li>Ignorées (membre depuis supprimé) : <?= $uaBackfillReport['stats']['skipped_no_user'] ?></li>
            <li>Tables ignorées (pas de date exploitable) : <?= $uaBackfillReport['stats']['tables_skipped'] ?></li>
        </ul>
        <details>
            <summary style="cursor:pointer;color:var(--text-muted);font-size:.85rem">Journal détaillé</summary>
            <pre style="font-size:.75rem;white-space:pre-wrap;max-height:300px;overflow-y:auto;background:var(--bg);padding:.75rem;border-radius:6px;margin-top:.5rem"><?= htmlspecialchars(implode("\n", $uaBackfillReport['log'])) ?></pre>
        </details>
    </div>
    <?php endif; ?>
</details>
<form method="GET" action="<?= $adminPageUrl ?>" class="card" style="padding:.8rem 1rem;margin-bottom:1rem;display:flex;gap:.6rem;flex-wrap:wrap;align-items:flex-end">
    <div class="form-group" style="margin:0"><label for="ua-family">Famille</label>
        <select id="ua-family" name="family" data-on-change="fb.submitForm(this)"><option value="">Toutes</option>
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
                <?php if ($e['method'] === 'BACKFILL'): ?> <span class="viz-hint" title="Reconstituée approximativement : pas d'IP, pas de contenu de formulaire d'origine">(reconstituée)</span><?php endif; ?>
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
