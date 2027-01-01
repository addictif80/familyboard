// ============================================
// FamilyBoard - Core JS
// ============================================

// ---- Confettis (canvas natif, sans dépendance — artefact Mouvement, Lot 2) ----
// Utilisé pour une liste de tâches entièrement cochée ; prévu pour d'autres déclencheurs
// (ex. anniversaire du jour) le moment venu. Toujours silencieux sous mouvement réduit.
function fbConfetti(colors, count) {
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    colors = colors || ['#7C5CFF', '#FF6B5B', '#2BD4A8', '#FFB84D'];
    count = count || 32;
    const canvas = document.createElement('canvas');
    canvas.style.cssText = 'position:fixed;inset:0;width:100vw;height:100vh;pointer-events:none;z-index:9998';
    canvas.width = window.innerWidth;
    canvas.height = window.innerHeight;
    document.body.appendChild(canvas);
    const ctx = canvas.getContext('2d');
    const parts = [];
    for (let i = 0; i < count; i++) {
        parts.push({
            x: canvas.width / 2, y: canvas.height / 2,
            vx: (Math.random() - .5) * 9, vy: (Math.random() - 1.4) * 9,
            size: 4 + Math.random() * 5, color: colors[i % colors.length],
            rot: Math.random() * Math.PI, vr: (Math.random() - .5) * .3,
        });
    }
    let start = null;
    function frame(ts) {
        if (!start) start = ts;
        const t = ts - start;
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        parts.forEach(p => {
            p.vy += .22; p.x += p.vx; p.y += p.vy; p.rot += p.vr;
            ctx.save(); ctx.translate(p.x, p.y); ctx.rotate(p.rot);
            ctx.fillStyle = p.color; ctx.fillRect(-p.size / 2, -p.size / 2, p.size, p.size * .6);
            ctx.restore();
        });
        if (t < 1600) requestAnimationFrame(frame); else canvas.remove();
    }
    requestAnimationFrame(frame);
}

// ---- Skeletons (remplacent "Chargement…" — artefact Design System, Lot 3) ----
// Mêmes dimensions approximatives que le contenu réel, pour qu'il n'y ait aucun saut de mise
// en page quand les vraies données arrivent.
// aria-hidden="true" (Lot 5) : un lecteur d'écran n'a rien à lire dans ces blocs purement
// visuels — l'annonce utile est le vrai contenu, une fois arrivé.
function fbSkeletonRows(n) {
    n = n || 3;
    const widths = [90, 75, 60, 85, 70];
    let html = '';
    for (let i = 0; i < n; i++) html += '<div class="skel skel-text" aria-hidden="true" style="width:' + widths[i % widths.length] + '%"></div>';
    return html;
}
function fbSkeletonGrid(n) {
    n = n || 4;
    let html = '<div aria-hidden="true" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(90px,1fr));gap:.5rem">';
    for (let i = 0; i < n; i++) html += '<div class="skel" style="height:90px;border-radius:var(--radius-sm)"></div>';
    return html + '</div>';
}

// ---- Bannière hors-ligne ----
function updateOfflineBanner() {
    const banner = document.getElementById('offline-banner');
    if (!banner) return;
    banner.style.display = navigator.onLine ? 'none' : 'block';
    const container = document.getElementById('top-banners');
    if (container) document.documentElement.style.setProperty('--banners-h', container.offsetHeight + 'px');
}
window.addEventListener('online', updateOfflineBanner);
window.addEventListener('offline', updateOfflineBanner);
updateOfflineBanner();

// ---- Theme (clair / sombre) ----
function toggleTheme() {
    const root = document.documentElement;
    const next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    root.setAttribute('data-theme', next);
    try { localStorage.setItem('fb-theme', next); } catch {}
    // Connecté : mémorise aussi le choix sur le compte, pour le retrouver sur les autres appareils.
    if (document.body && document.body.dataset.auth === '1') {
        fetch(BASE_URL + '/api/preferences/theme', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({ theme: next })
        }).catch(() => {});
    }
}

// ---- Dialog system (replaces alert / confirm) ----

const Dialog = (() => {
    // Inject styles once
    const s = document.createElement('style');
    s.textContent = `
    .dlg-overlay{position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:9990;display:flex;align-items:center;justify-content:center;padding:1rem;animation:dlgFadeIn .15s ease}
    @keyframes dlgFadeIn{from{opacity:0}to{opacity:1}}
    .dlg-box{background:var(--card-bg);border-radius:var(--radius);box-shadow:0 8px 32px rgba(0,0,0,.18);padding:1.5rem;max-width:380px;width:100%;animation:dlgSlideIn .15s ease}
    @keyframes dlgSlideIn{from{transform:translateY(12px);opacity:0}to{transform:translateY(0);opacity:1}}
    .dlg-title{font-weight:700;font-size:1rem;margin-bottom:.5rem}
    .dlg-msg{color:var(--text-muted);font-size:.9rem;line-height:1.55;margin-bottom:1.25rem;white-space:pre-wrap}
    .dlg-actions{display:flex;justify-content:flex-end;gap:.5rem}
    .toast-wrap{position:fixed;bottom:1.25rem;right:1.25rem;z-index:9999;display:flex;flex-direction:column;gap:.4rem;pointer-events:none}
    .dlg-toast{padding:.55rem 1rem;border-radius:8px;font-size:.85rem;font-weight:500;color:#fff;box-shadow:0 4px 14px rgba(0,0,0,.15);animation:toastIn .2s ease;pointer-events:auto;cursor:default}
    @keyframes toastIn{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}
    .dlg-toast.success{background:var(--success,#27ae60)}
    .dlg-toast.error  {background:var(--danger,#e74c3c)}
    .dlg-toast.info   {background:var(--info,#3fb8e8)}
    .dlg-toast-undo{display:flex;align-items:center;gap:.75rem}
    .dlg-toast-undo-btn{background:rgba(255,255,255,.22);border:none;color:#fff;font-weight:700;font-size:.8rem;padding:.3rem .65rem;border-radius:6px;cursor:pointer}
    .dlg-toast-undo-btn:hover{background:rgba(255,255,255,.34)}
    @media(max-width:768px){.dlg-overlay{align-items:flex-end;padding:0}.dlg-box{border-radius:var(--radius) var(--radius) 0 0;max-width:100%}}
    `;
    document.head.appendChild(s);

    let toastWrap = null;
    function getToastWrap() {
        if (!toastWrap) { toastWrap = document.createElement('div'); toastWrap.className = 'toast-wrap'; document.body.appendChild(toastWrap); }
        return toastWrap;
    }

    function toast(msg, type = 'success', duration = 3000) {
        const t = document.createElement('div');
        t.className = `dlg-toast ${type}`;
        t.textContent = msg;
        getToastWrap().appendChild(t);
        setTimeout(() => { t.style.transition = 'opacity .3s'; t.style.opacity = '0'; setTimeout(() => t.remove(), 300); }, duration);
    }

    function alert(msg, title = '') {
        return new Promise(resolve => {
            const overlay = document.createElement('div');
            overlay.className = 'dlg-overlay';
            overlay.innerHTML = `<div class="dlg-box">
                ${title ? `<div class="dlg-title">${escapeHtml(title)}</div>` : ''}
                <div class="dlg-msg">${escapeHtml(msg)}</div>
                <div class="dlg-actions"><button class="btn btn-primary" id="dlg-ok">OK</button></div>
            </div>`;
            document.body.appendChild(overlay);
            document.body.style.overflow = 'hidden';
            const close = () => { overlay.remove(); document.body.style.overflow = ''; resolve(); };
            overlay.querySelector('#dlg-ok').addEventListener('click', close);
            overlay.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === 'Escape') close(); });
            overlay.querySelector('#dlg-ok').focus();
        });
    }

    function confirm(msg, title = 'Confirmation') {
        return new Promise(resolve => {
            const overlay = document.createElement('div');
            overlay.className = 'dlg-overlay';
            overlay.innerHTML = `<div class="dlg-box">
                <div class="dlg-title">${escapeHtml(title)}</div>
                <div class="dlg-msg">${escapeHtml(msg)}</div>
                <div class="dlg-actions">
                    <button class="btn btn-secondary" id="dlg-cancel">Annuler</button>
                    <button class="btn btn-danger"    id="dlg-confirm">Confirmer</button>
                </div>
            </div>`;
            document.body.appendChild(overlay);
            document.body.style.overflow = 'hidden';
            const close = ok => { overlay.remove(); document.body.style.overflow = ''; resolve(ok); };
            overlay.querySelector('#dlg-cancel').addEventListener('click', () => close(false));
            overlay.querySelector('#dlg-confirm').addEventListener('click', () => close(true));
            overlay.addEventListener('keydown', e => { if (e.key === 'Escape') close(false); if (e.key === 'Enter') close(true); });
            overlay.querySelector('#dlg-cancel').focus();
        });
    }

    // Suppression avec annulation (Lot 4, artefact Mouvement) : pour les suppressions
    // courantes/réversibles, jamais de confirm() bloquant — un toast "Annuler" de 5s avant
    // d'appeler réellement onCommit(). Les actions irréversibles lourdes (compte, famille
    // entière…) gardent Dialog.confirm().
    function undoableRemove(message, onCommit, onCancel, duration = 5000) {
        const t = document.createElement('div');
        t.className = 'dlg-toast info dlg-toast-undo';
        t.setAttribute('role', 'status');
        let settled = false;
        const label = document.createElement('span');
        label.textContent = message;
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'dlg-toast-undo-btn';
        btn.textContent = 'Annuler';
        btn.addEventListener('click', () => {
            if (settled) return;
            settled = true;
            clearTimeout(timer);
            t.remove();
            if (typeof onCancel === 'function') onCancel();
        });
        t.appendChild(label);
        t.appendChild(btn);
        getToastWrap().appendChild(t);
        const timer = setTimeout(() => {
            if (settled) return;
            settled = true;
            t.style.transition = 'opacity .3s';
            t.style.opacity = '0';
            setTimeout(() => t.remove(), 300);
            onCommit();
        }, duration);
    }

    return { toast, alert, confirm, undoableRemove };
})();

/** Helper for forms with confirmation: <form data-on-submit="return confirmSubmit(this,'msg')"> */
function confirmSubmit(form, msg) {
    Dialog.confirm(msg).then(ok => { if (ok) form.submit(); });
    return false;
}

// ---- Modal management ----
function openModal(id) {
    const modal = document.getElementById(id);
    modal.style.display = 'flex';
    document.body.style.overflow = 'hidden';
    // Focus automatique (Lot 4) : le premier champ texte vide de la modale, pour pouvoir
    // taper tout de suite sans avoir à cliquer dedans — jamais un champ déjà rempli (on ne
    // vole pas le focus d'un formulaire de modification pré-rempli en sautant la relecture).
    requestAnimationFrame(() => {
        const candidates = modal.querySelectorAll('input[type="text"], input[type="email"], textarea');
        for (const field of candidates) {
            if (!field.value) { field.focus(); break; }
        }
    });
}

function closeModal(id) {
    document.getElementById(id).style.display = 'none';
    document.body.style.overflow = '';
}

// ---- Sélecteur "enfant du registre familial" (Suivi scolaire, Suivi nounou, Garde alternée,
// Bébé) : bascule l'affichage du champ de saisie du nom quand "+ Nouvel enfant…" est choisi.
// Voir App\Models\FamilyChild — le nom saisi est enregistré (ou réutilisé s'il existe déjà)
// dans le registre commun côté serveur.
function toggleNewChildInput(prefix) {
    const select = document.getElementById(`${prefix}-child-select`) || document.getElementById(`${prefix}-child`);
    const input = document.getElementById(`${prefix}-child-new-name`);
    if (!select || !input) return;
    input.style.display = select.value === '__new__' ? '' : 'none';
    if (select.value === '__new__') input.focus();
}

function copyCode(text) {
    navigator.clipboard?.writeText(text).then(
        () => Dialog.toast('Copié !'),
        () => Dialog.toast('Impossible de copier.', 'error')
    );
}

// Close modal on overlay click — sauf la modale bloquante de l'admin (modal-overlay-blocking),
// qui ne doit jamais se fermer autrement qu'en cessant de matcher ses conditions (voir
// templates/partials/admin_modal_blocking.php).
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('modal-overlay') && !e.target.classList.contains('modal-overlay-blocking')) {
        e.target.style.display = 'none';
        document.body.style.overflow = '';
    }
});

// Close modal on Escape — même exception que ci-dessus.
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        document.querySelectorAll('.modal-overlay:not(.modal-overlay-blocking)').forEach(m => {
            if (m.style.display !== 'none') {
                m.style.display = 'none';
                document.body.style.overflow = '';
            }
        });
    }
});

// Sidebar toggle (tiroir de menu sur mobile : bascule aussi le fond assombri qui le ferme au tap)
function toggleSidebar() {
    const isOpen = document.getElementById('sidebar').classList.toggle('open');
    document.getElementById('sidebar-backdrop')?.classList.toggle('open', isOpen);
}

// Tiroir d'applications façon smartphone : uniquement pour la PWA installée (pas le navigateur
// classique en onglet) — au-delà de 768px le sidebar reste la liste permanente habituelle (voir
// la media query dans app.css), cette classe n'a donc d'effet que sur le tiroir mobile.
if (typeof isStandalonePWA === 'function' && isStandalonePWA()) {
    document.getElementById('sidebar')?.classList.add('pwa-app-drawer');
}

// ---- Sections repliables de la sidebar (état mémorisé par appareil) ----
(function initNavSections() {
    // État replié : mémorisé par utilisateur côté serveur (même menu sur tous ses appareils). Tant que rien n'est
    // enregistré, on reprend l'ancien état local de l'appareil, puis on l'enregistre une fois.
    const STORAGE_KEY = 'fb-nav-collapsed';
    const menu = document.querySelector('.nav-menu');
    const serverSaved = !!menu && menu.dataset.navSaved === '1';
    let collapsed;
    if (serverSaved) {
        collapsed = new Set((menu.dataset.navCollapsed || '').split(',').filter(Boolean));
    } else {
        try { collapsed = new Set(JSON.parse(localStorage.getItem(STORAGE_KEY)) || []); }
        catch { collapsed = new Set(); }
    }
    let saveTimer = null;
    const persist = () => {
        try { localStorage.setItem(STORAGE_KEY, JSON.stringify([...collapsed])); } catch {}
        if (!menu) return;
        clearTimeout(saveTimer);
        saveTimer = setTimeout(() => {
            fetch(BASE_URL + '/api/nav/collapsed', {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ collapsed: [...collapsed] })
            }).catch(() => {});
        }, 400);
    };

    const apply = (id, isCollapsed) => {
        document.querySelectorAll(`[data-section="${id}"]`).forEach(li => li.classList.toggle('nav-section-collapsed', isCollapsed));
        const label = document.querySelector(`[data-section-toggle="${id}"]`);
        if (label) label.classList.toggle('collapsed', isCollapsed);
    };

    const toggle = (id) => {
        if (collapsed.has(id)) collapsed.delete(id); else collapsed.add(id);
        apply(id, collapsed.has(id));
        persist();
    };

    // Palette de recherche rapide (Ctrl/Cmd+K) — construite depuis les liens déjà présents
    // dans le DOM (sidebar + menu compte), aucune liste dupliquée à maintenir côté serveur.
    window.__navSearchIndex = null;
    function buildNavSearchIndex() {
        const items = [];
        const favSlugs = new Set(), recentSlugs = new Set();
        document.querySelectorAll('#sidebar li[data-dup][data-slug]').forEach(li => {
            (li.dataset.section === 'favoris' ? favSlugs : recentSlugs).add(li.dataset.slug);
        });
        // Actions rapides (« Créer ») : lues dans le menu « + Créer » déjà rendu côté serveur (mêmes règles de visibilité).
        document.querySelectorAll('#quick-add-popover a[data-action-slug]').forEach(a => {
            items.push({
                kind: 'action',
                label: Array.from(a.childNodes).filter(n => n.nodeType === 3).map(n => n.textContent).join('').replace(/\s+/g, ' ').trim(),
                icon: a.querySelector('.topbar-menu-item-icon')?.textContent.trim() || '＋',
                href: a.getAttribute('href'),
                group: 'Créer',
                keywords: a.dataset.keywords || '',
            });
        });
        document.querySelectorAll('#sidebar .nav-link').forEach(a => {
            const li = a.closest('li');
            if (li && li.dataset.dup) return; // doublon des blocs Favoris / Récents
            const group = li && li.dataset.section
                ? (document.querySelector(`[data-section-toggle="${li.dataset.section}"] span`)?.textContent || 'Menu')
                : 'Général';
            items.push({
                kind: 'nav',
                label: a.querySelector('.nav-label')?.textContent.trim() || a.textContent.trim(),
                icon: a.querySelector('.nav-icon')?.textContent.trim() || '📄',
                href: a.getAttribute('href'),
                group,
                keywords: '',
                fav: !!li && favSlugs.has(li.dataset.slug),
                recent: !!li && recentSlugs.has(li.dataset.slug),
            });
        });
        document.querySelectorAll('.user-menu-item[href]').forEach(a => {
            items.push({
                kind: 'nav',
                label: a.textContent.replace(a.querySelector('.user-menu-item-icon')?.textContent || '', '').trim(),
                icon: a.querySelector('.user-menu-item-icon')?.textContent.trim() || '⚙️',
                href: a.getAttribute('href'),
                group: 'Compte',
                keywords: '',
            });
        });
        return items;
    }

    const normalize = s => (s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');

    // Recherche dans le contenu r\u00e9el (t\u00e2ches, \u00e9v\u00e9nements, contacts, documents...), pas
    // seulement les pages/modules \u2014 voir SearchController::search(). Annule la requ\u00eate
    // pr\u00e9c\u00e9dente si une nouvelle frappe arrive avant la r\u00e9ponse, pour ne jamais afficher un
    // r\u00e9sultat p\u00e9rim\u00e9 plus r\u00e9cent que ce que l'utilisateur a tap\u00e9 depuis.
    let __searchAbort = null;
    function fetchContentResults(query) {
        if (query.length < 2) return Promise.resolve([]);
        if (__searchAbort) __searchAbort.abort();
        __searchAbort = new AbortController();
        return apiFetch(BASE_URL + '/api/search?q=' + encodeURIComponent(query), { signal: __searchAbort.signal })
            .then(d => (d.results || []).map(r => ({ label: r.label, icon: r.icon, href: BASE_URL + r.url, group: r.group })))
            .catch(() => []);
    }

    function openNavSearchImpl() {
        if (!document.getElementById('sidebar')) return;
        if (document.querySelector('.nav-search-overlay')) return; // déjà ouverte
        if (!window.__navSearchIndex) window.__navSearchIndex = buildNavSearchIndex();
        const index = window.__navSearchIndex;
        const opener = document.activeElement;

        const overlay = document.createElement('div');
        overlay.className = 'nav-search-overlay';
        overlay.innerHTML = `
            <div class="nav-search-box" role="dialog" aria-modal="true" aria-label="Recherche rapide">
                <input type="text" class="nav-search-input" role="combobox" aria-expanded="true" aria-controls="nav-search-list"
                       aria-label="Rechercher une page, un contenu ou une action" placeholder="Aller à… ou tapez + pour créer (tâche, événement, note…)" autocomplete="off">
                <div class="nav-search-results" id="nav-search-list" role="listbox"></div>
                <div class="nav-search-hint" aria-hidden="true"><span><kbd>↑</kbd><kbd>↓</kbd> naviguer</span><span><kbd>↵</kbd> ouvrir</span><span><kbd>+</kbd> créer</span><span><kbd>Échap</kbd> fermer</span></div>
            </div>`;
        document.body.appendChild(overlay);
        const input = overlay.querySelector('.nav-search-input');
        const results = overlay.querySelector('.nav-search-results');
        let selected = 0;
        let shown = [];
        let requestToken = 0;

        // Tous les mots saisis doivent se retrouver (libellé, mots-clés, groupe) : « ajout tache » trouve « Ajouter une tâche ».
        const matches = (it, tokens) => {
            const hay = normalize(`${it.label} ${it.keywords || ''} ${it.group}`);
            return tokens.every(t => hay.includes(t));
        };

        const paint = (entries, loading) => {
            // entries : [{ section, item }] — section = intitulé de groupe affiché au-dessus quand il change.
            shown = entries.map(e => e.item);
            selected = 0;
            let html = '', last = null, i = 0;
            entries.forEach(e => {
                if (e.section !== last) { html += `<div class="nav-search-section" role="presentation">${escapeHtml(e.section)}</div>`; last = e.section; }
                html += `<a href="${escapeHtml(e.item.href)}" id="nav-search-opt-${i}" role="option" aria-selected="${i === 0}" class="nav-search-item ${i === 0 ? 'selected' : ''}" data-idx="${i}">
                    <span class="nav-icon" aria-hidden="true">${escapeHtml(e.item.icon)}</span><span>${escapeHtml(e.item.label)}</span>
                    <span class="nav-search-item-group">${escapeHtml(e.item.kind === 'action' ? 'Créer' : e.item.group)}</span>
                </a>`;
                i++;
            });
            results.innerHTML = html || (loading ? '' : `<div class="nav-search-empty">Aucun résultat.</div>`);
            input.setAttribute('aria-activedescendant', shown.length ? 'nav-search-opt-0' : '');
        };

        let debounceTimer = null;
        const render = () => {
            const raw = input.value.trim();
            const actionsOnly = /^[+>]/.test(raw);
            const query = actionsOnly ? raw.replace(/^[+>]\s*/, '') : raw;
            const tokens = normalize(query).split(/\s+/).filter(Boolean);
            const actions = index.filter(it => it.kind === 'action' && matches(it, tokens));
            let entries = [];
            if (actionsOnly) {
                entries = actions.map(item => ({ section: 'Créer', item }));
                paint(entries, false);
                return;
            }
            if (!tokens.length) {
                // Palette ouverte sans saisie : créer, puis favoris, récents, puis tous les modules.
                const navs = index.filter(it => it.kind === 'nav');
                entries = [
                    ...actions.map(item => ({ section: 'Créer', item })),
                    ...navs.filter(it => it.fav).map(item => ({ section: 'Favoris', item })),
                    ...navs.filter(it => it.recent && !it.fav).map(item => ({ section: 'Récents', item })),
                    ...navs.filter(it => !it.fav && !it.recent).map(item => ({ section: 'Aller à', item })),
                ];
                paint(entries, false);
                return;
            }
            const navMatches = index.filter(it => it.kind === 'nav' && matches(it, tokens));
            const base = [
                ...actions.map(item => ({ section: 'Créer', item })),
                ...navMatches.map(item => ({ section: 'Aller à', item })),
            ];
            paint(base, raw.length >= 2);

            clearTimeout(debounceTimer);
            const token = ++requestToken;
            debounceTimer = setTimeout(() => {
                fetchContentResults(raw).then(contentResults => {
                    if (token !== requestToken) return; // une frappe plus récente a déjà relancé une recherche
                    // Le contenu trouvé (résultat concret d'une recherche) passe avant les pages/modules : sinon, une
                    // recherche qui ne correspond à aucun module pousse ce qu'on cherche vraiment tout en bas.
                    paint([
                        ...actions.map(item => ({ section: 'Créer', item })),
                        ...contentResults.map(item => ({ section: 'Contenu', item: { ...item, kind: 'content' } })),
                        ...navMatches.map(item => ({ section: 'Aller à', item })),
                    ], false);
                });
            }, 200);
        };
        const updateSelection = () => {
            results.querySelectorAll('.nav-search-item').forEach((el, i) => {
                el.classList.toggle('selected', i === selected);
                el.setAttribute('aria-selected', i === selected ? 'true' : 'false');
            });
            input.setAttribute('aria-activedescendant', `nav-search-opt-${selected}`);
            results.querySelector('.nav-search-item.selected')?.scrollIntoView({ block: 'nearest' });
        };
        const close = () => { overlay.remove(); if (opener && opener.focus) opener.focus(); };

        overlay.addEventListener('click', e => { if (e.target === overlay) close(); });
        input.addEventListener('input', render);
        input.addEventListener('keydown', e => {
            if (e.key === 'Escape') { close(); }
            else if (e.key === 'Tab') { e.preventDefault(); } // le focus reste dans la boîte de dialogue
            else if (e.key === 'ArrowDown') { e.preventDefault(); if (selected < shown.length - 1) { selected++; updateSelection(); } }
            else if (e.key === 'ArrowUp') { e.preventDefault(); if (selected > 0) { selected--; updateSelection(); } }
            else if (e.key === 'Enter') { e.preventDefault(); const href = shown[selected]?.href; if (href) window.location.href = href; }
        });

        render();
        input.focus();
    }
    window.openNavSearch = openNavSearchImpl;

    document.addEventListener('keydown', e => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            openNavSearchImpl();
        }
    });

    // Recherche en direct dans le tiroir (mobile) : filtre la liste déjà affichée (modules) et
    // interroge en plus le contenu réel (tâches, contacts, documents...) — plutôt que de
    // rouvrir une palette par-dessus un tiroir déjà ouvert.
    const searchInput = document.getElementById('sidebar-search-input');
    const searchEmpty = document.getElementById('sidebar-search-empty');
    const contentResultsBox = document.getElementById('sidebar-content-results');
    const navMenu = document.querySelector('.nav-menu');
    if (searchInput && navMenu) {
        let drawerRequestToken = 0;
        let drawerDebounce = null;
        searchInput.addEventListener('input', () => {
            const raw = searchInput.value.trim();
            const q = normalize(raw);
            const searching = q.length > 0;
            navMenu.classList.toggle('searching', searching);
            document.querySelectorAll('.nav-section-label').forEach(el => { el.style.display = searching ? 'none' : ''; });

            let anyVisible = false;
            navMenu.querySelectorAll('.nav-item').forEach(li => {
                if (!searching) { li.classList.remove('nav-search-hidden'); return; }
                const label = li.querySelector('.nav-label')?.textContent || '';
                const matches = normalize(label).includes(q);
                li.classList.toggle('nav-search-hidden', !matches);
                if (matches) anyVisible = true;
            });

            if (contentResultsBox) contentResultsBox.innerHTML = '';
            clearTimeout(drawerDebounce);
            const token = ++drawerRequestToken;
            if (!searching) {
                if (searchEmpty) searchEmpty.style.display = 'none';
                return;
            }
            drawerDebounce = setTimeout(() => {
                fetchContentResults(raw).then(contentResults => {
                    if (token !== drawerRequestToken) return;
                    if (searchEmpty) searchEmpty.style.display = (!anyVisible && !contentResults.length) ? 'block' : 'none';
                    if (contentResultsBox && contentResults.length) {
                        contentResultsBox.innerHTML = `<p class="sidebar-content-results-label">Contenu</p>` +
                            contentResults.map(it => `
                                <a href="${it.href}" class="sidebar-content-result">
                                    <span class="nav-icon">${escapeHtml(it.icon)}</span>
                                    <span>${escapeHtml(it.label)}</span>
                                </a>`).join('');
                    }
                });
            }, 200);
        });
    }

    document.querySelectorAll('[data-section-toggle]').forEach(label => {
        const id = label.dataset.sectionToggle;
        // Une section contenant la page active reste toujours dépliée à l'arrivée, même si
        // elle avait été repliée lors d'une précédente visite — jamais cacher où on se trouve.
        const hasActiveItem = document.querySelector(`[data-section="${id}"].active`);
        if (hasActiveItem) collapsed.delete(id);
        apply(id, collapsed.has(id));

        label.addEventListener('click', () => toggle(id));
        label.addEventListener('keydown', e => {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); toggle(id); }
        });
    });
    // Ancien état local d'un appareil jamais enregistré : on le reprend une fois côté serveur.
    if (!serverSaved && collapsed.size) persist();

    // ---- Favoris : étoile à droite de chaque entrée du menu ----
    const MAX_FAVORITES = 12;
    let favorites = menu ? (menu.dataset.navFavorites || '').split(',').filter(Boolean) : [];

    const refreshFavoritesBlock = () => {
        if (!menu) return;
        const label = menu.querySelector('[data-section-toggle="favoris"]');
        if (!label) return;
        menu.querySelectorAll('li[data-section="favoris"]').forEach(li => li.remove());
        let anchor = label;
        favorites.forEach(slug => {
            const source = menu.querySelector(`li[data-slug="${slug}"]:not([data-dup])`);
            if (!source) return;
            const copy = source.cloneNode(true);
            copy.dataset.section = 'favoris';
            copy.dataset.dup = '1';
            copy.classList.remove('nav-section-collapsed');
            anchor.after(copy);
            anchor = copy;
        });
        label.hidden = favorites.length === 0;
        apply('favoris', collapsed.has('favoris'));
    };

    const syncFavoriteButtons = () => {
        document.querySelectorAll('.nav-fav-btn').forEach(btn => {
            const on = favorites.includes(btn.dataset.favSlug);
            const name = btn.closest('li')?.querySelector('.nav-label')?.textContent.trim() || '';
            btn.classList.toggle('is-fav', on);
            btn.setAttribute('aria-pressed', on ? 'true' : 'false');
            btn.setAttribute('aria-label', (on ? 'Retirer des favoris : ' : 'Ajouter aux favoris : ') + name);
            btn.title = on ? 'Retirer des favoris' : 'Ajouter aux favoris';
            btn.textContent = on ? '★' : '☆';
        });
    };

    if (menu) {
        menu.addEventListener('click', async (e) => {
            const btn = e.target.closest('.nav-fav-btn');
            if (!btn) return;
            e.preventDefault();
            e.stopPropagation();
            const slug = btn.dataset.favSlug;
            const before = favorites.slice();
            if (favorites.includes(slug)) {
                favorites = favorites.filter(s => s !== slug);
            } else {
                if (favorites.length >= MAX_FAVORITES) { Dialog.toast(`${MAX_FAVORITES} favoris au maximum.`, 'error'); return; }
                favorites = favorites.concat(slug);
                // Un favori n'a plus besoin d'apparaître dans « Récents ».
                menu.querySelectorAll(`li[data-section="recents"][data-slug="${slug}"]`).forEach(li => li.remove());
            }
            syncFavoriteButtons();
            refreshFavoritesBlock();
            try {
                const r = await apiFetch(BASE_URL + '/api/nav/favorites', { method: 'POST', body: JSON.stringify({ slugs: favorites }) });
                if (!r.success) throw new Error(r.error || 'Erreur');
                favorites = r.favorites;
            } catch (err) {
                favorites = before;
                syncFavoriteButtons();
                refreshFavoritesBlock();
                Dialog.toast('Impossible d\'enregistrer le favori.', 'error');
            }
        });
    }
})();

// User menu (sidebar footer popover)
let userMenuOpen = false;

function toggleUserMenu() {
    const popover = document.getElementById('user-menu-popover');
    if (!popover) return;
    userMenuOpen = !userMenuOpen;
    popover.style.display = userMenuOpen ? 'flex' : 'none';
    document.getElementById('user-menu-trigger')?.classList.toggle('open', userMenuOpen);
}

// Topbar "⋯" menu (Annonces, thème, signaler un problème, comment ça marche)
let topbarMenuOpen = false;

function toggleTopbarMenu() {
    const popover = document.getElementById('topbar-menu-popover');
    const trigger = document.getElementById('topbar-menu-trigger');
    if (!popover || !trigger) return;
    topbarMenuOpen = !topbarMenuOpen;
    if (topbarMenuOpen) {
        // Positionné en JS (position:fixed) : le popover vit hors du DOM de .topbar, qui le
        // tronquerait sinon (overflow:hidden + backdrop-filter, voir layout.php).
        const rect = trigger.getBoundingClientRect();
        popover.style.top = (rect.bottom + 8) + 'px';
        popover.style.right = (window.innerWidth - rect.right) + 'px';
    }
    popover.style.display = topbarMenuOpen ? 'flex' : 'none';
    trigger.classList.toggle('open', topbarMenuOpen);
}

// Referme le menu dès qu'on choisit une de ses entrées (elles ouvrent une page ou une modale,
// jamais le menu lui-même).
document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('topbar-menu-popover')?.addEventListener('click', e => {
        if (e.target.closest('.topbar-menu-item')) toggleTopbarMenu();
    });
});

// Notifications
let notifOpen = false;

function toggleNotifications() {
    const panel = document.getElementById('notifications-panel');
    notifOpen = !notifOpen;
    panel.style.display = notifOpen ? 'flex' : 'none';
    document.getElementById('notif-bell')?.setAttribute('aria-expanded', notifOpen ? 'true' : 'false');
    if (notifOpen) loadNotifications();
}
document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && notifOpen && !document.querySelector('.nav-search-overlay, .kbd-help-overlay')) {
        toggleNotifications();
        document.getElementById('notif-bell')?.focus();
    }
});

// Badge natif sur l'icône de l'app (Badging API) — non supporté partout (Firefox, Safari en
// dehors d'iOS 16.4+...), toujours vérifié avant usage ; échec silencieux sinon (confort en
// plus, jamais bloquant). Tenu à jour ici au chargement de la page, et depuis le service worker
// à la réception d'un push (voir sw.js) pour rester juste même app fermée.
function updateAppBadge(count) {
    if (!('setAppBadge' in navigator)) return;
    (count > 0 ? navigator.setAppBadge(count) : navigator.clearAppBadge()).catch(() => {});
}

document.addEventListener('DOMContentLoaded', () => {
    if (document.getElementById('notifications-panel')) loadNotifications();
});

// Un type par origine de notification (icône + couleur + libellé de niveau) : défini côté serveur dans
// App\Core\NotificationTypes et injecté par layout.php (window.NOTIF_TYPES) ; un type inconnu prend l'aspect par défaut.
const NOTIF_TYPES = window.NOTIF_TYPES || {};
const NOTIF_TYPE_DEFAULT = { icon: '🔔', color: 'var(--accent)', level: null };

// ---- Centre de notifications : rendu et actions partagés par le panneau de la cloche et la page /notifications ----
function notifDayKey(date) { return date.toLocaleDateString('fr-CA', { timeZone: APP_TIMEZONE }); }
function notifParseUtc(datetime) {
    const iso = String(datetime).replace(' ', 'T');
    return new Date(/[Z+]|-\d{2}:\d{2}$/.test(iso) ? iso : iso + 'Z');
}
function notifDayLabel(datetime) {
    const d = notifParseUtc(datetime);
    const key = notifDayKey(d);
    const now = new Date();
    if (key === notifDayKey(now)) return "Aujourd'hui";
    if (key === notifDayKey(new Date(now.getTime() - 86400000))) return 'Hier';
    const label = d.toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', timeZone: APP_TIMEZONE });
    return label.charAt(0).toUpperCase() + label.slice(1);
}

/** HTML d'une liste de notifications, regroupée par jour. $lastHeader : en-tête déjà affiché au bas de la liste (page suivante). */
function notifItemsHtml(items, lastHeader) {
    let last = lastHeader || null, html = '';
    items.forEach(n => {
        const day = notifDayLabel(n.created_at);
        if (day !== last) { html += `<div class="notif-day">${escapeHtml(day)}</div>`; last = day; }
        const t = NOTIF_TYPES[n.type] || NOTIF_TYPE_DEFAULT;
        const read = !!Number(n.is_read);
        html += `
        <div class="notif-item ${read ? 'notif-read' : 'notif-unread'}" data-notif-id="${n.id}" data-notif-link="${escapeHtml(n.link || '#')}" data-read="${read ? 1 : 0}" style="--notif-color:${t.color}">
            <button type="button" class="notif-open">
                <span class="notif-title"><span class="notif-icon" aria-hidden="true">${t.icon}</span>${escapeHtml(n.title)}</span>
                ${t.level ? `<span class="notif-level">${escapeHtml(t.level)}</span>` : ''}
                <span class="notif-msg">${escapeHtml(n.message)}</span>
                <span class="notif-time">${formatTime(n.created_at)}</span>
            </button>
            <span class="notif-actions">
                <button type="button" class="notif-act" data-act="toggle" title="${read ? 'Marquer comme non lue' : 'Marquer comme lue'}" aria-label="${read ? 'Marquer comme non lue' : 'Marquer comme lue'}">${read ? '●' : '✓'}</button>
                <button type="button" class="notif-act" data-act="delete" title="Supprimer" aria-label="Supprimer cette notification">✕</button>
            </span>
        </div>`;
    });
    return html;
}

function notifUpdateBadge(unread) {
    updateAppBadge(unread || 0);
    let badge = document.getElementById('notif-badge');
    if (!unread) { badge?.remove(); return; }
    if (!badge) {
        badge = document.createElement('span');
        badge.className = 'badge-dot';
        badge.id = 'notif-badge';
        document.getElementById('notif-bell')?.appendChild(badge);
    }
    badge.textContent = unread;
}

/** Actions d'une liste de notifications (délégation) : ouvrir, lue / non lue, supprimer. $reload : recharge la liste après un changement. */
function notifBind(container, reload) {
    if (!container || container.dataset.notifBound) return;
    container.dataset.notifBound = '1';
    container.addEventListener('click', async e => {
        const item = e.target.closest('.notif-item');
        if (!item) return;
        const id = item.dataset.notifId;
        const act = e.target.closest('.notif-act');
        if (act) {
            e.stopPropagation();
            if (act.dataset.act === 'delete') await apiFetch(BASE_URL + '/api/notifications/' + id + '/delete', { method: 'POST' });
            else await apiFetch(BASE_URL + '/api/notifications/' + id + (item.dataset.read === '1' ? '/unread' : '/read'), { method: 'POST' });
            reload();
            return;
        }
        if (e.target.closest('.notif-open')) readNotif(id, item.dataset.notifLink);
    });
}

let notifFilter = 'unread';
function setNotifFilter(filter) {
    notifFilter = filter;
    document.querySelectorAll('#notifications-panel .notif-tab').forEach(b => b.setAttribute('aria-selected', b.dataset.filter === filter ? 'true' : 'false'));
    loadNotifications();
}

function loadNotifications() {
    const list = document.getElementById('notif-list');
    if (!list) return Promise.resolve();
    notifBind(list, loadNotifications);
    return fetch(BASE_URL + '/api/notifications?filter=' + notifFilter + '&limit=15')
        .then(r => r.json())
        .then(data => {
            notifUpdateBadge(data.unread || 0);
            const count = document.getElementById('notif-tab-count');
            if (count) count.textContent = data.unread || '';
            if (!data.notifications.length) {
                list.innerHTML = `<p class="notif-empty">${notifFilter === 'unread' ? 'Aucune notification non lue. 🎉' : 'Aucune notification.'}</p>`;
                return;
            }
            list.innerHTML = notifItemsHtml(data.notifications);
        });
}

async function readNotif(id, link) {
    apiFetch(BASE_URL + '/api/notifications/' + id + '/read', { method: 'POST' }).then(() => (window.notifPageReload || loadNotifications)());
    if (notifOpen) toggleNotifications();
    openNotifPreview(id, link);
}

async function openNotifPreview(id, fallbackLink) {
    const titleEl = document.getElementById('notif-preview-title');
    const timeEl = document.getElementById('notif-preview-time');
    const fieldsEl = document.getElementById('notif-preview-fields');
    const linkEl = document.getElementById('notif-preview-link');

    titleEl.innerHTML = '<span class="skel skel-title" aria-hidden="true" style="width:140px;display:inline-block"></span>';
    timeEl.textContent = '';
    fieldsEl.innerHTML = fbSkeletonRows(2);
    linkEl.style.display = 'none';
    openModal('notif-preview-modal');

    const r = await apiFetch(BASE_URL + '/api/notifications/' + id + '/preview');
    if (!r.success) {
        titleEl.textContent = 'Notification';
        fieldsEl.innerHTML = '<p style="color:var(--text-muted)">Impossible de charger le détail.</p>';
        if (fallbackLink && fallbackLink !== '#') {
            linkEl.href = fallbackLink;
            linkEl.style.display = '';
        }
        return;
    }

    titleEl.textContent = (r.icon ? r.icon + ' ' : '') + r.title;
    timeEl.textContent = formatTime(r.created_at);

    const hasFields = Array.isArray(r.fields) && r.fields.length > 0;
    fieldsEl.innerHTML = hasFields
        ? r.fields.map(f => `
            <div style="margin-bottom:.6rem">
                <div style="font-size:.75rem;color:var(--text-muted);text-transform:uppercase;letter-spacing:.03em">${escapeHtml(f.label)}</div>
                <div style="white-space:pre-wrap">${escapeHtml(f.value)}</div>
            </div>
        `).join('')
        : `<p style="white-space:pre-wrap">${escapeHtml(r.message || '')}</p>`;

    if (r.link) {
        linkEl.href = r.link;
        linkEl.style.display = '';
    } else {
        linkEl.style.display = 'none';
    }
}

// Libellé générique par type, pour l'en-tête de la modal quand on clique directement sur un
// enregistrement (tableau de bord, page de module) — pas de "titre" fourni dans ce cas-là,
// contrairement au flux notification, qui a son propre titre déjà écrit par l'action d'origine.
const RECORD_TYPE_LABELS = {
    event: 'Événement', task: 'Tâche', custody_event: 'Garde', custody_schedule: 'Garde',
    comm_log: 'Journal parental', post: 'Publication', document: 'Document', warranty: 'Garantie',
    project: 'Projet', album_photo: 'Photo', addition: 'Addition', stock_item: 'Article',
    user: 'Anniversaire', baby: 'Bébé', contact: 'Contact', health_entry: 'Carnet de santé',
};

/** Ouvre la même modal de prévisualisation que les notifications (readNotif()), mais pour un
 *  clic direct sur une ligne (widget du tableau de bord, liste d'un module) — jamais de
 *  navigation, toujours une lecture seule. Voir App\Core\RecordPreview côté serveur. */
async function openRecordPreview(type, id) {
    const titleEl = document.getElementById('notif-preview-title');
    const timeEl = document.getElementById('notif-preview-time');
    const fieldsEl = document.getElementById('notif-preview-fields');
    const linkEl = document.getElementById('notif-preview-link');

    titleEl.innerHTML = '<span class="skel skel-title" aria-hidden="true" style="width:140px;display:inline-block"></span>';
    timeEl.textContent = '';
    fieldsEl.innerHTML = fbSkeletonRows(2);
    linkEl.style.display = 'none';
    openModal('notif-preview-modal');

    const r = await apiFetch(BASE_URL + '/api/records/' + encodeURIComponent(type) + '/' + id + '/preview');
    if (!r.success) {
        titleEl.textContent = RECORD_TYPE_LABELS[type] || 'Détail';
        fieldsEl.innerHTML = `<p style="color:var(--text-muted)">${escapeHtml(r.error || 'Impossible de charger le détail.')}</p>`;
        return;
    }

    titleEl.textContent = (r.icon ? r.icon + ' ' : '') + (RECORD_TYPE_LABELS[type] || 'Détail');
    fieldsEl.innerHTML = r.fields.map(f => `
        <div style="margin-bottom:.6rem">
            <div style="font-size:.75rem;color:var(--text-muted);text-transform:uppercase;letter-spacing:.03em">${escapeHtml(f.label)}</div>
            <div style="white-space:pre-wrap">${escapeHtml(f.value)}</div>
        </div>
    `).join('');
}

function markAllRead() {
    apiFetch(BASE_URL + '/api/notifications/read-all', { method: 'POST' })
        .then(() => loadNotifications());
}

// ---- Keep sidebar/topbar clear of the stacked top banners ----
// syncBannersHeight() is exposed globally so any code that shows/hides a banner (ex. the PWA
// onboarding banner below) can call it directly right away, instead of relying solely on the
// ResizeObserver notification — belt and suspenders, since a banner shown via a delayed async
// check should never wait an extra frame to be accounted for.
window.syncBannersHeight = function () {
    const banners = document.getElementById('top-banners');
    if (banners) document.documentElement.style.setProperty('--banners-h', banners.offsetHeight + 'px');
};
(function () {
    const banners = document.getElementById('top-banners');
    if (!banners) return;
    syncBannersHeight();
    if (typeof ResizeObserver === 'function') {
        new ResizeObserver(syncBannersHeight).observe(banners);
    } else {
        window.addEventListener('resize', syncBannersHeight);
    }
})();

// ---- Official alerts banner (veille informationnelle) ----
let officialAlerts = [];
let officialAlertIndex = 0;
let officialAlertTimer = null;

function loadOfficialAlerts() {
    const banner = document.getElementById('alert-banner');
    if (!banner) return;
    fetch(BASE_URL + '/api/alerts/active')
        .then(r => r.json())
        .then(data => {
            officialAlerts = data.alerts || [];
            if (officialAlertTimer) { clearInterval(officialAlertTimer); officialAlertTimer = null; }
            if (!officialAlerts.length) { banner.style.display = 'none'; return; }
            banner.style.display = 'flex';
            officialAlertIndex = 0;
            renderCurrentOfficialAlert();
            if (officialAlerts.length > 1) {
                officialAlertTimer = setInterval(() => {
                    officialAlertIndex = (officialAlertIndex + 1) % officialAlerts.length;
                    renderCurrentOfficialAlert();
                }, 7000);
            }
        })
        .catch(() => {});
}

function renderCurrentOfficialAlert() {
    const track = document.getElementById('alert-banner-track');
    if (!track || !officialAlerts.length) return;
    const a = officialAlerts[officialAlertIndex];
    track.innerHTML = `
        <span class="alert-banner-icon">${a.icon}</span>
        <span class="alert-banner-cat">${escapeHtml(a.label)}</span>
        <span class="alert-banner-title" title="${escapeHtml(a.title)}">${escapeHtml(a.title)}</span>
        <a href="${BASE_URL}/alertes/${encodeURIComponent(a.category)}" class="alert-banner-btn">S'informer</a>
    `;
    // Restart the fade-in animation on each rotation
    track.style.animation = 'none';
    void track.offsetWidth;
    track.style.animation = '';
}

loadOfficialAlerts();

// ---- Bandeau d'accompagnement PWA (installation + notifications) ----
// Discret : jamais en même temps que la visite guidée automatique, pas avant la 3e page vue (le tout premier écran reste
// dégagé), masquable (✕) et alors tu pour 14 jours. Mémoire locale à l'appareil uniquement.
const PWA_BANNER_HIDE_DAYS = 14;
const PWA_BANNER_MIN_PAGES = 3;
function pwaBannerState() {
    let pages = 0, hiddenUntil = 0;
    try {
        pages = (parseInt(localStorage.getItem('fb-pages-seen'), 10) || 0) + 1;
        localStorage.setItem('fb-pages-seen', String(Math.min(pages, 1000)));
        hiddenUntil = parseInt(localStorage.getItem('fb-pwa-banner-hidden-until'), 10) || 0;
    } catch {}
    return { pages, hiddenUntil };
}
async function checkPwaOnboardingBanner() {
    const banner = document.getElementById('pwa-onboarding-banner');
    const text = document.getElementById('pwa-onboarding-text');
    const link = document.getElementById('pwa-onboarding-link');
    const close = document.getElementById('pwa-onboarding-close');
    if (!banner || !text || !link) return;

    const st = pwaBannerState();
    const quiet = window.__fbTourAuto === true || st.pages < PWA_BANNER_MIN_PAGES || Date.now() < st.hiddenUntil;
    if (close) close.addEventListener('click', () => {
        try { localStorage.setItem('fb-pwa-banner-hidden-until', String(Date.now() + PWA_BANNER_HIDE_DAYS * 864e5)); } catch {}
        banner.style.display = 'none';
        syncBannersHeight?.();
    });
    if (quiet) return;

    if (typeof isStandalonePWA !== 'function' || !isStandalonePWA()) {
        text.textContent = "📲 Installez FamilyBoard sur votre écran d'accueil pour une meilleure expérience et les notifications.";
        link.href = BASE_URL + '/settings/apparence#pwa-install-section';
        banner.style.display = 'flex';
        syncBannersHeight?.();
        return;
    }
    const { state } = await checkPushStatus();
    if (state !== 'enabled') {
        text.textContent = '🔔 Activez les notifications pour ne rien manquer.';
        link.href = BASE_URL + '/settings/notifications#push-notifications-section';
        banner.style.display = 'flex';
        syncBannersHeight?.();
        return;
    }
    banner.style.display = 'none';
    syncBannersHeight?.();
}
checkPwaOnboardingBanner();

// Les styles des notifications vivent dans public/css/app.css (section « Centre de notifications »).

// Close notifications on outside click
document.addEventListener('click', function(e) {
    const panel = document.getElementById('notifications-panel');
    if (panel && notifOpen && !panel.contains(e.target) && !e.target.closest('.btn-icon')) {
        notifOpen = false;
        panel.style.display = 'none';
        document.getElementById('notif-bell')?.setAttribute('aria-expanded', 'false');
    }
    const userMenu = document.getElementById('user-menu');
    if (userMenu && userMenuOpen && !userMenu.contains(e.target)) {
        userMenuOpen = false;
        document.getElementById('user-menu-popover').style.display = 'none';
        document.getElementById('user-menu-trigger')?.classList.remove('open');
    }
    const topbarTrigger = document.getElementById('topbar-menu-trigger');
    const topbarPopover = document.getElementById('topbar-menu-popover');
    if (topbarMenuOpen && topbarTrigger && topbarPopover
        && !topbarTrigger.contains(e.target) && !topbarPopover.contains(e.target)) {
        topbarMenuOpen = false;
        topbarPopover.style.display = 'none';
        topbarTrigger.classList.remove('open');
    }
});

// Lightbox
function openLightbox(src) {
    const overlay = document.createElement('div');
    overlay.className = 'lightbox-overlay';
    overlay.innerHTML = `<img src="${src}" alt="">`;
    overlay.addEventListener('click', () => overlay.remove());
    document.body.appendChild(overlay);
}

// ============================================
// Messages vocaux — enregistreur réutilisable (chat, journal parental, garde partagée)
// ============================================

/**
 * Cable un bouton micro sur MediaRecorder. Cliquer démarre l'enregistrement,
 * re-cliquer l'arrête et appelle onDone({blob, mimeType, durationSec}).
 * Un enregistrement de moins d'une seconde est silencieusement ignoré (clic accidentel).
 */
function initVoiceRecorder(buttonEl, timerEl, onDone) {
    let mediaRecorder = null;
    let chunks = [];
    let stream = null;
    let startedAt = 0;
    let timerInterval = null;

    function pickMimeType() {
        if (!window.MediaRecorder) return '';
        const candidates = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg;codecs=opus'];
        return candidates.find(t => MediaRecorder.isTypeSupported(t)) || '';
    }

    async function start() {
        if (!navigator.mediaDevices || !window.MediaRecorder) {
            Dialog.toast("Votre navigateur ne permet pas l'enregistrement vocal.", 'error');
            return;
        }
        try {
            stream = await navigator.mediaDevices.getUserMedia({ audio: true });
        } catch (e) {
            Dialog.toast('Micro refusé ou indisponible.', 'error');
            return;
        }
        chunks = [];
        const mimeType = pickMimeType();
        mediaRecorder = new MediaRecorder(stream, mimeType ? { mimeType } : undefined);
        mediaRecorder.ondataavailable = e => { if (e.data.size > 0) chunks.push(e.data); };
        mediaRecorder.onstop = () => {
            stream.getTracks().forEach(t => t.stop());
            clearInterval(timerInterval);
            if (timerEl) timerEl.textContent = '';
            buttonEl.classList.remove('recording');
            const durationSec = Math.round((Date.now() - startedAt) / 1000);
            if (durationSec < 1 || !chunks.length) return;
            const blob = new Blob(chunks, { type: mediaRecorder.mimeType || mimeType || 'audio/webm' });
            onDone({ blob, mimeType: blob.type, durationSec });
        };
        mediaRecorder.start();
        startedAt = Date.now();
        buttonEl.classList.add('recording');
        if (timerEl) {
            timerInterval = setInterval(() => {
                timerEl.textContent = formatVoiceDuration(Math.floor((Date.now() - startedAt) / 1000));
            }, 250);
        }
    }

    function stop() {
        if (mediaRecorder && mediaRecorder.state !== 'inactive') mediaRecorder.stop();
    }

    buttonEl.addEventListener('click', () => {
        if (mediaRecorder && mediaRecorder.state === 'recording') stop();
        else start();
    });
}

function voiceExtensionForMime(mime) {
    if (mime.includes('webm')) return 'webm';
    if (mime.includes('mp4')) return 'm4a';
    if (mime.includes('ogg')) return 'ogg';
    if (mime.includes('wav')) return 'wav';
    return 'bin';
}

function formatVoiceDuration(sec) {
    sec = Math.max(0, sec || 0);
    return String(Math.floor(sec / 60)).padStart(2, '0') + ':' + String(sec % 60).padStart(2, '0');
}

/** Bulle de lecture audio pour un message contenant audio_path (déjà en base) ou en attente d'envoi. */
function voiceBubbleHtml(audioUrl, durationSec) {
    const dur = durationSec ? `<span class="voice-duration">${formatVoiceDuration(durationSec)}</span>` : '';
    return `<div class="voice-msg">🎤<audio controls preload="none" src="${audioUrl}"></audio>${dur}</div>`;
}

// ============================================
// Journal d'activité garde partagée (custody + coparent)
// ============================================

function activityLogFormatDateTime(datetime) {
    const iso = datetime.includes('T') ? datetime : datetime.replace(' ', 'T') + 'Z';
    return new Date(iso).toLocaleString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: APP_TIMEZONE });
}

/** Rendu partagé par la modale (custody) et l'onglet (vue co-parent). */
function renderActivityLogHtml(data) {
    if (!data.active) {
        return '<p style="color:var(--text-muted);font-size:.85rem">Le journal d\'activité n\'est pas encore actif : il s\'active automatiquement dès que le co-parent invité se connecte pour la première fois. Toutes les actions des deux côtés seront alors horodatées (fuseau horaire de la famille) et associées à une adresse IP.</p>';
    }
    if (!data.entries || !data.entries.length) {
        return '<p style="color:var(--text-muted);font-size:.85rem">Journal actif — aucune action enregistrée pour l\'instant.</p>';
    }
    return '<div class="activity-log-list">' + data.entries.map(e => `
        <div class="activity-log-item">
            <div><span class="activity-log-user" style="color:${escapeHtml(e.user_color)}">${escapeHtml(e.user_name)}</span> — ${escapeHtml(e.label)}${e.details ? ' : ' + escapeHtml(e.details) : ''}</div>
            <div class="activity-log-meta">
                <span>🕐 ${activityLogFormatDateTime(e.created_at)}</span>
                <span>🌐 ${escapeHtml(e.ip || '—')}</span>
            </div>
        </div>
    `).join('') + '</div>';
}

// Helpers
function escapeHtml(str) {
    if (!str) return '';
    return str.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// Colors are stored per family/event/contact and later injected into inline
// style attributes (style="background:${color}") — validate the format so a
// crafted value can't break out of the attribute (CSS/HTML injection).
function safeColor(c, fallback = '#4A90D9') {
    return typeof c === 'string' && /^#[0-9a-fA-F]{3,8}$/.test(c) ? c : fallback;
}

// Rendu JS du badge utilisateur (photo si dispo, sinon initiale) — pendant côté client du
// helper PHP App\Core\Avatar::html(), pour les éléments ajoutés dynamiquement (chat, mur...)
// sans recharger la page.
function avatarHtml(avatarPath, color, name, className = 'user-avatar', title = '') {
    const cls = escapeHtml(className);
    const bg = safeColor(color);
    const titleAttr = title ? ` title="${escapeHtml(title)}"` : '';
    if (avatarPath) {
        return `<div class="${cls}" style="background:${bg}"${titleAttr}><img src="${escapeHtml(BASE_URL + avatarPath)}" alt=""></div>`;
    }
    const initial = escapeHtml((name || '').substring(0, 1));
    return `<div class="${cls}" style="background:${bg}"${titleAttr}>${initial}</div>`;
}

// Month/day-name formatting shared by every month-grid view (calendar, custody, coparent).
const _intlMonth = new Intl.DateTimeFormat('fr-FR', { month: 'long', timeZone: APP_TIMEZONE });
const _intlDay   = new Intl.DateTimeFormat('fr-FR', { weekday: 'short', timeZone: APP_TIMEZONE });

function fmtMonthYear(year, month) {
    const d = new Date(year, month, 1);
    const m = _intlMonth.format(d);
    return m.charAt(0).toUpperCase() + m.slice(1) + ' ' + year;
}

function fmtDayNames() {
    const names = [];
    // Get Mon-Sun: use a known Monday (2024-01-01 was a Monday)
    for (let i = 1; i <= 7; i++) {
        const d = new Date(2024, 0, i);
        const s = _intlDay.format(d);
        names.push(s.charAt(0).toUpperCase() + s.slice(1).replace('.',''));
    }
    return names;
}

function formatTime(datetime) {
    if (!datetime) return '';
    // Le serveur stocke et renvoie les dates en UTC sans indicateur de fuseau
    // ("2026-08-07 17:06:00") : sans "Z", la plupart des moteurs JS interprètent une
    // chaîne non-ISO comme une heure LOCALE, pas UTC, ce qui décale l'affichage de
    // toute la différence de fuseau (ex. "il y a 2h" pour une notification qui vient
    // d'arriver, en UTC+2). On force l'interprétation UTC en passant au format ISO.
    const iso = datetime.replace(' ', 'T');
    const d = new Date(/[Z+]|-\d{2}:\d{2}$/.test(iso) ? iso : iso + 'Z');
    const now = new Date();
    const diff = now - d;
    if (diff < 60000) return 'à l\'instant';
    if (diff < 3600000) return Math.floor(diff/60000) + 'min';
    if (diff < 86400000) return Math.floor(diff/3600000) + 'h';
    return d.toLocaleDateString('fr-FR', {day:'2-digit',month:'2-digit', timeZone: APP_TIMEZONE});
}

async function apiFetch(url, options = {}) {
    const defaults = {
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    };
    FbLoadBar.requestStart();
    try {
        const res = await fetch(url, { ...defaults, ...options, headers: { ...defaults.headers, ...(options.headers || {}) } });
        if (!res.ok) FbLoadBar.requestError(); else FbLoadBar.requestEnd();
        return await res.json();
    } catch (e) {
        FbLoadBar.requestError();
        throw e;
    }
}

// ---- Barre de chargement (Lot PWA, artefact "Barre épaisse" figé) ----
// Un seul composant pour trois sources : navigation (clic sur un lien interne), requêtes
// apiFetch (via requestStart/End/Error ci-dessus) et actualisation manuelle (tirer-pour-
// actualiser). Respecte prefers-reduced-motion (le CSS ramène les durées à 1ms) et reste muet
// à l'écran kiosque, qui n'inclut pas ce template.
const FbLoadBar = (function () {
    let inFlight = 0;
    let doneTimer = null;
    const bar = () => document.getElementById('fb-loadbar');
    const fill = () => document.getElementById('fb-loadbar-fill');

    function show(pct) {
        const b = bar(), f = fill();
        if (!b || !f) return;
        b.classList.remove('error');
        f.style.opacity = '1';
        f.style.transform = 'scaleX(' + (pct / 100) + ')';
    }
    function hide() {
        const f = fill();
        if (!f) return;
        f.style.opacity = '0';
        setTimeout(() => { if (inFlight === 0) f.style.transform = 'scaleX(0)'; }, 200);
    }

    function requestStart() {
        inFlight++;
        clearTimeout(doneTimer);
        if (inFlight === 1) show(15);
        else show(Math.min(80, 15 + inFlight * 10));
    }
    function requestEnd() {
        inFlight = Math.max(0, inFlight - 1);
        if (inFlight === 0) {
            show(100);
            doneTimer = setTimeout(hide, 150);
        }
    }
    function requestError() {
        inFlight = Math.max(0, inFlight - 1);
        const b = bar();
        if (b) b.classList.add('error');
        show(100);
        doneTimer = setTimeout(hide, 500);
    }
    // Démarrage : la page vient de charger, dernier petit tronçon jusqu'à 100% puis disparition.
    function pageStart() { show(20); }
    function pageDone() {
        show(100);
        setTimeout(hide, 150);
    }

    return { requestStart, requestEnd, requestError, pageStart, pageDone };
})();

FbLoadBar.pageStart();
window.addEventListener('load', () => setTimeout(FbLoadBar.pageDone, 50));

// Navigation : un clic sur un lien interne lance tout de suite la barre (l'ancienne page va
// disparaître avec elle au déchargement ; la nouvelle page la relance elle-même via pageStart).
document.addEventListener('click', e => {
    const a = e.target.closest('a[href]');
    if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    if (a.target === '_blank' || a.hasAttribute('download')) return;
    if (a.origin !== window.location.origin) return;
    FbLoadBar.requestStart();
});

// ---- Tirer pour actualiser (app installée uniquement, voir PWA_STANDALONE) ----
(function () {
    if (typeof window === 'undefined') return;
    const standalone = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true;
    if (!standalone) return;

    let ring = null, startY = null, pulling = false, refreshing = false;
    function ensureRing() {
        if (ring) return ring;
        ring = document.createElement('div');
        ring.className = 'fb-ptr-ring';
        ring.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M12 3v12M6 9l6-6 6 6"/></svg>';
        document.body.appendChild(ring);
        return ring;
    }
    function setPull(px) {
        const r = ensureRing();
        const clamped = Math.max(0, Math.min(px, 90));
        r.style.setProperty('--fb-ptr-pull', Math.round(clamped * 4));
        r.style.setProperty('--fb-ptr-opacity', Math.min(1, clamped / 40));
    }
    function onStart(y) {
        if (refreshing || window.scrollY > 0) return;
        const main = document.querySelector('.main-content');
        if (main && main.scrollTop > 0) return;
        startY = y; pulling = true;
    }
    function onMove(y) {
        if (!pulling || startY === null) return;
        const dy = y - startY;
        setPull(dy > 0 ? dy * .5 : 0);
    }
    function onEnd() {
        if (!pulling) return;
        pulling = false;
        const r = ensureRing();
        const dy = (parseFloat(getComputedStyle(r).getPropertyValue('--fb-ptr-pull')) || 0) / 4;
        startY = null;
        if (dy > 64) {
            refreshing = true;
            r.classList.add('refreshing');
            FbLoadBar.requestStart();
            setTimeout(() => window.location.reload(), 250);
        } else {
            setPull(0);
        }
    }
    window.addEventListener('touchstart', e => onStart(e.touches[0].clientY), { passive: true });
    window.addEventListener('touchmove', e => onMove(e.touches[0].clientY), { passive: true });
    window.addEventListener('touchend', onEnd);
})();

// ---- Suivi de position (minuteurs — "quelqu'un est-il à la maison ?") ----
// Actif uniquement si LOCATION_TRACKING_ENABLED (défini par layout.php : connecté + pas
// désactivé dans le profil). Une position ponctuelle par envoi, jamais un tracé continu — voir
// App\Models\HomePresence. Ne tourne que sur les pages "normales" (layout.php) : l'écran mural
// et le kiosque sont des écrans partagés fixes, pas le téléphone d'une personne.
function _locationPing() {
    if (typeof LOCATION_TRACKING_ENABLED === 'undefined' || !LOCATION_TRACKING_ENABLED) return;
    if (!('geolocation' in navigator)) return;
    navigator.geolocation.getCurrentPosition(
        pos => {
            apiFetch(BASE_URL + '/api/location/ping', {
                method: 'POST',
                body: JSON.stringify({ lat: pos.coords.latitude, lng: pos.coords.longitude }),
            }).catch(() => {});
        },
        () => { /* refusé ou indisponible — on retentera au prochain intervalle/chargement */ },
        { enableHighAccuracy: false, timeout: 10000, maximumAge: 5 * 60 * 1000 }
    );
}
if (typeof LOCATION_TRACKING_ENABLED !== 'undefined' && LOCATION_TRACKING_ENABLED) {
    setTimeout(_locationPing, 5000);
    setInterval(_locationPing, 5 * 60 * 1000);
}

// ---- Push notifications ----

// iOS only supports Web Push for an app added to the home screen (iOS 16.4+).
// In a regular Safari tab, permission can be requested but pushes never arrive.
// navigator.platform is unreliable/deprecated — check the UA string first,
// falling back to the "iPadOS reports as Mac" heuristic for iPads.
function isIOS() {
    return /iPhone|iPad|iPod/.test(navigator.userAgent)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
}

function isStandalonePWA() {
    return window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
}

/**
 * Full cross-platform check of whether push notifications can/do work here.
 * Returns { state, message } where state is one of:
 * 'unsupported' | 'ios-not-installed' | 'blocked' | 'not-enabled' | 'enabled'
 */
async function checkPushStatus() {
    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        return { state: 'unsupported', message: "Les notifications push ne sont pas supportées par ce navigateur." };
    }
    if (isIOS() && !isStandalonePWA()) {
        return {
            state: 'ios-not-installed',
            message: "Sur iPhone/iPad, installez d'abord l'app sur l'écran d'accueil (bouton « Installer l'app ») — sans cela, iOS ne délivre jamais les notifications, même si vous les autorisez.",
        };
    }
    if (Notification.permission === 'denied') {
        return { state: 'blocked', message: "Notifications bloquées dans les réglages du navigateur ou du système." };
    }
    if (Notification.permission === 'granted') {
        const reg = await navigator.serviceWorker.ready;
        const sub = await reg.pushManager.getSubscription();
        if (sub) return { state: 'enabled', message: 'Activées sur cet appareil.' };
        return { state: 'not-enabled', message: "Autorisées par le navigateur mais pas encore activées ici." };
    }
    return { state: 'not-enabled', message: '' };
}

function urlBase64ToUint8Array(base64String) {
    const padding = '='.repeat((4 - base64String.length % 4) % 4);
    const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    const rawData = atob(base64);
    return Uint8Array.from([...rawData].map(c => c.charCodeAt(0)));
}

async function subscribeToPush() {
    if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
        Dialog.alert("Les notifications push ne sont pas supportées par ce navigateur.");
        return false;
    }
    if (isIOS() && !isStandalonePWA()) {
        Dialog.alert("Installez d'abord l'app sur l'écran d'accueil (bouton « Installer l'app » dans le menu) avant d'activer les notifications — iOS ne les délivre jamais sinon.");
        return false;
    }
    const permission = await Notification.requestPermission();
    if (permission !== 'granted') return false;

    const reg = await navigator.serviceWorker.ready;
    const { publicKey } = await fetch(BASE_URL + '/api/push/vapid-public-key').then(r => r.json());
    let sub = await reg.pushManager.getSubscription();
    if (!sub) {
        sub = await reg.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: urlBase64ToUint8Array(publicKey),
        });
    }
    await apiFetch(BASE_URL + '/api/push/subscribe', { method: 'POST', body: JSON.stringify(pushSubscriptionPayload(sub)) });
    return true;
}

// Abonnement + format de chiffrement Web Push supporté par ce navigateur : « aes128gcm » (RFC 8291, seul accepté par Safari /
// iOS) de préférence, sinon l'ancien « aesgcm ». Le serveur s'en sert pour chiffrer chaque notification (src/Core/Push.php).
function pushSubscriptionPayload(sub) {
    const supported = (typeof PushManager !== 'undefined' && PushManager.supportedContentEncodings) || ['aes128gcm'];
    return Object.assign(sub.toJSON(), { contentEncoding: supported.includes('aes128gcm') ? 'aes128gcm' : 'aesgcm' });
}

async function unsubscribeFromPush() {
    if (!('serviceWorker' in navigator)) return;
    const reg = await navigator.serviceWorker.ready;
    const sub = await reg.pushManager.getSubscription();
    if (sub) {
        await apiFetch(BASE_URL + '/api/push/unsubscribe', { method: 'POST', body: JSON.stringify({ endpoint: sub.endpoint }) });
        await sub.unsubscribe();
    }
}

// Silently re-attach an already-granted subscription (e.g. after a browser
// update rotated the push endpoint) without prompting the user again.
async function initPushSubscription() {
    if (!('Notification' in window) || Notification.permission !== 'granted') return;
    if (!('serviceWorker' in navigator) || !('PushManager' in window)) return;
    try {
        const reg = await navigator.serviceWorker.ready;
        const existing = await reg.pushManager.getSubscription();
        if (existing) {
            await apiFetch(BASE_URL + '/api/push/subscribe', { method: 'POST', body: JSON.stringify(pushSubscriptionPayload(existing)) });
        } else {
            await subscribeToPush();
        }
    } catch { /* ignore — retried on next page load */ }
}

// Déconnexion : un POST avec jeton CSRF (formulaire #logout-form posé par templates/layout.php) — jamais un simple GET,
// qu'un autre site pourrait déclencher. Les liens « Déconnexion » restent des <a href="/logout"> (repli sans JavaScript :
// page de confirmation) ; ce gestionnaire les remplace par l'envoi du formulaire. Les versions précédentes du service worker
// gardaient des pages et réponses d'API dans le cache « familyboard-data » : on le supprime ici aussi (le service worker
// actuel ne les met plus en cache et supprime ce cache à son activation).
function submitLogout() {
    const form = document.getElementById('logout-form');
    const purge = ('caches' in window)
        ? caches.keys().then(keys => Promise.all(keys.filter(k => k.startsWith('familyboard-data')).map(k => caches.delete(k))))
        : Promise.resolve();
    Promise.resolve(purge).catch(() => {}).then(() => {
        if (form) form.submit(); else window.location.href = BASE_URL + '/logout';
    });
}
document.addEventListener('click', e => {
    const link = e.target.closest('a[href]');
    if (!link || !/\/logout(\?|$)/.test(link.getAttribute('href') || '')) return;
    e.preventDefault();
    submitLogout();
});

// Auto-dismiss alerts
document.querySelectorAll('.alert').forEach(el => {
    setTimeout(() => { el.style.opacity = '0'; el.style.transition = 'opacity .5s'; setTimeout(() => el.remove(), 500); }, 4000);
});

// ---- Automatic technical-error reporting (continuous monitoring) ----
// Reports uncaught JS errors so the server can open a support ticket in the
// current user's name (see ErrorReportController / App\Core\ErrorReporter).
// No-ops server-side for anonymous visitors — nothing to attribute a ticket to.
const _errorReportSeen = {};
function reportClientError(message, extra = {}) {
    if (!message) return;
    const key = message + '|' + (extra.file || '') + ':' + (extra.line || '');
    const now = Date.now();
    if (_errorReportSeen[key] && now - _errorReportSeen[key] < 10000) return; // debounce identical bursts client-side
    _errorReportSeen[key] = now;

    fetch(BASE_URL + '/api/errors/report', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ message, url: location.href, ...extra }),
        keepalive: true,
    }).catch(() => {});
}

window.addEventListener('error', e => {
    reportClientError(e.message || 'Erreur inconnue', { file: e.filename, line: e.lineno });
});
window.addEventListener('unhandledrejection', e => {
    const reason = e.reason;
    reportClientError(reason && reason.message ? reason.message : String(reason));
});

// Many failures (a library logging a failed render, a fetch()'s non-ok
// response handled without throwing) never reach window.onerror — they only
// show up as console.error. Mirror those into the same reporting pipeline
// so "silent" breakage still opens a ticket, without changing what's logged.
const _origConsoleError = console.error.bind(console);
console.error = function (...args) {
    _origConsoleError(...args);
    try {
        reportClientError(args.map(a => (a && a.stack) ? a.stack : String(a)).join(' '));
    } catch { /* never let reporting itself break the app */ }
};

// ---- Manual, one-click problem report ("Signaler un problème") ----
// For users who can't describe a bug technically (or when nothing actually
// throws — e.g. a section just renders empty) : one button, no jargon, a
// diagnostic bundle (browser, PWA cache/service-worker state, page) is
// attached automatically so support can investigate without back-and-forth.
async function collectDiagnostics() {
    const diag = {
        'Page': location.href,
        'Navigateur': navigator.userAgent,
        'Écran': screen.width + 'x' + screen.height + ' (fenêtre ' + window.innerWidth + 'x' + window.innerHeight + ')',
        'En ligne': navigator.onLine ? 'oui' : 'non',
        'Version app chargée': typeof APP_VERSION !== 'undefined' ? APP_VERSION : '?',
    };
    try {
        if ('serviceWorker' in navigator) {
            const reg = await navigator.serviceWorker.getRegistration();
            diag['Service worker'] = reg
                ? ('actif=' + !!reg.active + ' en_attente=' + !!reg.waiting + ' script=' + (reg.active ? reg.active.scriptURL : '?'))
                : 'non enregistré';
        }
    } catch { /* best-effort diagnostic only */ }
    try {
        if ('caches' in window) {
            const keys = await caches.keys();
            diag['Caches PWA'] = keys.join(', ') || '(aucun)';
        }
    } catch { /* best-effort diagnostic only */ }
    try {
        diag['Mode d\'affichage'] = isStandalonePWA() ? 'standalone (installée)' : 'navigateur (non installée)';
        diag['Permission notifications'] = ('Notification' in window) ? Notification.permission : 'API absente';
        if ('serviceWorker' in navigator && 'PushManager' in window) {
            const reg = await navigator.serviceWorker.getRegistration();
            const sub = reg ? await reg.pushManager.getSubscription() : null;
            diag['Abonnement push'] = sub ? 'actif (' + sub.endpoint.slice(0, 40) + '…)' : 'aucun';
        }
    } catch { /* best-effort diagnostic only */ }
    return diag;
}

async function reportManualIssue(description) {
    const diagnostics = await collectDiagnostics();
    return apiFetch(BASE_URL + '/api/errors/report-manual', {
        method: 'POST',
        body: JSON.stringify({ description, diagnostics }),
    });
}

function openReportIssueModal() {
    const el = document.getElementById('report-issue-description');
    if (el) el.value = '';
    openModal('report-issue-modal');
}

async function submitReportIssue() {
    const btn = document.getElementById('report-issue-submit-btn');
    const description = document.getElementById('report-issue-description')?.value.trim() || '';
    if (btn) { btn.disabled = true; btn.textContent = 'Envoi…'; }

    const result = await reportManualIssue(description);

    if (btn) { btn.disabled = false; btn.textContent = 'Envoyer'; }
    if (result && result.success) {
        closeModal('report-issue-modal');
        Dialog.toast('Signalement envoyé, merci ! Le support a été prévenu.', 'success');
    } else {
        Dialog.toast((result && result.error) || "Erreur lors de l'envoi du signalement.", 'error');
    }
}

// BASE_URL is set in layout.php
