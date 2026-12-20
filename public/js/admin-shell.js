/* Coquille de /admin : menu latéral, toasts, palette de recherche (Ctrl/Cmd+K). */
(function () {
    'use strict';
    var root = document.documentElement;
    function store(key, val) { try { if (val === null) localStorage.removeItem(key); else localStorage.setItem(key, val); } catch (e) {} }
    function load(key) { try { return localStorage.getItem(key); } catch (e) { return null; } }

    // ── Menu latéral : réduit (bureau) / tiroir (mobile) ──
    var side = document.getElementById('admin-side');
    var scrim = document.getElementById('admin-scrim');
    function isMobile() { return window.matchMedia('(max-width: 900px)').matches; }
    function openDrawer(open) {
        side.classList.toggle('open', open);
        scrim.hidden = !open;
    }
    var toggle = document.getElementById('admin-side-toggle');
    if (toggle) toggle.addEventListener('click', function () {
        if (isMobile()) { openDrawer(false); return; }
        var collapsed = root.getAttribute('data-admin-side') === 'collapsed';
        if (collapsed) { root.removeAttribute('data-admin-side'); store('fb-admin-side', null); }
        else { root.setAttribute('data-admin-side', 'collapsed'); store('fb-admin-side', 'collapsed'); }
    });
    var menuBtn = document.getElementById('admin-menu-btn');
    if (menuBtn) menuBtn.addEventListener('click', function () { openDrawer(true); });
    if (scrim) scrim.addEventListener('click', function () { openDrawer(false); });

    // Sections repliables : état mémorisé (la section de la page courante reste ouverte).
    var saved = {};
    try { saved = JSON.parse(load('fb-admin-nav') || '{}'); } catch (e) {}
    document.querySelectorAll('.admin-nav-section').forEach(function (d) {
        var k = d.getAttribute('data-section');
        if (!d.hasAttribute('data-current') && saved[k] === true) d.setAttribute('open', '');
        d.addEventListener('toggle', function () { saved[k] = d.open; store('fb-admin-nav', JSON.stringify(saved)); });
    });
    // En mode réduit, cliquer sur une icône de section ouvre le menu plutôt qu'un sous-menu invisible.
    document.querySelectorAll('.admin-nav-section > summary').forEach(function (s) {
        s.addEventListener('click', function (e) {
            if (!isMobile() && root.getAttribute('data-admin-side') === 'collapsed') {
                e.preventDefault();
                root.removeAttribute('data-admin-side'); store('fb-admin-side', null);
                s.parentElement.setAttribute('open', '');
            }
        });
    });

    // Densité d'affichage
    var densityBtn = document.getElementById('admin-density-btn');
    function syncDensityLabel() {
        if (densityBtn) densityBtn.lastChild.textContent = root.getAttribute('data-admin-density') === 'compact' ? ' Affichage confortable' : ' Affichage compact';
    }
    if (densityBtn) {
        syncDensityLabel();
        densityBtn.addEventListener('click', function () {
            var compact = root.getAttribute('data-admin-density') === 'compact';
            if (compact) { root.removeAttribute('data-admin-density'); store('fb-admin-density', null); }
            else { root.setAttribute('data-admin-density', 'compact'); store('fb-admin-density', 'compact'); }
            syncDensityLabel();
        });
    }
    // Ferme le menu compte au clic extérieur
    document.addEventListener('click', function (e) {
        document.querySelectorAll('.admin-usermenu[open]').forEach(function (d) { if (!d.contains(e.target)) d.removeAttribute('open'); });
    });

    // ── Toasts ──
    var toasts = document.getElementById('admin-toasts');
    window.adminToast = function (text, kind) {
        if (!toasts) return;
        var el = document.createElement('div');
        el.className = 'admin-toast admin-toast-' + (kind || 'info');
        var span = document.createElement('span');
        span.textContent = text;
        var close = document.createElement('button');
        close.type = 'button'; close.setAttribute('aria-label', 'Fermer'); close.textContent = '×';
        close.addEventListener('click', function () { el.remove(); });
        el.appendChild(span); el.appendChild(close);
        toasts.appendChild(el);
        if (kind !== 'error') setTimeout(function () { el.remove(); }, 6000);
    };
    var flash = document.getElementById('admin-flash');
    if (flash) {
        window.adminToast(flash.getAttribute('data-text'), flash.getAttribute('data-kind'));
        // Évite de rejouer le message au rechargement de la page.
        try {
            var u = new URL(location.href);
            ['msg', 'error'].forEach(function (p) { u.searchParams.delete(p); });
            history.replaceState(null, '', u.pathname + (u.search || '') + u.hash);
        } catch (e) {}
    }

    // ── Palette de recherche ──
    var pal = document.getElementById('admin-palette');
    var input = document.getElementById('admin-palette-q');
    var list = document.getElementById('admin-palette-list');
    var pages = [];
    try { pages = JSON.parse(document.getElementById('admin-search-index').textContent); } catch (e) {}
    var items = [], sel = 0, timer = null, remote = [], seq = 0;

    function norm(s) { return (s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
    function render() {
        list.textContent = '';
        items = [];
        var q = norm(input.value.trim());
        var groups = [];
        var local = pages.filter(function (p) { return !q || norm(p.t + ' ' + p.s + ' ' + p.d).indexOf(q) !== -1; }).slice(0, q ? 8 : 12);
        if (local.length) groups.push(['Pages', local.map(function (p) { return { t: p.t, s: p.s, u: p.u }; })]);
        remote.forEach(function (g) { if (g.items.length) groups.push([g.label, g.items]); });
        if (!groups.length) {
            var empty = document.createElement('li'); empty.className = 'admin-palette-empty'; empty.textContent = 'Aucun résultat'; list.appendChild(empty); return;
        }
        groups.forEach(function (g) {
            var h = document.createElement('li'); h.className = 'admin-palette-group'; h.textContent = g[0]; list.appendChild(h);
            g[1].forEach(function (it) {
                var li = document.createElement('li'); li.className = 'admin-palette-item'; li.setAttribute('role', 'option');
                var a = document.createElement('a'); a.href = it.u;
                var t = document.createElement('span'); t.textContent = it.t;
                var s = document.createElement('small'); s.textContent = it.s || '';
                a.appendChild(t); a.appendChild(s); li.appendChild(a); list.appendChild(li);
                items.push(li);
            });
        });
        sel = Math.min(sel, items.length - 1); mark();
    }
    function mark() {
        items.forEach(function (li, i) { li.classList.toggle('sel', i === sel); });
        if (items[sel]) items[sel].scrollIntoView({ block: 'nearest' });
    }
    function fetchRemote(q) {
        var my = ++seq;
        fetch(BASE_URL + '/admin/search?q=' + encodeURIComponent(q), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.ok ? r.json() : { groups: [] }; })
            .then(function (d) { if (my === seq) { remote = d.groups || []; render(); } })
            .catch(function () {});
    }
    function openPalette() {
        pal.hidden = false; input.value = ''; remote = []; sel = 0; render(); input.focus();
    }
    function closePalette() { pal.hidden = true; }
    var btn = document.getElementById('admin-search-btn');
    if (btn) btn.addEventListener('click', openPalette);
    document.addEventListener('keydown', function (e) {
        var typing = /^(input|textarea|select)$/i.test((e.target.tagName || '')) || e.target.isContentEditable;
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); pal.hidden ? openPalette() : closePalette(); return; }
        if (e.key === '/' && !typing && pal.hidden) { e.preventDefault(); openPalette(); return; }
        if (pal.hidden) return;
        if (e.key === 'Escape') { closePalette(); }
        else if (e.key === 'ArrowDown') { e.preventDefault(); if (items.length) { sel = (sel + 1) % items.length; mark(); } }
        else if (e.key === 'ArrowUp') { e.preventDefault(); if (items.length) { sel = (sel - 1 + items.length) % items.length; mark(); } }
        else if (e.key === 'Enter') { e.preventDefault(); var a = items[sel] && items[sel].querySelector('a'); if (a) location.href = a.href; }
    });
    pal.addEventListener('mousedown', function (e) { if (e.target === pal) closePalette(); });
    input.addEventListener('input', function () {
        sel = 0; render();
        clearTimeout(timer);
        var q = input.value.trim();
        if (q.length < 2) { remote = []; return; }
        timer = setTimeout(function () { fetchRemote(q); }, 180);
    });
})();
