<?php
$pageTitle = 'Suivi nounou';
$extraJs = ['wizard.js', 'nanny.js'];
ob_start();

$monthNames = [1 => 'Janvier', 2 => 'Février', 3 => 'Mars', 4 => 'Avril', 5 => 'Mai', 6 => 'Juin',
    7 => 'Juillet', 8 => 'Août', 9 => 'Septembre', 10 => 'Octobre', 11 => 'Novembre', 12 => 'Décembre'];
$monthNamesShort = [1 => 'Jan', 2 => 'Fév', 3 => 'Mar', 4 => 'Avr', 5 => 'Mai', 6 => 'Juin',
    7 => 'Juil', 8 => 'Août', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Déc'];
$pdfQuery = $childId ? ('?child_id=' . $childId) : '';
use App\Core\Ui;

$actions = '<a class="btn btn-secondary" href="' . BASE_URL . '/nanny/report/' . $year . '/' . $month . '/pdf' . $pdfQuery . '" target="_blank">📄 Rapport du mois</a>'
         . '<a class="btn btn-secondary" href="' . BASE_URL . '/nanny/report/' . $year . '/pdf' . $pdfQuery . '" target="_blank">📄 Rapport annuel</a>';
if (!$isCoparent) {
    $actions = '<a class="btn btn-ghost" href="' . BASE_URL . '/settings/famille#family-children-list">👶 Enfants</a>' . $actions
             . '<button class="btn btn-primary" data-quick-add data-on-click="openNewEntryModal()">+ Nouvelle entrée</button>';
}
Ui::pageStart('Suivi nounou', '🕒', 'Heures de garde par mois, par enfant', $actions);

Ui::stats([
    ['icon' => '🗓️', 'value' => number_format($monthlyTotal, 2, ',', ' ') . ' h', 'label' => 'Total ' . $monthNames[$month] . ' ' . $year],
    ['icon' => '📆', 'value' => number_format($annualTotal, 2, ',', ' ') . ' h', 'label' => 'Total année ' . $year],
    ['icon' => '🧾', 'value' => count($entries), 'label' => 'Entrées sur la période'],
]);
?>
    <form method="GET" action="<?= BASE_URL ?>/nanny" class="card mod-filters">
        <div class="form-group"><label for="f-year">Année</label>
            <select id="f-year" name="year" data-on-change="fb.submitForm(this)">
                <?php foreach ($years as $y): ?><option value="<?= $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option><?php endforeach; ?>
            </select></div>
        <div class="form-group"><label for="f-month">Mois</label>
            <select id="f-month" name="month" data-on-change="fb.submitForm(this)">
                <?php foreach ($monthNames as $num => $label): ?><option value="<?= $num ?>" <?= $num === $month ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
            </select></div>
        <div class="form-group"><label for="f-child">Enfant</label>
            <select id="f-child" name="child_id" data-on-change="fb.submitForm(this)">
                <option value="">— Tous les enfants —</option>
                <?php foreach ($children as $c): ?><option value="<?= $c['id'] ?>" <?= $childId === (int)$c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?></option><?php endforeach; ?>
            </select></div>
    </form>

    <?php Ui::panelStart('Répartition mensuelle ' . $year); ?>
    <div class="mod-table-wrap is-scroll">
        <table class="admin-table">
            <thead><tr><?php foreach ($monthNamesShort as $label): ?><th><?= $label ?></th><?php endforeach; ?></tr></thead>
            <tbody><tr><?php foreach ($monthlyBreakdown as $h): ?><td><?= number_format($h, 1, ',', ' ') ?></td><?php endforeach; ?></tr></tbody>
        </table>
    </div>
    <?php Ui::panelEnd(); ?>

    <?php if (empty($entries)): ?>
        <?php Ui::emptyState('🕒', 'Aucune entrée sur cette période', 'Notez les heures de garde pour préparer facilement le rapport du mois.', $isCoparent ? '' : '<button class="btn btn-primary" data-on-click="openNewEntryModal()">+ Nouvelle entrée</button>'); ?>
    <?php else: ?>
    <div class="mod-table-wrap">
        <table class="admin-table mod-table">
            <thead><tr><th>Date</th><th>Enfant</th><th>Nounou</th><th>Heures</th><th>Notes</th><?php if (!$isCoparent): ?><th></th><?php endif; ?></tr></thead>
            <tbody>
            <?php foreach ($entries as $e): ?>
                <tr data-entry-id="<?= $e['id'] ?>">
                    <td data-label="Date"><?= (new DateTime($e['entry_date']))->format('d/m/Y') ?></td>
                    <td data-label="Enfant"><span><?php if ($e['child_name']): ?><span class="list-dot" style="background:<?= htmlspecialchars($e['child_color']) ?>"></span> <?= htmlspecialchars($e['child_name']) ?><?php else: ?>—<?php endif; ?></span></td>
                    <td data-label="Nounou"><?= htmlspecialchars($e['nanny_name'] ?: '—') ?></td>
                    <td data-label="Heures"><strong><?= number_format((float)$e['hours'], 2, ',', ' ') ?> h</strong></td>
                    <td data-label="Notes"><?= htmlspecialchars($e['notes']) ?></td>
                    <?php if (!$isCoparent): ?>
                    <td class="col-actions" data-label="">
                        <button class="btn-icon" title="Modifier" aria-label="Modifier l'entrée" data-on-click='openEditEntryModal(<?= htmlspecialchars(json_encode($e), ENT_QUOTES) ?>)'>✏️</button>
                        <button class="btn-icon" title="Supprimer" aria-label="Supprimer l'entrée" data-on-click="deleteEntry(<?= $e['id'] ?>)">🗑</button>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
<?php Ui::pageEnd(); ?>

<?php if (!$isCoparent): ?>
<!-- Nouvelle / modifier entrée -->
<?php Ui::wizardStart('entry-modal', 'Entrée de garde', 'saveEntry()', ['icon' => '🕒']); ?>
    <input type="hidden" id="entry-id">
<?php Ui::wizardStep('Quel jour, combien d\'heures ?', 'Par pas de 15 minutes (7,5 = 7 h 30).', 'Date et durée'); ?>
    <div class="form-group"><label for="entry-date">Date</label><input type="date" id="entry-date" data-recap="Date" value="<?= date('Y-m-d') ?>" required></div>
    <div class="form-group"><label for="entry-hours">Heures</label><input type="number" id="entry-hours" data-recap="Heures" min="0.25" max="24" step="0.25" inputmode="decimal" placeholder="7.5" required></div>
<?php Ui::wizardStep('Pour qui, avec qui ?', 'L\'enfant gardé et le nom de la nounou.', 'Enfant et nounou'); ?>
    <div class="form-group"><label for="entry-child">Enfant</label>
        <select id="entry-child" data-recap="Enfant" data-on-change="toggleNewChildInput('entry')">
            <option value="">— Non précisé —</option>
            <?php foreach ($children as $c): ?><option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option><?php endforeach; ?>
            <option value="__new__">+ Nouvel enfant…</option>
        </select>
        <input type="text" id="entry-child-new-name" class="u-mt-sm" placeholder="Nom du nouvel enfant" style="display:none"></div>
    <div class="form-group"><label for="entry-nanny-name">Nom de la nounou</label><input type="text" id="entry-nanny-name" data-recap="Nounou"></div>
<?php Ui::wizardStep('Un commentaire ?', 'Optionnel, puis on vérifie.', 'Notes'); ?>
    <div class="form-group"><label for="entry-notes">Notes</label><input type="text" id="entry-notes" data-recap="Notes"></div>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<?php endif; ?>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
