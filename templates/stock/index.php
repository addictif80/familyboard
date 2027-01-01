<?php
$pageTitle = 'Stock frigo/congélo';
$extraJs = ['wizard.js', 'stock.js'];
ob_start();

use App\Core\Ui;

use App\Models\StockItem;
use App\Core\DateHelper;

$statusLabel = [
    'ok'       => ['label' => 'OK', 'color' => '#27AE60'],
    'soon'     => ['label' => 'Bientôt périmé', 'color' => '#F39C12'],
    'critical' => ['label' => 'Périme bientôt', 'color' => '#E67E22'],
    'expired'  => ['label' => 'Périmé', 'color' => '#E74C3C'],
    'none'     => ['label' => '', 'color' => 'var(--text-muted)'],
];
$expiringSoon = array_filter($items, fn($i) => in_array($i['status'], ['critical', 'expired'], true));
?>
<?php
Ui::pageStart('Stock frigo/congélo', '🧊', 'Ce que vous avez en réserve, et ce qui va périmer',
    '<button class="btn btn-primary" data-quick-add data-on-click="openStockModal()">+ Ajouter un article</button>');
if (!empty($expiringSoon)) {
    Ui::note('<strong>' . count($expiringSoon) . ' article(s)</strong> périmé(s) ou à consommer rapidement : '
        . implode(', ', array_map(fn($i) => htmlspecialchars($i['name']), $expiringSoon)), '⚠️', 'warn');
}
$chips = [['label' => 'Tout', 'href' => BASE_URL . '/stock', 'active' => $location === '']];
foreach (StockItem::LOCATIONS as $slug => $meta) $chips[] = ['label' => $meta['label'], 'icon' => $meta['icon'], 'href' => BASE_URL . '/stock?location=' . $slug, 'active' => $location === $slug];
Ui::chips($chips);
?>
    <form method="GET" action="<?= BASE_URL ?>/stock" class="mod-search">
        <input type="hidden" name="location" value="<?= htmlspecialchars($location) ?>">
        <input type="search" name="q" placeholder="🔍 Rechercher un article…" aria-label="Rechercher un article" value="<?= htmlspecialchars($search) ?>">
    </form>

    <?php if (empty($items)): ?>
        <?php Ui::emptyState('🧊', 'Aucun article dans le stock', 'Ajoutez ce que vous avez au frigo ou au congélateur : on vous prévient avant que ça périme.', '<button class="btn btn-primary" data-on-click="openStockModal()">+ Ajouter un article</button>'); ?>
    <?php else: ?>
    <div class="mod-table-wrap">
    <table class="admin-table mod-table">
        <thead><tr><th>Article</th><th>Lieu</th><th>Catégorie</th><th>Quantité</th><th>Péremption</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($items as $it): ?>
            <?php $st = $statusLabel[$it['status']] ?? $statusLabel['none']; $loc = StockItem::LOCATIONS[$it['location']]; $late = in_array($it['status'], ['critical', 'expired'], true); ?>
            <tr data-id="<?= $it['id'] ?>">
                <td data-label="Article"><strong><?= htmlspecialchars($it['name']) ?></strong></td>
                <td data-label="Lieu"><?= $loc['icon'] ?> <?= $loc['label'] ?></td>
                <td data-label="Catégorie"><?= htmlspecialchars($it['category'] ?? '—') ?></td>
                <td data-label="Quantité">
                    <span class="mod-stepper">
                        <button class="btn-icon-sm" data-on-click="adjustStockQuantity(<?= $it['id'] ?>, -1)" title="Retirer 1" aria-label="Retirer 1">−</button>
                        <span class="stock-qty-value"><?= $it['quantity'] ?><?= $it['unit'] ? ' ' . htmlspecialchars($it['unit']) : '' ?></span>
                        <button class="btn-icon-sm" data-on-click="adjustStockQuantity(<?= $it['id'] ?>, 1)" title="Ajouter 1" aria-label="Ajouter 1">+</button>
                    </span>
                </td>
                <td data-label="Péremption">
                    <?php if ($it['expiry_date']): ?>
                        <span class="mod-expiry <?= $late ? 'is-late' : '' ?>" style="color:<?= $st['color'] ?>"><?= DateHelper::format($it['expiry_date'], 'd/m/Y') ?><?= $st['label'] ? ' — ' . $st['label'] : '' ?></span>
                    <?php else: ?>—<?php endif; ?>
                </td>
                <td class="col-actions" data-label="">
                    <button class="btn-icon" title="Modifier" aria-label="Modifier" data-item='<?= htmlspecialchars(json_encode($it), ENT_QUOTES) ?>' data-on-click="openEditStockModal(JSON.parse(this.dataset.item))">✏️</button>
                    <button class="btn-icon" title="Supprimer" aria-label="Supprimer" data-on-click="deleteStockItem(<?= $it['id'] ?>)">🗑</button>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
<?php Ui::pageEnd(); ?>

<!-- Nouveau/modifier article -->
<?php Ui::wizardStart('stock-modal', 'Nouvel article', 'saveStockItem()', ['icon' => '🧊']); ?>
<input type="hidden" id="stock-id">
<?php Ui::wizardStep('Qu\'avez-vous ajouté ?', 'Le nom de l\'article et sa quantité.', 'Article'); ?>
<div class="form-group">
                <label for="stock-name">Nom</label>
                <input type="text" id="stock-name" placeholder="Lait, steaks hachés, épinards surgelés…" data-recap="Nom">
            </div>
<div class="form-group">
                    <label for="stock-quantity">Quantité</label>
                    <input type="number" id="stock-quantity" min="0" value="1" data-recap="Quantité">
                </div>
<div class="form-group">
                    <label for="stock-unit">Unité (optionnel)</label>
                    <input type="text" id="stock-unit" placeholder="pièces, g, L…" data-recap="Unité">
                </div>
<?php Ui::wizardStep('Où le range-t-on ?', 'Emplacement et catégorie, pour s\'y retrouver.', 'Rangement'); ?>
<div class="form-group">
                    <label for="stock-location">Emplacement</label>
                    <select id="stock-location" data-recap="Emplacement">
                        <?php foreach (StockItem::LOCATIONS as $slug => $meta): ?>
                            <option value="<?= $slug ?>"><?= $meta['icon'] ?> <?= $meta['label'] ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
<div class="form-group">
                    <label for="stock-category">Catégorie (optionnel)</label>
                    <input type="text" id="stock-category" placeholder="Produits laitiers, viande…" data-recap="Catégorie">
                </div>
<?php Ui::wizardStep('Jusqu\'à quand se garde-t-il ?', 'Avec une date, on vous prévient avant qu\'il périme.', 'Péremption'); ?>
<div class="form-group">
                    <label for="stock-expiry">Date de péremption (optionnel)</label>
                    <input type="date" id="stock-expiry" data-recap="Date de péremption">
                </div>
<div class="form-group">
                <label for="stock-notes">Notes</label>
                <input type="text" id="stock-notes" data-recap="Notes">
            </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
