<?php
$pageTitle = 'Voyages & réservations';
$extraJs = ['wizard.js', 'travels.js'];
ob_start();

use App\Core\Ui;

use App\Models\Travel;
?>
<?php
$fmt = fn($d) => $d ? (new DateTime($d))->format('d/m/Y') : '';
$eur = fn($c) => $c !== null ? number_format($c / 100, 2, ',', ' ') . ' €' : '';
$chips = array_map(fn($t) => ['label' => $t['title'], 'icon' => '✈️', 'href' => BASE_URL . '/travels?id=' . $t['id'], 'active' => $selected && (int)$selected['id'] === (int)$t['id']], $travels);

if ($selected) {
    Ui::pageStart($selected['title'], '✈️', (string)$selected['destination'],
        '<button class="btn btn-secondary" data-on-click=\'openEditTravelModal(' . htmlspecialchars(json_encode($selected), ENT_QUOTES) . ')\'>✏️ Modifier</button>'
        . '<button class="btn btn-ghost u-danger" data-on-click="deleteTravel(' . (int)$selected['id'] . ')">🗑 Supprimer</button>');
} else {
    Ui::pageStart('Voyages & réservations', '✈️', 'Dates, budget et réservations de chaque voyage');
}
if ($travels) Ui::chips($chips, 'openNewTravelModal()', '+ Nouveau voyage');

if (!$selected) {
    Ui::emptyState('✈️', 'Préparez votre premier voyage', 'Rassemblez dates, budget, billets et réservations au même endroit.', '<button class="btn btn-primary" data-quick-add data-on-click="openNewTravelModal()">+ Nouveau voyage</button>');
} else {
    $total = array_sum(array_map(fn($r) => (int)($r['cost_cents'] ?? 0), $reservations));
    $over = $selected['budget_cents'] !== null && $total > (int)$selected['budget_cents'];
    Ui::facts([
        ['label' => 'Dates', 'value' => trim(($fmt($selected['start_date']) ?: '') . ($selected['end_date'] ? ' → ' . $fmt($selected['end_date']) : ''))],
        ['label' => 'Budget', 'value' => $eur($selected['budget_cents'])],
        ['label' => 'Réservé', 'value' => $eur($total), 'sub' => $selected['budget_cents'] !== null ? ($over ? 'Au-dessus du budget' : 'Dans le budget') : '', 'tone' => $over ? 'danger' : ''],
    ], (string)$selected['notes']);

    Ui::panelStart('🧳 Réservations', 'Vols, hébergements, locations : avec leur numéro de confirmation.',
        '<button class="btn btn-primary" data-on-click="openModal(\'reservation-modal\')">+ Ajouter une réservation</button>');
    if (empty($reservations)) {
        Ui::emptyState('🧳', 'Aucune réservation enregistrée', 'Notez votre premier billet ou hébergement.', '', extraClass: 'empty-state-compact');
    } else { ?>
    <div class="mod-table-wrap">
    <table class="admin-table mod-table">
        <thead><tr><th>Date</th><th>Type</th><th>Réservation</th><th>Coût</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($reservations as $r): $rt = Travel::RESERVATION_TYPES[$r['type']]; ?>
            <tr>
                <td data-label="Date"><?= $fmt($r['reservation_date']) ?: '—' ?></td>
                <td data-label="Type"><?= $rt['icon'] ?> <?= htmlspecialchars($rt['label']) ?></td>
                <td data-label="Réservation"><?= htmlspecialchars($r['title']) ?><?= $r['confirmation_number'] ? ' — n° ' . htmlspecialchars($r['confirmation_number']) : '' ?><?= $r['notes'] ? ' — ' . htmlspecialchars($r['notes']) : '' ?></td>
                <td data-label="Coût"><?= $eur($r['cost_cents']) ?: '—' ?></td>
                <td class="col-actions" data-label=""><button class="btn-icon" title="Supprimer" aria-label="Supprimer la réservation" data-on-click="deleteReservation(<?= $r['id'] ?>)">🗑</button></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php }
    Ui::panelEnd();
}
Ui::pageEnd();
?>

<!-- Nouveau/modifier voyage -->
<?php Ui::wizardStart('travel-modal', 'Nouveau voyage', 'saveTravel()', ['icon' => '✈️']); ?>
<input type="hidden" id="travel-id">
<?php Ui::wizardStep('Où partez-vous ?', 'Le nom du voyage et la destination.', 'Destination'); ?>
<div class="form-group flex-2">
                    <label for="travel-title">Titre</label>
                    <input type="text" id="travel-title" placeholder="Vacances d'été…" data-recap="Titre" required>
                </div>
<div class="form-group">
                    <label for="travel-destination">Destination</label>
                    <input type="text" id="travel-destination" data-recap="Destination">
                </div>
<?php Ui::wizardStep('Quand ?', 'Dates de départ et de retour.', 'Dates'); ?>
<div class="form-group">
                    <label for="travel-start">Du</label>
                    <input type="date" id="travel-start" data-recap="Du">
                </div>
<div class="form-group">
                    <label for="travel-end">Au</label>
                    <input type="date" id="travel-end" data-recap="Au">
                </div>
<?php Ui::wizardStep('Budget et notes', 'Optionnel.', 'Budget'); ?>
<div class="form-group">
                    <label for="travel-budget">Budget (€)</label>
                    <input type="text" id="travel-budget" data-recap="Budget (€)">
                </div>
<div class="form-group">
                <label for="travel-notes">Notes</label>
                <textarea id="travel-notes" rows="2" data-recap="Notes"></textarea>
            </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<?php if ($selected): ?>
<!-- Nouvelle réservation -->
<?php Ui::wizardStart('reservation-modal', 'Nouvelle réservation', 'addReservation()', ['icon' => '🧳', 'submitLabel' => 'Ajouter la réservation']); ?>
<?php Ui::wizardStep('Quelle réservation ?', 'Un titre et le type de réservation.', 'Réservation'); ?>
    <div class="form-group"><label for="res-title">Titre</label><input type="text" id="res-title" data-recap="Titre" required placeholder="Vol Paris-Lisbonne…"></div>
    <div class="form-group"><label for="res-type">Type</label>
        <select id="res-type" data-recap="Type"><?php foreach (Travel::RESERVATION_TYPES as $slug => $rt): ?><option value="<?= $slug ?>"><?= $rt['icon'] ?> <?= htmlspecialchars($rt['label']) ?></option><?php endforeach; ?></select></div>
<?php Ui::wizardStep('Quand, et sous quel numéro ?', 'La date et la référence de confirmation.', 'Date'); ?>
    <div class="form-group"><label for="res-date">Date</label><input type="date" id="res-date" data-recap="Date"></div>
    <div class="form-group"><label for="res-confirmation">N° de confirmation</label><input type="text" id="res-confirmation" data-recap="Confirmation"></div>
<?php Ui::wizardStep('Combien ça coûte ?', 'Coût et notes, optionnels.', 'Coût'); ?>
    <div class="form-group"><label for="res-cost">Coût (€)</label><input type="text" id="res-cost" inputmode="decimal" data-recap="Coût (€)"></div>
    <div class="form-group"><label for="res-notes">Notes</label><input type="text" id="res-notes" data-recap="Notes"></div>
<?php Ui::wizardStep('On vérifie ?', '', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<?php endif; ?>

<script nonce="<?= \App\Core\Csp::nonce() ?>">
const TRAVEL_ID = <?= json_encode($selected['id'] ?? null) ?>;
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
