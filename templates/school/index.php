<?php
$pageTitle = 'Suivi scolaire';
$extraJs = ['wizard.js', 'school.js'];
ob_start();

use App\Core\Ui;

use App\Core\DateHelper;

$dayNames = [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 7 => 'Dimanche'];
$timetableByDay = [];
foreach ($timetable as $slot) {
    $timetableByDay[(int)$slot['day_of_week']][] = $slot;
}
?>
<?php
$fmtG = fn($v) => rtrim(rtrim(number_format((float)$v, 2), '0'), '.');
$chips = array_map(fn($st) => ['label' => $st['name'], 'icon' => '🎓', 'href' => BASE_URL . '/school?id=' . $st['id'], 'active' => $selected && (int)$selected['id'] === (int)$st['id']], $students);
$canEdit = !$isCoparent;
$canWrite = !$readOnly;

if ($selected) {
    $bits = array_filter([$selected['class_name'], $selected['school_name']]);
    $actions = $readOnly ? '<span class="badge">👁 Lecture seule</span>' : '';
    if ($canEdit) {
        $actions .= '<button class="btn btn-secondary" data-on-click="openLinksModal()">🔗 Liens</button>'
                  . '<button class="btn btn-secondary" data-on-click="openEditStudentModal()">✏️ Modifier</button>'
                  . '<button class="btn btn-ghost u-danger" data-on-click="deleteStudent()">🗑 Supprimer</button>';
    }
    Ui::pageStart($selected['name'], '🎓', implode(' · ', $bits), $actions);
} else {
    Ui::pageStart('Suivi scolaire', '🎓', 'Emploi du temps, notes, absences et documents de chaque élève');
}
if ($students) Ui::chips($chips, $canEdit ? 'openNewStudentModal()' : '', '+ Nouvel élève');

if (!$selected) {
    Ui::emptyState('🎓', $isCoparent ? 'Aucun élève ne vous est lié' : 'Ajoutez un premier élève', $isCoparent ? '' : 'Suivez emploi du temps, notes, absences, activités et bulletins au même endroit.',
        $isCoparent ? '' : '<button class="btn btn-primary" data-quick-add data-on-click="openNewStudentModal()">+ Nouvel élève</button>');
} else {
    if ($linkedTaskList) Ui::note('Liste de tâches/courses liée : <a href="' . BASE_URL . '/tasks?list=' . (int)$linkedTaskList['id'] . '">📋 ' . htmlspecialchars($linkedTaskList['name']) . '</a>', '📋');
    Ui::stats([
        ['icon' => '📊', 'value' => $averages['overall'] !== null ? number_format($averages['overall'], 1) . '/20' : '—', 'label' => 'Moyenne générale'],
        ['icon' => '🧑‍🏫', 'value' => count($subjects), 'label' => 'Matières'],
        ['icon' => '🚫', 'value' => count($absences), 'label' => 'Absences', 'tone' => count(array_filter($absences, fn($x) => !$x['justified'])) ? 'warn' : '', 'hint' => ($n = count(array_filter($absences, fn($x) => !$x['justified']))) ? $n . ' non justifiée' . ($n > 1 ? 's' : '') : ''],
        ['icon' => '🏅', 'value' => count($activities), 'label' => 'Activités'],
    ]);
    Ui::tabs([
        ['key' => 'timetable', 'icon' => '📅', 'label' => 'Emploi du temps'],
        ['key' => 'grades', 'icon' => '📊', 'label' => 'Notes', 'count' => count($grades) ?: null],
        ['key' => 'absences', 'icon' => '🚫', 'label' => 'Absences', 'count' => count($absences) ?: null],
        ['key' => 'subjects', 'icon' => '🧑‍🏫', 'label' => 'Matières & profs', 'count' => count($subjects) ?: null],
        ['key' => 'activities', 'icon' => '🏅', 'label' => 'Activités', 'count' => count($activities) ?: null],
        ['key' => 'documents', 'icon' => '📎', 'label' => 'Documents', 'count' => count($documents) ?: null],
    ], 'switchSchoolTab', 'timetable');
?>

    <!-- Emploi du temps -->
    <?php Ui::tabPanelStart('timetable', true); ?>
        <?php if (empty($subjects)): ?>
            <?php Ui::emptyState('🧑‍🏫', 'Ajoutez d\'abord une matière', 'Un créneau d\'emploi du temps est rattaché à une matière.', '<button class="btn btn-primary" data-on-click="switchSchoolTab(\'subjects\')">Aller aux matières</button>'); ?>
        <?php else: ?>
            <?php Ui::panelStart('Semaine type', '', $canEdit ? '<button class="btn btn-primary" data-on-click="openModal(\'slot-modal\')">+ Ajouter un créneau</button>' : ''); ?>
            <?php if (empty($timetable)): ?>
                <?php Ui::emptyState('📅', 'Aucun créneau', '', '', extraClass: 'empty-state-compact'); ?>
            <?php endif; ?>
            <div class="mod-week">
            <?php foreach ($dayNames as $dayNum => $dayLabel): ?>
                <?php if (empty($timetableByDay[$dayNum])) continue; ?>
                <div class="mod-week-day">
                    <div class="mod-week-label"><?= $dayLabel ?></div>
                    <?php foreach ($timetableByDay[$dayNum] as $slot): ?>
                    <div class="member-item" data-slot-id="<?= $slot['id'] ?>">
                        <div class="member-info">
                            <strong style="color:<?= htmlspecialchars($slot['subject_color']) ?>"><?= htmlspecialchars($slot['subject_name']) ?></strong>
                            <small><?= substr($slot['start_time'], 0, 5) ?>–<?= substr($slot['end_time'], 0, 5) ?><?= $slot['room'] ? ' · Salle ' . htmlspecialchars($slot['room']) : '' ?><?= $slot['teacher_name'] ? ' · ' . htmlspecialchars($slot['teacher_name']) : '' ?></small>
                        </div>
                        <?php if ($canEdit): ?><button class="btn-icon" aria-label="Supprimer le créneau" data-on-click="deleteTimetableSlot(<?= $slot['id'] ?>)">🗑</button><?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
            </div>
            <?php Ui::panelEnd(); ?>
        <?php endif; ?>
    <?php Ui::tabPanelEnd(); ?>

    <!-- Notes -->
    <?php Ui::tabPanelStart('grades'); ?>
        <?php if ($averages['overall'] !== null): ?>
            <?php Ui::panelStart('Moyennes par matière'); ?>
            <div class="u-row-wrap">
                <?php foreach ($averages['subjects'] as $avg): if ($avg['average'] === null) continue; ?>
                    <span class="badge" style="border:1px solid <?= htmlspecialchars($avg['color']) ?>"><?= htmlspecialchars($avg['name']) ?> : <?= number_format($avg['average'], 1) ?>/20</span>
                <?php endforeach; ?>
            </div>
            <?php Ui::panelEnd(); ?>
        <?php endif; ?>
        <?php if (empty($subjects) && $canWrite): ?>
            <?php Ui::emptyState('📊', 'Ajoutez d\'abord une matière', 'Une note est rattachée à une matière.', '<button class="btn btn-primary" data-on-click="switchSchoolTab(\'subjects\')">Aller aux matières</button>'); ?>
        <?php else: ?>
            <?php Ui::panelStart('Notes', '', ($canWrite ? '<button class="btn btn-primary" data-on-click="openModal(\'grade-modal\')">+ Ajouter une note</button>' : '')); ?>
            <?php if (empty($grades)): ?>
                <?php Ui::emptyState('📊', 'Aucune note enregistrée', '', '', extraClass: 'empty-state-compact'); ?>
            <?php endif; ?>
            <?php foreach ($grades as $g): ?>
            <div class="member-item" data-grade-id="<?= $g['id'] ?>">
                <div class="member-info">
                    <strong style="color:<?= htmlspecialchars($g['subject_color']) ?>"><?= htmlspecialchars($g['subject_name']) ?></strong> —
                    <?= $fmtG($g['grade_value']) ?>/<?= $fmtG($g['grade_max']) ?>
                    <?php if ($g['title']): ?> · <?= htmlspecialchars($g['title']) ?><?php endif; ?>
                    <br><small><?= DateHelper::format($g['grade_date'], 'd/m/Y') ?> · <?= htmlspecialchars($g['author_name']) ?><?= $g['comment'] ? ' — ' . htmlspecialchars($g['comment']) : '' ?></small>
                </div>
                <?php if ($canWrite): ?><button class="btn-icon" aria-label="Supprimer la note" data-on-click="deleteGrade(<?= $g['id'] ?>)">🗑</button><?php endif; ?>
            </div>
            <?php endforeach; ?>
            <?php Ui::panelEnd(); ?>
        <?php endif; ?>
    <?php Ui::tabPanelEnd(); ?>

    <!-- Absences -->
    <?php Ui::tabPanelStart('absences'); ?>
        <?php Ui::panelStart('Absences', '', $canWrite ? '<button class="btn btn-primary" data-on-click="openModal(\'absence-modal\')">+ Ajouter une absence</button>' : ''); ?>
        <?php if (empty($absences)): ?>
            <?php Ui::emptyState('🚫', 'Aucune absence enregistrée', '', '', extraClass: 'empty-state-compact'); ?>
        <?php endif; ?>
        <?php foreach ($absences as $a): ?>
        <div class="member-item" data-absence-id="<?= $a['id'] ?>">
            <div class="member-info">
                <strong><?= DateHelper::format($a['absence_date'], 'd/m/Y') ?></strong>
                <?= $a['subject_name'] ? ' · ' . htmlspecialchars($a['subject_name']) : '' ?>
                <?= $a['duration'] ? ' · ' . htmlspecialchars($a['duration']) : '' ?>
                <span class="badge <?= $a['justified'] ? 'badge-ok' : '' ?>"><?= $a['justified'] ? '✅ Justifiée' : '⛔ Non justifiée' ?></span>
                <br><small><?= htmlspecialchars($a['reason'] ?: 'Motif non renseigné') ?> · <?= htmlspecialchars($a['author_name']) ?></small>
            </div>
            <?php if ($canWrite): ?>
            <button class="btn btn-secondary btn-sm" data-on-click="toggleAbsenceJustified(<?= $a['id'] ?>, <?= $a['justified'] ? 'false' : 'true' ?>)"><?= $a['justified'] ? 'Marquer non justifiée' : 'Marquer justifiée' ?></button>
            <button class="btn-icon" aria-label="Supprimer l'absence" data-on-click="deleteAbsence(<?= $a['id'] ?>)">🗑</button>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
        <?php Ui::panelEnd(); ?>
    <?php Ui::tabPanelEnd(); ?>

    <!-- Matières & profs -->
    <?php Ui::tabPanelStart('subjects'); ?>
        <?php Ui::panelStart('Matières & professeurs', 'Le sport/EPS est une matière comme les autres.', $canEdit ? '<button class="btn btn-primary" data-on-click="openModal(\'subject-modal\')">+ Ajouter une matière</button>' : ''); ?>
        <?php if (empty($subjects)): ?>
            <?php Ui::emptyState('🧑‍🏫', 'Aucune matière', '', '', extraClass: 'empty-state-compact'); ?>
        <?php endif; ?>
        <?php foreach ($subjects as $sub): ?>
        <div class="member-item" data-subject-id="<?= $sub['id'] ?>">
            <div class="member-info">
                <strong style="color:<?= htmlspecialchars($sub['color']) ?>"><?= htmlspecialchars($sub['name']) ?></strong>
                <small><?= $sub['teacher_name'] ? htmlspecialchars($sub['teacher_name']) : 'Professeur non renseigné' ?></small>
            </div>
            <?php if ($canEdit): ?><button class="btn-icon" aria-label="Supprimer la matière" data-on-click="deleteSubject(<?= $sub['id'] ?>)">🗑</button><?php endif; ?>
        </div>
        <?php endforeach; ?>
        <?php Ui::panelEnd(); ?>
    <?php Ui::tabPanelEnd(); ?>

    <!-- Activités -->
    <?php Ui::tabPanelStart('activities'); ?>
        <?php Ui::panelStart('Activités extra-scolaires', '', $canEdit ? '<button class="btn btn-primary" data-on-click="openModal(\'activity-modal\')">+ Ajouter une activité</button>' : ''); ?>
        <?php if (empty($activities)): ?>
            <?php Ui::emptyState('🏅', 'Aucune activité extra-scolaire', '', '', extraClass: 'empty-state-compact'); ?>
        <?php endif; ?>
        <?php foreach ($activities as $act): ?>
        <div class="member-item" data-activity-id="<?= $act['id'] ?>">
            <div class="member-info">
                <strong><?= htmlspecialchars($act['name']) ?></strong>
                <small>
                    <?= $act['schedule_info'] ? htmlspecialchars($act['schedule_info']) : '' ?>
                    <?= $act['location'] ? ' · ' . htmlspecialchars($act['location']) : '' ?>
                    <?= $act['contact_info'] ? ' · ' . htmlspecialchars($act['contact_info']) : '' ?>
                    <?= $act['notes'] ? '<br>' . nl2br(htmlspecialchars($act['notes'])) : '' ?>
                </small>
            </div>
            <?php if ($canEdit): ?><button class="btn-icon" aria-label="Supprimer l'activité" data-on-click="deleteActivity(<?= $act['id'] ?>)">🗑</button><?php endif; ?>
        </div>
        <?php endforeach; ?>
        <?php Ui::panelEnd(); ?>
    <?php Ui::tabPanelEnd(); ?>

    <!-- Documents -->
    <?php Ui::tabPanelStart('documents'); ?>
        <?php Ui::panelStart('Bulletins et documents', 'PDF, Word, Excel, images ou e-mail (.eml) — 20 Mo max.', $canWrite ? '<button class="btn btn-primary" data-on-click="openModal(\'schooldoc-modal\')">+ Ajouter un document</button>' : ''); ?>
        <?php if (empty($documents)): ?>
            <?php Ui::emptyState('📎', 'Aucun document', '', '', extraClass: 'empty-state-compact'); ?>
        <?php endif; ?>
        <?php foreach ($documents as $doc): ?>
        <div class="member-item" data-doc-id="<?= $doc['id'] ?>">
            <div class="member-info">
                <strong><?= $doc['doc_type'] === 'bulletin' ? '📘 ' : '' ?><?= htmlspecialchars($doc['title']) ?></strong>
                <small><?= htmlspecialchars($doc['file_original']) ?> · ajouté par <?= htmlspecialchars($doc['uploader_name']) ?> le <?= DateHelper::fromUtc($doc['uploaded_at'], 'd/m/Y à H:i') ?></small>
            </div>
            <a class="btn btn-secondary btn-sm" href="<?= BASE_URL ?>/school/students/<?= $selected['id'] ?>/documents/<?= $doc['id'] ?>" target="_blank">Télécharger</a>
            <?php if ($canWrite): ?><button class="btn-icon" aria-label="Supprimer le document" data-on-click="deleteSchoolDocument(<?= $doc['id'] ?>)">🗑</button><?php endif; ?>
        </div>
        <?php endforeach; ?>
        <?php if (!empty($linkedDocuments)): ?>
            <h4 class="u-mt-lg">Documents liés (module Documents)</h4>
            <?php foreach ($linkedDocuments as $ld): ?>
            <div class="member-item">
                <div class="member-info"><strong>📄 <?= htmlspecialchars($ld['title']) ?></strong></div>
                <a class="btn btn-secondary btn-sm" href="<?= BASE_URL ?>/documents/file/<?= $ld['id'] ?>" target="_blank">Voir</a>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
        <?php Ui::panelEnd(); ?>
    <?php Ui::tabPanelEnd(); ?>
<?php } Ui::pageEnd(); ?>

<!-- New/Edit Student Modal -->
<?php Ui::wizardStart('student-modal', 'Nouvel élève', 'saveStudent()', ['icon' => '🎓']); ?>
<input type="hidden" id="student-id">
<?php Ui::wizardStep('Quel élève ?', 'L\'enfant concerné.', 'Élève'); ?>
<div class="form-group" id="student-child-select-group">
                <label for="student-child-select">Enfant</label>
                <select id="student-child-select" data-on-change="onStudentChildSelect()" data-recap="Enfant" required>
                    <?php foreach ($familyChildren as $fc): ?>
                        <option value="<?= $fc['id'] ?>" data-color="<?= htmlspecialchars($fc['color']) ?>"><?= htmlspecialchars($fc['name']) ?></option>
                    <?php endforeach; ?>
                    <option value="__new__" selected>+ Nouvel enfant…</option>
                </select>
            </div>
<div class="form-group" id="student-name-group">
                <label for="student-name">Nom</label>
                <input type="text" id="student-name" data-recap="Nom" required>
            </div>
<?php Ui::wizardStep('Où étudie-t-il ?', 'École et classe.', 'École'); ?>
<div class="form-group flex-2">
                    <label for="student-school">École / établissement</label>
                    <input type="text" id="student-school" data-recap="École / établissement">
                </div>
<div class="form-group">
                    <label for="student-class">Classe</label>
                    <input type="text" id="student-class" placeholder="CM2, 6ème…" data-recap="Classe">
                </div>
<?php Ui::wizardStep('Une couleur ?', 'Pour le repérer.', 'Couleur'); ?>
<div class="form-group">
                    <label for="student-color">Couleur</label>
                    <input type="color" id="student-color" value="#7C5CFF" data-recap="Couleur">
                </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<?php if ($selected): ?>
<?php if (!$isCoparent && !empty($subjects)): ?>
<!-- Nouveau créneau -->
<?php Ui::wizardStart('slot-modal', 'Nouveau créneau', 'addTimetableSlot()', ['icon' => '📅', 'submitLabel' => 'Ajouter le créneau']); ?>
<?php Ui::wizardStep('Quel cours, quel jour ?', 'La matière et le jour de la semaine.', 'Cours'); ?>
    <div class="form-group"><label for="slot-subject">Matière</label><select id="slot-subject" data-recap="Matière"><?php foreach ($subjects as $sub): ?><option value="<?= $sub['id'] ?>"><?= htmlspecialchars($sub['name']) ?></option><?php endforeach; ?></select></div>
    <div class="form-group"><label for="slot-day">Jour</label><select id="slot-day" data-recap="Jour"><?php foreach ($dayNames as $n => $l): ?><option value="<?= $n ?>"><?= $l ?></option><?php endforeach; ?></select></div>
<?php Ui::wizardStep('À quelle heure ?', 'Début, fin et salle.', 'Horaires'); ?>
    <div class="form-group"><label for="slot-start">Début</label><input type="time" id="slot-start" data-recap="Début" required></div>
    <div class="form-group"><label for="slot-end">Fin</label><input type="time" id="slot-end" data-recap="Fin" required></div>
    <div class="form-group"><label for="slot-room">Salle</label><input type="text" id="slot-room" data-recap="Salle" placeholder="B12"></div>
<?php Ui::wizardStep('On vérifie ?', '', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<?php endif; ?>

<?php if (!$readOnly && !empty($subjects)): ?>
<!-- Nouvelle note -->
<?php Ui::wizardStart('grade-modal', 'Nouvelle note', 'addGrade()', ['icon' => '📊', 'submitLabel' => 'Ajouter la note']); ?>
<?php Ui::wizardStep('Dans quelle matière ?', 'Et l\'intitulé du contrôle.', 'Matière'); ?>
    <div class="form-group"><label for="grade-subject">Matière</label><select id="grade-subject" data-recap="Matière"><?php foreach ($subjects as $sub): ?><option value="<?= $sub['id'] ?>"><?= htmlspecialchars($sub['name']) ?></option><?php endforeach; ?></select></div>
    <div class="form-group"><label for="grade-title">Intitulé</label><input type="text" id="grade-title" data-recap="Intitulé" placeholder="Contrôle chapitre 3…"></div>
<?php Ui::wizardStep('Quelle note ?', 'La note, sur combien, et la date.', 'Note'); ?>
    <div class="form-group"><label for="grade-value">Note</label><input type="number" id="grade-value" data-recap="Note" step="0.5" inputmode="decimal" required placeholder="15"></div>
    <div class="form-group"><label for="grade-max">Sur</label><input type="number" id="grade-max" data-recap="Sur" step="0.5" value="20"></div>
    <div class="form-group"><label for="grade-date">Date</label><input type="date" id="grade-date" data-recap="Date" value="<?= date('Y-m-d') ?>"></div>
<?php Ui::wizardStep('Un commentaire ?', 'Optionnel : la remarque du professeur, par exemple.', 'Commentaire'); ?>
    <div class="form-group"><label for="grade-comment">Commentaire</label><input type="text" id="grade-comment" data-recap="Commentaire"></div>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<?php endif; ?>

<?php if (!$readOnly): ?>
<!-- Nouvelle absence -->
<?php Ui::wizardStart('absence-modal', 'Nouvelle absence', 'addAbsence()', ['icon' => '🚫', 'submitLabel' => 'Ajouter l\'absence']); ?>
<?php Ui::wizardStep('Quand, et pour quelle durée ?', 'La date, la matière (facultatif) et la durée.', 'Quand'); ?>
    <div class="form-group"><label for="absence-date">Date</label><input type="date" id="absence-date" data-recap="Date" value="<?= date('Y-m-d') ?>" required></div>
    <div class="form-group"><label for="absence-subject">Matière (facultatif)</label><select id="absence-subject" data-recap="Matière"><option value="">— Journée entière / non précisé —</option><?php foreach ($subjects as $sub): ?><option value="<?= $sub['id'] ?>"><?= htmlspecialchars($sub['name']) ?></option><?php endforeach; ?></select></div>
    <div class="form-group"><label for="absence-duration">Durée</label><input type="text" id="absence-duration" data-recap="Durée" placeholder="Journée, 2h…"></div>
<?php Ui::wizardStep('Pourquoi ?', 'Le motif, et si l\'absence est déjà justifiée.', 'Motif'); ?>
    <div class="form-group"><label for="absence-reason">Motif</label><input type="text" id="absence-reason" data-recap="Motif" placeholder="Rendez-vous médical…"></div>
    <div class="form-group"><label class="mod-check"><input type="checkbox" id="absence-justified" data-recap="Justifiée"><span>Justifiée d'emblée</span></label></div>
<?php Ui::wizardStep('On vérifie ?', '', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>

<!-- Nouveau document -->
<?php Ui::wizardStart('schooldoc-modal', 'Nouveau document', 'uploadSchoolDocument()', ['icon' => '📎', 'submitLabel' => 'Envoyer le document']); ?>
<?php Ui::wizardStep('De quel document s\'agit-il ?', 'Un titre et le type de document.', 'Document'); ?>
    <div class="form-group"><label for="doc-title">Titre</label><input type="text" id="doc-title" data-recap="Titre" required placeholder="Bulletin 1er trimestre…"></div>
    <div class="form-group"><label for="doc-type">Type</label><select id="doc-type" data-recap="Type"><option value="bulletin">📘 Bulletin</option><option value="other">📄 Autre document</option></select></div>
<?php Ui::wizardStep('Choisissez le fichier', 'PDF, Word, Excel, images ou e-mail (.eml) — 20 Mo max.', 'Fichier'); ?>
    <div class="form-group"><label for="doc-file">Fichier</label><input type="file" id="doc-file" data-recap="Fichier" required accept=".pdf,.doc,.docx,.xls,.xlsx,.eml,image/*"></div>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<?php endif; ?>

<?php if (!$isCoparent): ?>
<!-- Nouvelle matière -->
<?php Ui::wizardStart('subject-modal', 'Nouvelle matière', 'addSubject()', ['icon' => '🧑‍🏫', 'submitLabel' => 'Ajouter la matière']); ?>
<?php Ui::wizardStep('Quelle matière ?', 'Son nom et une couleur pour la repérer.', 'Matière'); ?>
    <div class="form-group"><label for="subject-name">Matière</label><input type="text" id="subject-name" data-recap="Matière" required placeholder="Mathématiques, EPS…"></div>
    <div class="form-group"><label for="subject-color">Couleur</label><input type="color" id="subject-color" data-recap="Couleur" value="#7C5CFF"></div>
<?php Ui::wizardStep('Qui l\'enseigne ?', 'Le nom du professeur, si vous le connaissez.', 'Professeur'); ?>
    <div class="form-group"><label for="subject-teacher">Professeur</label><input type="text" id="subject-teacher" data-recap="Professeur" placeholder="Mme Martin"></div>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>

<!-- Nouvelle activité -->
<?php Ui::wizardStart('activity-modal', 'Nouvelle activité', 'addActivity()', ['icon' => '🏅', 'submitLabel' => 'Ajouter l\'activité']); ?>
<?php Ui::wizardStep('Quelle activité ?', 'Son nom et ses horaires.', 'Activité'); ?>
    <div class="form-group"><label for="activity-name">Nom de l'activité</label><input type="text" id="activity-name" data-recap="Activité" required placeholder="Football, Piano…"></div>
    <div class="form-group"><label for="activity-schedule">Horaires</label><input type="text" id="activity-schedule" data-recap="Horaires" placeholder="Mercredi 17h–18h"></div>
<?php Ui::wizardStep('Où, et qui contacter ?', 'Le lieu et la personne à joindre.', 'Lieu'); ?>
    <div class="form-group"><label for="activity-location">Lieu</label><input type="text" id="activity-location" data-recap="Lieu"></div>
    <div class="form-group"><label for="activity-contact">Contact</label><input type="text" id="activity-contact" data-recap="Contact" placeholder="Nom, téléphone…"></div>
<?php Ui::wizardStep('Autre chose ?', 'Notes, puis on vérifie.', 'Notes'); ?>
    <div class="form-group"><label for="activity-notes">Notes</label><textarea id="activity-notes" rows="3" data-recap="Notes"></textarea></div>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<?php endif; ?>
<?php endif; ?>

<?php if (!$isCoparent && $selected): ?>
<!-- Liens (compte membre, co-parent, liste de tâches, documents) -->
<div class="modal-overlay" id="links-modal" style="display:none">
    <div class="modal">
        <div class="modal-header">
            <h3>Liens de l'élève</h3>
            <button data-on-click="closeModal('links-modal')">✕</button>
        </div>
        <div class="modal-body">
            <div class="form-group">
                <label>Compte membre lié</label>
                <select id="link-user">
                    <option value="">— Aucun —</option>
                    <?php foreach ($familyMembers as $m): ?>
                        <option value="<?= $m['id'] ?>" <?= (int)($selected['linked_user_id'] ?? 0) === (int)$m['id'] ? 'selected' : '' ?>><?= htmlspecialchars($m['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <small class="u-muted">Le compte lié garde tous ses droits normaux, avec en plus ses notes/absences/bulletins en lecture seule.</small>
            </div>
            <div class="form-group">
                <label><input type="checkbox" id="link-is-coparent" data-on-change="toggleCoparentSelect()" <?= !empty($selected['linked_coparent_id']) ? 'checked' : '' ?>> Co-parent</label>
                <select id="link-coparent" style="<?= empty($selected['linked_coparent_id']) ? 'display:none' : '' ?>">
                    <option value="">— Choisir un compte co-parent —</option>
                    <?php foreach ($familyCoparents as $c): ?>
                        <option value="<?= $c['id'] ?>" <?= (int)($selected['linked_coparent_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <small class="u-muted">Le co-parent lié ne verra que cette fiche, en lecture seule.</small>
            </div>
            <div class="form-group">
                <label>Liste de tâches/courses liée</label>
                <select id="link-tasklist">
                    <option value="">— Aucune —</option>
                    <?php foreach ($familyTaskLists as $tl): ?>
                        <option value="<?= $tl['id'] ?>" <?= (int)($selected['linked_task_list_id'] ?? 0) === (int)$tl['id'] ? 'selected' : '' ?>><?= htmlspecialchars($tl['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Documents liés (module Documents)</label>
                <div style="max-height:180px;overflow-y:auto;border:1px solid var(--border);border-radius:6px;padding:.5rem">
                    <?php $linkedIds = array_column($linkedDocuments, 'id'); ?>
                    <?php if (empty($familyDocuments)): ?>
                        <p style="color:var(--text-muted);font-size:.85rem;margin:0">Aucun document dans le module Documents.</p>
                    <?php endif; ?>
                    <?php foreach ($familyDocuments as $doc): ?>
                        <label style="display:block;font-weight:normal;margin-bottom:.3rem">
                            <input type="checkbox" class="link-doc-cb" value="<?= $doc['id'] ?>" <?= in_array($doc['id'], $linkedIds) ? 'checked' : '' ?>>
                            <?= htmlspecialchars($doc['title']) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" data-on-click="closeModal('links-modal')">Annuler</button>
            <button class="btn btn-primary" data-on-click="saveLinks()">Enregistrer</button>
        </div>
    </div>
</div>
<?php endif; ?>

<script nonce="<?= \App\Core\Csp::nonce() ?>">
const STUDENT_ID = <?= json_encode($selected['id'] ?? null) ?>;
const SELECTED_STUDENT = <?= json_encode($selected) ?>;
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
