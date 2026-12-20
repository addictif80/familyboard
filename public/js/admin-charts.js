/* Survol des graphiques de /admin/statistiques : réticule + infobulle (courbes, colonnes), infobulle
   par barre/segment. Aussi au clavier (flèches / focus). Libellés insérés via textContent. */
(function () {
    'use strict';
    var NF = new Intl.NumberFormat('fr-FR');
    function bytes(v) {
        if (v < 1024) return NF.format(v) + ' o';
        var u = ['Ko', 'Mo', 'Go', 'To'], i = -1;
        do { v /= 1024; i++; } while (v >= 1024 && i < u.length - 1);
        return (Math.round(v * 10) / 10).toString().replace('.', ',') + ' ' + u[i];
    }
    function fmt(kind, v) {
        switch (kind) {
            case 'bytes': return bytes(v);
            case 'eur_units': return NF.format(Math.round(v)) + ' €';
            case 'pct': return NF.format(Math.round(v)) + ' %';
            default: return NF.format(Math.round(v * 10) / 10);
        }
    }
    function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }

    function place(tip, host, x, y) {
        var r = host.getBoundingClientRect();
        var w = tip.offsetWidth, h = tip.offsetHeight;
        var left = x + 14; if (left + w > r.width) left = x - w - 14; if (left < 0) left = 0;
        var top = Math.max(0, Math.min(y - h / 2, r.height - h));
        tip.style.left = left + 'px'; tip.style.top = top + 'px';
    }

    // ── Séries temporelles ──
    document.querySelectorAll('.viz-ts').forEach(function (fig) {
        var data; try { data = JSON.parse(fig.getAttribute('data-viz')); } catch (e) { return; }
        var svg = fig.querySelector('svg'), plot = fig.querySelector('.viz-plot'), cross = fig.querySelector('.viz-cross');
        if (!svg || !data.labels.length) return;
        var tip = el('div', 'viz-tip'); tip.hidden = true; plot.appendChild(tip);
        var n = data.labels.length, cur = -1;

        function show(i, px, py) {
            i = Math.max(0, Math.min(n - 1, i)); cur = i;
            var vb = svg.viewBox.baseVal, pw = vb.width - data.plot.ml - data.plot.mr;
            var x = data.plot.col ? data.plot.ml + (i + .5) * pw / n : data.plot.ml + (n > 1 ? i * pw / (n - 1) : pw / 2);
            cross.setAttribute('x1', x); cross.setAttribute('x2', x); cross.style.display = '';
            tip.textContent = '';
            tip.appendChild(el('div', 'viz-tip-head', data.labels[i]));
            data.series.forEach(function (s) {
                var row = el('div', 'viz-tip-row');
                var k = el('span', 'viz-key viz-key-' + (data.plot.col ? 'box' : 'line')); k.style.setProperty('--k', s.color);
                row.appendChild(k); row.appendChild(el('span', 'viz-tip-val', fmt(s.fmt, s.values[i] || 0))); row.appendChild(el('span', 'viz-tip-name', s.name));
                tip.appendChild(row);
            });
            tip.hidden = false;
            var pr = plot.getBoundingClientRect(), sr = svg.getBoundingClientRect();
            var sx = (x / vb.width) * sr.width + (sr.left - pr.left);
            place(tip, plot, px != null ? px : sx, py != null ? py : 40);
        }
        function hide() { cur = -1; cross.style.display = 'none'; tip.hidden = true; }
        function idx(e) {
            var r = svg.getBoundingClientRect(), vb = svg.viewBox.baseVal;
            var x = (e.clientX - r.left) / r.width * vb.width, pw = vb.width - data.plot.ml - data.plot.mr;
            var f = data.plot.col ? (x - data.plot.ml) / pw * n - .5 : (n > 1 ? (x - data.plot.ml) / pw * (n - 1) : 0);
            return Math.round(f);
        }
        svg.addEventListener('pointermove', function (e) {
            var pr = plot.getBoundingClientRect(); show(idx(e), e.clientX - pr.left, e.clientY - pr.top);
        });
        svg.addEventListener('pointerleave', hide);
        svg.addEventListener('blur', hide);
        svg.addEventListener('focus', function () { show(n - 1); });
        svg.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowRight') { e.preventDefault(); show((cur < 0 ? n - 1 : cur) + 1); }
            else if (e.key === 'ArrowLeft') { e.preventDefault(); show((cur < 0 ? n - 1 : cur) - 1); }
            else if (e.key === 'Escape') { hide(); }
        });
    });

    // ── Barres / segments : une infobulle par marque ──
    var tip = null;
    function simpleTip(target) {
        if (!tip) { tip = el('div', 'viz-tip viz-tip-simple'); tip.hidden = true; document.body.appendChild(tip); tip.style.position = 'fixed'; }
        function open(e) {
            tip.textContent = target.getAttribute('data-tip'); tip.hidden = false;
            var x, y;
            if (e && e.clientX != null && e.type !== 'focus') { x = e.clientX; y = e.clientY; }
            else { var r = target.getBoundingClientRect(); x = r.left + r.width / 2; y = r.top; }
            var w = tip.offsetWidth, h = tip.offsetHeight;
            tip.style.left = Math.max(4, Math.min(x + 12, window.innerWidth - w - 4)) + 'px';
            tip.style.top = Math.max(4, y - h - 10) + 'px';
        }
        function close() { tip.hidden = true; }
        target.addEventListener('pointermove', open); target.addEventListener('pointerenter', open);
        target.addEventListener('pointerleave', close); target.addEventListener('focus', open); target.addEventListener('blur', close);
    }
    document.querySelectorAll('.viz [data-tip]').forEach(simpleTip);
})();
