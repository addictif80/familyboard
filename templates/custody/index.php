<?php
$pageTitle = 'Garde alternée';
$extraJs = ['wizard.js', 'custody.js'];
ob_start();

use App\Core\Ui;
?>
<div class="custody-container">
    <?php Ui::pageHead('Garde alternée', '👶', 'Le planning de chaque enfant, les exceptions et les vacances'); ?>
    <div class="custody-toolbar">
        <div class="schedule-list">
            <?php foreach ($schedules as $schedule): ?>
                <span class="schedule-chip" style="background:<?= htmlspecialchars($schedule['color']) ?>20;border-color:<?= htmlspecialchars($schedule['color']) ?>">
                    👶 <?= htmlspecialchars($schedule['child_name']) ?>
                    <?php if ($schedule['recurrence_type'] !== 'none'): ?>
                        <span class="recurrence-badge" title="Périodicité active">🔄</span>
                    <?php endif; ?>
                    <button data-on-click="openEditScheduleModal(<?= htmlspecialchars(json_encode($schedule)) ?>)" class="btn-chip">✏️</button>
                    <button data-on-click="openVacationModal(<?= (int)$schedule['id'] ?>, <?= htmlspecialchars(json_encode($schedule['child_name'])) ?>)" class="btn-chip" title="Périodes de vacances">🏖️</button>
                    <?php if ($user['role'] === 'admin'): ?>
                    <button data-on-click="openInviteCoparentModal(<?= (int)$schedule['id'] ?>)" class="btn-chip" title="Inviter un co-parent">🔒</button>
                    <button data-on-click="openManageAccessModal(<?= (int)$schedule['id'] ?>, <?= htmlspecialchars(json_encode($schedule['child_name'])) ?>)" class="btn-chip" title="Gérer les accès co-parent">👥</button>
                    <?php endif; ?>
                    <?php if ($additionsEnabled && !empty($coparentsBySchedule[$schedule['id']])): ?>
                        <?php $cp = $coparentsBySchedule[$schedule['id']][0]; ?>
                        <a class="btn-chip" title="Partager une dépense avec <?= htmlspecialchars($cp['name']) ?>"
                           href="<?= BASE_URL ?>/additions?share_with=<?= (int)$cp['id'] ?>&share_label=<?= urlencode($schedule['child_name']) ?>">💰</a>
                    <?php endif; ?>
                    <button data-on-click="openActivityLogModal(<?= (int)$schedule['id'] ?>, <?= htmlspecialchars(json_encode($schedule['child_name'])) ?>)" class="btn-chip" title="Journal d'activité">📜</button>
                    <button data-on-click="deleteSchedule(<?= $schedule['id'] ?>)" class="btn-chip">✕</button>
                </span>
            <?php endforeach; ?>
        </div>
        <div class="custody-actions">
            <button class="btn btn-secondary btn-sm" data-on-click="openScheduleModal()">+ Enfant</button>
            <button class="btn btn-secondary btn-sm" data-on-click="openProposalModal()">📅 Proposition de garde</button>
            <button class="btn btn-primary btn-sm" data-on-click="openCustodyEventModal()">+ Exception de garde</button>
        </div>
    </div>

    <?php if (!empty($handoffChecklists)): ?>
    <?php $scheduleById = array_column($schedules, null, 'id'); ?>
    <div class="card settings-section u-mb-md" id="custody-checklist-card">
        <h3>📋 À ne pas oublier — transfert du jour</h3>
        <?php foreach ($handoffChecklists as $scheduleId => $checklistItems): ?>
        <?php $sched = $scheduleById[$scheduleId] ?? null; if (!$sched) continue; ?>
        <div class="u-mb-md">
            <div style="font-weight:600;margin-bottom:.4rem">👶 <?= htmlspecialchars($sched['child_name']) ?></div>
            <?php if (empty($checklistItems)): ?>
                <p class="u-muted-sm">Aucun élément de checklist défini.</p>
            <?php else: ?>
            <div class="custody-checklist-items">
                <?php foreach ($checklistItems as $ci): ?>
                <label class="custody-checklist-item">
                    <input type="checkbox" <?= $ci['checked'] ? 'checked' : '' ?>
                           data-on-change="toggleCustodyChecklistItem(<?= (int)$ci['id'] ?>, this.checked)">
                    <span><?= htmlspecialchars($ci['label']) ?></span>
                    <button type="button" class="btn-chip" title="Supprimer ce modèle" data-on-click="deleteCustodyChecklistItem(<?= (int)$ci['id'] ?>)">✕</button>
                </label>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
        <div style="display:flex;gap:.4rem;margin-top:.5rem">
            <input type="text" id="custody-checklist-new-label" placeholder="Ex : Cartable, doudou, médicaments…" class="u-flex-1">
            <select id="custody-checklist-new-schedule">
                <option value="">Tous les enfants</option>
                <?php foreach ($schedules as $s): ?>
                <option value="<?= (int)$s['id'] ?>"><?= htmlspecialchars($s['child_name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-secondary btn-sm" data-on-click="addCustodyChecklistItem()">+ Ajouter</button>
        </div>
    </div>
    <?php endif; ?>

    <div id="custody-calendar"></div>
    <div id="custody-mobile-agenda" class="cal-agenda" style="display:none"></div>

    <!-- Legend -->
    <div class="custody-legend">
        <?php foreach ($members as $m): ?>
            <span class="legend-item">
                <span class="legend-dot" style="background:<?= htmlspecialchars($m['color']) ?>"></span>
                <?= htmlspecialchars($m['name']) ?>
            </span>
        <?php endforeach; ?>
        <span class="legend-item">
            <span class="legend-dot" style="background:#ccc;border:2px dashed #999"></span>
            Événement récurrent
        </span>
    </div>
</div>

<!-- Schedule Modal -->
<?php Ui::wizardStart('schedule-modal', 'Ajouter un enfant', 'saveSchedule()', ['icon' => '👶']); ?>
<input type="hidden" id="schedule-id">
<?php Ui::wizardStep('Quel enfant ?', 'Choisissez l\'enfant et une couleur.', 'Enfant'); ?>
<div class="form-group" id="schedule-child-select-group">
                <label for="schedule-child-select">Enfant</label>
                <select id="schedule-child-select" data-on-change="onScheduleChildSelect()" data-recap="Enfant">
                    <?php foreach ($familyChildren as $fc): ?>
                        <option value="<?= $fc['id'] ?>" data-color="<?= htmlspecialchars($fc['color']) ?>"><?= htmlspecialchars($fc['name']) ?></option>
                    <?php endforeach; ?>
                    <option value="__new__" selected>+ Nouvel enfant…</option>
                </select>
            </div>
<div class="form-group flex-2" id="schedule-child-name-group">
                    <label for="schedule-child-name">Prénom de l'enfant</label>
                    <input type="text" id="schedule-child-name" placeholder="Emma, Lucas…" data-recap="Prénom de l&#x27;enfant">
                </div>
<div class="form-group">
                    <label for="schedule-color">Couleur</label>
                    <input type="color" id="schedule-color" value="#E67E22" data-recap="Couleur">
                </div>
<?php Ui::wizardStep('Quelle alternance ?', 'Le rythme de passage, avec l\'heure.', 'Rythme'); ?>
<hr class="divider">
<p class="section-label">Périodicité automatique</p>
<div class="form-group">
                <label for="schedule-recurrence-type">Type de récurrence</label>
                <select id="schedule-recurrence-type" data-on-change="toggleRecurrenceFields(this.value)" data-recap="Type de récurrence">
                    <option value="none">Aucune (saisie manuelle)</option>
                    <option value="every_other_day">1 jour sur 2</option>
                    <option value="every_other_week">1 semaine sur 2</option>
                    <option value="every_2weeks">2 semaines sur 2</option>
                    <option value="every_month">1 mois sur 2</option>
                    <optgroup label="Weekends uniquement">
                        <option value="weekends_every_2">1 weekend sur 2 (sam-dim alternés)</option>
                        <option value="weekends_every_2_plus_weekday">1 weekend sur 2 + 1 jour fixe en semaine</option>
                        <option value="weekends_monthly">1 weekend par mois (1er sam du mois)</option>
                    </optgroup>
                </select>
            </div>
<div class="form-group">
                <label for="schedule-handover-time">Heure de passage</label>
                <input type="time" id="schedule-handover-time" value="18:00" data-recap="Heure de passage">
                <small class="field-hint">L'heure à laquelle la garde bascule d'un parent à l'autre (ex. 18h) — s'applique à tous les passages de ce planning, week-ends comme semaine. Un week-end "1 sur 2" commence ainsi vendredi à cette heure et se termine lundi à cette heure, pas à minuit.</small>
            </div>
<div id="recurrence-fields" style="display:none">
                <div class="form-group">
                    <label>Date de début de la périodicité</label>
                    <input type="date" id="schedule-recurrence-start">
                    <small class="field-hint" id="recurrence-start-hint">Premier jour où le parent 1 prend la garde (pour weekends : choisir un samedi)</small>
                </div>
                <div class="form-group" id="schedule-handover-group">
                    <label>Jour de passation</label>
                    <select id="schedule-handover-weekday">
                        <option value="">Jour de recurrence_start (par défaut)</option>
                        <option value="1">Lundi</option>
                        <option value="2">Mardi</option>
                        <option value="3">Mercredi</option>
                        <option value="4">Jeudi</option>
                        <option value="5">Vendredi</option>
                        <option value="6">Samedi</option>
                        <option value="7">Dimanche</option>
                    </select>
                    <small class="field-hint">Le jour de la semaine où la garde bascule d'un parent à l'autre.</small>
                </div>
                <div class="form-group" id="schedule-extra-weekday-group" style="display:none">
                    <label>Jour supplémentaire chez l'autre parent</label>
                    <select id="schedule-extra-weekday">
                        <option value="">— Choisir —</option>
                        <option value="1">Lundi</option>
                        <option value="2">Mardi</option>
                        <option value="3">Mercredi</option>
                        <option value="4">Jeudi</option>
                        <option value="5">Vendredi</option>
                    </select>
                    <small class="field-hint">Chaque semaine, le parent qui n'a pas le weekend récupère l'enfant ce jour-là (ex : le mercredi).</small>
                </div>

                <!-- Parent 1 -->
                <div class="parent-block">
                    <div class="parent-block-header">
                        <strong>Parent 1</strong> <small>(commence en premier)</small>
                        <select class="fill-from-member btn-text" data-on-change="fillParentFromMember(1, this)" title="Remplir depuis un membre">
                            <option value="">Remplir depuis un membre…</option>
                            <?php foreach ($members as $m): ?>
                                <option value="<?= $m['id'] ?>" data-name="<?= htmlspecialchars($m['name']) ?>" data-color="<?= htmlspecialchars($m['color']) ?>"><?= htmlspecialchars($m['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-row">
                        <div class="form-group flex-2">
                            <label>Nom</label>
                            <input type="text" id="schedule-parent1-label" placeholder="Ex: Marie, Papa…">
                        </div>
                        <div class="form-group">
                            <label>Couleur</label>
                            <input type="color" id="schedule-parent1-color" value="#4A90D9">
                        </div>
                    </div>
                    <input type="hidden" id="schedule-parent1-id">
                </div>

                <!-- Parent 2 -->
                <div class="parent-block">
                    <div class="parent-block-header">
                        <strong>Parent 2</strong>
                        <select class="fill-from-member btn-text" data-on-change="fillParentFromMember(2, this)" title="Remplir depuis un membre">
                            <option value="">Remplir depuis un membre…</option>
                            <?php foreach ($members as $m): ?>
                                <option value="<?= $m['id'] ?>" data-name="<?= htmlspecialchars($m['name']) ?>" data-color="<?= htmlspecialchars($m['color']) ?>"><?= htmlspecialchars($m['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-row">
                        <div class="form-group flex-2">
                            <label>Nom</label>
                            <input type="text" id="schedule-parent2-label" placeholder="Ex: Jean, Maman…">
                        </div>
                        <div class="form-group">
                            <label>Couleur</label>
                            <input type="color" id="schedule-parent2-color" value="#E74C3C">
                        </div>
                    </div>
                    <input type="hidden" id="schedule-parent2-id">
                </div>

                <div class="recurrence-info">
                    💡 Les périodes récurrentes s'affichent automatiquement. Utilisez <strong>"+ Exception de garde"</strong> pour modifier une période spécifique (vacances, échange ponctuel…).
                </div>
            </div>
<?php Ui::wizardStep('Une note ?', 'Optionnel.', 'Notes'); ?>
<div class="form-group u-mt-md">
                <label for="schedule-notes">Notes</label>
                <textarea id="schedule-notes" rows="2" data-recap="Notes"></textarea>
            </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<!-- Custody Event Modal (exceptions / manual) -->
<?php Ui::wizardStart('custody-event-modal', 'Exception / période manuelle', 'saveCustodyEvent()', ['icon' => '📅']); ?>
<input type="hidden" id="custody-event-id">
<?php Ui::wizardStep('Pour quel enfant, chez qui ?', '', 'Garde'); ?>
<div class="form-group">
                <label for="custody-schedule-id">Enfant</label>
                <select id="custody-schedule-id" data-recap="Enfant">
                    <option value="">— Choisir un enfant —</option>
                    <?php foreach ($schedules as $s): ?>
                        <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['child_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
<div class="form-group">
                <label for="custody-parent">Parent gardien</label>
                <select id="custody-parent" data-recap="Parent gardien">
                    <?php foreach ($members as $m): ?>
                        <option value="<?= $m['id'] ?>" style="color:<?= htmlspecialchars($m['color']) ?>"><?= htmlspecialchars($m['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
<?php Ui::wizardStep('Quand arrive-t-il ?', 'Date et heure d\'arrivée.', 'Arrivée'); ?>
<div class="form-group">
                    <label for="custody-start">Date d'arrivée</label>
                    <input type="date" id="custody-start" data-recap="Date d&#x27;arrivée">
                </div>
<div class="form-group">
                    <label for="custody-arrival-time">Heure d'arrivée</label>
                    <input type="time" id="custody-arrival-time" data-recap="Heure d&#x27;arrivée">
                </div>
<?php Ui::wizardStep('Quand repart-il ?', 'Date et heure de départ.', 'Départ'); ?>
<div class="form-group">
                    <label for="custody-end">Date de départ</label>
                    <input type="date" id="custody-end" data-recap="Date de départ">
                </div>
<div class="form-group">
                    <label for="custody-departure-time">Heure de départ</label>
                    <input type="time" id="custody-departure-time" data-recap="Heure de départ">
                </div>
<?php Ui::wizardStep('Une note ?', 'Optionnel.', 'Notes'); ?>
<div class="form-group">
                <label for="custody-notes">Notes</label>
                <textarea id="custody-notes" rows="2" placeholder="Vacances, échange de week-end…" data-recap="Notes"></textarea>
            </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php /* Suppression d'une exception existante : bouton affiché par openCustodyEventModal() en modification (il avait disparu avec l'assistant de saisie et faisait échouer l'ouverture du formulaire). */ ?>
<div class="u-mt-lg"><button type="button" class="btn btn-danger" id="custody-event-delete-btn" style="display:none" data-on-click="deleteCustodyEvent()">Supprimer cette période</button></div>
<?php Ui::wizardEnd(); ?>
<!-- Proposal Modal -->
<div class="modal-overlay" id="proposal-modal" style="display:none">
    <div class="modal modal-xl">
        <div class="modal-header">
            <h3>📅 Proposition de garde</h3>
            <button data-on-click="closeModal('proposal-modal')">✕</button>
        </div>
        <div class="modal-body">
            <!-- Setup bar -->
            <div class="proposal-setup">
                <div class="form-group">
                    <label>Enfant</label>
                    <select id="proposal-schedule-id" data-on-change="proposalUpdateParentInfo()">
                        <option value="">— Choisir —</option>
                        <?php foreach ($schedules as $s): ?>
                            <option value="<?= $s['id'] ?>"
                                data-p1-label="<?= htmlspecialchars($s['recurrence_parent1_label'] ?? '') ?>"
                                data-p1-color="<?= htmlspecialchars($s['recurrence_parent1_color'] ?? '#4A90D9') ?>"
                                data-p1-id="<?= (int)($s['recurrence_parent1_id'] ?? 0) ?>"
                                data-p2-label="<?= htmlspecialchars($s['recurrence_parent2_label'] ?? '') ?>"
                                data-p2-color="<?= htmlspecialchars($s['recurrence_parent2_color'] ?? '#E74C3C') ?>"
                                data-p2-id="<?= (int)($s['recurrence_parent2_id'] ?? 0) ?>"
                            ><?= htmlspecialchars($s['child_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Du</label>
                    <input type="date" id="proposal-start">
                </div>
                <div class="form-group">
                    <label>Au</label>
                    <input type="date" id="proposal-end">
                </div>
                <button class="btn btn-primary btn-sm" data-on-click="generateProposal()">Générer</button>
            </div>

            <!-- Parent legend + counters -->
            <div id="proposal-legend" style="display:none" class="proposal-legend">
                <div class="proposal-legend-item" id="proposal-p1-legend">
                    <span class="legend-dot" id="proposal-p1-dot"></span>
                    <span id="proposal-p1-name">Parent 1</span>
                    <strong id="proposal-p1-count">0 j</strong>
                    <button class="btn btn-xs" data-on-click="proposalFillWeekdays(1)" title="Attribuer tous les jours de semaine">Semaine</button>
                    <button class="btn btn-xs" data-on-click="proposalFillWeekends(1)" title="Attribuer tous les weekends">Weekend</button>
                    <button class="btn btn-xs" data-on-click="proposalFillAll(1)" title="Tout attribuer">Tout</button>
                </div>
                <div class="proposal-legend-item" id="proposal-p2-legend">
                    <span class="legend-dot" id="proposal-p2-dot"></span>
                    <span id="proposal-p2-name">Parent 2</span>
                    <strong id="proposal-p2-count">0 j</strong>
                    <button class="btn btn-xs" data-on-click="proposalFillWeekdays(2)" title="Attribuer tous les jours de semaine">Semaine</button>
                    <button class="btn btn-xs" data-on-click="proposalFillWeekends(2)" title="Attribuer tous les weekends">Weekend</button>
                    <button class="btn btn-xs" data-on-click="proposalFillAll(2)" title="Tout attribuer">Tout</button>
                </div>
                <button class="btn btn-xs btn-secondary" data-on-click="proposalClearAll()" title="Effacer toutes les attributions">Effacer tout</button>
            </div>

            <!-- Calendar grid -->
            <div id="proposal-calendar" class="proposal-calendar"></div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" data-on-click="closeModal('proposal-modal')">Fermer</button>
            <button class="btn btn-secondary" id="proposal-export-btn" style="display:none" data-on-click="exportProposalAsImage()">📷 Exporter en image</button>
            <button class="btn btn-primary" id="proposal-apply-btn" style="display:none" data-on-click="applyProposal()">✅ Appliquer au calendrier</button>
        </div>
    </div>
</div>

<!-- Vacation periods modal -->
<?php Ui::wizardStart('vacation-modal', 'Périodes de vacances', 'saveVacationPeriod()', ['icon' => '🏖️']); ?>
<input type="hidden" id="vacation-schedule-id">
<input type="hidden" id="vacation-id">
<?php Ui::wizardStep('Quelle période de vacances ?', 'Un libellé et les dates.', 'Période'); ?>
<div id="vacation-list" class="u-mb-md"></div>
<hr class="divider">
<p class="section-label">Ajouter une période</p>
<div class="form-group">
                <label for="vacation-label">Libellé</label>
                <input type="text" id="vacation-label" placeholder="Grandes vacances 2026…" data-recap="Libellé">
            </div>
<div class="form-group">
                    <label for="vacation-start">Du</label>
                    <input type="date" id="vacation-start" data-recap="Du">
                </div>
<div class="form-group">
                    <label for="vacation-end">Au</label>
                    <input type="date" id="vacation-end" data-recap="Au">
                </div>
<?php Ui::wizardStep('Comment la répartir ?', 'Répartition et premier parent.', 'Répartition'); ?>
<div class="form-group">
                <label for="vacation-distribution">Répartition</label>
                <select id="vacation-distribution" data-recap="Répartition">
                    <option value="1week_2">1 semaine sur 2</option>
                    <option value="2weeks_4">2 semaines sur 4</option>
                    <option value="odd_even_weeks">Semaines paires / impaires</option>
                </select>
            </div>
<div class="form-group">
                <label for="vacation-starting-parent">Commence chez</label>
                <select id="vacation-starting-parent" data-recap="Commence chez">
                    <option value="1">Parent 1</option>
                    <option value="2">Parent 2</option>
                </select>
            </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<!-- Invite co-parent modal -->
<?php Ui::wizardStart('invite-coparent-modal', 'Inviter un co-parent 🔒', 'sendCoparentInvite()', []); ?>
<?php Ui::wizardStep('Qui inviter ?', 'L\'e-mail du co-parent et les enfants concernés.', 'Invitation'); ?>
<p style="font-size:.85rem;color:var(--text-muted);margin-bottom:1rem">
                Cette personne pourra se connecter avec un accès limité au calendrier de garde, aux
                propositions de garde, au journal parental et aux documents/évènements des enfants
                sélectionnés — pas au reste de vos données familiales.
            </p>
<div class="form-group">
                <label for="invite-coparent-email">Email</label>
                <input type="email" id="invite-coparent-email" placeholder="autre-parent@email.fr" data-recap="Email">
            </div>
<div class="form-group">
                <label>Enfants concernés</label>
                <div id="invite-coparent-children"></div>
            </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<!-- Manage co-parent access modal -->
<div class="modal-overlay" id="manage-access-modal" style="display:none">
    <div class="modal">
        <div class="modal-header">
            <h3 id="manage-access-title">Accès co-parent 👥</h3>
            <button data-on-click="closeModal('manage-access-modal')">✕</button>
        </div>
        <div class="modal-body">
            <p style="font-size:.85rem;color:var(--text-muted);margin-bottom:1rem">
                Révoquer un accès ne supprime pas le compte — il ne s'applique qu'à cet enfant,
                sans toucher aux autres plannings auxquels ce même compte aurait par ailleurs accès
                (utile pour retirer un accès de test laissé en place après la mise en place d'un
                accès réel).
            </p>
            <div id="manage-access-list"></div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" data-on-click="closeModal('manage-access-modal')">Fermer</button>
        </div>
    </div>
</div>

<!-- Activity log modal -->
<div class="modal-overlay" id="activity-log-modal" style="display:none">
    <div class="modal modal-lg">
        <div class="modal-header">
            <h3 id="activity-log-title">Journal d'activité</h3>
            <button data-on-click="closeModal('activity-log-modal')">✕</button>
        </div>
        <div class="modal-body">
            <div id="activity-log-content"><div class="skel skel-text" aria-hidden="true" style="width:90%"></div><div class="skel skel-text" aria-hidden="true" style="width:75%"></div><div class="skel skel-text" aria-hidden="true" style="width:60%"></div></div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" data-on-click="closeModal('activity-log-modal')">Fermer</button>
        </div>
    </div>
</div>

<style>
.modal-xl { max-width: 900px; width: 96vw; }
.proposal-setup { display: flex; gap: .75rem; align-items: flex-end; flex-wrap: wrap; margin-bottom: 1rem; }
.proposal-setup .form-group { margin-bottom: 0; }
.proposal-legend { display: flex; gap: 1rem; align-items: center; flex-wrap: wrap; padding: .6rem .9rem; background: var(--bg); border-radius: 8px; margin-bottom: .75rem; }
.proposal-legend-item { display: flex; align-items: center; gap: .4rem; font-size: .85rem; }
.proposal-calendar { display: flex; flex-direction: column; gap: .5rem; max-height: 55vh; overflow-y: auto; padding-right: 4px; }
.proposal-month { }
.proposal-month-title { font-weight: 600; font-size: .85rem; margin-bottom: .3rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: .05em; }
.proposal-week { display: grid; grid-template-columns: repeat(7, 1fr); gap: 3px; margin-bottom: 3px; }
.proposal-day {
    aspect-ratio: 1;
    border-radius: 6px;
    border: 2px solid transparent;
    display: flex; flex-direction: column; align-items: center; justify-content: center;
    cursor: pointer; font-size: .75rem; font-weight: 500;
    transition: transform .18s cubic-bezier(.3,1.5,.5,1), box-shadow .15s;
    min-height: 36px;
    user-select: none;
}
.proposal-day:hover { transform: scale(1.1); box-shadow: var(--shadow-lg); }
.proposal-day.pd-empty { visibility: hidden; pointer-events: none; }
.proposal-day.pd-other-month { opacity: .35; }
.proposal-day.pd-weekend { background: var(--bg); }
.proposal-day.pd-p1 { color: white !important; }
.proposal-day.pd-p2 { color: white !important; }
.proposal-day .pd-num { font-size: .75rem; }
.proposal-day .pd-initial { font-size: .65rem; font-weight: 700; margin-top: 1px; opacity: .9; }
.btn-xs { font-size: .7rem; padding: .15rem .45rem; border-radius: 5px; border: 1px solid var(--border); background: var(--card-bg); cursor: pointer; white-space: nowrap; }
.btn-xs:hover { background: var(--bg); }
.recurrence-info { background: var(--info-bg); border: 1px solid color-mix(in srgb, var(--info) 35%, transparent); border-radius: 8px; padding: .65rem .9rem; font-size: .8rem; color: var(--info-text); margin-top: .5rem; }
.field-hint { font-size: .75rem; color: var(--text-muted); margin-top: .2rem; display:block; }
.recurrence-badge { font-size: .8rem; }
.parent-block { background: var(--bg); border-radius: 8px; padding: .75rem; margin-bottom: .75rem; }
.parent-block-header { display: flex; align-items: center; gap: .75rem; margin-bottom: .5rem; font-size: .85rem; }
.parent-block-header small { color: var(--text-muted); flex:1; }
.fill-from-member { font-size: .75rem; border: 1px solid var(--border); border-radius: 6px; padding: .2rem .4rem; background: white; cursor: pointer; }
.activity-log-list { display: flex; flex-direction: column; gap: .5rem; max-height: 55vh; overflow-y: auto; }
.activity-log-item { padding: .55rem .75rem; border-radius: 8px; background: var(--bg); font-size: .85rem; }
.activity-log-meta { display: flex; justify-content: space-between; gap: .5rem; font-size: .72rem; color: var(--text-muted); margin-top: .2rem; flex-wrap: wrap; }
.activity-log-user { font-weight: 600; }
</style>

<script nonce="<?= \App\Core\Csp::nonce() ?>">
const SCHEDULES = <?= json_encode($schedules) ?>;

function toggleRecurrenceFields(value) {
    document.getElementById('recurrence-fields').style.display = value === 'none' ? 'none' : 'block';
    const handoverApplicable = ['every_other_week', 'every_2weeks', 'every_month'].includes(value);
    document.getElementById('schedule-handover-group').style.display = handoverApplicable ? '' : 'none';
    document.getElementById('schedule-extra-weekday-group').style.display = value === 'weekends_every_2_plus_weekday' ? '' : 'none';
}
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
