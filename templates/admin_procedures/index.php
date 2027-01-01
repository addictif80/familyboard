<?php
$pageTitle = 'Démarches administratives';
$extraJs = ['wizard.js', 'admin_procedures.js'];
ob_start();

use App\Core\Ui;

use App\Models\AdminProcedure;

$today = date('Y-m-d');
$soon = date('Y-m-d', strtotime('+30 days'));
$subjectLabel = function ($type, $id) use ($subjects) {
    foreach ($subjects as $s) {
        if ($s['type'] === $type && (int)$s['id'] === (int)$id) return $s['name'];
    }
    return '—';
};
?>
<?php ob_start(); ?>
        <?php if (!empty($subjects)): ?>
        <button class="btn btn-primary btn-sm" data-on-click="openNewProcedureModal()">+ Nouvelle démarche</button>
        <?php endif; ?>
    
<?php $__ph = ob_get_clean(); Ui::pageStart('Démarches administratives', '🪪', '', $__ph); ?>
    <div class="card settings-section">
        <?php if (empty($subjects)): ?>
            <p class="empty-state">Ajoutez d'abord un enfant (Réglages → Famille) ou un membre.</p>
        <?php else: ?>
        <div class="mod-table-wrap">
        <table class="admin-table mod-table">
            <thead><tr><th></th><th>Échéance</th><th>Concerne</th><th>Type</th><th>Titre</th><th>Notes</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($procedures as $p): ?>
                <?php
                    $t = AdminProcedure::TYPES[$p['procedure_type']];
                    $style = '';
                    if (!$p['done']) {
                        if ($p['deadline_date'] < $today) $style = 'color:var(--danger);font-weight:600';
                        elseif ($p['deadline_date'] <= $soon) $style = 'color:#E67E22;font-weight:600';
                    }
                ?>
                <tr style="<?= $p['done'] ? 'opacity:.5' : '' ?>">
                    <td data-label="Fait"><input type="checkbox" <?= $p['done'] ? 'checked' : '' ?> data-on-change="toggleProcedureDone(<?= $p['id'] ?>, this.checked)"></td>
                    <td data-label="Échéance" style="<?= $style ?>"><?= (new DateTime($p['deadline_date']))->format('d/m/Y') ?></td>
                    <td data-label="Concerne"><?= htmlspecialchars($subjectLabel($p['subject_type'], $p['subject_id'])) ?></td>
                    <td data-label="Type"><?= $t['icon'] ?> <?= htmlspecialchars($t['label']) ?></td>
                    <td data-label="Titre"><?= htmlspecialchars($p['title']) ?></td>
                    <td data-label="Notes"><?= htmlspecialchars($p['notes'] ?? '') ?></td>
                    <td class="col-actions" data-label=""><button class="btn-icon" title="Supprimer" data-on-click="deleteProcedure(<?= $p['id'] ?>)">🗑</button></td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($procedures)): ?>
                <tr><td colspan="7" class="empty-state">Aucune démarche enregistrée.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>
<?php Ui::pageEnd(); ?>

<!-- Nouvelle démarche -->
<?php Ui::wizardStart('procedure-modal', 'Nouvelle démarche', 'saveProcedure()', ['icon' => '🪪']); ?>
<?php Ui::wizardStep('Quelle démarche ?', 'Qui est concerné, le type de démarche et son titre.', 'Démarche'); ?>
<div class="form-group">
                    <label for="proc-subject">Concerne</label>
                    <select id="proc-subject" data-recap="Concerne">
                        <?php foreach ($subjects as $s): ?>
                            <option value="<?= $s['type'] ?>:<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
<div class="form-group">
                    <label for="proc-type">Type</label>
                    <select id="proc-type" data-recap="Type">
                        <?php foreach (AdminProcedure::TYPES as $slug => $t): ?>
                            <option value="<?= $slug ?>"><?= $t['icon'] ?> <?= htmlspecialchars($t['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
<div class="form-group flex-2">
                    <label for="proc-title">Titre</label>
                    <input type="text" id="proc-title" placeholder="Renouvellement CNI" data-recap="Titre">
                </div>
<?php Ui::wizardStep('Pour quand ?', 'Une échéance et des notes.', 'Échéance'); ?>
<div class="form-group">
                    <label for="proc-deadline">Échéance</label>
                    <input type="date" id="proc-deadline" data-recap="Échéance">
                </div>
<div class="form-group">
                <label for="proc-notes">Notes</label>
                <input type="text" id="proc-notes" data-recap="Notes">
            </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
