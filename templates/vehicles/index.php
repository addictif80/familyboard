<?php
$pageTitle = 'Véhicules';
$extraJs = ['wizard.js', 'vehicles.js'];
ob_start();

use App\Core\Ui;

$today = date('Y-m-d');
$soon = date('Y-m-d', strtotime('+30 days'));
$tone = function ($date) use ($today, $soon) {
    if (!$date) return '';
    if ($date < $today) return 'danger';
    if ($date <= $soon) return 'warn';
    return '';
};
$fmt = fn($d) => $d ? (new DateTime($d))->format('d/m/Y') : '';
$chips = array_map(fn($v) => ['label' => $v['name'], 'icon' => '🚗', 'href' => BASE_URL . '/vehicles?id=' . $v['id'], 'active' => $selected && (int)$selected['id'] === (int)$v['id']], $vehicles);

if ($selected) {
    $sub = trim(trim($selected['brand'] . ' ' . $selected['model']) . ($selected['plate'] ? ' — ' . $selected['plate'] : ''), ' —');
    Ui::pageStart($selected['name'], '🚗', $sub,
        '<button class="btn btn-secondary" data-on-click=\'openEditVehicleModal(' . htmlspecialchars(json_encode($selected), ENT_QUOTES) . ')\'>✏️ Modifier</button>'
        . '<button class="btn btn-ghost u-danger" data-on-click="deleteVehicle(' . (int)$selected['id'] . ')">🗑 Supprimer</button>');
} else {
    Ui::pageStart('Véhicules', '🚗', 'Assurance, contrôle technique et entretien');
}
if ($vehicles) Ui::chips($chips, 'openNewVehicleModal()', '+ Nouveau véhicule');

if (!$selected) {
    Ui::emptyState('🚗', 'Ajoutez votre premier véhicule', 'Suivez l\'assurance, le contrôle technique et l\'entretien, avec des échéances visibles.', '<button class="btn btn-primary" data-quick-add data-on-click="openNewVehicleModal()">+ Nouveau véhicule</button>');
} else {
    Ui::facts([
        ['label' => 'Kilométrage', 'value' => $selected['mileage'] !== null ? number_format((int)$selected['mileage'], 0, ',', ' ') . ' km' : ''],
        ['label' => 'Assurance', 'value' => $selected['insurance_company'] ?: '', 'sub' => $selected['insurance_expiry'] ? 'Échéance : ' . $fmt($selected['insurance_expiry']) : '', 'tone' => $tone($selected['insurance_expiry'])],
        ['label' => 'Contrôle technique', 'value' => $fmt($selected['technical_control_expiry']), 'tone' => $tone($selected['technical_control_expiry'])],
    ], (string)$selected['notes']);

    Ui::panelStart('🔧 Entretien', 'Vidanges, pneus, réparations : l\'historique complet du véhicule.',
        '<button class="btn btn-primary" data-on-click="openModal(\'maint-modal\')">+ Ajouter un entretien</button>');
    if (empty($maintenance)) {
        Ui::emptyState('🔧', 'Aucun entretien enregistré', 'Notez la dernière vidange ou le dernier passage au garage.', '', extraClass: 'empty-state-compact');
    } else { ?>
    <div class="mod-table-wrap">
    <table class="admin-table mod-table">
        <thead><tr><th>Date</th><th>Intervention</th><th>Km</th><th>Coût</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($maintenance as $m): ?>
            <tr>
                <td data-label="Date"><?= $fmt($m['done_at']) ?></td>
                <td data-label="Intervention"><?= htmlspecialchars($m['title']) ?><?= $m['notes'] ? ' — ' . htmlspecialchars($m['notes']) : '' ?></td>
                <td data-label="Km"><?= $m['mileage'] !== null ? number_format((int)$m['mileage'], 0, ',', ' ') . ' km' : '—' ?></td>
                <td data-label="Coût"><?= $m['cost_cents'] !== null ? number_format($m['cost_cents'] / 100, 2, ',', ' ') . ' €' : '—' ?></td>
                <td class="col-actions" data-label=""><button class="btn-icon" title="Supprimer" aria-label="Supprimer l'entretien" data-on-click="deleteMaintenance(<?= $m['id'] ?>)">🗑</button></td>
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

<!-- Nouveau / modifier véhicule -->
<?php Ui::wizardStart('vehicle-modal', 'Véhicule', 'saveVehicle()', ['icon' => '🚗']); ?>
    <input type="hidden" id="vehicle-id">
<?php Ui::wizardStep('De quel véhicule s\'agit-il ?', 'Un nom qui vous parle, et son immatriculation.', 'Identité'); ?>
    <div class="form-group"><label for="vehicle-name">Nom</label><input type="text" id="vehicle-name" data-recap="Nom" required placeholder="Clio de Maman"></div>
    <div class="form-group"><label for="vehicle-plate">Immatriculation</label><input type="text" id="vehicle-plate" data-recap="Immatriculation"></div>
<?php Ui::wizardStep('Marque, modèle, kilométrage', 'Pour retrouver facilement ses caractéristiques.', 'Caractéristiques'); ?>
    <div class="form-group"><label for="vehicle-brand">Marque</label><input type="text" id="vehicle-brand" data-recap="Marque"></div>
    <div class="form-group"><label for="vehicle-model">Modèle</label><input type="text" id="vehicle-model" data-recap="Modèle"></div>
    <div class="form-group"><label for="vehicle-mileage">Kilométrage</label><input type="text" id="vehicle-mileage" inputmode="numeric" data-recap="Kilométrage"></div>
<?php Ui::wizardStep('Quelles sont les échéances ?', 'On vous prévient avant qu\'elles n\'arrivent.', 'Échéances'); ?>
    <div class="form-group"><label for="vehicle-insurance-company">Assureur</label><input type="text" id="vehicle-insurance-company" data-recap="Assureur"></div>
    <div class="form-group"><label for="vehicle-insurance-expiry">Échéance assurance</label><input type="date" id="vehicle-insurance-expiry" data-recap="Échéance assurance"></div>
    <div class="form-group"><label for="vehicle-ct-expiry">Prochain contrôle technique</label><input type="date" id="vehicle-ct-expiry" data-recap="Contrôle technique"></div>
<?php Ui::wizardStep('Une note à ajouter ?', 'Puis on vérifie avant d\'enregistrer.', 'Notes'); ?>
    <div class="form-group"><label for="vehicle-notes">Notes (optionnel)</label><textarea id="vehicle-notes" data-recap="Notes" rows="3"></textarea></div>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>

<!-- Nouvel entretien -->
<?php Ui::wizardStart('maint-modal', 'Nouvel entretien', 'addMaintenance()', ['icon' => '🔧', 'submitLabel' => 'Ajouter l\'entretien']); ?>
<?php Ui::wizardStep('Quelle intervention ?', 'Vidange, pneus, freins…', 'Intervention'); ?>
    <div class="form-group"><label for="maint-title">Titre</label><input type="text" id="maint-title" data-recap="Intervention" required placeholder="Vidange, pneus…"></div>
    <div class="form-group"><label for="maint-date">Date</label><input type="date" id="maint-date" data-recap="Date" value="<?= $today ?>" required></div>
<?php Ui::wizardStep('Combien ça a coûté ?', 'Kilométrage et coût sont facultatifs.', 'Détails'); ?>
    <div class="form-group"><label for="maint-mileage">Kilométrage</label><input type="text" id="maint-mileage" inputmode="numeric" data-recap="Km"></div>
    <div class="form-group"><label for="maint-cost">Coût (€)</label><input type="text" id="maint-cost" inputmode="decimal" data-recap="Coût (€)"></div>
    <div class="form-group"><label for="maint-notes">Notes</label><input type="text" id="maint-notes" data-recap="Notes"></div>
<?php Ui::wizardStep('On vérifie ?', '', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>

<script nonce="<?= \App\Core\Csp::nonce() ?>">
const VEHICLE_ID = <?= json_encode($selected['id'] ?? null) ?>;
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
