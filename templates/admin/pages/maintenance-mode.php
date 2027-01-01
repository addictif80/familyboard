<?php
$h = fn($v) => htmlspecialchars((string)$v);
$on = $maintenanceState !== null;
?>
<?php if ($on): ?>
<div class="admin-banner admin-banner-danger" role="status">
    <?= \App\Core\AdminUi::icon('alert', 16) ?>
    <span><strong>Le mode maintenance est actif</strong> depuis le <?= \App\Core\DateHelper::fromUtc($maintenanceState['since'], 'd/m/Y H:i') ?> (<?= $h($maintenanceState['by']) ?>).
    Les visiteurs voient la page de maintenance ; vous, connecté à /admin, accédez à tout.
    <?= !empty($maintenanceState['until']) ? 'Fin automatique prévue le ' . \App\Core\DateHelper::fromUtc($maintenanceState['until'], 'd/m/Y H:i') . '.' : 'Aucune fin automatique.' ?></span>
</div>
<?php endif; ?>
<div class="viz-grid">
    <section class="card">
        <h3><?= $on ? 'Modifier ou désactiver' : 'Activer le mode maintenance' ?></h3>
        <form method="POST" action="<?= BASE_URL ?>/admin/maintenance-mode">
            <?= \App\Core\Csrf::field() ?>
            <div class="form-group"><label for="mm-msg">Message affiché aux visiteurs</label>
                <textarea id="mm-msg" name="message" rows="3" maxlength="500" placeholder="Maintenance en cours, nous revenons très vite."><?= $h($maintenanceState['message'] ?? '') ?></textarea></div>
            <div class="form-group"><label for="mm-until">Fin prévue (facultatif)</label>
                <input type="datetime-local" id="mm-until" name="until"><small>Si renseignée, le site rouvre tout seul à cette heure et l'heure est affichée aux visiteurs.</small></div>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap">
                <button type="submit" name="enable" value="1" class="btn <?= $on ? 'btn-secondary' : 'btn-danger' ?> btn-sm" <?= $on ? '' : 'data-on-click="return confirm(\'Fermer le site à tous les visiteurs ?\')"' ?>><?= $on ? 'Mettre à jour' : 'Activer' ?></button>
                <?php if ($on): ?><button type="submit" class="btn btn-primary btn-sm">Désactiver</button><?php endif; ?>
            </div>
        </form>
    </section>
    <section class="card">
        <h3>Comment ça marche</h3>
        <ul style="margin:0;padding-left:1.1rem;font-size:.86rem;line-height:1.6">
            <li>Les visiteurs reçoivent une page <strong>503</strong> (Retry-After), les requêtes API un JSON 503.</li>
            <li>Restent ouverts : <code>/admin</code>, les fichiers statiques et le <strong>webhook Stripe</strong> (aucun paiement perdu).</li>
            <li>Un administrateur connecté peut parcourir le site pour vérifier une opération.</li>
            <li>L'état est le fichier <code>storage/maintenance.json</code> : fonctionne pendant une migration ou une panne de base, et peut être levé à la main avec <code>rm storage/maintenance.json</code>.</li>
            <li>Les tâches planifiées (cron) continuent de tourner.</li>
        </ul>
    </section>
</div>
