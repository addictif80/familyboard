<?php
$pageTitle = 'Calendrier';
$extraJs = ['wizard.js', 'calendar.js'];
ob_start();

use App\Core\Ui;
?>
<div class="calendar-container">
    <div id="share-invitations-panel"></div>
    <div class="calendar-toolbar">
        <div class="calendar-filters">
            <?php foreach ($members as $member): ?>
                <label class="member-filter" style="--color:<?= htmlspecialchars($member['color']) ?>">
                    <input type="checkbox" checked data-member="<?= $member['id'] ?>" data-on-change="filterCalendar()">
                    <?= htmlspecialchars($member['name']) ?>
                </label>
            <?php endforeach; ?>
        </div>
        <div class="calendar-actions">
            <?php if (!empty($custodySchedules)): ?>
            <label class="member-filter" data-tone="orange">
                <input type="checkbox" id="custody-toggle" data-on-change="loadEvents()">
                👶 Garde alternée
            </label>
            <?php endif; ?>
            <?php if (!empty($hasProjects)): ?>
            <label class="member-filter" data-tone="green">
                <input type="checkbox" id="projects-toggle" data-on-change="loadEvents()">
                📋 Projets
            </label>
            <?php endif; ?>
            <label class="member-filter" data-tone="blue">
                <input type="checkbox" id="vacations-toggle" checked data-on-change="loadEvents()">
                🏖 Congés
            </label>
            <?php if (!empty($schoolZone)): ?>
            <label class="member-filter" data-tone="violet">
                <input type="checkbox" id="school-toggle" checked data-on-change="loadEvents()">
                🎓 Vacances scolaires
            </label>
            <?php endif; ?>
            <a class="btn btn-secondary btn-sm" href="<?= BASE_URL ?>/leave?new=1">
                + Congé
            </a>
            <button class="btn btn-secondary btn-sm" data-on-click="openCalDAVModal()">
                🔗 CalDAV
            </button>
            <button class="btn btn-primary btn-sm" data-quick-add data-on-click="openEventModal()">
                + Événement
            </button>
        </div>
    </div>

    <div id="calendar"></div>
    <div id="cal-mobile-agenda" class="cal-agenda" style="display:none"></div>

    <?php if (!empty($caldavSources)): ?>
    <div class="caldav-list card u-mt-lg">
        <h4>Calendriers CalDAV</h4>
        <?php foreach ($caldavSources as $source): ?>
            <div class="caldav-item">
                <span class="caldav-dot" style="background:<?= htmlspecialchars($source['color']) ?>"></span>
                <span><?= htmlspecialchars($source['name']) ?></span>
                <small><?= htmlspecialchars($source['user_name']) ?></small>
                <?php if ($source['last_sync']): ?>
                    <small>Sync: <?= \App\Core\DateHelper::fromUtc($source['last_sync'], 'd/m H:i') ?></small>
                <?php endif; ?>
                <button class="btn-icon-sm" data-on-click="syncCalDAV(<?= $source['id'] ?>, this)">🔄</button>
                <button class="btn-icon-sm" data-on-click="deleteCalDAV(<?= $source['id'] ?>)">🗑</button>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<!-- Event Modal -->
<?php Ui::wizardStart('event-modal', 'Nouvel événement', 'saveEvent()', ['icon' => '📅']); ?>
<input type="hidden" id="event-id">
<?php Ui::wizardStep('Quel événement ?', 'Un titre et, si besoin, une description.', 'Événement'); ?>
<div id="event-share-status" class="share-status" style="display:none"></div>
<div class="form-group">
                <label for="event-title">Titre *</label>
                <input type="text" id="event-title" required placeholder="Anniversaire, réunion…" data-recap="Titre">
            </div>
<div class="form-group">
                <label for="event-desc">Description</label>
                <textarea id="event-desc" rows="2" data-recap="Description"></textarea>
            </div>
<?php Ui::wizardStep('Quand ?', 'Début, fin, ou toute la journée.', 'Dates'); ?>
<div class="form-group">
                    <label for="event-start">Début *</label>
                    <input type="datetime-local" id="event-start" data-recap="Début" required>
                </div>
<div class="form-group">
                    <label for="event-end">Fin *</label>
                    <input type="datetime-local" id="event-end" data-recap="Fin" required>
                </div>
<div class="form-group">
                    <label>
                        <input type="checkbox" id="event-allday" data-on-change="toggleAllDay(this)"> Toute la journée
                    </label>
                </div>
<?php Ui::wizardStep('Quel style ?', 'Couleur et récurrence.', 'Style'); ?>
<div class="form-group">
                    <label for="event-color">Couleur</label>
                    <input type="color" id="event-color" value="#4A90D9" data-recap="Couleur">
                </div>
<div class="form-group">
                <label for="event-recurrence">Récurrence</label>
                <select id="event-recurrence" data-recap="Récurrence">
                    <option value="">Aucune</option>
                    <option value="daily">Quotidienne</option>
                    <option value="weekly">Hebdomadaire</option>
                    <option value="monthly">Mensuelle</option>
                    <option value="yearly">Annuelle</option>
                </select>
            </div>
<?php Ui::wizardStep('Pour qui ?', 'Garde alternée, congé, famille amie.', 'Options'); ?>
<?php if (!empty($custodySchedules)): ?>
            <div class="form-group">
                <label>
                    <input type="checkbox" id="event-custody-toggle" data-on-change="fb.displayIf('event-custody-select-wrap', this.checked, '', 'none')">
                    Garde alternée
                </label>
                <div id="event-custody-select-wrap" class="u-mt-sm" style="display:none">
                    <?php foreach ($custodySchedules as $cs): ?>
                        <label class="radio-option">
                            <input type="checkbox" class="event-custody-child-cb" value="<?= (int)$cs['id'] ?>">
                            <span><?= htmlspecialchars($cs['child_name']) ?></span>
                        </label>
                    <?php endforeach; ?>
                    <small class="form-hint">Cet évènement sera visible par le(s) co-parent(s) à accès restreint des enfants sélectionnés.</small>
                </div>
            </div>
            <?php endif; ?>
<?php if (!empty($employmentProfiles)): ?>
            <div class="form-group">
                <label>
                    <input type="checkbox" id="event-employment-toggle" data-on-change="fb.displayIf('event-employment-select-wrap', this.checked, '', 'none')">
                    Congé / absence salarié
                </label>
                <div id="event-employment-select-wrap" class="u-mt-sm" style="display:none">
                    <select id="event-employment-profile" data-recap="Congé / absence salarié">
                        <?php foreach ($employmentProfiles as $ep): ?>
                            <option value="<?= (int)$ep['id'] ?>"><?= htmlspecialchars($ep['user_name']) ?><?= $ep['employer_name'] ? ' — ' . htmlspecialchars($ep['employer_name']) : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select id="event-employment-leave-type" class="u-mt-sm">
                        <option value="paid_leave">Congé payé</option>
                        <option value="rtt">RTT</option>
                        <option value="unpaid">Absence non payée</option>
                    </select>
                    <small class="form-hint">Cet événement sera compté dans le suivi salarié du profil choisi (module « Suivi salarié »).</small>
                </div>
            </div>
            <?php endif; ?>
<?php if (!empty($friendFamilies)): ?>
            <div class="form-group" id="event-share-wrap">
                <label>
                    <input type="checkbox" id="event-share-toggle" data-on-change="fb.displayIf('event-share-select-wrap', this.checked, '', 'none')">
                    Inviter une famille amie
                </label>
                <div id="event-share-select-wrap" class="u-mt-sm" style="display:none">
                    <?php foreach ($friendFamilies as $ff): ?>
                        <label class="radio-option">
                            <input type="checkbox" class="event-share-family-cb" value="<?= (int)$ff['family_id'] ?>">
                            <span><?= htmlspecialchars($ff['family_name']) ?></span>
                        </label>
                    <?php endforeach; ?>
                    <small class="form-hint">La famille invitée devra accepter avant de voir cet événement. Uniquement à la création — pour inviter une famille amie à un événement déjà créé, recréez-le.</small>
                </div>
            </div>
            <?php endif; ?>
<details class="form-group" id="event-more-info">
                <summary>Ajouter plus d'infos</summary>
                <div class="form-group">
                    <label>Nom du professionnel</label>
                    <input type="text" id="event-professional" placeholder="Dr Martin, Garage Dupont…">
                </div>
                <div class="form-group">
                    <label>Adresse</label>
                    <div class="city-autocomplete" id="event-location-wrap">
                        <input type="text" id="event-location-input" autocomplete="off" placeholder="Tapez une adresse…">
                        <ul class="city-ac-dropdown" id="event-location-list" style="display:none"></ul>
                        <input type="hidden" id="event-location-lat">
                        <input type="hidden" id="event-location-lng">
                    </div>
                    <div id="event-location-preview" style="display:none">
                        <iframe id="event-location-map" class="event-location-map" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
                        <div class="event-location-links">
                            <a id="event-location-gmaps" href="#" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">📍 Google Maps</a>
                            <a id="event-location-waze" href="#" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">🚗 Waze</a>
                        </div>
                    </div>
                </div>
            </details>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php /* Suppression d'un événement existant : bouton affiché par openEventModal() en modification (il avait disparu avec l'assistant de saisie, ce qui faisait échouer l'ouverture du formulaire). */ ?>
<div class="u-mt-lg"><button type="button" class="btn btn-danger" id="event-delete-btn" style="display:none" data-on-click="deleteEvent()">Supprimer cet événement</button></div>
<?php Ui::wizardEnd(); ?>
<!-- Day details Modal — liste tous les événements d'une journée (desktop) -->
<?php \App\Core\Ui::modalStart('day-modal', 'Journée'); ?>
            <div id="day-modal-list" class="cal-day-list"></div>
<?php \App\Core\Ui::modalFooter(); ?>
            <button class="btn btn-secondary" data-on-click="closeModal('day-modal')">Fermer</button>
            <button class="btn btn-primary" id="day-modal-add">+ Ajouter un événement</button>
<?php \App\Core\Ui::modalEnd(); ?>

<!-- CalDAV Modal -->
<?php Ui::wizardStart('caldav-modal', 'Ajouter un calendrier CalDAV', 'addCalDAV()', ['icon' => '🔗']); ?>
<?php Ui::wizardStep('Quel calendrier ajouter ?', 'Son nom et son adresse CalDAV / iCal.', 'Calendrier'); ?>
<div class="form-group">
                <label for="caldav-name">Nom</label>
                <input type="text" id="caldav-name" placeholder="Mon calendrier Google" data-recap="Nom">
            </div>
<div class="form-group">
                <label for="caldav-url">URL CalDAV / iCal</label>
                <input type="url" id="caldav-url" placeholder="https://calendar.google.com/calendar/ical/..." data-recap="URL CalDAV / iCal">
            </div>
<?php Ui::wizardStep('Identifiants et couleur', 'Seulement si le calendrier est protégé.', 'Accès'); ?>
<div class="form-group">
                    <label for="caldav-user">Identifiant (optionnel)</label>
                    <input type="text" id="caldav-user" data-recap="Identifiant">
                </div>
<div class="form-group">
                    <label for="caldav-pass">Mot de passe (optionnel)</label>
                    <input type="password" id="caldav-pass" data-recap="Mot de passe">
                </div>
<div class="form-group">
                <label for="caldav-color">Couleur</label>
                <input type="color" id="caldav-color" value="#4A90D9" data-recap="Couleur">
            </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
