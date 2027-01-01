<?php
$pageTitle = 'Coffre-fort de mots de passe';
$extraJs = ['wizard.js', 'bw-crypto.js', 'vaultwarden-vault.js'];
ob_start();

use App\Core\Ui;
?>
<?php Ui::pageStart('Coffre-fort de mots de passe', '🔐'); ?>
    <p style="color:var(--text-muted);font-size:.85rem;margin-top:-.5rem">
        Un coffre-fort chiffré pour vos mots de passe et codes de double authentification,
        hébergé séparément de FamilyBoard (comme Bitwarden) — votre mot de passe maître n'est
        jamais connu de FamilyBoard.
    </p>

    <div class="card settings-section">
        <?php if (empty($user['vault_invited_at'])): ?>
            <button type="button" class="btn btn-primary" id="vault-invite-btn" data-on-click="requestVaultInvite()">Créer mon coffre-fort</button>
        <?php else: ?>
            <p class="alert alert-success" style="margin-bottom:.75rem">
                Invitation envoyée le <?= htmlspecialchars(substr($user['vault_invited_at'], 0, 10)) ?>. Vérifiez vos e-mails
                pour finaliser la création de votre coffre.
            </p>
        <?php endif; ?>
        <a href="<?= htmlspecialchars(\App\Models\VaultwardenSettings::get()['url'] ?? '#') ?>" target="_blank" rel="noopener" class="btn btn-secondary u-mt-sm">
            🔗 Ouvrir mon coffre-fort
        </a>
        <p style="font-size:.8rem;margin-top:.5rem" id="vault-invite-message"></p>
        <p style="color:var(--text-muted);font-size:.78rem;margin-top:.75rem">
            Pour le remplissage automatique des mots de passe, installez l'application ou l'extension
            <a href="https://bitwarden.com/download/" target="_blank" rel="noopener">Bitwarden</a> et connectez-la à votre coffre
            avec l'adresse de votre instance auto-hébergée.
        </p>

        <?php if (!empty($user['vault_invited_at'])): ?>
        <hr style="margin:1rem 0;border-color:var(--border)">
        <div id="bw-locked-panel">
            <button type="button" class="btn btn-secondary" data-on-click="bwOpenUnlockModal()">🔓 Gérer mes identifiants dans FamilyBoard</button>
        </div>
        <div id="bw-unlocked-panel" style="display:none">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.75rem;flex-wrap:wrap;gap:.5rem">
                <strong>Mes identifiants</strong>
                <div style="display:flex;gap:.5rem">
                    <button type="button" class="btn btn-primary btn-sm" data-on-click="bwOpenNewItemModal()">+ Ajouter</button>
                    <button type="button" class="btn btn-secondary btn-sm" data-on-click="bwLock()">🔒 Verrouiller</button>
                </div>
            </div>
            <div id="bw-search-wrap" style="display:none;margin-bottom:.75rem;position:relative">
                <input type="search" id="bw-search" placeholder="🔍 Rechercher un identifiant (nom, identifiant…)"
                       data-on-input="bwFilterItems()" data-on-keydown="bwClearFilter(this)" data-key="Escape"
                       style="width:100%;padding:.55rem .75rem">
            </div>
            <div id="bw-items-list"></div>
        </div>
        <?php endif; ?>
    </div>
<?php Ui::pageEnd(); ?>

<!-- Déverrouiller le coffre Vaultwarden -->
<div class="modal-overlay" id="bw-unlock-modal" style="display:none">
    <div class="modal modal-sm">
        <div class="modal-header">
            <h3>🔓 Déverrouiller mon coffre</h3>
            <button data-on-click="closeModal('bw-unlock-modal')">✕</button>
        </div>
        <div class="modal-body">
            <div id="bw-unlock-kdf-warning" style="display:none;background:color-mix(in srgb, var(--warning) 15%, transparent);border-left:3px solid var(--warning);border-radius:6px;padding:.75rem 1rem;font-size:.85rem">
                Ce compte utilise un type de dérivation de clé (Argon2id) non pris en charge par cette vue intégrée.
                Utilisez le bouton « 🔗 Ouvrir mon coffre-fort » ci-dessus pour y accéder directement.
            </div>
            <div class="form-group" id="bw-unlock-password-group" style="display:none">
                <label>Mot de passe maître</label>
                <input type="password" id="bw-unlock-password" data-on-keydown="bwUnlock()" data-key="Enter">
                <small class="form-hint">Jamais envoyé à FamilyBoard — tout le déchiffrement se fait dans votre navigateur.</small>
            </div>
            <p style="color:var(--danger);font-size:.85rem" id="bw-unlock-error"></p>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" data-on-click="closeModal('bw-unlock-modal')">Annuler</button>
            <button class="btn btn-primary" id="bw-unlock-submit" style="display:none" data-on-click="bwUnlock()">Déverrouiller</button>
        </div>
    </div>
</div>

<!-- Ajouter/modifier un identifiant -->
<?php Ui::wizardStart('bw-item-modal', 'Nouvel identifiant', 'bwSaveItem()', ['icon' => '🔑']); ?>
<input type="hidden" id="bw-item-idx">
<?php Ui::wizardStep('Quel compte ?', 'Le nom du service et votre identifiant.', 'Compte'); ?>
<div class="form-group">
                <label for="bw-item-name">Nom</label>
                <input type="text" id="bw-item-name" placeholder="Netflix, impôts.gouv.fr…" data-recap="Nom" required>
            </div>
<div class="form-group">
                <label for="bw-item-username">Identifiant / e-mail</label>
                <input type="text" id="bw-item-username" data-recap="Identifiant / e-mail">
            </div>
<?php Ui::wizardStep('Quel mot de passe ?', 'Il est chiffré avant l\'envoi.', 'Mot de passe'); ?>
<div class="form-group">
                <label for="bw-item-password">Mot de passe</label>
                <input type="text" id="bw-item-password" style="font-family:monospace" data-recap="Mot de passe">
            </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<script nonce="<?= \App\Core\Csp::nonce() ?>">
const BW_USER_EMAIL = <?= json_encode($user['email']) ?>;

async function requestVaultInvite() {
    const btn = document.getElementById('vault-invite-btn');
    const msg = document.getElementById('vault-invite-message');
    btn.disabled = true;
    btn.textContent = 'Envoi en cours…';
    const r = await apiFetch(BASE_URL + '/settings/vault/invite', { method: 'POST' });
    if (r.success) {
        if (r.already_existed) {
            Dialog.toast('Vous avez déjà un coffre sur cette instance — vous pouvez le gérer ci-dessous.', 'success');
            setTimeout(() => window.location.reload(), 1800);
            return;
        }
        window.location.reload();
        return;
    }
    msg.style.color = 'var(--danger)';
    msg.textContent = r.error || 'Erreur lors de l\'envoi de l\'invitation.';
    btn.disabled = false;
    btn.textContent = 'Créer mon coffre-fort';
}
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
