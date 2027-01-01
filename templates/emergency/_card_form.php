<?php
/** @var string $subjectType 'user'|'baby' */
/** @var int $subjectId */
/** @var array|null $card */
$formId = 'ec-' . $subjectType . '-' . $subjectId;
?>
<div class="form-grid">
    <div class="form-group">
        <label for="<?= $formId ?>-blood">Groupe sanguin</label>
        <input type="text" id="<?= $formId ?>-blood" value="<?= htmlspecialchars($card['blood_type'] ?? '') ?>" placeholder="A+, O-…">
    </div>
    <div class="form-group">
        <label for="<?= $formId ?>-allergies">Allergies</label>
        <input type="text" id="<?= $formId ?>-allergies" value="<?= htmlspecialchars($card['allergies'] ?? '') ?>" placeholder="Arachides, pénicilline…">
    </div>
    <div class="form-group">
        <label for="<?= $formId ?>-medications">Traitements en cours</label>
        <input type="text" id="<?= $formId ?>-medications" value="<?= htmlspecialchars($card['medications'] ?? '') ?>">
    </div>
    <div class="form-group">
        <label for="<?= $formId ?>-conditions">Conditions médicales</label>
        <input type="text" id="<?= $formId ?>-conditions" value="<?= htmlspecialchars($card['conditions'] ?? '') ?>" placeholder="Asthme, diabète…">
    </div>
    <div class="form-group">
        <label for="<?= $formId ?>-doctor-name">Médecin traitant</label>
        <input type="text" id="<?= $formId ?>-doctor-name" value="<?= htmlspecialchars($card['doctor_name'] ?? '') ?>">
    </div>
    <div class="form-group">
        <label for="<?= $formId ?>-doctor-phone">Téléphone médecin</label>
        <input type="tel" id="<?= $formId ?>-doctor-phone" value="<?= htmlspecialchars($card['doctor_phone'] ?? '') ?>">
    </div>
    <div class="form-group">
        <label for="<?= $formId ?>-contact-name">Contact d'urgence</label>
        <input type="text" id="<?= $formId ?>-contact-name" value="<?= htmlspecialchars($card['emergency_contact_name'] ?? '') ?>">
    </div>
    <div class="form-group">
        <label for="<?= $formId ?>-contact-phone">Téléphone contact</label>
        <input type="tel" id="<?= $formId ?>-contact-phone" value="<?= htmlspecialchars($card['emergency_contact_phone'] ?? '') ?>">
    </div>
    <div class="form-group span-all">
        <label for="<?= $formId ?>-notes">Notes</label>
        <textarea id="<?= $formId ?>-notes" rows="2"><?= htmlspecialchars($card['notes'] ?? '') ?></textarea>
    </div>
</div>
<div class="mod-form-actions">
    <button type="button" class="btn btn-primary" data-on-click="saveEmergencyCard('<?= $subjectType ?>', <?= $subjectId ?>, '<?= $formId ?>')">Enregistrer</button>
    <?php if ($card): ?>
    <button type="button" class="btn btn-secondary" data-on-click="showEmergencyQr('<?= htmlspecialchars($card['public_token']) ?>')">📱 Voir le QR code</button>
    <button type="button" class="btn btn-secondary" data-on-click="viewEmergencyAccessLog(<?= (int)$card['id'] ?>)">🕓 Journal d'accès</button>
    <button type="button" class="btn btn-ghost" data-on-click="regenerateEmergencyLink(<?= (int)$card['id'] ?>)">🔄 Régénérer le lien</button>
    <?php endif; ?>
</div>
