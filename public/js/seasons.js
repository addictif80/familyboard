/* Décoration animée des thèmes de saison (voir src/Core/SeasonTheme.php, public/css/seasons.css).
   Charge si <html data-season="…"> est présent. Deux couches, toutes deux fixes, en pointer-events:none :
   - une guirlande/frise qui se balance en haut de l'écran ;
   - des particules (neige, cœurs, confettis, chauves-souris…) qui traversent tout l'écran.
   Animations 100 % CSS (transform/opacity) : le JS ne fait que créer les éléments, une fois.
   prefers-reduced-motion : les éléments restent affichés mais immobiles (quelques particules fixes). */
(function () {
    'use strict';
    var season = document.documentElement.getAttribute('data-season');
    if (!season) return;

    // Particules : [emoji, mode]  — fall = chute avec balancement, rise = montée douce, drift = traversée horizontale.
    var CONFIG = {
        newyear:   { band: ['✨', '🎉', '🥂', '✨', '🎊'], particles: [['🎊','fall'],['🎉','fall'],['✨','fall'],['⭐','fall'],['🥂','rise'],['✨','rise'],['🎆','rise']] },
        valentine: { band: ['💗', '💕', '💖', '💕'],       particles: [['💖','rise'],['💕','rise'],['❤️','rise'],['💗','rise'],['🌹','fall'],['💝','rise']] },
        easter:    { band: ['🥚', '🌷', '🐣', '🌼', '🥚'], particles: [['🌸','fall'],['🌼','fall'],['🌷','fall'],['🥚','fall'],['🦋','drift'],['🐣','rise'],['🐰','rise']] },
        halloween: { band: ['🕸️', '🎃', '🕷️', '🦇', '🎃'], particles: [['🦇','drift'],['🦇','drift'],['🎃','fall'],['👻','rise'],['🕷️','fall'],['🍬','fall'],['🍂','fall']] },
        christmas: { band: ['🔴', '🟡', '🟢', '🔵', '🟠'], lights: true,
                     particles: [['❄️','fall'],['❄️','fall'],['🎄','fall'],['❄️','fall'],['❄️','fall'],['⛄','fall'],['🎁','fall'],['⭐','rise']] }
    };
    var cfg = CONFIG[season];
    if (!cfg) return;

    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var narrow = window.innerWidth < 700;
    var rnd = function (a, b) { return a + Math.random() * (b - a); };
    var pick = function (arr) { return arr[Math.floor(Math.random() * arr.length)]; };

    function build() {
        if (document.getElementById('season-fx')) return;
        var root = document.createElement('div');
        root.id = 'season-fx';
        root.setAttribute('aria-hidden', 'true');
        if (reduced) root.className = 'is-still';

        // --- Frise suspendue en haut de l'écran ---
        var band = document.createElement('div');
        band.className = 'season-band' + (cfg.lights ? ' season-lights' : '');
        var step = narrow ? 44 : 56;
        var count = Math.ceil(window.innerWidth / step) + 1;
        for (var i = 0; i < count; i++) {
            var it = document.createElement('span');
            it.className = 'season-band-item';
            it.textContent = cfg.band[i % cfg.band.length];
            it.style.left = (i * step + rnd(-4, 4)) + 'px';
            it.style.animationDelay = (-rnd(0, 4)).toFixed(2) + 's';
            it.style.setProperty('--drop', rnd(6, 16).toFixed(0) + 'px');
            band.appendChild(it);
        }
        root.appendChild(band);

        // --- Particules plein écran ---
        var n = reduced ? 8 : (narrow ? 16 : 30);
        for (var j = 0; j < n; j++) {
            var def = pick(cfg.particles);
            var p = document.createElement('span');
            p.className = 'season-p season-' + def[1];
            p.textContent = def[0];
            var size = rnd(14, 30);
            p.style.fontSize = size.toFixed(0) + 'px';
            p.style.opacity = rnd(.55, .95).toFixed(2);
            if (def[1] === 'drift') {
                p.style.top = rnd(4, 70).toFixed(0) + 'vh';
                p.style.setProperty('--dur', rnd(14, 26).toFixed(1) + 's');
                p.style.setProperty('--amp', rnd(20, 80).toFixed(0) + 'px');
            } else {
                p.style.left = rnd(0, 100).toFixed(1) + 'vw';
                p.style.setProperty('--dur', rnd(def[1] === 'fall' ? 9 : 11, def[1] === 'fall' ? 20 : 24).toFixed(1) + 's');
                p.style.setProperty('--sway', rnd(14, 60).toFixed(0) + 'px');
            }
            if (reduced) {
                p.style.top = rnd(5, 95).toFixed(0) + 'vh';
            } else {
                // Délai négatif : les particules sont déjà en cours de route dès le premier affichage.
                p.style.animationDelay = (-rnd(0, 20)).toFixed(1) + 's';
            }
            root.appendChild(p);
        }
        document.body.appendChild(root);
    }

    if (document.body) build(); else document.addEventListener('DOMContentLoaded', build);
})();
