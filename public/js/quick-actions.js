// Actions rapides de l'espace connecté : menu « + Créer », ouverture automatique du formulaire (?new=1) et
// raccourcis clavier. Les données viennent du serveur (menu rendu par templates/partials/sidebar_nav.php, règles de
// visibilité de App\Core\ModuleRegistry) : rien n'est dupliqué ici.

// ---- Menu « + Créer » ----
let quickAddOpen = false;
function setQuickAdd(open) {
    const popover = document.getElementById('quick-add-popover');
    const trigger = document.getElementById('quick-add-trigger');
    if (!popover || !trigger) return;
    quickAddOpen = open;
    if (open) {
        // Positionné en JS (position:fixed) : le popover vit hors du DOM de .topbar (voir layout.php).
        const rect = trigger.getBoundingClientRect();
        popover.style.top = (rect.bottom + 8) + 'px';
        popover.style.right = Math.max(8, window.innerWidth - rect.right) + 'px';
    }
    popover.style.display = open ? 'flex' : 'none';
    trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
    trigger.classList.toggle('is-open', open);
    if (open) popover.querySelector('[role="menuitem"]')?.focus();
}
function toggleQuickAdd() { setQuickAdd(!quickAddOpen); }

document.addEventListener('click', e => {
    if (quickAddOpen && !e.target.closest('#quick-add-popover') && !e.target.closest('#quick-add-trigger')) setQuickAdd(false);
});
document.addEventListener('keydown', e => {
    if (!quickAddOpen) return;
    const items = Array.from(document.querySelectorAll('#quick-add-popover [role="menuitem"]'));
    const i = items.indexOf(document.activeElement);
    if (e.key === 'Escape') { setQuickAdd(false); document.getElementById('quick-add-trigger')?.focus(); }
    else if (e.key === 'ArrowDown') { e.preventDefault(); items[(i + 1) % items.length]?.focus(); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); items[(i - 1 + items.length) % items.length]?.focus(); }
});

// ---- ?new=1 : ouvre le formulaire de création de la page (bouton marqué data-quick-add) ----
window.addEventListener('load', () => {
    const url = new URL(window.location.href);
    if (url.searchParams.get('new') !== '1') return;
    url.searchParams.delete('new');
    history.replaceState(null, '', url.pathname + (url.search || '') + url.hash);
    const btn = Array.from(document.querySelectorAll('[data-quick-add]')).find(b => !b.disabled && b.offsetParent !== null);
    if (btn) btn.click();
});

// ---- Raccourcis clavier ----
(function initShortcuts() {
    const menu = document.querySelector('.nav-menu');
    if (!menu) return;
    let list = [];
    try { list = JSON.parse(menu.dataset.shortcuts || '[]'); } catch { list = []; }
    if (!list.length) return; // désactivés par l'utilisateur (Paramètres › Apparence)
    const canCreate = menu.dataset.canCreate === '1';
    const map = {};
    list.forEach(([key, , route]) => { map[key] = route; });

    let chordTimer = null;
    let chordHint = null;
    const endChord = () => { clearTimeout(chordTimer); chordTimer = null; chordHint?.remove(); chordHint = null; };
    const startChord = () => {
        endChord();
        chordHint = document.createElement('div');
        chordHint.className = 'kbd-chord-hint';
        chordHint.setAttribute('role', 'status');
        chordHint.innerHTML = '<kbd>g</kbd> puis une lettre… <span>(? pour la liste)</span>';
        document.body.appendChild(chordHint);
        chordTimer = setTimeout(endChord, 1500);
    };

    const typing = el => !!el && (el.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName));
    const overlayOpen = () =>
        !!document.querySelector('.nav-search-overlay, .dlg-overlay, .kbd-help-overlay') ||
        Array.from(document.querySelectorAll('.modal-overlay')).some(m => m.style.display && m.style.display !== 'none');

    function showHelp() {
        if (document.querySelector('.kbd-help-overlay')) return;
        const opener = document.activeElement;
        const rows = [
            ['<kbd>Ctrl</kbd> <kbd>K</kbd> ou <kbd>/</kbd>', 'Rechercher une page, un contenu ou une action'],
            ...(canCreate ? [['<kbd>n</kbd>', 'Créer (tâche, événement, note…)']] : []),
            ...list.map(([key, label]) => [`<kbd>g</kbd> puis <kbd>${escapeHtml(key)}</kbd>`, 'Aller à ' + escapeHtml(label)]),
            ['<kbd>?</kbd>', 'Afficher cette aide'],
            ['<kbd>Échap</kbd>', 'Fermer une fenêtre ou un menu'],
        ];
        const overlay = document.createElement('div');
        overlay.className = 'kbd-help-overlay';
        overlay.innerHTML = `
            <div class="kbd-help-box" role="dialog" aria-modal="true" aria-labelledby="kbd-help-title" tabindex="-1">
                <h2 id="kbd-help-title">Raccourcis clavier</h2>
                <table>${rows.map(([k, d]) => `<tr><td>${k}</td><td>${d}</td></tr>`).join('')}</table>
                <p class="kbd-help-foot">Les raccourcis à une touche se désactivent dans Paramètres › Apparence et application.</p>
                <button type="button" class="btn btn-primary btn-sm kbd-help-close">Fermer</button>
            </div>`;
        document.body.appendChild(overlay);
        const close = () => { overlay.remove(); if (opener && opener.focus) opener.focus(); };
        overlay.addEventListener('click', e => { if (e.target === overlay) close(); });
        overlay.querySelector('.kbd-help-close').addEventListener('click', close);
        overlay.addEventListener('keydown', e => { if (e.key === 'Escape') close(); if (e.key === 'Tab') { e.preventDefault(); overlay.querySelector('.kbd-help-close').focus(); } });
        overlay.querySelector('.kbd-help-close').focus();
    }

    document.addEventListener('keydown', e => {
        if (e.defaultPrevented || e.ctrlKey || e.metaKey || e.altKey) return;
        if (typing(e.target) || overlayOpen()) { endChord(); return; }
        const key = e.key;
        if (chordTimer) {
            endChord();
            const route = map[key.toLowerCase()];
            if (route) { e.preventDefault(); window.location.href = BASE_URL + route; }
            return;
        }
        if (key === 'g') { e.preventDefault(); startChord(); }
        else if (key === 'n' && canCreate) { e.preventDefault(); setQuickAdd(true); }
        else if (key === '/') { e.preventDefault(); if (window.openNavSearch) window.openNavSearch(); }
        else if (key === '?') { e.preventDefault(); showHelp(); }
    });
})();
