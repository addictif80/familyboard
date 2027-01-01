<!-- Consentements -->
<div class="card settings-section" id="consents">
    <h3>✅ Vos choix</h3>
    <p class="set-intro">Ce que vous avez autorisé. Chaque changement est daté, et vous pouvez revenir dessus à tout moment.</p>
    <form method="POST" action="<?= BASE_URL ?>/settings/consents"><?= \App\Core\Csrf::field() ?>
        <label class="consent-row">
            <input type="checkbox" name="location_tracking_enabled" value="1" <?= $consents['location']['value'] ? 'checked' : '' ?>>
            <span>Suivi de position pour les minuteurs
                <small>Permet de savoir si quelqu'un est à la maison quand un minuteur se termine (alerte différée). Position mise à jour pendant que l'app est ouverte, jamais conservée en historique.</small>
                <small><?= $consents['location']['at'] ? 'Dernier changement : ' . \App\Core\DateHelper::fromUtc($consents['location']['at'], 'd/m/Y') : 'Par défaut, jamais modifié' ?></small></span>
        </label>
        <label class="consent-row">
            <input type="checkbox" name="newsletter_opt_in" value="1" <?= $consents['newsletter']['value'] ? 'checked' : '' ?>>
            <span>Recevoir la newsletter FamilyBoard
                <small>Nouveautés produit, de temps en temps. Désinscription en un clic à tout moment.</small>
                <small><?= $consents['newsletter']['at'] ? 'Dernier changement : ' . \App\Core\DateHelper::fromUtc($consents['newsletter']['at'], 'd/m/Y') : 'Jamais modifié' ?></small></span>
        </label>
        <div class="set-actions"><button type="submit" class="btn btn-primary">Enregistrer</button></div>
    </form>
</div>

    <!-- Mes données -->
    <div class="card settings-section">
        <h3>📁 Mes données</h3>
        <p class="set-intro">
            Téléchargez une archive de vos données (profil, événements, tâches, documents…) au format ZIP.
        </p>
        <div style="display:flex;gap:.6rem;flex-wrap:wrap">
            <a href="<?= BASE_URL ?>/settings/export?scope=mine" class="btn btn-secondary">📥 Télécharger mes données</a>
            <?php if ($user['role'] === 'admin'): ?>
                <a href="<?= BASE_URL ?>/settings/export?scope=family" class="btn btn-secondary" style="white-space:normal;height:auto;text-align:left">📦 Télécharger les données de toute la famille</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$isCoparentSettings): ?>
    <!-- Témoignage -->
    <div class="card settings-section">
        <h3>💬 Partagez votre avis</h3>
        <p class="set-intro">
            Votre témoignage pourra être publié sur la page d'accueil pour aider d'autres familles
            à découvrir FamilyBoard (après validation par notre équipe).
        </p>
        <div class="form-group">
            <label>Votre témoignage</label>
            <textarea id="testimonial-content" rows="3" maxlength="1000" placeholder="Ce que FamilyBoard a changé pour votre famille…"></textarea>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>Votre rôle (optionnel)</label>
                <input type="text" id="testimonial-role" placeholder="Maman de 2 enfants…">
            </div>
            <div class="form-group">
                <label>Note (optionnel)</label>
                <select id="testimonial-rating">
                    <option value="">—</option>
                    <?php for ($i = 5; $i >= 1; $i--): ?>
                        <option value="<?= $i ?>"><?= str_repeat('⭐', $i) ?></option>
                    <?php endfor; ?>
                </select>
            </div>
        </div>
        <button type="button" class="btn btn-secondary" data-on-click="submitTestimonial()">Envoyer mon témoignage</button>
        <?php if (!empty($myTestimonials)): ?>
        <table class="admin-table set-mt">
            <thead><tr><th>Témoignage</th><th>Statut</th></tr></thead>
            <tbody>
            <?php foreach ($myTestimonials as $t): ?>
                <tr>
                    <td><?= htmlspecialchars(mb_strimwidth($t['content'], 0, 100, '…')) ?></td>
                    <td>
                        <?php if ($t['status'] === 'approved'): ?>✅ Publié
                        <?php elseif ($t['status'] === 'rejected'): ?>Non retenu
                        <?php else: ?>⏳ En attente
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
<?php endif; ?>

    <!-- Zone dangereuse -->
    <div class="card settings-section" style="border:1px solid var(--danger)">
        <h3 style="color:var(--danger)">⚠️ Zone dangereuse</h3>
        <p class="set-intro">
            Supprimer votre compte est définitif et irréversible.
            <?php if ($user['role'] === 'admin' && count($members) > 1): ?>
                En tant qu'administrateur, vous devrez transférer ce rôle à un autre membre ou supprimer toute la famille.
            <?php elseif ($user['role'] === 'admin'): ?>
                Vous êtes le seul membre de cette famille : supprimer votre compte supprimera aussi toute la famille et ses données.
            <?php endif; ?>
        </p>
        <button type="button" class="btn btn-danger" data-on-click="openDeleteAccountModal()">🗑 Supprimer mon compte</button>
    </div>

<!-- Delete account modal -->
<div class="modal-overlay" id="delete-account-modal" style="display:none">
    <div class="modal">
        <div class="modal-header">
            <h3>⚠️ Supprimer mon compte</h3>
            <button data-on-click="closeModal('delete-account-modal')">✕</button>
        </div>
        <div class="modal-body">
            <div id="dam-admin-choice" style="display:none">
                <p>Vous êtes administrateur de cette famille. Avant de supprimer votre compte, choisissez :</p>
                <div class="form-group">
                    <label><input type="radio" name="dam-action" value="transfer" checked> Transférer le rôle admin à :</label>
                    <select id="dam-transfer-target"></select>
                </div>
                <div class="form-group">
                    <label><input type="radio" name="dam-action" value="delete_family"> Supprimer toute la famille et toutes ses données (irréversible)</label>
                </div>
            </div>
            <div id="dam-simple-notice" style="display:none">
                <p id="dam-simple-text"></p>
            </div>
            <div class="form-group">
                <label>Tapez <strong>SUPPRIMER</strong> pour confirmer</label>
                <input type="text" id="dam-confirm-text" placeholder="SUPPRIMER" autocomplete="off">
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" data-on-click="closeModal('delete-account-modal')">Annuler</button>
            <button class="btn btn-danger" data-on-click="confirmDeleteAccount()">Supprimer définitivement</button>
        </div>
    </div>
</div>

<script nonce="<?= \App\Core\Csp::nonce() ?>">
// ── Suppression de compte ───────────────────────────────────────
const DAM_IS_ADMIN = <?= $user['role'] === 'admin' ? 'true' : 'false' ?>;
const DAM_OTHER_MEMBERS = <?= json_encode(array_values(array_map(
    fn($m) => ['id' => $m['id'], 'name' => $m['name']],
    array_filter($members, fn($m) => (int)$m['id'] !== (int)$user['id'])
))) ?>;

function openDeleteAccountModal() {
    document.getElementById('dam-confirm-text').value = '';
    document.getElementById('dam-admin-choice').style.display = 'none';
    document.getElementById('dam-simple-notice').style.display = 'none';

    if (DAM_IS_ADMIN && DAM_OTHER_MEMBERS.length > 0) {
        const sel = document.getElementById('dam-transfer-target');
        sel.innerHTML = DAM_OTHER_MEMBERS.map(m => `<option value="${m.id}">${escapeHtml(m.name)}</option>`).join('');
        document.getElementById('dam-admin-choice').style.display = '';
    } else {
        document.getElementById('dam-simple-text').textContent = DAM_IS_ADMIN
            ? "Vous êtes le seul membre de cette famille : la suppression de votre compte supprimera aussi toute la famille et ses données."
            : "Votre compte et les données que vous avez créées seront définitivement supprimés.";
        document.getElementById('dam-simple-notice').style.display = '';
    }
    openModal('delete-account-modal');
}

async function confirmDeleteAccount() {
    if (document.getElementById('dam-confirm-text').value.trim().toUpperCase() !== 'SUPPRIMER') {
        Dialog.toast('Tapez SUPPRIMER pour confirmer.', 'error');
        return;
    }
    const body = {};
    if (DAM_IS_ADMIN && DAM_OTHER_MEMBERS.length > 0) {
        const action = document.querySelector('input[name="dam-action"]:checked').value;
        body.action = action;
        if (action === 'transfer') body.transfer_to_user_id = document.getElementById('dam-transfer-target').value;
    }
    const r = await apiFetch(BASE_URL + '/settings/delete-account', { method: 'POST', body: JSON.stringify(body) });
    if (r.success) {
        window.location.href = r.redirect || (BASE_URL + '/login');
    } else {
        Dialog.toast(r.error || 'Erreur.', 'error');
    }
}
</script>
