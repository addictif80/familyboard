<?php
$pageTitle = 'Congés familiaux';
$extraJs = ['wizard.js', 'leave.js'];
ob_start();

use App\Models\LeaveRequest;
use App\Core\Ui;

$fmt = fn($d) => (new DateTime($d))->format('d/m/Y');
$today = date('Y-m-d');
$upcoming = count(array_filter($leaves, fn($l) => $l['end_date'] >= $today));

Ui::pageStart('Congés familiaux', '🏖️', 'Qui est absent, et quand : visible dans le calendrier',
    '<button class="btn btn-primary" data-quick-add data-on-click="openNewLeaveModal()">+ Poser un congé</button>');
Ui::stats([
    ['icon' => '🏖️', 'value' => $upcoming, 'label' => 'Congés en cours ou à venir'],
    ['icon' => '🗂️', 'value' => count($leaves), 'label' => 'Congés au total'],
]);

if (empty($leaves)) {
    Ui::emptyState('🏖️', 'Aucun congé posé', 'Posez les vacances et absences de chacun : elles apparaissent dans le calendrier familial.', '<button class="btn btn-primary" data-on-click="openNewLeaveModal()">+ Poser un congé</button>');
} else { ?>
<div class="mod-table-wrap">
    <table class="admin-table mod-table">
        <thead><tr><th>Membre</th><th>Type</th><th>Du</th><th>Au</th><th>Titre</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($leaves as $l): $t = LeaveRequest::TYPES[$l['leave_type']]; ?>
            <tr class="<?= $l['end_date'] < $today ? 'is-past' : '' ?>">
                <td data-label="Membre"><span><span class="list-dot" style="background:<?= htmlspecialchars($l['user_color']) ?>"></span> <?= htmlspecialchars($l['user_name']) ?></span></td>
                <td data-label="Type"><?= $t['icon'] ?> <?= htmlspecialchars($t['label']) ?></td>
                <td data-label="Du"><?= $fmt($l['start_date']) ?></td>
                <td data-label="Au"><?= $fmt($l['end_date']) ?></td>
                <td data-label="Titre"><?= htmlspecialchars($l['title'] ?? '') ?: '—' ?></td>
                <td class="col-actions" data-label=""><button class="btn-icon" title="Supprimer" aria-label="Supprimer le congé" data-on-click="deleteLeave(<?= $l['id'] ?>)">🗑</button></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php }
Ui::pageEnd();
?>

<!-- Poser un congé -->
<?php Ui::wizardStart('leave-modal', 'Poser un congé', 'saveLeave()', ['icon' => '🏖️', 'submitLabel' => 'Poser le congé']); ?>
<?php Ui::wizardStep('Qui part en congé ?', 'Le membre concerné et le type d\'absence.', 'Membre et type'); ?>
    <div class="form-group"><label for="leave-user">Membre</label>
        <select id="leave-user" data-recap="Membre"><?php foreach ($members as $m): ?><option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['name']) ?></option><?php endforeach; ?></select></div>
    <div class="form-group"><label for="leave-type">Type</label>
        <select id="leave-type" data-recap="Type"><?php foreach (LeaveRequest::TYPES as $slug => $t): ?><option value="<?= $slug ?>"><?= $t['icon'] ?> <?= htmlspecialchars($t['label']) ?></option><?php endforeach; ?></select></div>
<?php Ui::wizardStep('Pendant quelle période ?', 'Premier et dernier jour d\'absence.', 'Dates'); ?>
    <div class="form-group"><label for="leave-start">Du</label><input type="date" id="leave-start" data-recap="Du" required></div>
    <div class="form-group"><label for="leave-end">Au</label><input type="date" id="leave-end" data-recap="Au" required></div>
    <div id="leave-overlap-warning" class="mod-note mod-note-warn" style="display:none"></div>
<?php Ui::wizardStep('Un titre, une note ?', 'Optionnel, puis on vérifie.', 'Détails'); ?>
    <div class="form-group"><label for="leave-title">Titre (optionnel)</label><input type="text" id="leave-title" data-recap="Titre" placeholder="Vacances d'été…"></div>
    <div class="form-group"><label for="leave-notes">Notes</label><input type="text" id="leave-notes" data-recap="Notes"></div>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>

<?php if (!empty($_GET['new'])): ?>
<script nonce="<?= \App\Core\Csp::nonce() ?>">
// Renvoyé ici par le bouton "+ Congé" du calendrier (voir templates/calendar/index.php) :
// ouvre directement le formulaire au lieu de le dupliquer sur la page calendrier.
document.addEventListener('DOMContentLoaded', () => openNewLeaveModal());
</script>
<?php endif; ?>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
