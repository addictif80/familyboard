// ---- Déconnexion de tous les appareils ----
async function confirmLogoutAllDevices() {
    const ok = await Dialog.confirm('Déconnecter tous les appareils, y compris celui-ci ? Vous devrez vous reconnecter.');
    if (!ok) return;
    const r = await apiFetch(BASE_URL + '/settings/logout-all-devices', { method: 'POST' });
    if (!r.success) {
        Dialog.toast(r.error || 'Erreur.', 'error');
        return;
    }
    submitLogout();
}

// ---- Double authentification (2FA) ----
function tfaShowStatus(mode) {
    ['none', 'totp', 'email'].forEach(m => {
        const el = document.getElementById('tfa-status-' + m);
        if (el) el.style.display = m === mode ? 'block' : 'none';
    });
    document.getElementById('tfa-totp-setup').style.display = 'none';
}

async function startTfaTotpSetup() {
    const r = await apiFetch(BASE_URL + '/settings/2fa/totp/start', { method: 'POST' });
    if (!r.success) {
        Dialog.toast(r.error || 'Erreur.', 'error');
        return;
    }
    document.getElementById('tfa-totp-secret').textContent = r.secret;
    document.getElementById('tfa-totp-code').value = '';
    document.getElementById('tfa-totp-setup').style.display = 'block';

    const qrEl = document.getElementById('tfa-totp-qrcode');
    qrEl.innerHTML = '';
    if (typeof qrcode === 'function') {
        // La clé ne quitte jamais le navigateur : le QR code est généré localement,
        // pas via un service tiers (qui verrait le secret 2FA en clair).
        const qr = qrcode(0, 'M');
        qr.addData(r.uri);
        qr.make();
        qrEl.innerHTML = qr.createSvgTag(5);
    }
}

function cancelTfaTotpSetup() {
    document.getElementById('tfa-totp-setup').style.display = 'none';
}

async function confirmTfaTotpSetup() {
    const code = document.getElementById('tfa-totp-code').value.trim();
    const r = await apiFetch(BASE_URL + '/settings/2fa/totp/confirm', {
        method: 'POST',
        body: JSON.stringify({ code }),
    });
    if (!r.success) {
        Dialog.toast(r.error || 'Code invalide.', 'error');
        return;
    }
    Dialog.toast('Double authentification activée.', 'success');
    tfaShowStatus('totp');
}

async function enableTfaEmail() {
    const r = await apiFetch(BASE_URL + '/settings/2fa/email/enable', { method: 'POST' });
    if (!r.success) {
        Dialog.toast(r.error || 'Erreur.', 'error');
        return;
    }
    Dialog.toast('Double authentification activée par email.', 'success');
    tfaShowStatus('email');
}

function openTfaDisableModal() {
    document.getElementById('tfa-disable-password').value = '';
    openModal('tfa-disable-modal');
}

async function confirmTfaDisable() {
    const password = document.getElementById('tfa-disable-password').value;
    const r = await apiFetch(BASE_URL + '/settings/2fa/disable', {
        method: 'POST',
        body: JSON.stringify({ password }),
    });
    if (!r.success) {
        Dialog.toast(r.error || 'Erreur.', 'error');
        return;
    }
    closeModal('tfa-disable-modal');
    Dialog.toast('Double authentification désactivée.', 'success');
    tfaShowStatus('none');
}

// ---- Push notifications toggle ----
async function refreshPushStatus() {
    const btn = document.getElementById('push-toggle-btn');
    const status = document.getElementById('push-status');
    if (!btn || !status) return;

    const { state, message } = await checkPushStatus();

    status.textContent = message;
    status.classList.toggle('push-status-warn', state === 'ios-not-installed' || state === 'blocked' || state === 'not-enabled');

    switch (state) {
        case 'unsupported':
        case 'blocked':
            btn.disabled = true;
            btn.textContent = 'Activer les notifications push';
            break;
        case 'ios-not-installed':
            btn.disabled = false; // clicking still explains what to do, via subscribeToPush's guard
            btn.textContent = 'Activer les notifications push';
            break;
        case 'enabled':
            btn.disabled = false;
            btn.textContent = 'Désactiver les notifications push';
            break;
        default: // not-enabled
            btn.disabled = false;
            btn.textContent = 'Activer les notifications push';
    }
}

async function togglePushNotifications() {
    if (!('serviceWorker' in navigator) || !('PushManager' in window)) return;
    const reg = await navigator.serviceWorker.ready;
    const sub = await reg.pushManager.getSubscription();
    if (sub) {
        await unsubscribeFromPush();
    } else {
        await subscribeToPush();
    }
    refreshPushStatus();
}

refreshPushStatus();

// ---- Envoi d'une notification aux membres de la famille (admin) ----
async function sendFamilyNotification(evt) {
    evt.preventDefault();
    const titleInput = document.getElementById('notify-title');
    const messageInput = document.getElementById('notify-message');
    const includeCoparentInput = document.getElementById('notify-include-coparent');
    const resultEl = document.getElementById('family-notify-result');

    const title = titleInput.value.trim();
    const message = messageInput.value.trim();
    if (!title || !message) return;

    const r = await apiFetch(BASE_URL + '/settings/notify', {
        method: 'POST',
        body: JSON.stringify({
            title,
            message,
            include_coparent: !!(includeCoparentInput && includeCoparentInput.checked),
        }),
    });

    if (!r.success) {
        Dialog.toast(r.error || 'Erreur.', 'error');
        return;
    }

    resultEl.innerHTML = `<div class="alert alert-success">Notification envoyée à ${r.count} membre(s).</div>`;
    titleInput.value = '';
    messageInput.value = '';
    if (includeCoparentInput) includeCoparentInput.checked = false;
}

// ---- Accès baby-sitter ----
async function createSitterLink() {
    const labelInput = document.getElementById('sitter-label');
    const label = labelInput.value.trim();
    const hours = parseInt(document.getElementById('sitter-hours').value, 10);
    const instructionsInput = document.getElementById('sitter-instructions');
    const instructions = instructionsInput.value.trim();
    const r = await apiFetch(BASE_URL + '/api/sitter/links', {
        method: 'POST',
        body: JSON.stringify({ label, hours, instructions }),
    });
    if (!r.success) {
        Dialog.toast(r.error || 'Erreur.', 'error');
        return;
    }
    instructionsInput.value = '';

    // Stays on screen (no auto-dismiss / no reload) so there's time to copy the link.
    document.getElementById('sitter-new-link').innerHTML = `
        <div class="alert alert-success">
            <div style="margin-bottom:.5rem">Lien créé pour « ${escapeHtml(r.link.label)} » :</div>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap">
                <input type="text" readonly value="${escapeHtml(r.link.url)}"
                       style="flex:1;min-width:200px" data-on-click="fb.select(this)">
                <button type="button" class="btn btn-secondary btn-sm" data-on-click="copyCode(this.dataset.url)" data-url="${escapeHtml(r.link.url)}">📋 Copier</button>
            </div>
        </div>`;
    labelInput.value = '';

    const list = document.getElementById('sitter-links-list');
    const empty = list.querySelector('p');
    if (empty) empty.remove();
    const div = document.createElement('div');
    div.className = 'member-item';
    div.dataset.sitterId = r.link.id;
    div.innerHTML = `
        <div class="member-info">
            <strong>${escapeHtml(r.link.label)}</strong>
            <small>✅ Actif · expire le ${new Date(r.link.expires_at.replace(' ', 'T') + 'Z').toLocaleString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: APP_TIMEZONE })}</small>
        </div>
        <button class="btn btn-danger btn-sm" data-on-click="revokeSitterLink(${r.link.id})">Révoquer</button>
    `;
    list.prepend(div);
}

async function revokeSitterLink(id) {
    const ok = await Dialog.confirm('Révoquer ce lien ? Il ne sera plus utilisable.');
    if (!ok) return;
    const r = await apiFetch(BASE_URL + '/api/sitter/links/' + id + '/revoke', { method: 'POST' });
    if (r.success) window.location.reload();
}

// ---- Écran mural (mode kiosque) ----
async function createKioskLink() {
    const labelInput = document.getElementById('kiosk-label');
    const label = labelInput.value.trim();
    const r = await apiFetch(BASE_URL + '/api/kiosk/links', {
        method: 'POST',
        body: JSON.stringify({ label }),
    });
    if (!r.success) {
        Dialog.toast(r.error || 'Erreur.', 'error');
        return;
    }

    // Stays on screen (no auto-dismiss / no reload) so there's time to copy the link.
    document.getElementById('kiosk-new-link').innerHTML = `
        <div class="alert alert-success">
            <div style="margin-bottom:.5rem">Accès créé pour « ${escapeHtml(r.link.label)} » — ouvrez ce lien sur la tablette :</div>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap">
                <input type="text" readonly value="${escapeHtml(r.link.url)}"
                       style="flex:1;min-width:200px" data-on-click="fb.select(this)">
                <button type="button" class="btn btn-secondary btn-sm" data-on-click="copyCode(this.dataset.url)" data-url="${escapeHtml(r.link.url)}">📋 Copier</button>
                <a href="${escapeHtml(r.link.url)}" target="_blank" class="btn btn-secondary btn-sm">Ouvrir</a>
            </div>
        </div>`;
    labelInput.value = '';

    const list = document.getElementById('kiosk-links-list');
    const empty = list.querySelector('p');
    if (empty) empty.remove();
    const div = document.createElement('div');
    div.className = 'member-item';
    div.dataset.kioskId = r.link.id;
    div.innerHTML = `
        <div class="member-info">
            <strong>${escapeHtml(r.link.label)}</strong>
            <small>✅ Actif · créé le ${new Date(r.link.created_at.replace(' ', 'T') + 'Z').toLocaleDateString('fr-FR', { timeZone: APP_TIMEZONE })}</small>
        </div>
        <button class="btn btn-secondary btn-sm" data-on-click="showKioskLinkModal(this.dataset.token, this.dataset.code, this.dataset.label)" data-token="${escapeHtml(r.link.token)}" data-code="${escapeHtml(r.link.short_code)}" data-label="${escapeHtml(r.link.label)}">🔗 Voir le lien</button>
        <button class="btn btn-danger btn-sm" data-on-click="revokeKioskLink(${r.link.id})">Révoquer</button>
    `;
    list.prepend(div);
}

async function revokeKioskLink(id) {
    const ok = await Dialog.confirm('Révoquer cet accès écran mural ? La tablette ne pourra plus afficher les données de la famille.');
    if (!ok) return;
    const r = await apiFetch(BASE_URL + '/api/kiosk/links/' + id + '/revoke', { method: 'POST' });
    if (r.success) window.location.reload();
}

function showKioskLinkModal(token, shortCode, label) {
    const url = window.location.origin + BASE_URL + '/kiosk/' + token;
    document.getElementById('kiosk-link-modal-title').textContent = 'Écran mural — ' + label;
    const container = document.getElementById('kiosk-qr-container');
    container.innerHTML = '';
    const qr = qrcode(0, 'M');
    qr.addData(url);
    qr.make();
    container.innerHTML = qr.createSvgTag({ cellSize: 5, margin: 4 });
    document.getElementById('kiosk-qr-link').textContent = url;
    document.getElementById('kiosk-qr-open-link').href = url;
    document.getElementById('kiosk-qr-copy-btn').onclick = () => copyCode(url);
    document.getElementById('kiosk-short-code').textContent = shortCode.replace(/(\d{3})(\d{3})/, '$1 $2');
    openModal('kiosk-link-modal');
}

// ── Domicile (minuteurs) ────────────────────────────────────
function setHomeLocation() {
    const status = document.getElementById('home-location-status');
    if (!('geolocation' in navigator)) {
        status.textContent = "❌ La géolocalisation n'est pas supportée par ce navigateur.";
        return;
    }
    status.textContent = '⏳ Localisation en cours…';
    navigator.geolocation.getCurrentPosition(
        async pos => {
            const r = await apiFetch(BASE_URL + '/settings/home-location', {
                method: 'POST',
                body: JSON.stringify({ lat: pos.coords.latitude, lng: pos.coords.longitude }),
            });
            if (r.success) {
                status.textContent = '✅ Domicile enregistré.';
                setTimeout(() => window.location.reload(), 800);
            } else {
                status.textContent = '❌ ' + (r.error || 'Erreur.');
            }
        },
        err => { status.textContent = '❌ Impossible d\'obtenir votre position : ' + err.message; },
        { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 }
    );
}

// ---- Enfants de la famille (registre central) ----

function openEditFamilyChildForm(child) {
    document.getElementById('family-child-id').value = child.id;
    document.getElementById('family-child-name').value = child.name;
    document.getElementById('family-child-birthdate').value = child.birth_date || '';
    document.getElementById('family-child-color').value = child.color || '#4A90D9';
    document.getElementById('family-child-form-cancel').style.display = '';
    document.getElementById('family-child-name').scrollIntoView({ behavior: 'smooth', block: 'center' });
}

function resetFamilyChildForm() {
    document.getElementById('family-child-id').value = '';
    document.getElementById('family-child-name').value = '';
    document.getElementById('family-child-birthdate').value = '';
    document.getElementById('family-child-color').value = '#4A90D9';
    document.getElementById('family-child-form-cancel').style.display = 'none';
}

async function saveFamilyChild() {
    const name = document.getElementById('family-child-name').value.trim();
    if (!name) { Dialog.toast('Le nom est requis.', 'error'); return; }
    const payload = {
        name,
        birth_date: document.getElementById('family-child-birthdate').value,
        color: document.getElementById('family-child-color').value,
    };
    const id = document.getElementById('family-child-id').value;
    const url = id ? `${BASE_URL}/api/children/${id}` : `${BASE_URL}/api/children`;
    const r = await apiFetch(url, { method: 'POST', body: JSON.stringify(payload) });
    if (r.success) {
        window.location.reload();
    } else {
        Dialog.toast(r.error || 'Erreur.', 'error');
    }
}

async function deleteFamilyChild(id) {
    const ok = await Dialog.confirm('Supprimer cet enfant du registre familial ? Les données déjà saisies dans les modules (scolaire, nounou, garde alternée, bébé) sont conservées, seulement dépliées de cette fiche.');
    if (!ok) return;
    const r = await apiFetch(`${BASE_URL}/api/children/${id}/delete`, { method: 'POST' });
    if (r.success) window.location.reload();
    else Dialog.toast(r.error || 'Erreur.', 'error');
}

// ---- Synchronisation du calendrier avec le téléphone ----

function renderCalendarSync(url) {
    document.getElementById('calendar-sync-url').value = url;
    const qrEl = document.getElementById('calendar-sync-qr');
    qrEl.innerHTML = '';
    const qr = qrcode(0, 'M');
    qr.addData(url);
    qr.make();
    qrEl.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 2 });
    document.getElementById('calendar-sync-result').style.display = '';
}

async function showCalendarSync() {
    const r = await apiFetch(BASE_URL + '/api/calendar-feed/token', { method: 'POST' });
    if (r.success) renderCalendarSync(r.url);
    else Dialog.toast(r.error || 'Erreur.', 'error');
}

async function regenerateCalendarSync() {
    const ok = await Dialog.confirm("Régénérer le lien ? L'ancien arrêtera immédiatement de se mettre à jour sur tout appareil déjà abonné.");
    if (!ok) return;
    const r = await apiFetch(BASE_URL + '/api/calendar-feed/regenerate', { method: 'POST' });
    if (r.success) { renderCalendarSync(r.url); Dialog.toast('Nouveau lien généré.', 'success'); }
    else Dialog.toast(r.error || 'Erreur.', 'error');
}

function copyCalendarSyncUrl() {
    const input = document.getElementById('calendar-sync-url');
    input.select();
    navigator.clipboard?.writeText(input.value);
    Dialog.toast('Lien copié.', 'success');
}

async function submitTestimonial() {
    const content = document.getElementById('testimonial-content').value.trim();
    if (!content) { Dialog.toast('Un témoignage est requis.', 'error'); return; }
    const payload = {
        content,
        author_role: document.getElementById('testimonial-role').value,
        rating: document.getElementById('testimonial-rating').value,
    };
    const r = await apiFetch(`${BASE_URL}/settings/testimonial`, { method: 'POST', body: JSON.stringify(payload) });
    if (r.success) {
        Dialog.toast('Merci pour votre témoignage !', 'success');
        window.location.reload();
    } else {
        Dialog.toast(r.error || 'Erreur.', 'error');
    }
}


// ═══ Fonctions déplacées de l'ancien templates/settings/index.php (chaque page n'utilise que les siennes) ═══
function copyCode(code) {
    navigator.clipboard.writeText(code).then(() => Dialog.toast('Code copié !'));
}
function previewAvatar(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = e => {
            const el = document.getElementById('avatar-preview');
            el.innerHTML = '<img src="' + e.target.result + '" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:50%">';
        };
        reader.readAsDataURL(input.files[0]);
    }
}
async function sendInvitation() {
    const email = document.getElementById('invite-email').value.trim();
    if (!email) { Dialog.toast('Entrez une adresse email.', 'error'); return; }
    const r = await apiFetch(BASE_URL + '/api/settings/invite', { method: 'POST', body: JSON.stringify({ email }) });
    if (r.success) {
        Dialog.toast('Invitation envoyée à ' + email + ' !');
        document.getElementById('invite-email').value = '';
    } else {
        Dialog.toast(r.error || 'Erreur lors de l\'envoi.', 'error');
    }
}

// ── Familles amies ────────────────────────────────────────────
async function sendFriendRequest() {
    const input = document.getElementById('friend-code-input');
    const code = input.value.trim();
    if (!code) { Dialog.toast('Entrez un code famille.', 'error'); return; }
    const r = await apiFetch(BASE_URL + '/api/friends/request', { method: 'POST', body: JSON.stringify({ code }) });
    if (r.success) {
        Dialog.toast('Demande envoyée !');
        input.value = '';
        setTimeout(() => location.reload(), 800);
    } else {
        Dialog.toast(r.error || 'Erreur lors de l\'envoi.', 'error');
    }
}
async function respondFriendRequest(id, decision) {
    const r = await apiFetch(BASE_URL + '/api/friends/' + id + '/' + decision, { method: 'POST' });
    if (r.success) location.reload();
    else Dialog.toast('Erreur.', 'error');
}
async function removeFriendFamily(id, name) {
    if (!confirm('Retirer ' + name + ' de vos familles amies ? Les événements déjà partagés entre vous disparaîtront.')) return;
    const r = await apiFetch(BASE_URL + '/api/friends/' + id + '/remove', { method: 'POST' });
    if (r.success) location.reload();
    else Dialog.toast('Erreur.', 'error');
}

// ── City autocomplete ──────────────────────────────────────────
(function () {
    const input = document.getElementById('city-ac-input');
    const list  = document.getElementById('city-ac-list');
    if (!input) return;

    let timer = null;
    let activeIdx = -1;

    input.addEventListener('input', () => {
        clearTimeout(timer);
        const q = input.value.trim();
        if (q.length < 2) { hide(); return; }
        timer = setTimeout(() => fetchCities(q), 280);
    });

    input.addEventListener('keydown', e => {
        const items = list.querySelectorAll('li');
        if (!items.length) return;
        if (e.key === 'ArrowDown') { e.preventDefault(); setActive(activeIdx + 1, items); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); setActive(activeIdx - 1, items); }
        else if (e.key === 'Enter' && activeIdx >= 0) { e.preventDefault(); items[activeIdx].click(); }
        else if (e.key === 'Escape') { hide(); }
    });

    document.addEventListener('click', e => {
        if (!e.target.closest('#city-ac-wrap')) hide();
    });

    async function fetchCities(q) {
        try {
            const url = 'https://geocoding-api.open-meteo.com/v1/search?name=' +
                encodeURIComponent(q) + '&count=6&language=fr&format=json';
            const res  = await fetch(url);
            const data = await res.json();
            render(data.results || []);
        } catch (_) { hide(); }
    }

    function render(results) {
        if (!results.length) { hide(); return; }
        activeIdx = -1;
        list.innerHTML = '';
        results.forEach(r => {
            const parts = [r.name];
            if (r.admin1) parts.push(r.admin1);
            if (r.country) parts.push(r.country);
            const label = parts.join(', ');
            const li = document.createElement('li');
            li.className = 'city-ac-item';
            li.innerHTML = '<span class="city-ac-name">' + esc(r.name) + '</span>' +
                           '<span class="city-ac-sub">' + esc(parts.slice(1).join(', ')) + '</span>';
            li.addEventListener('mousedown', e => { e.preventDefault(); select(r.name); });
            list.appendChild(li);
        });
        list.style.display = 'block';
    }

    function select(name) {
        input.value = name;
        hide();
    }

    function setActive(idx, items) {
        items.forEach(i => i.classList.remove('active'));
        activeIdx = Math.max(0, Math.min(idx, items.length - 1));
        items[activeIdx].classList.add('active');
        input.value = items[activeIdx].querySelector('.city-ac-name').textContent;
    }

    function hide() { list.style.display = 'none'; activeIdx = -1; }

    function esc(s) {
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
    }
})();


// ---- Appareils connectés / notifications push : repérer l'appareil courant ----
document.addEventListener('DOMContentLoaded', async () => {
    const rows = document.querySelectorAll('[data-push-endpoint]');
    if (!rows.length || !('serviceWorker' in navigator) || !('PushManager' in window)) return;
    try {
        const reg = await navigator.serviceWorker.ready;
        const sub = await reg.pushManager.getSubscription();
        if (!sub) return;
        rows.forEach(r => {
            if (r.dataset.pushEndpoint === sub.endpoint) {
                r.classList.add('is-current');
                const tag = r.querySelector('[data-current-tag]');
                if (tag) tag.hidden = false;
            }
        });
    } catch (_) { /* navigateur sans service worker : rien à marquer */ }
});

// ---- Thème du compte : mémorisé côté serveur pour suivre l'utilisateur d'un appareil à l'autre ----
/** Marque le bouton de thème choisi (état visuel + aria-pressed) puis enregistre le thème du compte. */
function selectThemeChoice(btn, theme) {
    btn.parentNode.querySelectorAll('.theme-choice').forEach(b => { b.classList.remove('active'); b.setAttribute('aria-pressed', 'false'); });
    btn.classList.add('active');
    btn.setAttribute('aria-pressed', 'true');
    setAccountTheme(theme);
}

async function setAccountTheme(theme) {
    try {
        localStorage.setItem('fb-theme', theme === 'auto' ? '' : theme);
        if (theme === 'auto') localStorage.removeItem('fb-theme');
    } catch (_) {}
    const resolved = theme === 'auto'
        ? (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')
        : theme;
    document.documentElement.setAttribute('data-theme', resolved);
    const r = await apiFetch(BASE_URL + '/api/preferences/theme', { method: 'POST', body: JSON.stringify({ theme }) });
    if (r.success) Dialog.toast('Thème enregistré.');
    else Dialog.toast(r.error || 'Erreur.', 'error');
}

// ---- Favoris du menu (Apparence) : ordre et retrait ; l'ajout se fait avec l'étoile du menu ----
async function saveFavoriteOrder(slugs) {
    const r = await apiFetch(BASE_URL + '/api/nav/favorites', { method: 'POST', body: JSON.stringify({ slugs }) });
    if (!r.success) { Dialog.toast(r.error || 'Erreur.', 'error'); return false; }
    window.location.reload();
    return true;
}
function favoriteSlugs() {
    return Array.from(document.querySelectorAll('[data-fav-list] li[data-slug]')).map(li => li.dataset.slug);
}
function moveFavorite(slug, delta) {
    const slugs = favoriteSlugs();
    const i = slugs.indexOf(slug), j = i + delta;
    if (i < 0 || j < 0 || j >= slugs.length) return;
    [slugs[i], slugs[j]] = [slugs[j], slugs[i]];
    saveFavoriteOrder(slugs);
}
function removeFavorite(slug) {
    saveFavoriteOrder(favoriteSlugs().filter(s => s !== slug));
}

// ---- Raccourcis clavier à une touche (actifs au prochain chargement de page) ----
async function saveShortcuts(enabled) {
    const r = await apiFetch(BASE_URL + '/api/nav/shortcuts', { method: 'POST', body: JSON.stringify({ enabled }) });
    if (r.success) Dialog.toast(enabled ? 'Raccourcis activés.' : 'Raccourcis désactivés.');
    else Dialog.toast(r.error || 'Erreur.', 'error');
}
