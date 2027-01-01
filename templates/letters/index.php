<?php
$pageTitle = 'Courriers';
$extraCss  = ['quill.snow.css'];
$extraJs = ['wizard.js', 'quill.min.js', 'letters.js'];
ob_start();

use App\Core\Ui;

use App\Core\DateHelper;
?>
<div class="letters-container">

    <!-- Toolbar -->
    <?php Ui::pageHead('Courriers', '✉️', 'Rédigez vos lettres types et gardez-en un historique',
    '<button class="btn btn-secondary" data-on-click="openModal(\'letter-templates-modal\')">📋 Modèles (' . count($templates) . ')</button>'
    . '<button class="btn btn-primary" data-quick-add data-on-click="openLetterModal()">+ Nouveau courrier</button>'); ?>
    <div class="mod-search"><input type="search" id="letters-search" placeholder="🔍 Rechercher un courrier…" aria-label="Rechercher un courrier" data-on-input="filterLetters()"></div>

    <?php if (empty($family['sender_address']) || empty($family['sender_postal_city'])): ?>
    <div class="alert alert-info u-mb-md">
        💡 Renseignez l'<a href="<?= BASE_URL ?>/settings/famille">adresse postale du foyer</a> dans les
        paramètres famille pour qu'elle apparaisse comme expéditeur sur vos courriers.
    </div>
    <?php endif; ?>

    <!-- List -->
    <div class="letters-list" id="letters-list">
        <?php if (empty($letters)): ?>
            <p class="letters-empty">Aucun courrier généré pour l'instant.</p>
        <?php endif; ?>
        <?php foreach ($letters as $l): ?>
        <div class="letter-item u-pointer" data-letter-id="<?= $l['id'] ?>" data-search="<?= htmlspecialchars(mb_strtolower($l['recipient_display_name'] . ' ' . $l['subject'])) ?>" data-on-click="showLetterDetail(<?= $l['id'] ?>)">
            <div class="letter-item-main">
                <div class="letter-item-date"><?= DateHelper::format($l['letter_date'], 'd/m/Y') ?></div>
                <div class="letter-item-info">
                    <strong><?= htmlspecialchars($l['recipient_display_name']) ?></strong>
                    <span class="letter-item-subject"><?= htmlspecialchars(mb_strimwidth($l['subject'], 0, 80, '…')) ?></span>
                </div>
                <div class="letter-item-author">par <?= htmlspecialchars($l['author_name']) ?></div>
            </div>
            <div class="letter-item-actions" data-on-click="event.stopPropagation()">
                <button class="btn-chip" title="Voir" data-on-click="showLetterDetail(<?= $l['id'] ?>)">👁️</button>
                <button class="btn-chip" title="Modifier" data-on-click="openLetterModal(<?= $l['id'] ?>)">✏️</button>
                <button class="btn-chip" title="Imprimer" data-on-click="printLetter(<?= $l['id'] ?>)">🖨️</button>
                <button class="btn-chip" title="Supprimer" data-on-click="deleteLetter(<?= $l['id'] ?>)">🗑️</button>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Add/Edit Modal -->
<?php Ui::wizardStart('letter-modal', 'Nouveau courrier', 'saveLetter()', ['icon' => '✉️', 'titleId' => 'lm-title']); ?>
<input type="hidden" id="lm-id">
<?php Ui::wizardStep('Partir d\'un modèle ?', 'Chargez un modèle existant, ou sauvegardez celui-ci pour plus tard.', 'Modèle'); ?>
<div class="form-group flex-2">
                    <label>Charger un modèle</label>
                    <div class="u-row-gap">
                        <select id="lm-template-select" data-recap="Charger un modèle" class="u-flex-1">
                            <option value="">-- Choisir un modèle --</option>
                            <?php foreach ($templates as $t): ?>
                            <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="btn btn-secondary btn-sm" data-on-click="loadLetterTemplate()">Charger</button>
                    </div>
                </div>
<div class="form-group flex-2">
                    <label>Sauvegarder comme modèle</label>
                    <div class="u-row-gap">
                        <input type="text" id="lm-template-name" placeholder="Nom du modèle…" data-recap="Sauvegarder comme modèle" class="u-flex-1">
                        <button type="button" class="btn btn-secondary btn-sm" data-on-click="saveLetterTemplate()">Sauver</button>
                    </div>
                </div>
<?php Ui::wizardStep('Qui écrit ?', 'L\'expéditeur du courrier.', 'Expéditeur'); ?>
<hr style="margin:1rem 0;border-color:var(--border)">
<div class="form-group">
                    <label for="lm-civility">Civilité</label>
                    <select id="lm-civility" data-on-change="toggleLetterRecipientType()" data-recap="Civilité" required>
                        <option value="">--</option>
                        <option value="Madame">Madame</option>
                        <option value="Monsieur">Monsieur</option>
                        <option value="Société">Société</option>
                    </select>
                </div>
<div class="form-group flex-2">
                    <label id="lm-last-name-label">Nom</label>
                    <input type="text" id="lm-last-name" data-recap="Nom" required>
                </div>
<div class="form-group flex-2" id="lm-first-name-group">
                    <label for="lm-first-name">Prénom</label>
                    <input type="text" id="lm-first-name" data-recap="Prénom">
                </div>
<div class="form-group flex-2">
                    <label for="lm-complement">Complément (titre, service…)</label>
                    <input type="text" id="lm-complement" data-recap="Complément (titre, service…)">
                </div>
<?php Ui::wizardStep('À quelle adresse ?', 'L\'adresse qui figurera sur le courrier.', 'Adresse'); ?>
<div class="form-group flex-2">
                    <label for="lm-address">Adresse</label>
                    <input type="text" id="lm-address" data-recap="Adresse" required>
                </div>
<div class="form-group flex-2">
                    <label for="lm-address-complement">Complément d'adresse</label>
                    <input type="text" id="lm-address-complement" data-recap="Complément d&#x27;adresse">
                </div>
<div class="form-group flex-2">
                    <label for="lm-postal-city">Code postal et ville</label>
                    <input type="text" id="lm-postal-city" data-recap="Code postal et ville" required>
                </div>
<?php Ui::wizardStep('Quand et où ?', 'Lieu et date de rédaction.', 'Date'); ?>
<div class="form-group">
                    <label for="lm-place">Lieu de rédaction</label>
                    <input type="text" id="lm-place" value="<?= htmlspecialchars(trim(preg_replace('/^\d+\s*/', '', $family['sender_postal_city'] ?? ''))) ?>" data-recap="Lieu de rédaction">
                </div>
<div class="form-group">
                    <label>Date</label>
                    <input type="text" value="<?= date('d/m/Y') ?>" disabled data-recap="Date">
                </div>
<?php Ui::wizardStep('Que dit le courrier ?', 'L\'objet puis le corps du courrier.', 'Contenu'); ?>
<div class="form-group">
                <label for="lm-subject">Objet</label>
                <input type="text" id="lm-subject" data-recap="Objet" required>
            </div>
<div class="form-group">
                <div class="letter-variables-header">
                    <label class="u-m-0">Variables dynamiques</label>
                    <button type="button" class="btn-chip" data-on-click="addLetterVariableRow()">+ Ajouter une variable</button>
                </div>
                <p class="letter-variables-help">
                    Cliquez sur une variable pour l'insérer dans le corps. Les variables fixes sont
                    remplies automatiquement depuis les champs destinataire ci-dessus.
                </p>
                <div class="letter-builtin-vars">
                    <button type="button" class="btn-chip" data-on-click="insertLetterVar('civilite')"><code>{{civilite}}</code></button>
                    <button type="button" class="btn-chip" data-on-click="insertLetterVar('nom_dest')"><code>{{nom_dest}}</code></button>
                    <button type="button" class="btn-chip" data-on-click="insertLetterVar('prenom_dest')"><code>{{prenom_dest}}</code></button>
                </div>
                <div id="lm-variables-container"></div>
            </div>
<div class="form-group">
                <label>Corps du courrier</label>
                <div id="lm-quill-editor" style="background:var(--bg)"></div>
            </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<!-- Detail Modal -->
<div class="modal-overlay" id="letter-detail-modal" style="display:none">
    <div class="modal modal-lg">
        <div class="modal-header">
            <h3>Détail du courrier</h3>
            <button data-on-click="closeModal('letter-detail-modal')">✕</button>
        </div>
        <div class="modal-body" id="letter-detail-content"></div>
    </div>
</div>

<!-- Templates management modal -->
<div class="modal-overlay" id="letter-templates-modal" style="display:none">
    <div class="modal">
        <div class="modal-header">
            <h3>Modèles de courrier</h3>
            <button data-on-click="closeModal('letter-templates-modal')">✕</button>
        </div>
        <div class="modal-body">
            <?php if (empty($templates)): ?>
                <p class="u-muted-sm">Aucun modèle enregistré. Créez-en un depuis le formulaire d'un courrier.</p>
            <?php else: ?>
            <?php foreach ($templates as $t): ?>
            <div class="member-item">
                <div class="member-info">
                    <strong><?= htmlspecialchars($t['name']) ?></strong>
                    <small>par <?= htmlspecialchars($t['author_name']) ?></small>
                </div>
                <button class="btn btn-danger btn-sm" data-on-click="deleteLetterTemplate(<?= $t['id'] ?>)">Supprimer</button>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Hidden print area -->
<div id="letter-print-area" style="display:none"></div>

<script nonce="<?= \App\Core\Csp::nonce() ?>">
const LETTERS_DATA = <?= json_encode($letters) ?>;
const LETTER_TEMPLATES_DATA = <?= json_encode($templates) ?>;
const LETTER_SENDER = <?= json_encode([
    'family_name'  => $family['name'] ?? 'FamilyBoard',
    'user_name'    => $user['name'],
    'address'      => $family['sender_address'] ?? '',
    'postal_city'  => $family['sender_postal_city'] ?? '',
]) ?>;
</script>

<?php
$content = ob_get_clean();
require BASE_PATH . '/templates/layout.php';
