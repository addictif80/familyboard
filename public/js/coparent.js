// ============================================
// Vue co-parent à accès restreint
// ============================================

let cpCurrentScheduleId = (typeof CP_SCHEDULES !== 'undefined' && CP_SCHEDULES.length) ? CP_SCHEDULES[0].id : null;
let cpJournalLastId = 0;
let cpJournalPolling = null;
let cpProposalMonth = new Date();
let cpProposalDays = {}; // 'YYYY-MM-DD' -> 1 | 2
let cpEventsCache = [];

function cpCurrentSchedule() {
    return CP_SCHEDULES.find(s => s.id == cpCurrentScheduleId) || CP_SCHEDULES[0];
}

function cpSwitchSchedule(id) {
    cpCurrentScheduleId = parseInt(id);
    cpJournalLastId = 0;
    cpLoadAll();
}

function cpShowTab(panelId) {
    document.querySelectorAll('.coparent-tab').forEach(t => t.classList.toggle('active', t.dataset.panel === panelId));
    document.querySelectorAll('.coparent-panel').forEach(p => p.classList.toggle('active', p.id === panelId));
}

function cpLoadAll() {
    cpLoadCustody();
    cpLoadJournal();
    cpLoadAlbums();
    cpLoadDocuments();
    cpLoadHealth();
    cpLoadEvents();
    cpLoadActivityLog();
    cpLoadLinks();
    cpLoadAdditions();
}

// ── Additions ────────────────────────────────────────────────────────────

async function cpLoadAdditions() {
    const list = document.getElementById('cp-additions-list');
    if (!list) return;
    const r = await apiFetch(BASE_URL + '/api/coparent/additions');
    const additions = r.additions || [];
    if (!additions.length) {
        list.innerHTML = '<p style="color:var(--text-muted);font-size:.85rem">Aucune addition partagée avec vous pour l\'instant.</p>';
        return;
    }
    list.innerHTML = additions.map(a => {
        const statusLabel = { pending: 'En attente de votre réponse', accepted: 'Acceptée', declined: 'Refusée' }[a.status] || a.status;
        const amount = a.is_cagnotte ? '' : (' — votre part : ' + a.share_value + (a.split_mode === 'percentage' ? ' %' : ' €'));
        let actions;
        if (a.status === 'pending') {
            actions = '<button class="btn btn-primary btn-sm" data-on-click="cpRespondAddition(' + a.id + `, 'accept')">Accepter</button>` +
              '<button class="btn btn-secondary btn-sm" data-on-click="cpRespondAddition(' + a.id + `, 'decline')">Refuser</button>`;
        } else if (a.status === 'accepted' && !a.is_cagnotte) {
            // Déclaratif, comme côté famille (additions.js) : pas de vérification, juste une
            // case partagée pour suivre qui a réglé sa part.
            actions = a.paid_at
                ? '<span class="badge" style="background:var(--success)">✅ Payé</span> ' +
                  '<button class="btn btn-secondary btn-sm" data-on-click="cpTogglePaid(' + a.id + ', false)">↺ Annuler</button>'
                : '<button class="btn btn-primary btn-sm" data-on-click="cpTogglePaid(' + a.id + ', true)">Marquer ma part payée</button>';
        } else {
            actions = '<span class="badge">' + statusLabel + '</span>';
        }
        return '<div class="card" style="padding:1rem;margin-bottom:.75rem;display:flex;align-items:center;gap:.75rem;flex-wrap:wrap">' +
            '<div style="flex:1"><strong>' + (a.is_cagnotte ? '🪙 ' : '') + escapeHtml(a.title) + '</strong>' +
            '<div style="color:var(--text-muted);font-size:.82rem">' + escapeHtml(a.family_name) + amount + '</div></div>' +
            actions + '</div>';
    }).join('');
}

async function cpTogglePaid(participantId, paid) {
    const r = await apiFetch(BASE_URL + '/api/additions/participants/' + participantId + '/paid', {
        method: 'POST', body: JSON.stringify({ paid }),
    });
    if (r.success) cpLoadAdditions();
}

async function cpRespondAddition(participantId, decision) {
    const r = await apiFetch(BASE_URL + '/api/additions/participants/' + participantId + '/respond', {
        method: 'POST', body: JSON.stringify({ decision }),
    });
    if (r.success) cpLoadAdditions();
}

// ── Portail de liens ─────────────────────────────────────────────────────

async function cpLoadLinks() {
    const grid = document.getElementById('cp-links-grid');
    if (!grid) return;
    const r = await apiFetch(BASE_URL + '/api/coparent/links');
    const links = r.links || [];
    if (!links.length) {
        grid.innerHTML = '<p style="color:var(--text-muted);font-size:.85rem">Aucun lien partagé avec vous pour l\'instant.</p>';
        return;
    }
    grid.innerHTML = links.map(l => {
        const domain = (() => { try { return new URL(l.url).hostname; } catch (e) { return l.url; } })();
        const thumb = l.image_path
            ? `<div class="link-card-thumb has-image" style="background-image:url('${BASE_URL}${l.image_path}')"></div>`
            : `<div class="link-card-thumb">🔗</div>`;
        return `<div class="link-card">
            <a href="${BASE_URL}/links/${l.id}/go" target="_blank" rel="noopener noreferrer">${thumb}</a>
            <div class="link-card-body">
                <div class="link-card-title"><a href="${BASE_URL}/links/${l.id}/go" target="_blank" rel="noopener noreferrer" style="color:inherit;text-decoration:none">${escapeHtml(l.title)}</a></div>
                <div class="link-card-domain">🌐 ${escapeHtml(domain)}</div>
                ${l.description ? `<div class="link-card-desc">${escapeHtml(l.description)}</div>` : ''}
                <div class="link-card-footer"><span class="link-card-clicks">👆 ${l.click_count} clic(s)</span></div>
            </div>
        </div>`;
    }).join('');
}

function cpOpenLinkModal() {
    document.getElementById('cp-link-url').value = '';
    document.getElementById('cp-link-title').value = '';
    document.getElementById('cp-link-description').value = '';
    document.getElementById('cp-link-modal-error').style.display = 'none';
    openModal('cp-link-modal');
}

async function cpSubmitLink() {
    const url = document.getElementById('cp-link-url').value.trim();
    const errorEl = document.getElementById('cp-link-modal-error');
    errorEl.style.display = 'none';
    if (!url) {
        errorEl.textContent = 'Le lien est requis.';
        errorEl.style.display = 'block';
        return;
    }

    const scheduleSelect = document.getElementById('cp-link-schedule');
    const scheduleId = scheduleSelect ? parseInt(scheduleSelect.value) : cpCurrentScheduleId;

    // Assistant de saisie : le bouton d'envoi n'a plus cet identifiant (repli sur un bouton détaché pour que le reste du code fonctionne inchangé).
    const btn = document.getElementById('cp-link-modal-submit') || document.createElement('button');
    const originalLabel = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Vérification du lien…';

    const r = await apiFetch(BASE_URL + '/api/coparent/links', {
        method: 'POST',
        body: JSON.stringify({
            schedule_id: scheduleId,
            url,
            title: document.getElementById('cp-link-title').value.trim(),
            description: document.getElementById('cp-link-description').value.trim(),
        }),
    });

    btn.disabled = false;
    btn.textContent = originalLabel;

    if (r.success) {
        closeModal('cp-link-modal');
        Dialog.toast('Proposition envoyée, en attente de validation.');
    } else {
        errorEl.textContent = r.error || 'Erreur.';
        errorEl.style.display = 'block';
    }
}

// ── Albums photo partagés ────────────────────────────────────────────────

let cpCurrentAlbumId = null;

async function cpLoadAlbums() {
    const albums = await apiFetch(`${BASE_URL}/api/coparent/albums`);
    const grid = document.getElementById('cp-albums-grid');
    if (!Array.isArray(albums) || !albums.length) {
        grid.innerHTML = '<p style="color:var(--text-muted);font-size:.85rem">Aucun album partagé pour l\'instant.</p>';
        return;
    }
    grid.innerHTML = albums.map(a => `
        <div class="album-card" data-on-click="cpOpenAlbum(${a.id})">
            <div class="album-cover" ${a.cover_path ? `style="background-image:url('${BASE_URL}${escapeHtml(a.cover_path)}')"` : ''}>
                ${a.cover_path ? '' : '<span class="album-cover-placeholder">🖼️</span>'}
            </div>
            <div class="album-info">
                <strong>${escapeHtml(a.title)}</strong>
                <span class="album-meta">${a.photo_count} photo${a.photo_count > 1 ? 's' : ''}</span>
            </div>
        </div>
    `).join('');
}

async function cpOpenAlbum(id) {
    cpCurrentAlbumId = id;
    document.getElementById('cp-album-photos').innerHTML = fbSkeletonGrid(6);
    openModal('cp-album-modal');

    const data = await apiFetch(`${BASE_URL}/api/coparent/albums/${id}`);
    if (data.error) {
        Dialog.toast(data.error, 'error');
        closeModal('cp-album-modal');
        return;
    }
    document.getElementById('cp-album-title').textContent = data.album.title;
    document.getElementById('cp-album-id').value = id;
    cpRenderAlbumPhotos(data.photos || []);
}

function cpRenderAlbumPhotos(photos) {
    const grid = document.getElementById('cp-album-photos');
    if (!photos.length) {
        grid.innerHTML = '<p style="color:var(--text-muted);font-size:.85rem">Aucune photo pour l\'instant.</p>';
        return;
    }
    grid.innerHTML = photos.map(p => `
        <div class="album-photo">
            <img src="${BASE_URL}${escapeHtml(p.image_path)}" alt="" loading="lazy">
            <div class="album-photo-meta" style="color:${escapeHtml(p.user_color || '#888')}">● ${escapeHtml(p.user_name || p.uploader_name || 'Invité')}</div>
        </div>
    `).join('');
}

async function cpUploadAlbumPhoto() {
    const input = document.getElementById('cp-album-photo-input');
    const file = input.files[0];
    if (!file || !cpCurrentAlbumId) return;

    const fd = new FormData();
    fd.append('image', file);

    const res = await fetch(`${BASE_URL}/api/coparent/albums/${cpCurrentAlbumId}/photos`, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    const result = await res.json();
    input.value = '';

    if (result.success) {
        cpOpenAlbum(cpCurrentAlbumId);
        cpLoadAlbums();
    } else {
        Dialog.toast(result.error || "Erreur lors de l'envoi.", 'error');
    }
}

// ── Journal d'activité ───────────────────────────────────────────────────

async function cpLoadActivityLog() {
    const data = await apiFetch(`${BASE_URL}/api/coparent/activity-log?schedule_id=${cpCurrentScheduleId}`);
    document.getElementById('cp-activity-list').innerHTML = renderActivityLogHtml(data);
}

// ── Calendrier de garde ──────────────────────────────────────────────────

async function cpLoadCustody() {
    const start = new Date();
    const end = new Date();
    end.setDate(end.getDate() + 90);
    const fmt = d => d.toISOString().slice(0, 10);
    const data = await apiFetch(`${BASE_URL}/api/coparent/custody-events?schedule_id=${cpCurrentScheduleId}&start=${fmt(start)}&end=${fmt(end)}`);
    const list = document.getElementById('cp-custody-list');
    const events = Array.isArray(data) ? data : [];
    if (!events.length) {
        list.innerHTML = '<p style="color:var(--text-muted);font-size:.85rem">Aucun jour de garde à venir.</p>';
        return;
    }
    list.innerHTML = events.map(e => `
        <div class="cp-custody-item">
            <strong>${escapeHtml(e.title)}</strong>
            <div style="color:var(--text-muted);font-size:.8rem">${cpFormatDateRange(e.start, e.end)}</div>
        </div>
    `).join('');
}

function cpFormatDateRange(start, end) {
    const opts = { day: '2-digit', month: 'short' };
    const s = new Date(start + 'T00:00:00').toLocaleDateString('fr-FR', opts);
    const endDate = new Date(end + 'T00:00:00');
    endDate.setDate(endDate.getDate() - 1);
    const e = endDate.toLocaleDateString('fr-FR', opts);
    return s === e ? s : `${s} → ${e}`;
}

// ── Proposition de garde ─────────────────────────────────────────────────

function cpOpenProposalModal() {
    cpProposalMonth = new Date();
    cpProposalMonth.setDate(1);
    cpProposalDays = {};
    const schedule = cpCurrentSchedule();
    document.getElementById('cp-p1-name').textContent = schedule.recurrence_parent1_label || schedule.parent1_name || 'Parent 1';
    document.getElementById('cp-p2-name').textContent = schedule.recurrence_parent2_label || schedule.parent2_name || 'Parent 2';
    document.getElementById('cp-legend-p1').style.background = schedule.recurrence_parent1_color || '#4A90D9';
    document.getElementById('cp-legend-p2').style.background = schedule.recurrence_parent2_color || '#E74C3C';
    cpRenderProposalGrid();
    openModal('cp-proposal-modal');
}

function cpProposalShiftMonth(delta) {
    cpProposalMonth.setMonth(cpProposalMonth.getMonth() + delta);
    cpRenderProposalGrid();
}

function cpRenderProposalGrid() {
    const schedule = cpCurrentSchedule();
    const year = cpProposalMonth.getFullYear();
    const month = cpProposalMonth.getMonth();
    document.getElementById('cp-proposal-month-label').textContent =
        cpProposalMonth.toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' });

    const firstDay = new Date(year, month, 1);
    const startOffset = (firstDay.getDay() + 6) % 7; // Monday = 0
    const daysInMonth = new Date(year, month + 1, 0).getDate();

    const p1Color = schedule.recurrence_parent1_color || '#4A90D9';
    const p2Color = schedule.recurrence_parent2_color || '#E74C3C';

    let html = '';
    for (let i = 0; i < startOffset; i++) html += '<div class="cp-proposal-day cp-empty"></div>';
    for (let d = 1; d <= daysInMonth; d++) {
        const dateStr = `${year}-${String(month + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
        const assigned = cpProposalDays[dateStr];
        const bg = assigned === 1 ? p1Color : (assigned === 2 ? p2Color : 'var(--card-bg)');
        const color = assigned ? '#fff' : 'var(--text)';
        html += `<div class="cp-proposal-day" style="background:${bg};color:${color}" data-on-click="cpToggleProposalDay('${dateStr}')">${d}</div>`;
    }
    document.getElementById('cp-proposal-grid').innerHTML = html;
}

function cpToggleProposalDay(dateStr) {
    const current = cpProposalDays[dateStr];
    if (!current) cpProposalDays[dateStr] = 1;
    else if (current === 1) cpProposalDays[dateStr] = 2;
    else delete cpProposalDays[dateStr];
    cpRenderProposalGrid();
}

async function cpSubmitProposal() {
    const schedule = cpCurrentSchedule();
    const days = Object.keys(cpProposalDays).map(date => {
        const slot = cpProposalDays[date];
        const parentId = slot === 1 ? schedule.recurrence_parent1_id : schedule.recurrence_parent2_id;
        return { date, parent_user_id: parentId };
    }).filter(d => d.parent_user_id);

    if (!days.length) { Dialog.toast('Sélectionnez au moins un jour attribué à un parent avec compte FamilyBoard.', 'error'); return; }

    const result = await apiFetch(`${BASE_URL}/api/coparent/custody-proposal`, {
        method: 'POST',
        body: JSON.stringify({ schedule_id: cpCurrentScheduleId, days }),
    });
    if (result.success) {
        Dialog.toast('Proposition envoyée.', 'success');
        closeModal('cp-proposal-modal');
        cpLoadCustody();
    } else {
        Dialog.toast(result.error || 'Erreur lors de l\'envoi.', 'error');
    }
}

// ── Journal parental ──────────────────────────────────────────────────────

async function cpLoadJournal() {
    const data = await apiFetch(`${BASE_URL}/api/coparent/journal?schedule_id=${cpCurrentScheduleId}`);
    const list = document.getElementById('cp-journal-list');
    list.innerHTML = '';
    (data.messages || []).forEach(m => cpAppendJournalMessage(m));
    if (data.messages && data.messages.length) {
        cpJournalLastId = Math.max(...data.messages.map(m => m.id));
    }
    list.scrollTop = list.scrollHeight;
}

function cpAppendJournalMessage(m) {
    const list = document.getElementById('cp-journal-list');
    const div = document.createElement('div');
    div.className = 'cp-journal-msg';
    const voice = m.audio_path ? voiceBubbleHtml(`${BASE_URL}/api/coparent/journal/${m.id}/audio`, m.audio_duration) : '';
    const text = m.content ? `<div>${escapeHtml(m.content).replace(/\n/g, '<br>')}</div>` : '';
    div.innerHTML = `
        <div class="cp-journal-meta" style="color:${escapeHtml(m.user_color || '#888')}">${escapeHtml(m.user_name)} · ${cpFormatDateTime(m.created_at)}</div>
        ${voice}
        ${text}
    `;
    list.appendChild(div);
}

function cpFormatDateTime(datetime) {
    const iso = datetime.includes('T') ? datetime : datetime.replace(' ', 'T') + 'Z';
    return new Date(iso).toLocaleString('fr-FR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', timeZone: APP_TIMEZONE });
}

async function cpSendJournal() {
    const input = document.getElementById('cp-journal-input');
    const content = input.value.trim();
    if (!content) return;
    input.value = '';
    const result = await apiFetch(`${BASE_URL}/api/coparent/journal`, {
        method: 'POST',
        body: JSON.stringify({ schedule_id: cpCurrentScheduleId, content }),
    });
    if (result.success) {
        cpAppendJournalMessage(result.message);
        cpJournalLastId = result.message.id;
        const list = document.getElementById('cp-journal-list');
        list.scrollTop = list.scrollHeight;
    }
}

async function cpSendVoiceJournal({ blob, mimeType, durationSec }) {
    const input = document.getElementById('cp-journal-input');
    const content = input.value.trim();
    input.value = '';

    const fd = new FormData();
    fd.append('schedule_id', cpCurrentScheduleId);
    fd.append('audio', blob, 'voice.' + voiceExtensionForMime(mimeType));
    fd.append('content', content);
    fd.append('duration', durationSec);

    const res = await fetch(`${BASE_URL}/api/coparent/journal`, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    const result = await res.json();
    if (result.success) {
        cpAppendJournalMessage(result.message);
        cpJournalLastId = result.message.id;
        const list = document.getElementById('cp-journal-list');
        list.scrollTop = list.scrollHeight;
    } else {
        Dialog.toast(result.error || "Erreur lors de l'envoi du message vocal.", 'error');
    }
}

const cpVoiceBtn = document.getElementById('cp-voice-btn');
if (cpVoiceBtn) {
    initVoiceRecorder(cpVoiceBtn, document.getElementById('cp-voice-timer'), cpSendVoiceJournal);
}

async function cpPollJournal() {
    if (!cpCurrentScheduleId) return;
    const data = await apiFetch(`${BASE_URL}/api/coparent/journal?schedule_id=${cpCurrentScheduleId}&after=${cpJournalLastId}`);
    (data.messages || []).forEach(m => {
        cpAppendJournalMessage(m);
        cpJournalLastId = Math.max(cpJournalLastId, m.id);
    });
    if (data.messages && data.messages.length) {
        const list = document.getElementById('cp-journal-list');
        list.scrollTop = list.scrollHeight;
    }
}

// ── Documents ─────────────────────────────────────────────────────────────

async function cpLoadDocuments() {
    const docs = await apiFetch(`${BASE_URL}/api/coparent/documents?schedule_id=${cpCurrentScheduleId}`);
    const list = document.getElementById('cp-documents-list');
    if (!Array.isArray(docs) || !docs.length) {
        list.innerHTML = '<p style="color:var(--text-muted);font-size:.85rem">Aucun document.</p>';
        return;
    }
    list.innerHTML = docs.map(d => `
        <div class="cp-doc-item">
            <strong>${escapeHtml(d.title)}</strong>
            ${d.file_path ? `<a href="${BASE_URL}/documents/file/${d.id}" target="_blank" class="btn-text" style="margin-left:.5rem">Voir</a>` : ''}
        </div>
    `).join('');
}

// ── Santé (lecture seule) ───────────────────────────────────────────────────

async function cpLoadHealth() {
    const r = await apiFetch(`${BASE_URL}/api/coparent/health?schedule_id=${cpCurrentScheduleId}`);
    const entriesList = document.getElementById('cp-health-entries-list');
    const entries = r.entries || [];
    entriesList.innerHTML = entries.length ? entries.map(e => `
        <div class="cp-doc-item">
            ${e.type_icon} <strong>${escapeHtml(e.title)}</strong>
            ${e.entry_date ? ` — ${new Date(e.entry_date + 'T00:00:00').toLocaleDateString('fr-FR')}` : ''}
            ${e.description ? `<div style="color:var(--text-muted);font-size:.85rem">${escapeHtml(e.description)}</div>` : ''}
        </div>
    `).join('') : '<p style="color:var(--text-muted);font-size:.85rem">Aucune entrée partagée.</p>';

    const doctorsList = document.getElementById('cp-health-doctors-list');
    const doctors = r.doctors || [];
    doctorsList.innerHTML = doctors.length ? doctors.map(d => `
        <div class="cp-doc-item">
            <strong>${escapeHtml(d.name)}</strong>${d.specialty ? ` — ${escapeHtml(d.specialty)}` : ''}
            ${d.phone ? `<div style="font-size:.85rem">📞 ${escapeHtml(d.phone)}</div>` : ''}
            ${d.address ? `<div style="font-size:.85rem">📍 ${escapeHtml(d.address)}</div>` : ''}
        </div>
    `).join('') : '<p style="color:var(--text-muted);font-size:.85rem">Aucun médecin partagé.</p>';

    const contacts = await apiFetch(`${BASE_URL}/api/coparent/contacts?schedule_id=${cpCurrentScheduleId}`);
    const contactsList = document.getElementById('cp-health-contacts-list');
    contactsList.innerHTML = Array.isArray(contacts) && contacts.length ? contacts.map(c => `
        <div class="cp-doc-item">
            <strong>${escapeHtml(c.name)}</strong>
            ${c.phone ? `<div style="font-size:.85rem">📞 ${escapeHtml(c.phone)}</div>` : ''}
            ${c.email ? `<div style="font-size:.85rem">✉️ ${escapeHtml(c.email)}</div>` : ''}
            ${c.address ? `<div style="font-size:.85rem">📍 ${escapeHtml(c.address)}</div>` : ''}
        </div>
    `).join('') : '<p style="color:var(--text-muted);font-size:.85rem">Aucun contact partagé.</p>';
}

async function cpUploadDocument() {
    const title = document.getElementById('cp-doc-title').value.trim();
    const file = document.getElementById('cp-doc-file').files[0];
    if (!title) { Dialog.toast('Le titre est obligatoire.', 'error'); return; }

    const fd = new FormData();
    fd.append('title', title);
    fd.append('schedule_id', cpCurrentScheduleId);
    if (file) fd.append('file', file);

    const res = await fetch(`${BASE_URL}/api/coparent/documents`, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    const result = await res.json();
    if (result.success) {
        document.getElementById('cp-doc-title').value = '';
        document.getElementById('cp-doc-file').value = '';
        cpLoadDocuments();
    } else {
        Dialog.toast(result.error || 'Erreur lors de l\'envoi.', 'error');
    }
}

// ── Évènements calendrier tagués ──────────────────────────────────────────

// Format "YYYY-MM-DD HH:MM:SS" en heure locale du navigateur — pas .toISOString(), qui
// convertirait en UTC : les dates d'événements sont des chaînes "horloge murale" saisies
// telles quelles (même convention que public/js/calendar.js), pas de vrais instants UTC.
function cpLocalDateTimeParam(d) {
    const pad = n => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;
}

// Idem cpFormatDateTime, mais pour une date/heure "horloge murale" (événements) plutôt qu'un
// horodatage serveur réel (created_at) : pas de suffixe 'Z', sans quoi l'heure affichée est
// décalée de l'écart UTC du fuseau du navigateur par rapport à l'heure réellement saisie.
function cpFormatEventDateTime(datetime) {
    const iso = datetime.includes('T') ? datetime : datetime.replace(' ', 'T');
    return new Date(iso).toLocaleString('fr-FR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
}

async function cpLoadEvents() {
    const start = new Date();
    const end = new Date();
    end.setDate(end.getDate() + 90);
    const data = await apiFetch(`${BASE_URL}/api/coparent/events?schedule_id=${cpCurrentScheduleId}&start=${encodeURIComponent(cpLocalDateTimeParam(start))}&end=${encodeURIComponent(cpLocalDateTimeParam(end))}`);
    cpEventsCache = Array.isArray(data) ? data : [];
    const list = document.getElementById('cp-events-list');
    if (!cpEventsCache.length) {
        list.innerHTML = '<p style="color:var(--text-muted);font-size:.85rem">Aucun évènement à venir.</p>';
        return;
    }
    list.innerHTML = cpEventsCache.map(e => `
        <div class="cp-event-item" data-on-click="cpShowEventDetails(${e.id})" role="button" tabindex="0">
            <strong>${escapeHtml(e.title)}</strong>
            <div style="color:var(--text-muted);font-size:.8rem">${cpFormatEventDateTime(e.start_datetime)}</div>
        </div>
    `).join('');
}

// Détail d'un évènement, en lecture seule — le co-parent voit les mêmes informations qu'un
// membre de la famille (description, lieu, professionnel...) mais ne peut ni modifier ni
// supprimer : ces évènements appartiennent à la famille du planning, pas à son propre compte.
function cpShowEventDetails(eventId) {
    const e = cpEventsCache.find(ev => ev.id === eventId || ev.id === String(eventId));
    if (!e) return;

    document.getElementById('cp-event-detail-title').textContent = e.title;

    const range = e.is_all_day
        ? cpFormatEventDateTime(e.start_datetime).split(' ')[0]
        : `${cpFormatEventDateTime(e.start_datetime)} → ${cpFormatEventDateTime(e.end_datetime)}`;

    const rows = [`<div class="cp-event-detail-row"><span>🕐</span><span>${escapeHtml(range)}</span></div>`];
    if (e.location) {
        const mapsUrl = e.location_lat && e.location_lng
            ? `https://www.google.com/maps/search/?api=1&query=${e.location_lat},${e.location_lng}`
            : `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(e.location)}`;
        rows.push(`<div class="cp-event-detail-row"><span>📍</span><a href="${mapsUrl}" target="_blank" rel="noopener noreferrer">${escapeHtml(e.location)}</a></div>`);
    }
    if (e.professional_name) {
        rows.push(`<div class="cp-event-detail-row"><span>🩺</span><span>${escapeHtml(e.professional_name)}</span></div>`);
    }
    if (e.description) {
        rows.push(`<div class="cp-event-detail-row"><span>📝</span><span style="white-space:pre-wrap">${escapeHtml(e.description)}</span></div>`);
    }
    if (e.user_name) {
        rows.push(`<div class="cp-event-detail-row" style="color:var(--text-muted);font-size:.8rem"><span>👤</span><span>Ajouté par ${escapeHtml(e.user_name)}</span></div>`);
    }
    document.getElementById('cp-event-detail-body').innerHTML = rows.join('');
    openModal('cp-event-detail-modal');
}

async function cpCreateEvent() {
    const title = document.getElementById('cp-event-title').value.trim();
    const start = document.getElementById('cp-event-start').value;
    const end = document.getElementById('cp-event-end').value;
    if (!title || !start || !end) { Dialog.toast('Remplissez tous les champs.', 'error'); return; }

    const result = await apiFetch(`${BASE_URL}/api/coparent/events`, {
        method: 'POST',
        body: JSON.stringify({
            schedule_id: cpCurrentScheduleId,
            title,
            start_datetime: start.replace('T', ' ') + ':00',
            end_datetime: end.replace('T', ' ') + ':00',
            is_all_day: 0,
        }),
    });
    if (result.success) {
        document.getElementById('cp-event-title').value = '';
        document.getElementById('cp-event-start').value = '';
        document.getElementById('cp-event-end').value = '';
        cpLoadEvents();
    } else {
        Dialog.toast(result.error || 'Erreur lors de l\'ajout.', 'error');
    }
}

// ── Créer ma propre famille ───────────────────────────────────────────────

function cpOpenCreateFamilyModal() {
    document.getElementById('cp-family-name').value = '';
    openModal('cp-create-family-modal');
}

async function cpCreateFamily() {
    const familyName = document.getElementById('cp-family-name').value.trim();
    if (!familyName) { Dialog.toast('Donnez un nom à votre famille.', 'error'); return; }

    const result = await apiFetch(`${BASE_URL}/api/coparent/create-family`, {
        method: 'POST',
        body: JSON.stringify({ family_name: familyName }),
    });
    if (result.success) {
        Dialog.toast('Famille créée !', 'success');
        location.href = BASE_URL + '/';
    } else {
        Dialog.toast(result.error || 'Erreur lors de la création.', 'error');
    }
}

// ── Notifications push ───────────────────────────────────────────────────

async function cpRefreshPushStatus() {
    const btn = document.getElementById('cp-push-toggle-btn');
    const status = document.getElementById('cp-push-status');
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
            btn.disabled = false;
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

async function cpTogglePushNotifications() {
    if (!('serviceWorker' in navigator) || !('PushManager' in window)) return;
    const reg = await navigator.serviceWorker.ready;
    const sub = await reg.pushManager.getSubscription();
    if (sub) {
        await unsubscribeFromPush();
    } else {
        await subscribeToPush();
    }
    cpRefreshPushStatus();
}

cpRefreshPushStatus();

// ── Init ──────────────────────────────────────────────────────────────────

if (cpCurrentScheduleId) {
    cpLoadAll();
    cpJournalPolling = setInterval(cpPollJournal, 5000);
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            clearInterval(cpJournalPolling);
        } else {
            cpJournalPolling = setInterval(cpPollJournal, 5000);
        }
    });
}
