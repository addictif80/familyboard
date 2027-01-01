<?php
/**
 * Écran affiché à la place d'un module (Documents, Albums, Calendrier, Contacts) tant que ce
 * membre n'a pas connecté son propre espace Nextcloud (voir BaseController::
 * blockedWithoutNextcloudStorage() / Settings\StorageController::connectNextcloudStorage()) — sans quoi
 * ses écritures passeraient par le compte admin partagé plutôt que sa propre identité.
 */
?>
<div class="card" style="max-width:480px;margin:3rem auto;padding:2rem;text-align:center">
    <div style="font-size:3rem;margin-bottom:.5rem">🔒</div>
    <h2 style="margin-top:0">Connectez votre espace de stockage</h2>
    <p style="color:var(--text-muted)">
        Pour des raisons de sécurité, ce module a besoin que vous connectiez votre propre accès
        à l'espace de stockage familial avant de pouvoir l'utiliser — une seule fois, en
        confirmant votre mot de passe FamilyBoard actuel.
    </p>
    <div class="form-group" style="text-align:left;margin-top:1.5rem">
        <label>Mot de passe FamilyBoard</label>
        <input type="password" id="connect-storage-password" autocomplete="current-password" placeholder="••••••••" data-on-keydown="connectNextcloudStorage()" data-key="Enter">
    </div>
    <p id="connect-storage-error" style="color:var(--danger,#E74C3C);font-size:.85rem;display:none"></p>
    <button class="btn btn-primary" id="connect-storage-btn" data-on-click="connectNextcloudStorage()" style="width:100%;margin-top:.5rem">
        Connecter mon espace de stockage
    </button>
</div>

<script nonce="<?= \App\Core\Csp::nonce() ?>">
async function connectNextcloudStorage() {
    const input = document.getElementById('connect-storage-password');
    const errorEl = document.getElementById('connect-storage-error');
    const btn = document.getElementById('connect-storage-btn');
    const password = input.value;
    if (!password) {
        errorEl.textContent = 'Mot de passe requis.';
        errorEl.style.display = 'block';
        return;
    }
    btn.disabled = true;
    errorEl.style.display = 'none';
    const result = await apiFetch(BASE_URL + '/api/settings/connect-nextcloud-storage', {
        method: 'POST',
        body: JSON.stringify({ password }),
    });
    if (result.success) {
        window.location.reload();
    } else {
        errorEl.textContent = result.error || 'Connexion impossible.';
        errorEl.style.display = 'block';
        btn.disabled = false;
    }
}
</script>
