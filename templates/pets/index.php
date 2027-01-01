<?php
$pageTitle = 'Animaux';
$extraJs = ['wizard.js', 'pets.js'];
ob_start();

use App\Models\Pet;
use App\Core\Ui;

$fmt = fn($d) => $d ? (new DateTime($d))->format('d/m/Y') : '';
$chips = array_map(fn($p) => ['label' => $p['name'], 'icon' => '🐾', 'href' => BASE_URL . '/pets?id=' . $p['id'], 'active' => $selected && (int)$selected['id'] === (int)$p['id']], $pets);

if ($selected) {
    Ui::pageStart($selected['name'], '🐾', trim(($selected['species'] ?: '') . ($selected['breed'] ? ' — ' . $selected['breed'] : '')),
        '<button class="btn btn-secondary" data-on-click=\'openEditPetModal(' . htmlspecialchars(json_encode($selected), ENT_QUOTES) . ')\'>✏️ Modifier</button>'
        . '<button class="btn btn-ghost u-danger" data-on-click="deletePet(' . (int)$selected['id'] . ')">🗑 Supprimer</button>');
} else {
    Ui::pageStart('Animaux', '🐾', 'Fiches, vétérinaire et carnet de soins');
}
if ($pets) Ui::chips($chips, 'openNewPetModal()', '+ Nouvel animal');

if (!$selected) {
    Ui::emptyState('🐾', 'Ajoutez votre premier animal', 'Gardez son vétérinaire, ses vaccins et ses soins au même endroit, avec des rappels.', '<button class="btn btn-primary" data-quick-add data-on-click="openNewPetModal()">+ Nouvel animal</button>');
} else {
    Ui::facts([
        ['label' => 'Date de naissance', 'value' => $fmt($selected['birth_date'])],
        ['label' => 'Vétérinaire', 'value' => $selected['vet_name'] ?: '', 'sub' => $selected['vet_phone'] ?: ''],
    ], (string)$selected['notes']);

    Ui::panelStart('💉 Carnet de soins', 'Vaccins, vermifuges, visites : avec rappel à la prochaine échéance.',
        '<button class="btn btn-primary" data-on-click="openModal(\'care-modal\')">+ Ajouter un soin</button>');
    if (empty($careEntries)) {
        Ui::emptyState('💉', 'Aucun soin enregistré', 'Notez le premier vaccin ou la dernière visite.', '', extraClass: 'empty-state-compact');
    } else { ?>
    <div class="mod-table-wrap">
    <table class="admin-table mod-table">
        <thead><tr><th>Date</th><th>Type</th><th>Titre</th><th>Rappel</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($careEntries as $c): $t = Pet::CARE_TYPES[$c['entry_type']]; ?>
            <tr>
                <td data-label="Date"><?= $fmt($c['done_at']) ?></td>
                <td data-label="Type"><?= $t['icon'] ?> <?= htmlspecialchars($t['label']) ?></td>
                <td data-label="Titre"><?= htmlspecialchars($c['title']) ?></td>
                <td data-label="Rappel"><?= $fmt($c['reminder_date']) ?: '—' ?></td>
                <td class="col-actions" data-label=""><button class="btn-icon" title="Supprimer" aria-label="Supprimer le soin" data-on-click="deleteCareEntry(<?= $c['id'] ?>)">🗑</button></td>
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

<!-- Nouveau / modifier animal -->
<?php Ui::wizardStart('pet-modal', 'Animal', 'savePet()', ['icon' => '🐾']); ?>
    <input type="hidden" id="pet-id">
<?php Ui::wizardStep('Comment s\'appelle-t-il ?', 'Son nom, son espèce et sa race.', 'Identité'); ?>
    <div class="form-group"><label for="pet-name">Nom</label><input type="text" id="pet-name" data-recap="Nom" required></div>
    <div class="form-group"><label for="pet-species">Espèce</label><input type="text" id="pet-species" data-recap="Espèce" placeholder="Chien, chat…"></div>
    <div class="form-group"><label for="pet-breed">Race</label><input type="text" id="pet-breed" data-recap="Race"></div>
<?php Ui::wizardStep('Quand est-il né ?', 'Facultatif, mais pratique pour suivre son âge.', 'Naissance'); ?>
    <div class="form-group"><label for="pet-birthdate">Date de naissance</label><input type="date" id="pet-birthdate" data-recap="Né le"></div>
<?php Ui::wizardStep('Qui le soigne ?', 'Les coordonnées du vétérinaire, à portée de main.', 'Vétérinaire'); ?>
    <div class="form-group"><label for="pet-vet-name">Vétérinaire</label><input type="text" id="pet-vet-name" data-recap="Vétérinaire"></div>
    <div class="form-group"><label for="pet-vet-phone">Téléphone du vétérinaire</label><input type="tel" id="pet-vet-phone" data-recap="Téléphone"></div>
<?php Ui::wizardStep('Autre chose à retenir ?', 'Alimentation, caractère, numéro de puce… puis on vérifie.', 'Notes'); ?>
    <div class="form-group"><label for="pet-notes">Notes (optionnel)</label><textarea id="pet-notes" data-recap="Notes" rows="3"></textarea></div>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>

<!-- Nouveau soin -->
<?php Ui::wizardStart('care-modal', 'Nouveau soin', 'addCareEntry()', ['icon' => '💉', 'submitLabel' => 'Ajouter le soin']); ?>
<?php Ui::wizardStep('Quel type de soin ?', 'Vaccin, vermifuge, visite…', 'Type'); ?>
    <div class="form-group"><label for="care-type">Type</label>
        <select id="care-type" data-recap="Type">
            <?php foreach (Pet::CARE_TYPES as $slug => $t): ?><option value="<?= $slug ?>"><?= $t['icon'] ?> <?= htmlspecialchars($t['label']) ?></option><?php endforeach; ?>
        </select></div>
    <div class="form-group"><label for="care-title">Titre</label><input type="text" id="care-title" data-recap="Titre" required placeholder="Rappel vaccin CHPPI…"></div>
<?php Ui::wizardStep('Quand ?', 'La date du soin et, si besoin, celle du prochain rappel.', 'Dates'); ?>
    <div class="form-group"><label for="care-date">Date du soin</label><input type="date" id="care-date" data-recap="Date" value="<?= date('Y-m-d') ?>" required></div>
    <div class="form-group"><label for="care-reminder">Rappel (optionnel)</label><input type="date" id="care-reminder" data-recap="Rappel"></div>
<?php Ui::wizardStep('On vérifie ?', '', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>

<script nonce="<?= \App\Core\Csp::nonce() ?>">
const PET_ID = <?= json_encode($selected['id'] ?? null) ?>;
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
