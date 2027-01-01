<?php
$pageTitle = 'Traitement médical';
$extraJs = ['wizard.js'];
ob_start();

use App\Core\Ui;

$isAdmin = ($user['role'] ?? '') === 'admin';
$scheduleLabel = function (array $t): string {
    if ($t['schedule_type'] === 'interval') {
        return 'Toutes les ' . (int)$t['interval_hours'] . 'h';
    }
    $times = json_decode($t['fixed_times'] ?? '[]', true) ?: [];
    return $times ? implode(', ', $times) : '—';
};
// Une carte de traitement ; $ownerType = 'user' | 'child', $childId = id de l'enfant (ou null).
$treatmentCard = function (array $t, string $ownerType, ?int $childId) use ($scheduleLabel): void {
    $args = json_encode($ownerType) . ', ' . ($childId === null ? 'null' : (int)$childId) . ', ' . json_encode($t, JSON_HEX_APOS | JSON_HEX_QUOT);
    ?>
    <article class="mod-card <?= $t['active'] ? '' : 'is-muted' ?>" data-id="<?= (int)$t['id'] ?>">
        <div class="mod-card-head">
            <div class="mod-card-title"><?= htmlspecialchars($t['name']) ?></div>
            <?php if (!$t['active']): ?><span class="badge">Terminé</span><?php endif; ?>
        </div>
        <ul class="mod-card-meta">
            <li><span class="mod-meta-icon">💊</span><span><?= htmlspecialchars($t['dosage']) ?></span></li>
            <li><span class="mod-meta-icon">⏰</span><span><?= htmlspecialchars($scheduleLabel($t)) ?></span></li>
            <?php if ($t['notes']): ?><li><span class="mod-meta-icon">📝</span><span class="u-muted-sm"><?= htmlspecialchars($t['notes']) ?></span></li><?php endif; ?>
        </ul>
        <div class="mod-card-foot">
            <button class="btn btn-secondary btn-sm" data-on-click='openTreatmentModal(<?= $args ?>)'>Modifier</button>
            <button class="btn btn-ghost btn-sm u-danger" data-on-click="deleteTreatment(<?= (int)$t['id'] ?>)">Supprimer</button>
        </div>
    </article>
    <?php
};

Ui::pageStart('Traitement médical', '💊', 'Rappels de prise par notification push',
    '<button class="btn btn-primary" data-quick-add data-on-click="openTreatmentModal(\'user\', null, null)">+ Ajouter un traitement</button>');

Ui::note('Votre traitement reste <strong>privé</strong> : aucun autre membre de la famille ne peut le voir. Vous recevez une notification push (sur votre appareil, pas par e-mail) à chaque heure de prise.', '🔒', 'ok');

Ui::panelStart('Mon traitement', count($myTreatments) ? count($myTreatments) . ' traitement' . (count($myTreatments) > 1 ? 's' : '') : '');
?>
    <div id="medication-grid-user">
    <?php if (empty($myTreatments)): ?>
        <?php Ui::emptyState('💊', 'Aucun traitement enregistré', 'Ajoutez un médicament et ses heures de prise pour recevoir un rappel.', '<button class="btn btn-primary" data-on-click="openTreatmentModal(\'user\', null, null)">+ Ajouter un traitement</button>'); ?>
    <?php else: ?>
        <div class="mod-grid">
            <?php foreach ($myTreatments as $t) $treatmentCard($t, 'user', null); ?>
        </div>
    <?php endif; ?>
    </div>
<?php Ui::panelEnd(); ?>

<?php if ($isAdmin && $children): ?>
    <?php Ui::note('Le traitement des enfants est visible <strong>uniquement par les administrateurs</strong> de la famille. Les rappels de prise sont envoyés à tous les administrateurs, l\'enfant n\'ayant pas de compte dédié.', '👶'); ?>
    <?php foreach ($children as $c): ?>
        <?php Ui::panelStart($c['name'], '', '<button class="btn btn-secondary btn-sm" data-on-click="openTreatmentModal(\'child\', ' . (int)$c['id'] . ', null)">+ Ajouter</button>'); ?>
        <?php if (empty($childTreatments[$c['id']])): ?>
            <?php Ui::emptyState('💊', 'Aucun traitement enregistré', '', '', extraClass: 'empty-state-compact'); ?>
        <?php else: ?>
            <div class="mod-grid">
                <?php foreach ($childTreatments[$c['id']] as $t) $treatmentCard($t, 'child', (int)$c['id']); ?>
            </div>
        <?php endif; ?>
        <?php Ui::panelEnd(); ?>
    <?php endforeach; ?>
<?php endif; ?>
<?php Ui::pageEnd(); ?>

<!-- Ajouter / modifier un traitement (assistant en étapes) -->
<?php Ui::wizardStart('modal-treatment', 'Traitement', 'saveTreatment()', ['icon' => '💊']); ?>
    <input type="hidden" id="treatment-id" value="">
    <input type="hidden" id="treatment-owner-type" value="user">
    <input type="hidden" id="treatment-owner-child-id" value="">
<?php Ui::wizardStep('Quel médicament ?', 'Son nom et la posologie prescrite.', 'Médicament'); ?>
        <div class="form-group">
            <label for="treatment-name">Médicament</label>
            <input type="text" id="treatment-name" data-recap="Médicament" maxlength="150" required placeholder="Doliprane 1000…">
        </div>
        <div class="form-group">
            <label for="treatment-dosage">Posologie</label>
            <input type="text" id="treatment-dosage" data-recap="Posologie" maxlength="150" placeholder="ex. 1 comprimé" required>
        </div>
        <div class="form-group">
            <label for="treatment-notes">Notes (optionnel)</label>
            <textarea id="treatment-notes" data-recap="Notes" rows="2" placeholder="À prendre pendant les repas…"></textarea>
        </div>
<?php Ui::wizardStep('Pendant combien de temps ?', 'Laissez la date de fin vide pour un traitement au long cours.', 'Durée'); ?>
        <div class="form-group">
            <label for="treatment-start-date">Date de début</label>
            <input type="date" id="treatment-start-date" data-recap="Début" required>
        </div>
        <div class="form-group">
            <label for="treatment-end-date">Date de fin (optionnel)</label>
            <input type="date" id="treatment-end-date" data-recap="Fin">
        </div>
<?php Ui::wizardStep('Quand le prendre ?', 'Vous recevrez une notification push à chaque prise.', 'Rappels'); ?>
        <div class="form-group">
            <div class="mod-segmented">
                <label class="mod-segment"><input type="radio" name="treatment-schedule-type" value="fixed" checked data-on-change="toggleTreatmentScheduleType()"><span>Heures fixes</span></label>
                <label class="mod-segment"><input type="radio" name="treatment-schedule-type" value="interval" data-on-change="toggleTreatmentScheduleType()"><span>Toutes les X heures</span></label>
            </div>
        </div>
        <div id="treatment-fixed-times-wrap" class="form-group">
            <label>Heures de prise</label>
            <div id="treatment-fixed-times-list" class="mod-stack"></div>
            <button type="button" class="btn btn-secondary btn-sm u-mt-sm" data-on-click="addTreatmentTimeRow()">+ Ajouter une heure</button>
        </div>
        <div id="treatment-interval-wrap" class="form-group" style="display:none">
            <label>Fréquence</label>
            <div class="mod-inline-fields">
                <span>Toutes les</span>
                <input type="number" id="treatment-interval-hours" class="mod-input-xs" min="1" max="48" value="8" aria-label="Nombre d'heures">
                <span>heures, à partir du</span>
                <input type="datetime-local" id="treatment-interval-anchor" aria-label="Premier rappel">
            </div>
        </div>
<?php Ui::wizardStep('Tout est bon ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>

<script nonce="<?= \App\Core\Csp::nonce() ?>">
function toggleTreatmentScheduleType() {
    const type = document.querySelector('input[name=treatment-schedule-type]:checked').value;
    document.getElementById('treatment-fixed-times-wrap').style.display = type === 'fixed' ? '' : 'none';
    document.getElementById('treatment-interval-wrap').style.display = type === 'interval' ? '' : 'none';
}

function addTreatmentTimeRow(value) {
    const list = document.getElementById('treatment-fixed-times-list');
    const row = document.createElement('div');
    row.className = 'treatment-time-row';
    row.innerHTML = `<input type="time" value="${value || ''}" class="treatment-time-input">
        <button type="button" class="btn btn-secondary btn-sm" data-on-click="fb.remove(this.parentElement)">✕</button>`;
    list.appendChild(row);
}

function openTreatmentModal(ownerType, childId, treatment) {
    const modalTitle = document.getElementById('modal-treatment-title');   // titre généré par l'assistant de saisie (Ui::wizardStart('modal-treatment'…))
    if (modalTitle) modalTitle.textContent = treatment ? 'Modifier le traitement' : 'Ajouter un traitement';
    document.getElementById('treatment-id').value = treatment ? treatment.id : '';
    document.getElementById('treatment-owner-type').value = ownerType;
    document.getElementById('treatment-owner-child-id').value = childId || '';
    document.getElementById('treatment-name').value = treatment ? treatment.name : '';
    document.getElementById('treatment-dosage').value = treatment ? treatment.dosage : '';
    document.getElementById('treatment-notes').value = treatment ? (treatment.notes || '') : '';
    document.getElementById('treatment-start-date').value = treatment ? treatment.start_date : '';
    document.getElementById('treatment-end-date').value = treatment ? (treatment.end_date || '') : '';

    const scheduleType = treatment ? treatment.schedule_type : 'fixed';
    document.querySelector(`input[name=treatment-schedule-type][value="${scheduleType}"]`).checked = true;
    toggleTreatmentScheduleType();

    document.getElementById('treatment-fixed-times-list').innerHTML = '';
    const times = treatment && treatment.fixed_times ? JSON.parse(treatment.fixed_times) : [];
    (times.length ? times : ['']).forEach(t => addTreatmentTimeRow(t === '' ? '' : t));

    document.getElementById('treatment-interval-hours').value = treatment ? (treatment.interval_hours || 8) : 8;
    document.getElementById('treatment-interval-anchor').value = treatment && treatment.interval_anchor
        ? treatment.interval_anchor.replace(' ', 'T').slice(0, 16)
        : new Date().toISOString().slice(0, 16);

    openModal('modal-treatment');
}

async function saveTreatment() {
    const id = document.getElementById('treatment-id').value;
    const scheduleType = document.querySelector('input[name=treatment-schedule-type]:checked').value;
    const fixedTimes = Array.from(document.querySelectorAll('.treatment-time-input'))
        .map(i => i.value).filter(Boolean);

    const payload = {
        owner_type: document.getElementById('treatment-owner-type').value,
        owner_child_id: document.getElementById('treatment-owner-child-id').value,
        name: document.getElementById('treatment-name').value,
        dosage: document.getElementById('treatment-dosage').value,
        notes: document.getElementById('treatment-notes').value,
        start_date: document.getElementById('treatment-start-date').value,
        end_date: document.getElementById('treatment-end-date').value,
        schedule_type: scheduleType,
        fixed_times: fixedTimes,
        interval_hours: document.getElementById('treatment-interval-hours').value,
        interval_anchor: document.getElementById('treatment-interval-anchor').value.replace('T', ' '),
    };

    const url = id ? `<?= BASE_URL ?>/api/medication/${id}` : '<?= BASE_URL ?>/api/medication';
    const res = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
    });
    const data = await res.json();
    if (data.success) {
        location.reload();
    } else {
        Dialog.toast(data.error || 'Erreur lors de l\'enregistrement.', 'error');
    }
}

async function deleteTreatment(id) {
    const ok = await Dialog.confirm('Supprimer ce traitement ?');
    if (!ok) return;
    const res = await fetch(`<?= BASE_URL ?>/api/medication/${id}/delete`, { method: 'POST' });
    const data = await res.json();
    if (data.success) location.reload();
    else Dialog.toast(data.error || 'Erreur lors de la suppression.', 'error');
}
</script>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
