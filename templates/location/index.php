<?php
$pageTitle = 'Position';
$extraJs   = ['location.js'];
ob_start();
?>
<?php
use App\Core\Ui;

Ui::pageStart('Position', '📍', 'Partage ponctuel, jamais de suivi en continu');

Ui::panelStart('Partager ma position', 'Votre position est visible par toute la famille pendant la durée choisie, puis disparaît automatiquement. Vous décidez à chaque fois.');
?>
    <div class="form-grid">
        <div class="form-group">
            <label for="loc-duration">Durée du partage</label>
            <select id="loc-duration">
                <option value="60">1 heure</option>
                <option value="240" selected>4 heures</option>
                <option value="720">12 heures</option>
                <option value="1440">24 heures</option>
            </select>
        </div>
        <div class="form-group">
            <label for="loc-note">Note (optionnel)</label>
            <input type="text" id="loc-note" placeholder="Ex : de retour à 18h">
        </div>
    </div>
    <div class="mod-form-actions">
        <button class="btn btn-primary" data-quick-add data-on-click="shareMyLocation()">📍 Partager ma position maintenant</button>
        <button class="btn btn-secondary" data-on-click="clearMyLocation()">Arrêter mon partage</button>
    </div>
    <p id="loc-share-status" class="status-line" role="status"></p>
<?php Ui::panelEnd(); ?>

<?php Ui::panelStart('Où est la famille ?', 'Mis à jour automatiquement chaque minute.'); ?>
    <div id="loc-current-list">
        <div class="skel skel-text w-70" aria-hidden="true"></div><div class="skel skel-text w-50" aria-hidden="true"></div>
    </div>
<?php Ui::panelEnd(); ?>

<?php Ui::panelStart('Lieux favoris', 'Enregistrez un lieu (maison, école, travail…) à l\'endroit où vous vous trouvez. Un partage effectué à proximité sera automatiquement associé à ce lieu.'); ?>
    <div class="mod-inline-fields u-mb-lg">
        <input type="text" id="loc-place-name" class="u-flex-1" placeholder="Nom du lieu (ex : Maison)" aria-label="Nom du lieu">
        <button class="btn btn-secondary" data-on-click="addPlaceHere()">+ Ajouter ce lieu (position actuelle)</button>
    </div>
    <div id="loc-places-list">
        <?php if (empty($places)): ?>
            <p class="u-muted-sm">Aucun lieu favori enregistré.</p>
        <?php else: ?>
            <?php foreach ($places as $p): ?>
            <div class="member-item" data-place-id="<?= $p['id'] ?>">
                <div class="member-info">
                    <strong><?= htmlspecialchars($p['name']) ?></strong>
                    <small>Rayon : <?= (int)$p['radius_m'] ?> m</small>
                </div>
                <button class="btn btn-ghost btn-sm u-danger" data-on-click="deletePlace(<?= $p['id'] ?>)">Retirer</button>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
<?php Ui::panelEnd(); ?>
<?php Ui::pageEnd(); ?>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
