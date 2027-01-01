<?php
$pageTitle = 'Santé';
$extraJs = ['wizard.js', 'health.js'];
ob_start();

use App\Models\Health;
use App\Core\Ui;

$subjectLabel = function ($type, $id) use ($subjects) {
    foreach ($subjects as $s) {
        if ($s['type'] === $type && (int)$s['id'] === (int)$id) return $s;
    }
    return null;
};
?>
<?php
$today = date('Y-m-d');
$in30 = date('Y-m-d', strtotime('+30 days'));
$upcomingReminders = count(array_filter($entries, fn($e) => !empty($e['reminder_date']) && $e['reminder_date'] >= $today && $e['reminder_date'] <= $in30));
$overdueReminders = count(array_filter($entries, fn($e) => !empty($e['reminder_date']) && $e['reminder_date'] < $today));
$nextAppts = array_filter(array_column($doctors, 'next_appointment'), fn($d) => $d && $d >= $today);
sort($nextAppts);
$shareLinkCount = 0;
foreach (($shareLinksBySubject ?? []) as $links) $shareLinkCount += count($links);
$fmtDate = fn($d) => $d ? (new DateTime($d))->format('d/m/Y') : '—';

$actions = '';
if (!empty($subjects)) {
    $actions = '<button type="button" class="btn btn-secondary" data-on-click="openHealthShareModal()">🔗 Partager avec un médecin</button>'
             . '<button type="button" class="btn btn-primary" data-quick-add data-on-click="openModal(\'health-entry-modal\')">+ Nouvelle entrée</button>';
}
Ui::pageStart('Santé', '🏥', 'Carnet de santé, croissance et médecins de toute la famille', $actions);

Ui::stats([
    ['icon' => '📋', 'value' => count($entries), 'label' => 'Entrées au carnet'],
    ['icon' => '⏰', 'value' => $upcomingReminders, 'label' => 'Rappels à 30 jours', 'tone' => $upcomingReminders ? 'warn' : '', 'hint' => $overdueReminders ? $overdueReminders . ' en retard' : ''],
    ['icon' => '🩺', 'value' => count($doctors), 'label' => 'Médecins'],
    ['icon' => '📅', 'value' => $nextAppts ? $fmtDate($nextAppts[0]) : '—', 'label' => 'Prochain rendez-vous'],
]);

Ui::tabs([
    ['key' => 'carnet', 'icon' => '📋', 'label' => 'Carnet de santé', 'count' => count($entries) ?: null],
    ['key' => 'croissance', 'icon' => '📈', 'label' => 'Croissance'],
    ['key' => 'medecins', 'icon' => '🩺', 'label' => 'Médecins', 'count' => count($doctors) ?: null],
], 'switchHealthTab', 'carnet');
?>

    <!-- Carnet de santé -->
    <?php Ui::tabPanelStart('carnet', true); ?>
        <?php if (empty($subjects)): ?>
            <?php Ui::emptyState('👨‍👩‍👧', 'Aucun profil à suivre', 'Ajoutez d\'abord un enfant ou un membre pour commencer le carnet de santé.', '<a class="btn btn-primary" href="' . BASE_URL . '/settings/famille">Gérer la famille</a>'); ?>
        <?php else: ?>
            <?php if ($shareLinkCount): ?>
            <?php Ui::panelStart('Liens de partage actifs', 'Lecture seule, temporaires — révoquez-les dès que le rendez-vous est passé.'); ?>
                <div class="mod-inline-list" id="health-share-links-list">
                <?php foreach ($shareLinksBySubject as $key => $links): ?>
                    <?php [$subType, $subId] = explode(':', $key); $s = $subjectLabel($subType, $subId); ?>
                    <?php foreach ($links as $l): ?>
                    <div class="mod-inline-item">
                        <span>🔗 <strong><?= htmlspecialchars($s['name'] ?? '?') ?></strong> — expire le <?= (new DateTime($l['expires_at']))->format('d/m/Y à H:i') ?></span>
                        <button class="btn-icon u-ml-auto" title="Révoquer" aria-label="Révoquer ce lien" data-on-click="revokeHealthShareLink(<?= (int)$l['id'] ?>)">✕</button>
                    </div>
                    <?php endforeach; ?>
                <?php endforeach; ?>
                </div>
            <?php Ui::panelEnd(); ?>
            <?php endif; ?>

            <?php if (empty($entries)): ?>
                <?php Ui::emptyState('📋', 'Le carnet est vide', 'Vaccins, allergies, consultations, examens… notez-les ici pour les retrouver et les partager au bon moment.', '<button type="button" class="btn btn-primary" data-on-click="openModal(\'health-entry-modal\')">+ Ajouter la première entrée</button>'); ?>
            <?php else: ?>
            <div class="mod-table-wrap">
            <table class="admin-table mod-table">
                <thead><tr><th>Date</th><th>Concerne</th><th>Type</th><th>Titre</th><th>Rappel</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($entries as $e): ?>
                    <?php $s = $subjectLabel($e['subject_type'], $e['subject_id']); $t = Health::ENTRY_TYPES[$e['entry_type']]; ?>
                    <tr class="is-clickable" data-on-click="openRecordPreview('health_entry', <?= $e['id'] ?>)">
                        <td data-label="Date"><?= $fmtDate($e['entry_date']) ?></td>
                        <td data-label="Concerne"><?= htmlspecialchars($s['name'] ?? '—') ?></td>
                        <td data-label="Type"><?= $t['icon'] ?> <?= htmlspecialchars($t['label']) ?></td>
                        <td data-label="Titre"><?= htmlspecialchars($e['title']) ?> <?php if (!empty($e['custody_schedule_ids'])): ?><span title="Partagé avec le co-parent">🔒</span><?php endif; ?></td>
                        <td data-label="Rappel"><?= $fmtDate($e['reminder_date']) ?></td>
                        <td class="col-actions" data-label="" data-on-click="event.stopPropagation()"><button class="btn-icon" title="Supprimer" aria-label="Supprimer l'entrée" data-on-click="deleteHealthEntry(<?= $e['id'] ?>)">🗑</button></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    <?php Ui::tabPanelEnd(); ?>

    <!-- Croissance -->
    <?php Ui::tabPanelStart('croissance'); ?>
        <?php if (empty($children)): ?>
            <?php Ui::emptyState('📈', 'Aucun enfant à suivre', 'La courbe de croissance se construit à partir des mesures de taille et de poids d\'un enfant.', '<a class="btn btn-primary" href="' . BASE_URL . '/settings/famille">Ajouter un enfant</a>'); ?>
        <?php else: ?>
            <?php Ui::panelStart('Nouvelle mesure', 'Taille et poids de l\'enfant sélectionné.'); ?>
                <form method="GET" action="<?= BASE_URL ?>/health" class="u-mb-lg">
                    <div class="form-group u-maxw-sm">
                        <label for="growth-child-select">Enfant</label>
                        <select id="growth-child-select" name="child_id" data-on-change="this.form.submit()">
                            <?php foreach ($children as $c): ?>
                                <option value="<?= $c['id'] ?>" <?= (int)$selectedChildId === (int)$c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
                <input type="hidden" id="growth-child-id" value="<?= (int)$selectedChildId ?>">
                <div class="form-grid">
                    <div class="form-group"><label for="growth-date">Date</label><input type="date" id="growth-date" value="<?= $today ?>"></div>
                    <div class="form-group"><label for="growth-height">Taille (cm)</label><input type="text" id="growth-height" inputmode="decimal" placeholder="102"></div>
                    <div class="form-group"><label for="growth-weight">Poids (kg)</label><input type="text" id="growth-weight" inputmode="decimal" placeholder="16.5"></div>
                </div>
                <div class="mod-form-actions"><button class="btn btn-primary" data-on-click="addGrowthEntry()">+ Ajouter la mesure</button></div>
            <?php Ui::panelEnd(); ?>

            <?php if (empty($growth)): ?>
                <?php Ui::emptyState('📏', 'Aucune mesure enregistrée', 'Ajoutez une première mesure ci-dessus pour suivre la croissance.'); ?>
            <?php else: ?>
            <div class="mod-table-wrap">
            <table class="admin-table mod-table">
                <thead><tr><th>Date</th><th>Taille</th><th>Poids</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($growth as $g): ?>
                    <tr>
                        <td data-label="Date"><?= (new DateTime($g['measured_at']))->format('d/m/Y') ?></td>
                        <td data-label="Taille"><?= $g['height_cm'] !== null ? number_format((float)$g['height_cm'], 1, ',', ' ') . ' cm' : '—' ?></td>
                        <td data-label="Poids"><?= $g['weight_kg'] !== null ? number_format((float)$g['weight_kg'], 2, ',', ' ') . ' kg' : '—' ?></td>
                        <td class="col-actions" data-label=""><button class="btn-icon" title="Supprimer" aria-label="Supprimer la mesure" data-on-click="deleteGrowthEntry(<?= $g['id'] ?>)">🗑</button></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    <?php Ui::tabPanelEnd(); ?>

    <!-- Médecins -->
    <?php Ui::tabPanelStart('medecins'); ?>
        <?php if (empty($subjects)): ?>
            <?php Ui::emptyState('🩺', 'Aucun profil à suivre', 'Ajoutez d\'abord un enfant ou un membre pour enregistrer ses médecins.', '<a class="btn btn-primary" href="' . BASE_URL . '/settings/famille">Gérer la famille</a>'); ?>
        <?php elseif (empty($doctors)): ?>
            <?php Ui::emptyState('🩺', 'Aucun médecin enregistré', 'Gardez sous la main les coordonnées, les rendez-vous et les renouvellements d\'ordonnance.', '<button type="button" class="btn btn-primary" data-on-click="openNewDoctorModal()">+ Nouveau médecin</button>'); ?>
        <?php else: ?>
            <div class="u-row-end"><button class="btn btn-primary" data-on-click="openNewDoctorModal()">+ Nouveau médecin</button></div>
            <div class="mod-grid">
            <?php foreach ($doctors as $doc): ?>
                <?php $s = $subjectLabel($doc['subject_type'], $doc['subject_id']); ?>
                <article class="mod-card">
                    <div class="mod-card-head">
                        <div>
                            <div class="mod-card-title"><?= htmlspecialchars($doc['name']) ?> <?php if (!empty($doc['custody_schedule_ids'])): ?><span title="Partagé avec le co-parent">🔒</span><?php endif; ?></div>
                            <?php if ($doc['specialty']): ?><div class="mod-card-sub"><?= htmlspecialchars($doc['specialty']) ?></div><?php endif; ?>
                        </div>
                        <div class="mod-card-actions">
                            <button class="btn-icon" title="Modifier" aria-label="Modifier ce médecin" data-on-click='openEditDoctorModal(<?= json_encode($doc) ?>)'>✏️</button>
                            <button class="btn-icon" title="Supprimer" aria-label="Supprimer ce médecin" data-on-click="deleteDoctor(<?= $doc['id'] ?>)">🗑</button>
                        </div>
                    </div>
                    <ul class="mod-card-meta">
                        <li><span class="mod-meta-icon">👤</span><span>Pour : <?= htmlspecialchars($s['name'] ?? '—') ?></span></li>
                        <?php if ($doc['phone']): ?><li><span class="mod-meta-icon">📞</span><a href="tel:<?= htmlspecialchars(preg_replace('/[^+\d]/', '', $doc['phone'])) ?>"><?= htmlspecialchars($doc['phone']) ?></a></li><?php endif; ?>
                        <?php if ($doc['address']): ?><li><span class="mod-meta-icon">📍</span><span><?= htmlspecialchars($doc['address']) ?></span></li><?php endif; ?>
                        <?php if ($doc['next_appointment']): ?><li><span class="mod-meta-icon">📅</span><span>Prochain RDV : <strong><?= $fmtDate($doc['next_appointment']) ?></strong></span></li><?php endif; ?>
                        <?php if ($doc['prescription_renewal_date']): ?><li><span class="mod-meta-icon">💊</span><span>Ordonnance à renouveler le <strong><?= $fmtDate($doc['prescription_renewal_date']) ?></strong></span></li><?php endif; ?>
                    </ul>
                </article>
            <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php Ui::tabPanelEnd(); ?>
<?php Ui::pageEnd(); ?>

<?php
$custodyBlock = function (string $prefix, string $hint) use ($custodySchedules) {
    if (empty($custodySchedules)) return;
    ?>
    <div class="form-group span-all">
        <label class="mod-check">
            <input type="checkbox" id="<?= $prefix ?>-custody-toggle" data-on-change="fb.displayIf('<?= $prefix ?>-custody-select-wrap', this.checked, '', 'none')">
            <span>Partager avec le co-parent (garde alternée)</span>
        </label>
        <div class="mod-sub-options" id="<?= $prefix ?>-custody-select-wrap" style="display:none">
            <?php foreach ($custodySchedules as $cs): ?>
                <label class="mod-check">
                    <input type="checkbox" class="<?= $prefix ?>-custody-child-cb" value="<?= (int)$cs['id'] ?>">
                    <span><?= htmlspecialchars($cs['child_name']) ?></span>
                </label>
            <?php endforeach; ?>
            <small class="form-hint"><?= htmlspecialchars($hint) ?></small>
        </div>
    </div>
    <?php
};
?>

<!-- Nouvelle entrée du carnet (assistant en étapes) -->
<?php Ui::wizardStart('health-entry-modal', 'Nouvelle entrée au carnet', 'addHealthEntry()', ['icon' => '📋', 'submitLabel' => 'Ajouter au carnet']); ?>
<?php Ui::wizardStep('Qui est concerné ?', 'Choisissez la personne et le type d\'information à noter.', 'Personne et type'); ?>
        <div class="form-group">
            <label for="entry-subject">Concerne</label>
            <select id="entry-subject" data-recap="Concerne" data-on-change="updateVaccineScheduleVisibility()">
                <?php foreach ($subjects as $s): ?>
                    <option value="<?= $s['type'] ?>:<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="entry-type">Type d'entrée</label>
            <select id="entry-type" data-recap="Type" data-on-change="updateVaccineScheduleVisibility()">
                <?php foreach (Health::ENTRY_TYPES as $slug => $t): ?>
                    <option value="<?= $slug ?>"><?= $t['icon'] ?> <?= htmlspecialchars($t['label']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
<?php Ui::wizardStep('De quoi s\'agit-il ?', 'Un titre court, et si besoin quelques détails.', 'Titre et détails'); ?>
        <div class="form-group" id="vaccine-schedule-wrap" style="display:none">
            <label for="vaccine-schedule-select">💉 Calendrier vaccinal (France) — suggestion</label>
            <select id="vaccine-schedule-select" data-on-change="applyVaccineSuggestion()">
                <option value="">— Choisir un âge pour pré-remplir le titre, la date et le rappel —</option>
            </select>
            <small class="form-hint">Calculé à partir de la date de naissance. Vérifiez toujours avec votre médecin : ce calendrier peut évoluer.</small>
        </div>
        <div class="form-group">
            <label for="entry-title">Titre</label>
            <input type="text" id="entry-title" data-recap="Titre" required placeholder="DTP rappel, allergie arachide…">
        </div>
        <div class="form-group">
            <label for="entry-description">Détails (optionnel)</label>
            <textarea id="entry-description" data-recap="Détails" rows="3"></textarea>
        </div>
<?php Ui::wizardStep('Quand ?', 'La date de l\'événement, et un rappel si une échéance approche.', 'Dates'); ?>
        <div class="form-group">
            <label for="entry-date">Date</label>
            <input type="date" id="entry-date" data-recap="Date" value="<?= $today ?>">
        </div>
        <div class="form-group">
            <label for="entry-reminder">Rappel (optionnel)</label>
            <input type="date" id="entry-reminder" data-recap="Rappel">
        </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'ajouter l\'entrée au carnet.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
        <?php $custodyBlock('entry', 'Cette entrée sera visible par le(s) co-parent(s) à accès restreint des enfants sélectionnés.'); ?>
<?php Ui::wizardEnd(); ?>

<!-- Nouveau/modifier médecin -->
<?php Ui::wizardStart('doctor-modal', 'Nouveau médecin', 'saveDoctor()', ['icon' => '🩺']); ?>
<input type="hidden" id="doctor-id">
<?php Ui::wizardStep('Qui consulte, et chez qui ?', 'La personne concernée, la spécialité et le nom du médecin.', 'Médecin'); ?>
<div class="form-group">
            <label for="doctor-subject">Concerne</label>
            <select id="doctor-subject" data-recap="Concerne">
                <?php foreach ($subjects as $s): ?>
                    <option value="<?= $s['type'] ?>:<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
<div class="form-group">
            <label for="doctor-specialty">Spécialité</label>
            <input type="text" id="doctor-specialty" placeholder="Généraliste, dentiste…" data-recap="Spécialité">
        </div>
<div class="form-group span-all">
            <label for="doctor-name">Nom</label>
            <input type="text" id="doctor-name" data-recap="Nom">
        </div>
<?php Ui::wizardStep('Comment le joindre ?', 'Téléphone et adresse.', 'Coordonnées'); ?>
<div class="form-group">
            <label for="doctor-phone">Téléphone</label>
            <input type="tel" id="doctor-phone" data-recap="Téléphone">
        </div>
<div class="form-group">
            <label for="doctor-address">Adresse</label>
            <input type="text" id="doctor-address" data-recap="Adresse">
        </div>
<?php Ui::wizardStep('Rendez-vous et ordonnance', 'Prochain RDV et renouvellement.', 'Suivi'); ?>
<div class="form-group">
            <label for="doctor-next-appointment">Prochain rendez-vous</label>
            <input type="date" id="doctor-next-appointment" data-recap="Prochain rendez-vous">
        </div>
<div class="form-group">
            <label for="doctor-renewal">Renouvellement ordonnance</label>
            <input type="date" id="doctor-renewal" data-recap="Renouvellement ordonnance">
        </div>
<?php Ui::wizardStep('Une note ?', 'Optionnel, puis on vérifie.', 'Notes'); ?>
<div class="form-group span-all">
            <label for="doctor-notes">Notes</label>
            <input type="text" id="doctor-notes" data-recap="Notes">
        </div>
<?php $custodyBlock('doctor', 'Ce médecin sera visible par le(s) co-parent(s) à accès restreint des enfants sélectionnés.'); ?>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<!-- Partager avec un médecin -->
<?php Ui::modalStart('health-share-modal', '🔗 Partager avec un médecin', ['size' => 'sm']); ?>
    <p class="u-muted-sm u-mb-lg">Génère un lien public et temporaire vers le carnet de santé d'un seul membre — à transmettre par SMS ou email. Ce lien expirera automatiquement.</p>
    <div class="form-group">
        <label for="health-share-subject">Concerne</label>
        <select id="health-share-subject">
            <?php foreach ($subjects as $s): ?>
                <option value="<?= $s['type'] ?>:<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label for="health-share-duration">Durée de validité</label>
        <select id="health-share-duration">
            <option value="7">7 jours</option>
            <option value="14">14 jours</option>
            <option value="30">30 jours</option>
        </select>
    </div>
    <div id="health-share-result" class="form-group" style="display:none">
        <label for="health-share-url">Lien généré</label>
        <div class="u-row">
            <input type="text" id="health-share-url" class="u-flex-1" readonly>
            <button class="btn btn-secondary btn-sm" data-on-click="copyHealthShareLink()">Copier</button>
        </div>
    </div>
<?php Ui::modalFooter(); ?>
    <button class="btn btn-secondary" data-on-click="closeModal('health-share-modal')">Fermer</button>
    <button class="btn btn-primary" id="health-share-generate-btn" data-on-click="createHealthShareLink()">Générer le lien</button>
<?php Ui::modalEnd(); ?>
<script nonce="<?= \App\Core\Csp::nonce() ?>">
// Date de naissance des sujets "enfant" (null pour les membres adultes) — alimente la
// suggestion du calendrier vaccinal (voir updateVaccineScheduleVisibility() dans health.js).
const HEALTH_SUBJECT_BIRTHDATES = <?= json_encode(array_column(array_filter($subjects, fn($s) => $s['type'] === 'child'), 'birth_date', 'id')) ?>;
document.addEventListener('DOMContentLoaded', () => { if (document.getElementById('entry-subject')) updateVaccineScheduleVisibility(); });
</script>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
