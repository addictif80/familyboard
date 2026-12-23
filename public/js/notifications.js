// Page /notifications : historique complet, filtres (lues / non lues, type), « charger plus ».
// Le rendu des lignes et les actions (ouvrir, lue/non lue, supprimer) sont partagés avec le panneau de la cloche (app.js).
const notifPage = (() => {
    const state = { filter: 'all', type: '', before: null, loading: false };
    const list = () => document.getElementById('notif-page-list');
    const moreBtn = () => document.getElementById('notif-page-more');

    async function load(reset) {
        if (state.loading) return;
        state.loading = true;
        if (reset) { state.before = null; list().innerHTML = fbSkeletonRows ? fbSkeletonRows(3) : ''; }
        const qs = new URLSearchParams({ filter: state.filter, limit: '25' });
        if (state.type) qs.set('type', state.type);
        if (state.before) qs.set('before', String(state.before));
        const data = await apiFetch(BASE_URL + '/api/notifications?' + qs.toString());
        state.loading = false;
        if (!data.notifications) { list().innerHTML = '<p class="notif-empty">Impossible de charger les notifications.</p>'; return; }
        if (reset) list().innerHTML = '';
        if (reset && !data.notifications.length) {
            list().innerHTML = `<p class="notif-empty">${state.filter === 'unread' ? 'Aucune notification non lue. 🎉' : 'Aucune notification.'}</p>`;
        } else {
            // Les groupes par jour continuent d'une page à l'autre : on n'ajoute l'en-tête que s'il change.
            const headers = list().querySelectorAll('.notif-day');
            const lastHeader = headers.length ? headers[headers.length - 1].textContent : null;
            const html = notifItemsHtml(data.notifications, lastHeader);
            list().insertAdjacentHTML('beforeend', html);
        }
        if (data.notifications.length) state.before = data.notifications[data.notifications.length - 1].id;
        moreBtn().style.display = data.has_more ? '' : 'none';
        document.getElementById('notif-page-unread').textContent = data.unread;
        notifUpdateBadge(data.unread);
    }

    function init() {
        window.notifPageReload = () => load(true);
        notifBind(list(), () => load(true));
        document.querySelectorAll('.notif-tab').forEach(b => b.addEventListener('click', () => {
            document.querySelectorAll('.notif-tab').forEach(x => x.setAttribute('aria-selected', x === b ? 'true' : 'false'));
            state.filter = b.dataset.filter; load(true);
        }));
        document.querySelectorAll('.notif-chip').forEach(b => b.addEventListener('click', () => {
            document.querySelectorAll('.notif-chip').forEach(x => x.classList.toggle('active', x === b));
            state.type = b.dataset.type; load(true);
        }));
        load(true);
    }

    return {
        more: () => load(false),
        markAll: async () => { await apiFetch(BASE_URL + '/api/notifications/read-all', { method: 'POST' }); load(true); },
        clearRead: async () => {
            if (!await Dialog.confirm('Effacer toutes les notifications déjà lues ? Les non lues sont conservées.')) return;
            const r = await apiFetch(BASE_URL + '/api/notifications/clear-read', { method: 'POST' });
            if (r.success) Dialog.toast(r.deleted + ' notification(s) effacée(s).');
            load(true);
        },
        init,
    };
})();
document.addEventListener('DOMContentLoaded', notifPage.init);
