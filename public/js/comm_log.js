// ============================================
// Journal parental — messages immuables, sans suppression/édition
// ============================================

let commLogLastId = LAST_MSG_ID;
let commLogPolling = null;

function commLogScrollToBottom() {
    const msgs = document.getElementById('chat-messages');
    msgs.scrollTop = msgs.scrollHeight;
}

async function sendCommLogMessage() {
    const input = document.getElementById('chat-input');
    const content = input.value.trim();
    if (!content) return;

    // Signalement discret d'un ton potentiellement conflictuel — jamais bloquant, jamais une
    // réécriture automatique (analyse locale uniquement). Particulièrement utile ici : un
    // message du journal parental ne peut ensuite être ni modifié ni supprimé.
    if (typeof checkConflictualTone === 'function') {
        const tone = checkConflictualTone(content);
        if (tone.flagged) {
            const reasons = tone.reasons.map(r => '• ' + r).join('\n');
            const ok = await Dialog.confirm(
                'Ce message contient ' + (tone.reasons.length > 1 ? 'plusieurs éléments' : 'un élément') + ' qui pourraient être perçus comme un reproche :\n\n' + reasons +
                '\n\nRien n\'est modifié automatiquement — vous pouvez l\'envoyer tel quel, ou le relire.',
                'Message un peu vif ?'
            );
            if (!ok) return;
        }
    }

    input.value = '';
    const data = await apiFetch(BASE_URL + '/api/comm-log/send', {
        method: 'POST',
        body: JSON.stringify({ content })
    });

    if (data.success) {
        appendCommLogMessage(data.message, true);
        commLogLastId = data.message.id;
        commLogScrollToBottom();
    }
}

async function sendCommLogVoiceMessage({ blob, mimeType, durationSec }) {
    const input = document.getElementById('chat-input');
    const content = input.value.trim();
    input.value = '';

    const fd = new FormData();
    fd.append('audio', blob, 'voice.' + voiceExtensionForMime(mimeType));
    fd.append('content', content);
    fd.append('duration', durationSec);

    const res = await fetch(BASE_URL + '/api/comm-log/send', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    const data = await res.json();
    if (data.success) {
        appendCommLogMessage(data.message, true);
        commLogLastId = data.message.id;
        commLogScrollToBottom();
    } else {
        Dialog.toast(data.error || "Erreur lors de l'envoi du message vocal.", 'error');
    }
}

const commLogVoiceBtn = document.getElementById('chat-voice-btn');
if (commLogVoiceBtn) {
    initVoiceRecorder(commLogVoiceBtn, document.getElementById('chat-voice-timer'), sendCommLogVoiceMessage);
}

function appendCommLogMessage(msg, own) {
    const container = document.getElementById('chat-messages');
    const isOwn = own || msg.user_id === CURRENT_USER_ID;
    const div = document.createElement('div');
    div.className = 'message-row ' + (isOwn ? 'own' : '');
    div.setAttribute('data-id', msg.id);

    const avatar = !isOwn ? avatarHtml(msg.user_avatar, msg.user_color, msg.user_name, 'user-avatar-sm', msg.user_name) : '';

    const author = !isOwn ? `<div class="message-author" style="color:${escapeHtml(msg.user_color)}">${escapeHtml(msg.user_name)}</div>` : '';

    const voice = msg.audio_path ? voiceBubbleHtml(`${BASE_URL}/api/comm-log/${msg.id}/audio`, msg.audio_duration) : '';
    const text = msg.content ? `<div class="message-text">${escapeHtml(msg.content).replace(/\n/g,'<br>')}</div>` : '';

    div.innerHTML = `
        ${avatar}
        <div class="message-bubble ${isOwn ? 'bubble-own' : 'bubble-other'}">
            ${author}
            ${voice}
            ${text}
            <div class="message-time">${commLogFormatTime(msg.created_at)}</div>
        </div>
    `;

    container.appendChild(div);
}

function commLogFormatTime(datetime) {
    const iso = datetime.includes('T') ? datetime : datetime.replace(' ', 'T') + 'Z';
    const d = new Date(iso);
    return d.toLocaleString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: APP_TIMEZONE });
}

async function pollCommLog() {
    const data = await apiFetch(BASE_URL + '/api/comm-log/poll?after=' + commLogLastId);
    if (data.messages && data.messages.length > 0) {
        const container = document.getElementById('chat-messages');
        const wasAtBottom = container.scrollHeight - container.scrollTop - container.clientHeight < 50;

        data.messages.forEach(msg => {
            if (msg.user_id !== CURRENT_USER_ID) {
                appendCommLogMessage(msg, false);
            }
            commLogLastId = Math.max(commLogLastId, msg.id);
        });

        if (wasAtBottom) commLogScrollToBottom();
    }
}

commLogScrollToBottom();
commLogPolling = setInterval(pollCommLog, 5000);

document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
        clearInterval(commLogPolling);
    } else {
        commLogPolling = setInterval(pollCommLog, 5000);
    }
});

// Vérification de la chaîne d'empreintes (lecture seule) : le verdict est affiché à côté du bouton, avec l'empreinte de tête à conserver.
(function () {
    const btn = document.getElementById('cl-verify');
    const out = document.getElementById('cl-verify-result');
    if (!btn || !out) return;
    btn.addEventListener('click', async () => {
        btn.disabled = true; out.textContent = 'Vérification…'; out.style.color = '';
        try {
            const r = await apiFetch(`${BASE_URL}/api/comm-log/integrity`);
            const nProblems = Array.isArray(r.problems) ? r.problems.length : (r.problems || 0);
            if (r.ok) {
                out.textContent = `✅ Chaîne intacte (${r.sealed} message(s) scellé(s))` + (r.head ? ` · empreinte de tête : ${r.head.slice(0, 12)}…` : '');
                out.title = r.head || '';
            } else {
                const ids = Array.isArray(r.problems) ? ' (message n° ' + r.problems.slice(0, 5).map(p => p.id).join(', ') + ')' : '';
                out.textContent = `⚠️ ${nProblems} anomalie(s) détectée(s)${ids}. Une suppression légitime de compte rompt aussi la chaîne.`;
                out.style.color = 'var(--danger, #c0392b)';
            }
        } catch (e) {
            out.textContent = 'Vérification impossible pour le moment.';
        }
        btn.disabled = false;
    });
})();
