<?php
$pageTitle = 'Bébé 👶';
// Ajoute à la liste du contrôleur (baby.js) au lieu de la remplacer : sans cela BabyApp n'était pas défini et tout le module Bébé était inerte.
$extraJs = array_merge((array)($extraJs ?? []), ['wizard.js']);
ob_start();

use App\Core\Ui;
?>
<div class="baby-module">
    <?php Ui::pageHead('Bébé', '🍼', 'Repas, changes, sommeil, croissance et consultations — au même endroit'); ?>

    <!-- Header: baby selector + add -->
    <div class="baby-header">
        <div class="baby-selector-wrap">
            <select id="baby-select" class="baby-select" data-on-change="BabyApp.selectBaby(this.value)">
                <option value="">— Choisir un bébé —</option>
                <?php foreach ($babies as $b): ?>
                <option value="<?= $b['id'] ?>"><?= htmlspecialchars($b['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-primary btn-sm" data-on-click="BabyApp.openAddBaby()">+ Nouveau bébé</button>
        </div>
    </div>

    <!-- No baby selected placeholder -->
    <div id="baby-empty" class="baby-empty" <?= !empty($babies) ? 'style="display:none"' : '' ?>>
        <div class="empty-icon">👶</div>
        <p>Ajoutez votre premier bébé pour commencer le suivi.</p>
        <button class="btn btn-primary" data-on-click="BabyApp.openAddBaby()">Ajouter un bébé</button>
    </div>
    <div id="baby-select-hint" class="baby-empty" style="display:none">
        <p>Sélectionnez un bébé dans la liste ci-dessus.</p>
    </div>

    <!-- Baby dashboard (shown when a baby is selected) -->
    <div id="baby-dashboard" style="display:none">

        <!-- Baby info bar -->
        <div class="baby-info-bar">
            <div class="baby-avatar-wrap" data-on-click="BabyApp.uploadAvatar()">
                <img id="baby-avatar-img" src="" alt="" class="baby-avatar" style="display:none">
                <span id="baby-avatar-placeholder" class="baby-avatar-placeholder">👶</span>
                <span class="baby-avatar-edit">✏️</span>
                <input type="file" id="avatar-file-input" accept="image/*" style="display:none" data-on-change="BabyApp.doUploadAvatar(this)">
            </div>
            <div class="baby-info-details">
                <h2 id="baby-name-display" class="baby-name"></h2>
                <p id="baby-birth-summary" class="baby-birth-summary text-muted"></p>
            </div>
            <div class="baby-info-actions">
                <button class="btn btn-secondary btn-sm" data-on-click="BabyApp.openEditBaby()">Modifier</button>
                <button class="btn btn-danger btn-sm" data-on-click="BabyApp.deleteBaby()">Supprimer</button>
            </div>
        </div>

        <!-- Tabs -->
        <div class="baby-tabs">
            <button class="baby-tab active" data-tab="tracking" data-on-click="BabyApp.switchTab('tracking', this)">📊 Suivi quotidien</button>
            <button class="baby-tab" data-tab="pregnancy" data-on-click="BabyApp.switchTab('pregnancy', this)">🤰 Grossesse</button>
            <button class="baby-tab" data-tab="birth" data-on-click="BabyApp.switchTab('birth', this)">🎉 Naissance</button>
            <button class="baby-tab" data-tab="consultations" data-on-click="BabyApp.switchTab('consultations', this)">🩺 Consultations</button>
            <button class="baby-tab" data-tab="milestones" data-on-click="BabyApp.switchTab('milestones', this)">🌱 Étapes</button>
            <button class="baby-tab" data-tab="birth-list" data-on-click="BabyApp.switchTab('birth-list', this)">🎁 Liste de naissance</button>
        </div>

        <!-- TAB: Tracking -->
        <div id="tab-tracking" class="baby-tab-content">
            <div class="tracking-controls">
                <button class="btn btn-secondary btn-sm" data-on-click="BabyApp.prevDay()">‹ Jour préc.</button>
                <input type="date" id="tracking-date" class="date-picker" data-on-change="BabyApp.loadTracking()">
                <button class="btn btn-secondary btn-sm" data-on-click="BabyApp.nextDay()">Jour suiv. ›</button>
            </div>

            <!-- Daily stats -->
            <div class="daily-stats" id="daily-stats"></div>

            <!-- Quick add buttons -->
            <div class="quick-add-bar">
                <button class="quick-btn feeding" data-on-click="BabyApp.quickAdd('feeding')">🍼 Repas</button>
                <button class="quick-btn stool"   data-on-click="BabyApp.quickAdd('stool')">💩 Selles</button>
                <button class="quick-btn urine"   data-on-click="BabyApp.quickAdd('urine')">💧 Pipi</button>
                <button class="quick-btn diaper"  data-on-click="BabyApp.quickAdd('diaper')">🧷 Couche</button>
                <button class="quick-btn bath"    data-on-click="BabyApp.quickAdd('bath')">🛁 Lavage</button>
                <button class="quick-btn sleep"   data-on-click="BabyApp.quickAddSleep()" id="sleep-btn">😴 Sommeil</button>
            </div>

            <!-- Timeline -->
            <div id="tracking-timeline" class="tracking-timeline"></div>
        </div>

        <!-- TAB: Pregnancy -->
        <div id="tab-pregnancy" class="baby-tab-content" style="display:none">
            <div class="section-header">
                <h3>Grossesse</h3>
                <button class="btn btn-primary btn-sm" data-on-click="BabyApp.openPregnancyForm()">✏️ Modifier</button>
            </div>

            <div id="pregnancy-info" class="pregnancy-info-card">
                <p class="text-muted">Aucune information de grossesse enregistrée.</p>
            </div>

            <div class="section-header" style="margin-top:1.5rem">
                <h3>Consultations prénatales</h3>
                <button class="btn btn-primary btn-sm" data-on-click="BabyApp.openPregnancyConsultation()">+ Ajouter</button>
            </div>
            <div id="pregnancy-consultations-list" class="consultations-list"></div>
        </div>

        <!-- TAB: Birth -->
        <div id="tab-birth" class="baby-tab-content" style="display:none">
            <div class="section-header">
                <h3>Informations de naissance</h3>
                <button class="btn btn-primary btn-sm" data-on-click="BabyApp.openBirthForm()">✏️ Modifier</button>
            </div>
            <div id="birth-info" class="birth-info-card">
                <p class="text-muted">Aucune information de naissance enregistrée.</p>
            </div>
        </div>

        <!-- TAB: Consultations -->
        <div id="tab-consultations" class="baby-tab-content" style="display:none">
            <div class="section-header">
                <h3>Consultations médicales</h3>
                <button class="btn btn-primary btn-sm" data-on-click="BabyApp.openConsultationForm()">+ Ajouter</button>
            </div>
            <div id="consultations-list" class="consultations-list"></div>
        </div>

        <!-- TAB: Étapes de développement -->
        <div id="tab-milestones" class="baby-tab-content" style="display:none">
            <div class="section-header"><h3>🌱 Étapes de développement</h3></div>
            <p class="text-muted" style="font-size:.85rem;margin-top:-.5rem">
                Notez les premières fois de votre enfant. Les âges indiqués sont des <strong>repères indicatifs</strong> : chaque enfant a son rythme, et ce suivi
                n'est pas un outil de diagnostic. Pour toute question, parlez-en à votre médecin ou à la PMI.
            </p>
            <div id="milestones-list"></div>
            <div class="card settings-section" id="milestone-custom-form">
                <h4 style="margin-top:0">Ajouter une étape personnelle</h4>
                <div class="form-row">
                    <div class="form-group flex-2"><label for="ms-custom-label">Étape</label><input type="text" id="ms-custom-label" maxlength="150" placeholder="Premier bain à la mer"></div>
                    <div class="form-group"><label for="ms-custom-date">Date</label><input type="date" id="ms-custom-date"></div>
                </div>
                <button class="btn btn-primary btn-sm" data-on-click="BabyApp.addCustomMilestone()">Ajouter</button>
            </div>
        </div>

        <!-- TAB: Birth list -->
        <div id="tab-birth-list" class="baby-tab-content" style="display:none">
            <div class="section-header">
                <h3>🎁 Liste de naissance</h3>
                <button class="btn btn-secondary btn-sm" data-on-click="BabyApp.copyBirthListLink()">🔗 Copier le lien à partager</button>
            </div>
            <p class="text-muted" style="font-size:.85rem;margin-top:-.5rem">
                Partagez ce lien à vos proches : ils pourront réserver un cadeau pour éviter les
                doublons, sans créer de compte. Vous ne verrez jamais ce qui a été réservé — la
                surprise est garantie !
            </p>
            <div class="card settings-section">
                <div class="form-row">
                    <div class="form-group flex-2">
                        <label>Lien du produit (optionnel)</label>
                        <input type="text" id="birth-list-url" placeholder="https://...">
                    </div>
                    <div class="form-group flex-2">
                        <label>Titre</label>
                        <input type="text" id="birth-list-title" placeholder="Laissez vide pour le récupérer automatiquement">
                    </div>
                    <div class="form-group">
                        <label>Prix (€)</label>
                        <input type="text" id="birth-list-price">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group flex-2">
                        <label>Notes</label>
                        <input type="text" id="birth-list-notes" placeholder="Taille, couleur…">
                    </div>
                    <div class="form-group">
                        <label>Photo manuelle (si pas de lien)</label>
                        <input type="file" id="birth-list-image" accept="image/*">
                    </div>
                </div>
                <button class="btn btn-primary btn-sm" data-on-click="BabyApp.addBirthListItem()">+ Ajouter à la liste</button>
                <div id="birth-list-items" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:.8rem;margin-top:1rem"></div>
            </div>
        </div>

    </div><!-- #baby-dashboard -->
</div><!-- .baby-module -->

<!-- ── Modals ────────────────────────────────────────────────── -->

<!-- Add / Edit Baby -->
<form id="form-baby" data-on-submit="BabyApp.saveBaby(event)"></form>
<?php Ui::wizardStart('modal-baby', 'Nouveau bébé', 'document.getElementById(\'form-baby\').requestSubmit()', ['icon' => '🍼']); ?>
<?php Ui::wizardStep('Comment s\'appelle le bébé ?', 'Son prénom suffit pour commencer.', 'Prénom'); ?>
<div class="form-group">
                    <label for="baby-form-name">Prénom *</label>
                    <input form="form-baby" type="text" id="baby-form-name" class="form-control" required data-recap="Prénom">
                </div>
<?php Ui::wizardEnd(); ?>
<!-- Birth form -->
<form id="form-birth" data-on-submit="BabyApp.saveBirth(event)"></form>
<?php Ui::wizardStart('modal-birth', 'Informations de naissance', 'document.getElementById(\'form-birth\').requestSubmit()', ['icon' => '👶']); ?>
<?php Ui::wizardStep('Quand est-il né ?', 'La date et l\'heure de la naissance.', 'Naissance'); ?>
<div class="form-group">
                        <label for="birth-date">Date de naissance</label>
                        <input form="form-birth" type="date" id="birth-date" class="form-control" data-recap="Date de naissance">
                    </div>
<div class="form-group">
                        <label for="birth-time">Heure</label>
                        <input form="form-birth" type="time" id="birth-time" class="form-control" data-recap="Heure">
                    </div>
<?php Ui::wizardStep('Quelles sont ses mensurations ?', 'Poids et taille à la naissance.', 'Mensurations'); ?>
<div class="form-group">
                        <label for="birth-weight">Poids (kg)</label>
                        <input form="form-birth" type="number" id="birth-weight" class="form-control" step="0.01" min="0" max="10" placeholder="3.50" data-recap="Poids (kg)">
                    </div>
<div class="form-group">
                        <label for="birth-height">Taille (cm)</label>
                        <input form="form-birth" type="number" id="birth-height" class="form-control" step="0.1" min="0" max="70" placeholder="50.0" data-recap="Taille (cm)">
                    </div>
<?php Ui::wizardStep('Un mot sur la naissance ?', 'Optionnel.', 'Détails'); ?>
<div class="form-group">
                    <label for="birth-details">Détails</label>
                    <textarea form="form-birth" id="birth-details" class="form-control" rows="3" data-recap="Détails"></textarea>
                </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<!-- Pregnancy form -->
<form id="form-pregnancy" data-on-submit="BabyApp.savePregnancy(event)"></form>
<?php Ui::wizardStart('modal-pregnancy', 'Informations de grossesse', 'document.getElementById(\'form-pregnancy\').requestSubmit()', ['icon' => '🤰']); ?>
<?php Ui::wizardStep('Quelles sont les dates clés ?', 'Date des dernières règles et date prévue d\'accouchement.', 'Dates'); ?>
<div class="form-group">
                    <label for="preg-lmp">Date des dernières règles (DDR)</label>
                    <input form="form-pregnancy" type="date" id="preg-lmp" class="form-control" data-on-change="BabyApp.calcDueDate()" data-recap="Date des dernières règles (DDR)">
                </div>
<div class="form-group">
                    <label for="preg-due">Date prévisionnelle d'accouchement (DPA)</label>
                    <input form="form-pregnancy" type="date" id="preg-due" class="form-control" data-recap="Date prévisionnelle d&#x27;accouchement (DPA)">
                    <small class="text-muted">Calculée automatiquement (DDR + 280 jours) si laissée vide.</small>
                </div>
<?php Ui::wizardStep('Des notes ?', 'Optionnel.', 'Notes'); ?>
<div class="form-group">
                    <label for="preg-notes">Notes</label>
                    <textarea form="form-pregnancy" id="preg-notes" class="form-control" rows="3" data-recap="Notes"></textarea>
                </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<!-- Pregnancy consultation form -->
<form id="form-preg-consult" data-on-submit="BabyApp.savePregnancyConsultation(event)" enctype="multipart/form-data"></form>
<?php Ui::wizardStart('modal-preg-consult', 'Consultation prénatale', 'BabyApp.savePregnancyConsultation()', ['icon' => '🩺']); ?>
<?php Ui::wizardStep('Quelle consultation ?', 'La date, l\'heure et le praticien.', 'Consultation'); ?>
<div class="form-group">
                        <label for="pc-date">Date et heure *</label>
                        <input form="form-preg-consult" type="datetime-local" id="pc-date" class="form-control" required data-recap="Date et heure">
                    </div>
<div class="form-group">
                        <label for="pc-practitioner">Praticien</label>
                        <input form="form-preg-consult" type="text" id="pc-practitioner" class="form-control" placeholder="Dr. Martin" data-recap="Praticien">
                    </div>
<?php Ui::wizardStep('Compte rendu et images', 'Détails et échographies.', 'Détails'); ?>
<div class="form-group">
                    <label for="pc-details">Détails</label>
                    <textarea form="form-preg-consult" id="pc-details" class="form-control" rows="3" data-recap="Détails"></textarea>
                </div>
<div class="form-group">
                    <label>Images (échographies)</label>
                    <div id="pc-images-preview" class="images-preview"></div>
                    <button type="button" class="btn btn-secondary btn-sm" data-on-click="BabyApp.addImageField()">+ Ajouter une image</button>
                    <div id="pc-image-inputs"></div>
                </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<!-- Baby event form -->
<form id="form-event" data-on-submit="BabyApp.saveEvent(event)"></form>
<?php Ui::wizardStart('modal-event', 'Ajouter un événement', 'document.getElementById(\'form-event\').requestSubmit()', ['icon' => '🍼']); ?>
<?php Ui::wizardStep('Que s\'est-il passé ?', 'Le type d\'événement et le moment.', 'Événement'); ?>
<div class="form-group">
                    <label for="event-type">Type *</label>
                    <select form="form-event" id="event-type" class="form-control" data-on-change="BabyApp.toggleQuantity()" data-recap="Type" required>
                        <option value="feeding">🍼 Repas</option>
                        <option value="stool">💩 Selles</option>
                        <option value="urine">💧 Pipi</option>
                        <option value="diaper">🧷 Couche</option>
                        <option value="bath">🛁 Lavage</option>
                    </select>
                </div>
<div class="form-group">
                    <label for="event-at">Date et heure</label>
                    <input form="form-event" type="datetime-local" id="event-at" class="form-control" data-recap="Date et heure">
                </div>
<?php Ui::wizardStep('Des précisions ?', 'Quantité et notes.', 'Détails'); ?>
<div class="form-group" id="event-quantity-group">
                    <label for="event-quantity">Quantité (ml)</label>
                    <input form="form-event" type="number" id="event-quantity" class="form-control" step="1" min="0" max="500" placeholder="120" data-recap="Quantité (ml)">
                </div>
<div class="form-group">
                    <label for="event-notes">Notes</label>
                    <textarea form="form-event" id="event-notes" class="form-control" rows="2" data-recap="Notes"></textarea>
                </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<!-- Sleep form -->
<form id="form-sleep" data-on-submit="BabyApp.saveSleep(event)"></form>
<?php Ui::wizardStart('modal-sleep', 'Sommeil', 'document.getElementById(\'form-sleep\').requestSubmit()', ['icon' => '😴']); ?>
<?php Ui::wizardStep('Quelle période de sommeil ?', 'Début et fin.', 'Sommeil'); ?>
<div class="form-group">
                        <label for="sleep-start">Début *</label>
                        <input form="form-sleep" type="datetime-local" id="sleep-start" class="form-control" required data-recap="Début">
                    </div>
<div class="form-group">
                        <label for="sleep-end">Fin</label>
                        <input form="form-sleep" type="datetime-local" id="sleep-end" class="form-control" data-recap="Fin">
                    </div>
<?php Ui::wizardStep('Une remarque ?', 'Optionnel.', 'Notes'); ?>
<div class="form-group">
                    <label for="sleep-notes">Notes</label>
                    <textarea form="form-sleep" id="sleep-notes" class="form-control" rows="2" data-recap="Notes"></textarea>
                </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<!-- Post-birth consultation form -->
<form id="form-consult" data-on-submit="BabyApp.saveConsultation(event)"></form>
<?php Ui::wizardStart('modal-consult', 'Consultation médicale', 'document.getElementById(\'form-consult\').requestSubmit()', ['icon' => '🩺']); ?>
<?php Ui::wizardStep('Quelle consultation ?', 'La date, l\'heure et le praticien.', 'Consultation'); ?>
<div class="form-group">
                        <label for="consult-at">Date et heure *</label>
                        <input form="form-consult" type="datetime-local" id="consult-at" class="form-control" required data-recap="Date et heure">
                    </div>
<div class="form-group">
                        <label for="consult-practitioner">Praticien</label>
                        <input form="form-consult" type="text" id="consult-practitioner" class="form-control" placeholder="Dr. Martin" data-recap="Praticien">
                    </div>
<?php Ui::wizardStep('Que retenir ?', 'Compte rendu, prescriptions…', 'Détails'); ?>
<div class="form-group">
                    <label for="consult-details">Détails</label>
                    <textarea form="form-consult" id="consult-details" class="form-control" rows="4" data-recap="Détails"></textarea>
                </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<!-- Image lightbox -->
<div id="modal-lightbox" class="modal-overlay" style="display:none" data-on-click="BabyApp.closeModal('modal-lightbox')">
    <div class="lightbox-wrap">
        <img id="lightbox-img" src="" alt="" class="lightbox-img">
    </div>
</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/templates/layout.php';
