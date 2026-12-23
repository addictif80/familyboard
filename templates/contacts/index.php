<?php
$pageTitle = 'Répertoire';
$extraJs = ['wizard.js', 'contacts.js'];
ob_start();

use App\Core\Ui;
?>
<div class="contacts-page">
    <div class="contacts-toolbar">
        <div class="contacts-search-wrap">
            <input type="text" id="contact-search" class="form-control" placeholder="🔍 Rechercher un contact…" oninput="filterContacts()">
        </div>
        <div style="display:flex;gap:.5rem;flex-wrap:wrap">
            <a href="<?= BASE_URL ?>/contacts/export.vcf" class="btn btn-secondary btn-sm" title="Exporter tous les contacts pour import sur smartphone">
                📲 Exporter .vcf
            </a>
            <button class="btn btn-primary" data-quick-add onclick="openContactModal()">+ Ajouter un contact</button>
        </div>
    </div>

    <?php
        $systemContacts  = array_values(array_filter($contacts, fn($c) => !empty($c['is_system'])));
        $regularContacts = array_values(array_filter($contacts, fn($c) => empty($c['is_system'])));
    ?>

    <!-- Emergency numbers -->
    <?php if (!empty($systemContacts)): ?>
    <div class="contacts-emergency-section">
        <div class="contacts-emergency-header">🚨 Numéros d'urgence</div>
        <div class="contacts-emergency-grid">
            <?php foreach ($systemContacts as $c): ?>
            <a href="tel:<?= htmlspecialchars($c['phone']) ?>" class="emergency-card" style="--ec-color:<?= htmlspecialchars($c['color']) ?>">
                <div class="emergency-number"><?= htmlspecialchars($c['phone']) ?></div>
                <div class="emergency-label"><?= htmlspecialchars($c['first_name']) ?></div>
                <?php if ($c['notes']): ?>
                    <div class="emergency-note"><?= htmlspecialchars($c['notes']) ?></div>
                <?php endif; ?>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if (empty($regularContacts)): ?>
        <div class="empty-state-full">
            <div style="font-size:3rem">📒</div>
            <p>Aucun contact pour le moment.</p>
            <button class="btn btn-primary" onclick="openContactModal()">Ajouter le premier contact</button>
        </div>
    <?php else: ?>
    <div class="contacts-grid" id="contacts-grid">
        <?php foreach ($regularContacts as $c): ?>
        <?php
            $fullName = trim($c['first_name'] . ' ' . $c['last_name']);
            $initial  = mb_strtoupper(mb_substr($c['first_name'], 0, 1));
        ?>
        <div class="contact-card" data-search="<?= htmlspecialchars(strtolower($fullName . ' ' . $c['email'] . ' ' . $c['phone'])) ?>"
             onclick="openViewModal(<?= htmlspecialchars(json_encode($c)) ?>)">
            <div class="contact-avatar" style="background:<?= htmlspecialchars($c['color']) ?>">
                <?php if ($c['avatar']): ?>
                    <img src="<?= BASE_URL . htmlspecialchars($c['avatar']) ?>" alt="">
                <?php else: ?>
                    <?= $initial ?>
                <?php endif; ?>
            </div>
            <div class="contact-info">
                <div class="contact-name"><?= htmlspecialchars($fullName) ?> <?php if (!empty($c['custody_schedule_ids'])): ?><span title="Partagé avec le co-parent">🔒</span><?php endif; ?></div>
                <?php if ($c['phone']): ?>
                    <div class="contact-line">📞 <a href="tel:<?= htmlspecialchars($c['phone']) ?>" onclick="event.stopPropagation()"><?= htmlspecialchars($c['phone']) ?></a></div>
                <?php endif; ?>
                <?php if ($c['email']): ?>
                    <div class="contact-line">✉️ <a href="mailto:<?= htmlspecialchars($c['email']) ?>" onclick="event.stopPropagation()"><?= htmlspecialchars($c['email']) ?></a></div>
                <?php endif; ?>
                <?php if (!empty($c['name_day'])): ?>
                    <?php [$fm, $fd] = explode('-', $c['name_day']); ?>
                    <div class="contact-line contact-fete">🎉 Fête : <?= (int)$fd ?>/<?= (int)$fm ?></div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <p id="contacts-empty-search" style="display:none;text-align:center;color:var(--text-muted);margin-top:2rem">Aucun résultat.</p>
    <?php endif; ?>

<style>
.contacts-emergency-section { margin-bottom: 1.5rem; }
.contacts-emergency-header  { font-size: .75rem; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: var(--text-muted); margin-bottom: .6rem; }
.contacts-emergency-grid    { display: flex; gap: .75rem; flex-wrap: wrap; }
.emergency-card {
    display: flex; flex-direction: column; align-items: center; justify-content: center;
    text-decoration: none; border-radius: 12px; padding: .75rem 1.25rem;
    background: color-mix(in srgb, var(--ec-color) 12%, var(--card-bg));
    border: 2px solid var(--ec-color);
    min-width: 90px; transition: transform .15s, box-shadow .15s;
}
.emergency-card:hover { transform: translateY(-2px); box-shadow: 0 4px 12px color-mix(in srgb, var(--ec-color) 30%, transparent); }
.emergency-number { font-size: 1.6rem; font-weight: 800; color: var(--ec-color); line-height: 1; }
.emergency-label  { font-size: .78rem; font-weight: 600; color: var(--ec-color); margin-top: .2rem; text-align: center; }
.emergency-note   { font-size: .68rem; color: var(--text-muted); margin-top: .15rem; text-align: center; }
</style>
</div>

<!-- View modal -->
<div class="modal-overlay" id="contact-view-modal" style="display:none">
    <div class="modal modal-contact-view">
        <div class="modal-header">
            <h3>Détails du contact</h3>
            <button onclick="closeModal('contact-view-modal')">✕</button>
        </div>
        <div class="modal-body" id="contact-view-body"></div>
        <div class="modal-footer" id="contact-view-footer"></div>
    </div>
</div>

<!-- Edit/Create modal -->
<?php Ui::wizardStart('contact-edit-modal', 'Nouveau contact', 'saveContact()', ['icon' => '📒', 'titleId' => 'contact-edit-title']); ?>
<input type="hidden" id="ce-id">
<?php Ui::wizardStep('Qui est-ce ?', 'Prénom et nom, avec une photo si vous voulez.', 'Identité'); ?>
<!-- Avatar upload -->
<div style="display:flex;align-items:center;gap:1rem;margin-bottom:1rem">
                <div class="contact-avatar" id="ce-avatar-preview" style="background:#4A90D9;cursor:pointer" onclick="document.getElementById('ce-avatar-file').click()" title="Cliquer pour choisir une photo">
                    <span id="ce-avatar-initial">?</span>
                </div>
                <div>
                    <input type="file" id="ce-avatar-file" accept="image/*" style="display:none" onchange="previewAvatar(this)">
                    <button class="btn btn-secondary btn-sm" onclick="document.getElementById('ce-avatar-file').click()">📷 Choisir une photo</button>
                    <div style="font-size:.78rem;color:var(--text-muted);margin-top:.2rem">Cliquer sur l'avatar ou le bouton</div>
                </div>
                <div class="form-group" style="margin:0;flex:none">
                    <label style="font-size:.8rem">Couleur</label>
                    <input type="color" id="ce-color" value="#4A90D9" onchange="document.getElementById('ce-avatar-preview').style.background=this.value">
                </div>
            </div>
<div class="form-group">
                    <label for="ce-firstname">Prénom *</label>
                    <input type="text" id="ce-firstname" placeholder="Jean" oninput="updateAvatarInitial()" data-recap="Prénom" required>
                </div>
<div class="form-group">
                    <label for="ce-lastname">Nom</label>
                    <input type="text" id="ce-lastname" placeholder="Dupont" data-recap="Nom">
                </div>
<?php Ui::wizardStep('Comment le joindre ?', 'Téléphones et e-mail.', 'Coordonnées'); ?>
<div class="form-group">
                    <label for="ce-phone">Téléphone</label>
                    <input type="tel" id="ce-phone" placeholder="+33 6 12 34 56 78" data-recap="Téléphone">
                </div>
<div class="form-group">
                    <label for="ce-phone2">Téléphone 2</label>
                    <input type="tel" id="ce-phone2" placeholder="Fixe, travail…" data-recap="Téléphone 2">
                </div>
<div class="form-group">
                <label for="ce-email">E-mail</label>
                <input type="email" id="ce-email" placeholder="jean@exemple.fr" data-recap="E-mail">
            </div>
<?php Ui::wizardStep('Où habite-t-il ?', 'Adresse et date de naissance.', 'Adresse'); ?>
<div class="form-group">
                <label for="ce-address">Adresse postale</label>
                <textarea id="ce-address" rows="2" placeholder="123 rue de Paris, 75001 Paris" data-recap="Adresse postale"></textarea>
            </div>
<div class="form-group">
                <label for="ce-birthday">Date de naissance</label>
                <input type="date" id="ce-birthday" data-recap="Date de naissance">
            </div>
<?php Ui::wizardStep('Autre chose ?', 'Notes, et garde alternée si c\'est lié.', 'Notes'); ?>
<div class="form-group">
                <label for="ce-notes">Notes</label>
                <textarea id="ce-notes" rows="2" placeholder="Informations complémentaires…" data-recap="Notes"></textarea>
            </div>
<?php if (!empty($custodySchedules)): ?>
            <div class="form-group">
                <label class="radio-option" style="border:none;padding:0">
                    <input type="checkbox" id="ce-custody-toggle" onchange="document.getElementById('ce-custody-select-wrap').style.display = this.checked ? '' : 'none'">
                    <span>Garde alternée</span>
                </label>
                <div id="ce-custody-select-wrap" style="display:none;margin-top:.4rem">
                    <?php foreach ($custodySchedules as $cs): ?>
                        <label class="radio-option">
                            <input type="checkbox" class="ce-custody-child-cb" value="<?= (int)$cs['id'] ?>">
                            <span><?= htmlspecialchars($cs['child_name']) ?></span>
                        </label>
                    <?php endforeach; ?>
                    <small class="form-hint">Ce contact sera visible par le(s) co-parent(s) à accès restreint des enfants sélectionnés.</small>
                </div>
            </div>
            <?php endif; ?>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<script>
// Pass server-side contacts for initial JS state (system contacts excluded — shown separately)
let contactsData = <?= json_encode($regularContacts) ?>;
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
