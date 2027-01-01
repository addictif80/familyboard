<?php
$pageTitle = 'Cartes de fidélité';
$extraJs = ['wizard.js', 'vendor/qrcode.min.js', 'vendor/jsbarcode.min.js', 'loyalty_cards.js'];
ob_start();

use App\Core\Ui;

use App\Models\LoyaltyCard;
?>
<?php
$chips = array_map(fn($c) => ['label' => $c['store_name'], 'icon' => '💳', 'href' => BASE_URL . '/loyalty-cards?id=' . $c['id'], 'active' => $selected && (int)$selected['id'] === (int)$c['id']], $cards);
if ($selected) {
    Ui::pageStart($selected['store_name'], '💳', 'À présenter en caisse',
        '<button class="btn btn-secondary" data-on-click=\'openEditLoyaltyCardModal(' . htmlspecialchars(json_encode($selected), ENT_QUOTES) . ')\'>✏️ Modifier</button>'
        . '<button class="btn btn-ghost u-danger" data-on-click="deleteLoyaltyCard(' . (int)$selected['id'] . ')">🗑 Supprimer</button>');
} else {
    Ui::pageStart('Cartes de fidélité', '💳', 'Toutes vos cartes, toujours dans la poche');
}
if ($cards) Ui::chips($chips, 'openNewLoyaltyCardModal()', '+ Nouvelle carte');

if (!$selected) {
    Ui::emptyState('💳', 'Ajoutez votre première carte', 'Numérisez le code-barres une fois : il s\'affiche en grand à chaque passage en caisse.', '<button class="btn btn-primary" data-quick-add data-on-click="openNewLoyaltyCardModal()">+ Nouvelle carte</button>');
} else { ?>
    <!-- Grande carte, prête à être présentée en caisse -->
    <div class="loyalty-card-display" style="background:<?= htmlspecialchars($selected['card_color']) ?>">
        <div class="loyalty-card-store"><?= htmlspecialchars($selected['store_name']) ?></div>
        <div class="loyalty-card-barcode-wrap" id="loyalty-barcode-wrap">
            <?php if ($selected['barcode_format'] === 'qrcode'): ?>
                <div id="loyalty-qrcode"></div>
            <?php else: ?>
                <svg id="loyalty-barcode"></svg>
            <?php endif; ?>
        </div>
        <div class="loyalty-card-number"><?= htmlspecialchars($selected['barcode_value']) ?></div>
    </div>
    <?php if ($selected['notes']): ?>
        <?php Ui::facts([], (string)$selected['notes']); ?>
    <?php endif; ?>
    <script nonce="<?= \App\Core\Csp::nonce() ?>">
    var LOYALTY_SELECTED = <?= json_encode(['value' => $selected['barcode_value'], 'format' => $selected['barcode_format']]) ?>;
    </script>
<?php }
Ui::pageEnd();
?>

<!-- Nouvelle/modifier carte -->
<?php Ui::wizardStart('loyalty-card-modal', 'Nouvelle carte', 'LoyaltyCards.save()', ['icon' => '💳']); ?>
<input type="hidden" id="loyalty-card-id">
<?php Ui::wizardStep('Quelle enseigne ?', 'Le magasin et une couleur pour reconnaître la carte.', 'Enseigne'); ?>
<div class="form-group flex-2">
                    <label for="loyalty-card-store">Magasin / enseigne</label>
                    <input type="text" id="loyalty-card-store" list="loyalty-brand-list" placeholder="Carrefour, Fnac, Sephora…" data-on-input="LoyaltyCards.matchBrandColor(this.value)" data-recap="Magasin / enseigne" required>
                    <datalist id="loyalty-brand-list"></datalist>
                </div>
<div class="form-group">
                    <label for="loyalty-card-color">Couleur</label>
                    <input type="color" id="loyalty-card-color" value="#7C5CFF" data-on-change="LoyaltyCards.markColorTouched()" data-recap="Couleur">
                </div>
<?php Ui::wizardStep('Quel est le numéro ?', 'Saisissez-le ou scannez le code-barres.', 'Numéro'); ?>
<div class="form-group flex-2">
                    <label>Numéro de carte</label>
                    <div class="u-row-gap">
                        <input type="text" id="loyalty-card-barcode" placeholder="Numéro inscrit sous le code-barres" data-recap="Numéro de carte" required class="u-flex-1">
                        <button type="button" class="btn btn-secondary" id="loyalty-card-scan-btn" data-on-click="LoyaltyCards.openScanner()" style="display:none" title="Scanner avec l'appareil photo">📷</button>
                    </div>
                </div>
<div class="form-group">
                    <label for="loyalty-card-format">Type de code</label>
                    <select id="loyalty-card-format" data-recap="Type de code">
                        <?php foreach (LoyaltyCard::FORMATS as $slug => $label): ?>
                            <option value="<?= $slug ?>"><?= htmlspecialchars($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
<?php Ui::wizardStep('Une note ?', 'Optionnel.', 'Notes'); ?>
<div class="form-group">
                <label for="loyalty-card-notes">Notes</label>
                <textarea id="loyalty-card-notes" rows="2" placeholder="Numéro de cagnotte, avantages, conditions…" data-recap="Notes"></textarea>
            </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<!-- Scanner caméra (BarcodeDetector natif — n'apparaît que si le navigateur le supporte) -->
<div class="modal-overlay" id="loyalty-scanner-modal" style="display:none">
    <div class="modal">
        <div class="modal-header">
            <h3>📷 Scanner le code-barres</h3>
            <button data-on-click="LoyaltyCards.closeScanner()">✕</button>
        </div>
        <div class="modal-body">
            <video id="loyalty-scanner-video" autoplay playsinline muted style="width:100%;border-radius:12px;background:#000"></video>
            <p style="color:var(--text-muted);font-size:.82rem;margin-top:.6rem">Présentez le code-barres de la carte devant la caméra.</p>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" data-on-click="LoyaltyCards.closeScanner()">Annuler</button>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
