<?php
$pageTitle = 'Compteurs';
$extraJs = ['wizard.js', 'meters.js'];
ob_start();

use App\Models\Meter;
use App\Core\Ui;

$fmt = fn($d) => (new DateTime($d))->format('d/m/Y');
$chips = array_map(fn($m) => ['label' => $m['name'], 'icon' => Meter::TYPES[$m['meter_type']]['icon'], 'href' => BASE_URL . '/meters?id=' . $m['id'], 'active' => $selected && (int)$selected['id'] === (int)$m['id']], $meters);

if ($selected) {
    $t = Meter::TYPES[$selected['meter_type']];
    $unit = htmlspecialchars($selected['unit']);
    $num = fn($v) => $v !== null ? number_format($v, 2, ',', ' ') . ' ' . $unit : '—';
    Ui::pageStart($selected['name'], $t['icon'], $t['label'] . ($selected['provider'] ? ' — ' . $selected['provider'] : ''),
        '<button class="btn btn-secondary" data-on-click=\'openEditMeterModal(' . htmlspecialchars(json_encode($selected), ENT_QUOTES) . ')\'>✏️ Modifier</button>'
        . '<button class="btn btn-ghost u-danger" data-on-click="deleteMeter(' . (int)$selected['id'] . ')">🗑 Supprimer</button>');
} else {
    Ui::pageStart('Compteurs', '📊', 'Eau, électricité, gaz : relevés et consommation');
}
if ($meters) Ui::chips($chips, 'openNewMeterModal()', '+ Nouveau compteur');

if (!$selected) {
    Ui::emptyState('📊', 'Ajoutez votre premier compteur', 'Relevez vos index pour suivre la consommation d\'eau, d\'électricité ou de gaz.', '<button class="btn btn-primary" data-quick-add data-on-click="openNewMeterModal()">+ Nouveau compteur</button>');
} else {
    $last = $series ? end($series) : null;
    Ui::stats([
        ['icon' => '🧾', 'value' => count($series), 'label' => 'Relevés'],
        ['icon' => '📈', 'value' => $last && $last['consumption'] !== null ? number_format($last['consumption'], 2, ',', ' ') . ' ' . $selected['unit'] : '—', 'label' => 'Dernière période'],
        ['icon' => '📅', 'value' => $last ? $fmt($last['reading_at']) : '—', 'label' => 'Dernier relevé'],
    ]);
    Ui::panelStart('Relevés', '', '<button class="btn btn-primary" data-on-click="openModal(\'reading-modal\')">+ Ajouter un relevé</button>');
    if (empty($series)) {
        Ui::emptyState('🧾', 'Aucun relevé enregistré', 'Ajoutez le premier index pour commencer le suivi.', '', extraClass: 'empty-state-compact');
    } else { ?>
    <div class="mod-table-wrap">
    <table class="admin-table mod-table">
        <thead><tr>
            <th>Date</th>
            <?php if ($selected['has_hp_hc']): ?><th>Index HP</th><th>Index HC</th><th>Conso HP</th><th>Conso HC</th><th>Conso totale</th>
            <?php else: ?><th>Index</th><th>Consommation période</th><?php endif; ?>
            <th>Notes</th><th></th>
        </tr></thead>
        <tbody>
        <?php foreach (array_reverse($series) as $s): ?>
            <tr>
                <td data-label="Date"><?= $fmt($s['reading_at']) ?></td>
                <?php if ($selected['has_hp_hc']): ?>
                    <td data-label="Index HP"><?= $num($s['value_hp']) ?></td>
                    <td data-label="Index HC"><?= $num($s['value_hc']) ?></td>
                    <td data-label="Conso HP"><?= $num($s['consumption_hp']) ?></td>
                    <td data-label="Conso HC"><?= $num($s['consumption_hc']) ?></td>
                    <td data-label="Conso totale"><?= $num($s['consumption']) ?></td>
                <?php else: ?>
                    <td data-label="Index"><?= $num($s['value']) ?></td>
                    <td data-label="Consommation"><?= $num($s['consumption']) ?></td>
                <?php endif; ?>
                <td data-label="Notes"><?= htmlspecialchars($s['notes'] ?? '') ?></td>
                <td class="col-actions" data-label=""><button class="btn-icon" title="Supprimer" aria-label="Supprimer le relevé" data-on-click="deleteReading(<?= $s['id'] ?>)">🗑</button></td>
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

<!-- Nouveau / modifier compteur -->
<?php Ui::wizardStart('meter-modal', 'Compteur', 'saveMeter()', ['icon' => '📊']); ?>
    <input type="hidden" id="meter-id">
<?php Ui::wizardStep('Quel compteur ?', 'Un nom clair et son type.', 'Compteur'); ?>
    <div class="form-group"><label for="meter-name">Nom</label><input type="text" id="meter-name" data-recap="Nom" required placeholder="Compteur électrique principal"></div>
    <div class="form-group"><label for="meter-type">Type</label>
        <select id="meter-type" data-recap="Type" data-on-change="onMeterTypeChange()">
            <?php foreach (Meter::TYPES as $slug => $t): ?><option value="<?= $slug ?>" data-unit="<?= htmlspecialchars($t['unit']) ?>"><?= $t['icon'] ?> <?= htmlspecialchars($t['label']) ?></option><?php endforeach; ?>
        </select></div>
    <div class="form-group" id="meter-hp-hc-row" style="display:none">
        <label class="mod-check"><input type="checkbox" id="meter-has-hp-hc" data-recap="Heures pleines / creuses"><span>Compteur à heures pleines / heures creuses</span></label>
    </div>
<?php Ui::wizardStep('Unité et contrat', 'L\'unité de mesure, le fournisseur et le numéro de contrat.', 'Contrat'); ?>
    <div class="form-group"><label for="meter-unit">Unité</label><input type="text" id="meter-unit" data-recap="Unité" placeholder="kWh, m³…"></div>
    <div class="form-group"><label for="meter-provider">Fournisseur</label><input type="text" id="meter-provider" data-recap="Fournisseur"></div>
    <div class="form-group"><label for="meter-contract">N° de contrat</label><input type="text" id="meter-contract" data-recap="Contrat"></div>
<?php Ui::wizardStep('On vérifie ?', '', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>

<?php if ($selected): ?>
<!-- Nouveau relevé -->
<?php Ui::wizardStart('reading-modal', 'Nouveau relevé', 'addReading()', ['icon' => '🧾', 'submitLabel' => 'Ajouter le relevé']); ?>
<?php Ui::wizardStep('Quel est l\'index ?', 'Recopiez ce qu\'affiche le compteur.', 'Index'); ?>
    <?php if ($selected['has_hp_hc']): ?>
    <div class="form-group"><label for="reading-value-hp">Index heures pleines (<?= htmlspecialchars($selected['unit']) ?>)</label><input type="text" id="reading-value-hp" inputmode="decimal" data-recap="Index HP" required></div>
    <div class="form-group"><label for="reading-value-hc">Index heures creuses (<?= htmlspecialchars($selected['unit']) ?>)</label><input type="text" id="reading-value-hc" inputmode="decimal" data-recap="Index HC" required></div>
    <?php else: ?>
    <div class="form-group"><label for="reading-value">Index (<?= htmlspecialchars($selected['unit']) ?>)</label><input type="text" id="reading-value" inputmode="decimal" data-recap="Index" required></div>
    <?php endif; ?>
<?php Ui::wizardStep('Quand et un mot ?', 'La date du relevé et une note éventuelle.', 'Date'); ?>
    <div class="form-group"><label for="reading-date">Date du relevé</label><input type="date" id="reading-date" data-recap="Date" value="<?= date('Y-m-d') ?>" required></div>
    <div class="form-group"><label for="reading-notes">Notes (optionnel)</label><input type="text" id="reading-notes" data-recap="Notes"></div>
<?php Ui::wizardStep('On vérifie ?', '', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<?php endif; ?>

<script nonce="<?= \App\Core\Csp::nonce() ?>">
const METER_ID = <?= json_encode($selected['id'] ?? null) ?>;
const METER_HAS_HP_HC = <?= json_encode((bool)($selected['has_hp_hc'] ?? false)) ?>;
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
