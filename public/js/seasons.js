/* Thèmes de saison — moteur de décoration (voir src/Core/SeasonTheme.php, public/css/seasons.css).
   Actif si <html data-season="…"> est présent. Couches, toutes fixes et en pointer-events:none :
     1. canvas : effet principal du thème (feux d'artifice, neige, cœurs, œufs, braises) ;
     2. décors CSS : frise suspendue, scène au sol (sol + accessoires), lune/brume/éclairs (Halloween) ;
     3. acteurs : personnages qui traversent l'écran de temps en temps (traîneau, sorcière, cupidon, lapin…) ;
     4. accueil festif (une fois par session) et gerbe d'emojis à chaque clic/toucher.
   prefers-reduced-motion : tout reste affiché mais figé, sans acteurs, éclairs, ni gerbes. */
(function () {
    'use strict';
    var season = document.documentElement.getAttribute('data-season');
    if (!season) return;

    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var narrow = window.innerWidth < 700;
    var rnd = function (a, b) { return a + Math.random() * (b - a); };
    var pick = function (arr) { return arr[Math.floor(Math.random() * arr.length)]; };
    var isDark = function () { return document.documentElement.getAttribute('data-theme') === 'dark'; };

    /* ------------------------------------------------------------------ données par thème */
    var T = {
        newyear: {
            greet: ['🎆 Bonne année !', 'Toute l\'équipe FamilyBoard vous souhaite le meilleur pour cette nouvelle année.'],
            band: ['✨', '🎉', '🥂', '✨', '🎊'],
            burst: ['🎉', '✨', '🎊', '⭐', '🥂'],
            ground: { kind: 'skyline', color: '#141A4A' },
            props: [],
            canvas: 'fireworks'
        },
        valentine: {
            greet: ['💝 Joyeuse Saint-Valentin !', 'Une pensée pour ceux que vous aimez.'],
            band: ['💗', '💕', '💖', '💕'],
            burst: ['💖', '💕', '❤️', '💘', '🌹'],
            ground: { kind: 'wave', color: '#FF9DB8' },
            props: ['🌹', '💐', '🧸', '💝', '🌹', '🍫', '🌷'],
            canvas: 'hearts'
        },
        easter: {
            greet: ['🐣 Joyeuses Pâques !', 'Que la chasse aux œufs commence !'],
            band: ['🥚', '🌷', '🐣', '🌼', '🥚'],
            burst: ['🥚', '🐣', '🌷', '🌼', '🐇'],
            ground: { kind: 'wave', color: '#6FBF4E' },
            props: ['🌷', '🌼', '🥚', '🌻', '🐥', '🌱', '🌸', '🥕'],
            canvas: 'eggs'
        },
        halloween: {
            greet: ['🎃 Joyeux Halloween !', 'Gare aux surprises… et aux bonbons !'],
            band: ['🕸️', '🎃', '🕷️', '🦇', '🎃'],
            burst: ['🎃', '🦇', '👻', '🕷️', '🍬'],
            ground: { kind: 'wave', color: '#0B0614' },
            props: ['🪦', '🎃', '🪦', '🕸️', '👻', '🦉', '🎃', '🧛'],
            canvas: 'embers'
        },
        christmas: {
            greet: ['🎄 Joyeux Noël !', 'Toute l\'équipe FamilyBoard vous souhaite de belles fêtes en famille.'],
            band: ['🔴', '🟡', '🟢', '🔵', '🟠'],
            lights: true,
            burst: ['❄️', '⭐', '🎁', '🎄', '🔔'],
            ground: { kind: 'wave', color: '#FFFFFF' },
            props: ['🎄', '🌲', '⛄', '🎁', '🎄', '🕯️', '🌲', '🦌'],
            canvas: 'snow'
        }
    };
    var cfg = T[season];
    if (!cfg) return;

    /* ------------------------------------------------------------------ racine */
    var root, W = window.innerWidth, H = window.innerHeight;
    var timers = [];
    function later(fn, ms) { timers.push(setTimeout(fn, ms)); }

    function el(tag, cls, parent, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text != null) e.textContent = text;
        if (parent) parent.appendChild(e);
        return e;
    }

    /* ------------------------------------------------------------------ canvas : effets */
    var cv, ctx, DPR = 1, effect = null;

    function sizeCanvas() {
        W = window.innerWidth; H = window.innerHeight;
        DPR = Math.min(window.devicePixelRatio || 1, 2);
        cv.width = Math.round(W * DPR); cv.height = Math.round(H * DPR);
        cv.style.width = W + 'px'; cv.style.height = H + 'px';
        ctx.setTransform(DPR, 0, 0, DPR, 0, 0);
    }

    var EFFECTS = {
        /* Neige : trois plans de profondeur, vent qui varie. */
        snow: function () {
            var n = narrow ? 70 : 150, fl = [], t = 0;
            function spawn(y) {
                var d = Math.random(); // 0 = loin, 1 = près
                return { x: rnd(0, W), y: y, r: 1 + d * 3.6, vy: 18 + d * 46, ph: rnd(0, 6.28), d: d };
            }
            for (var i = 0; i < n; i++) fl.push(spawn(rnd(0, H)));
            return {
                step: function (dt) {
                    t += dt;
                    var wind = Math.sin(t * .25) * 22;
                    ctx.clearRect(0, 0, W, H);
                    var dark = isDark();
                    for (var i = 0; i < fl.length; i++) {
                        var f = fl[i];
                        f.y += f.vy * dt;
                        f.x += (wind * (.3 + f.d) + Math.sin(t * 1.4 + f.ph) * 14 * f.d) * dt;
                        if (f.y > H + 8) { fl[i] = spawn(-8); continue; }
                        if (f.x > W + 8) f.x = -8; else if (f.x < -8) f.x = W + 8;
                        ctx.globalAlpha = .5 + f.d * .5;
                        ctx.beginPath(); ctx.arc(f.x, f.y, f.r, 0, 6.283);
                        ctx.fillStyle = dark ? '#fff' : '#cfe6fa';
                        ctx.fill();
                        if (!dark) { ctx.strokeStyle = 'rgba(70,125,180,.55)'; ctx.lineWidth = .8; ctx.stroke(); }
                    }
                    ctx.globalAlpha = 1;
                }
            };
        },

        /* Feux d'artifice : fusées + explosions (pivoine, anneau, cœur) avec traînées, et confettis. */
        fireworks: function () {
            var rockets = [], sparks = [], conf = [], next = .4;
            var COLORS = ['#F5B800', '#E63946', '#4361EE', '#F72585', '#2EC4B6', '#FF7B00', '#9B5DE5'];
            for (var i = 0; i < (narrow ? 25 : 50); i++) conf.push(newConf(rnd(0, H)));
            function newConf(y) { return { x: rnd(0, W), y: y, w: rnd(5, 10), h: rnd(3, 6), vy: rnd(30, 80), ph: rnd(0, 6), vr: rnd(2, 7), c: pick(COLORS) }; }
            function explode(x, y) {
                var col = pick(COLORS), col2 = pick(COLORS), kind = pick(['peony', 'ring', 'heart', 'peony']);
                var n = kind === 'peony' ? (narrow ? 50 : 80) : 64;
                for (var i = 0; i < n; i++) {
                    var a = (i / n) * 6.283, sp, vx, vy;
                    if (kind === 'ring') { sp = 150; vx = Math.cos(a) * sp; vy = Math.sin(a) * sp; }
                    else if (kind === 'heart') { // courbe paramétrique du cœur
                        vx = 16 * Math.pow(Math.sin(a), 3) * 9; vy = -(13 * Math.cos(a) - 5 * Math.cos(2 * a) - 2 * Math.cos(3 * a) - Math.cos(4 * a)) * 9;
                    } else { sp = rnd(40, 230); a = rnd(0, 6.283); vx = Math.cos(a) * sp; vy = Math.sin(a) * sp; }
                    sparks.push({ x: x, y: y, vx: vx, vy: vy, life: 1, dec: rnd(.5, .9), c: Math.random() < .3 ? col2 : col, r: rnd(1.6, 2.8) });
                }
            }
            return {
                trails: true,
                step: function (dt) {
                    ctx.globalCompositeOperation = 'destination-out';
                    ctx.fillStyle = 'rgba(0,0,0,.2)'; ctx.fillRect(0, 0, W, H);
                    ctx.globalCompositeOperation = 'source-over';
                    next -= dt;
                    if (next <= 0) { next = rnd(.7, 1.7); rockets.push({ x: rnd(W * .1, W * .9), y: H, vy: -rnd(380, 560), ty: rnd(H * .12, H * .5) }); }
                    for (var i = rockets.length - 1; i >= 0; i--) {
                        var r = rockets[i]; r.y += r.vy * dt;
                        ctx.fillStyle = '#F5B800'; ctx.beginPath(); ctx.arc(r.x, r.y, 2.4, 0, 6.283); ctx.fill();
                        if (r.y <= r.ty) { explode(r.x, r.y); rockets.splice(i, 1); }
                    }
                    for (var j = sparks.length - 1; j >= 0; j--) {
                        var s = sparks[j];
                        s.vy += 120 * dt; s.vx *= .985; s.vy *= .985;
                        s.x += s.vx * dt; s.y += s.vy * dt; s.life -= s.dec * dt;
                        if (s.life <= 0) { sparks.splice(j, 1); continue; }
                        ctx.globalAlpha = Math.max(0, s.life);
                        ctx.fillStyle = s.c; ctx.beginPath(); ctx.arc(s.x, s.y, s.r, 0, 6.283); ctx.fill();
                    }
                    ctx.globalAlpha = 1;
                    for (var k = 0; k < conf.length; k++) {
                        var c = conf[k]; c.y += c.vy * dt; c.ph += c.vr * dt; c.x += Math.sin(c.ph) * 18 * dt;
                        if (c.y > H + 10) conf[k] = newConf(-10);
                        ctx.save(); ctx.translate(c.x, c.y); ctx.rotate(c.ph); ctx.scale(1, Math.cos(c.ph * 1.3));
                        ctx.fillStyle = c.c; ctx.globalAlpha = .9; ctx.fillRect(-c.w / 2, -c.h / 2, c.w, c.h); ctx.restore();
                    }
                    ctx.globalAlpha = 1;
                },
                burst: function (x, y) { explode(x, y); }
            };
        },

        /* Cœurs qui palpitent et montent, avec halo. */
        hearts: function () {
            var hs = [], COLORS = ['#FF4D79', '#FF7A9C', '#E0245E', '#FF9DB8', '#FF2E63'], t = 0;
            function spawn(y) { return { x: rnd(0, W), y: y, s: rnd(14, 46), vy: rnd(22, 70), ph: rnd(0, 6.28), c: pick(COLORS), a: rnd(.3, .65) }; }
            for (var i = 0; i < (narrow ? 22 : 42); i++) hs.push(spawn(rnd(0, H)));
            function heart(x, y, s) {
                ctx.beginPath(); ctx.moveTo(x, y + s * .35);
                ctx.bezierCurveTo(x, y, x - s * .5, y, x - s * .5, y + s * .35);
                ctx.bezierCurveTo(x - s * .5, y + s * .65, x, y + s * .8, x, y + s);
                ctx.bezierCurveTo(x, y + s * .8, x + s * .5, y + s * .65, x + s * .5, y + s * .35);
                ctx.bezierCurveTo(x + s * .5, y, x, y, x, y + s * .35); ctx.closePath();
            }
            return {
                step: function (dt) {
                    t += dt; ctx.clearRect(0, 0, W, H);
                    for (var i = 0; i < hs.length; i++) {
                        var h = hs[i]; h.y -= h.vy * dt; h.x += Math.sin(t * 1.2 + h.ph) * 20 * dt;
                        if (h.y < -60) { hs[i] = spawn(H + 40); continue; }
                        var beat = 1 + .1 * Math.max(0, Math.sin(t * 3 + h.ph)), s = h.s * beat;
                        ctx.globalAlpha = h.a; ctx.fillStyle = h.c; ctx.shadowColor = h.c; ctx.shadowBlur = 14;
                        heart(h.x, h.y, s); ctx.fill();
                        ctx.shadowBlur = 0; ctx.globalAlpha = h.a * .55; ctx.fillStyle = '#fff';
                        ctx.beginPath(); ctx.ellipse(h.x - s * .22, h.y + s * .22, s * .08, s * .045, -.6, 0, 6.283); ctx.fill();
                    }
                    ctx.globalAlpha = 1; ctx.shadowBlur = 0;
                },
                burst: function (x, y) { for (var i = 0; i < 8; i++) { var h = spawn(y); h.x = x + rnd(-20, 20); h.vy = rnd(80, 160); h.s = rnd(12, 26); hs.push(h); if (hs.length > 90) hs.shift(); } }
            };
        },

        /* Œufs de Pâques pastel décorés qui tombent doucement en tournoyant. */
        eggs: function () {
            var es = [], t = 0;
            var PAL = [['#FFB3C7', '#FFF'], ['#B5E2FA', '#FFE29A'], ['#C8F0B0', '#FF9FBF'], ['#FFE29A', '#9ED8FF'], ['#D9C2FF', '#FFF2A8'], ['#FFC9A3', '#C4F0A0']];
            function spawn(y) { var w = rnd(11, 24); return { x: rnd(0, W), y: y, w: w, vy: rnd(24, 58), ph: rnd(0, 6.28), p: pick(PAL), deco: Math.floor(rnd(0, 3)) }; }
            for (var i = 0; i < (narrow ? 14 : 28); i++) es.push(spawn(rnd(0, H)));
            function egg(e) {
                ctx.beginPath(); ctx.ellipse(0, 0, e.w, e.w * 1.3, 0, 0, 6.283); ctx.fillStyle = e.p[0]; ctx.fill();
                ctx.save(); ctx.clip();
                ctx.fillStyle = e.p[1];
                if (e.deco === 0) { ctx.fillRect(-e.w, -e.w * .15, e.w * 2, e.w * .4); }
                else if (e.deco === 1) { for (var k = -1; k <= 1; k++) for (var l = -1; l <= 1; l++) { ctx.beginPath(); ctx.arc(k * e.w * .6, l * e.w * .6, e.w * .13, 0, 6.283); ctx.fill(); } }
                else { ctx.beginPath(); ctx.moveTo(-e.w, 0); for (var z = -e.w; z <= e.w; z += e.w / 2) { ctx.lineTo(z, (Math.round(z / (e.w / 2)) % 2 ? -1 : 1) * e.w * .3); } ctx.lineTo(e.w, e.w * .5); ctx.lineTo(-e.w, e.w * .5); ctx.fill(); }
                ctx.restore();
                ctx.beginPath(); ctx.ellipse(-e.w * .35, -e.w * .5, e.w * .16, e.w * .3, .5, 0, 6.283); ctx.fillStyle = 'rgba(255,255,255,.55)'; ctx.fill();
            }
            return {
                step: function (dt) {
                    t += dt; ctx.clearRect(0, 0, W, H);
                    for (var i = 0; i < es.length; i++) {
                        var e = es[i]; e.y += e.vy * dt; e.x += Math.sin(t * .9 + e.ph) * 22 * dt;
                        if (e.y > H + 40) { es[i] = spawn(-40); continue; }
                        ctx.save(); ctx.globalAlpha = .82; ctx.translate(e.x, e.y); ctx.rotate(Math.sin(t * 1.1 + e.ph) * .6);
                        ctx.shadowColor = 'rgba(0,0,0,.18)'; ctx.shadowBlur = 4; ctx.shadowOffsetY = 2;
                        egg(e); ctx.restore();
                    }
                }
            };
        },

        /* Braises orange qui montent dans la nuit. */
        embers: function () {
            var ps = [], t = 0;
            function spawn(y) { return { x: rnd(0, W), y: y, r: rnd(1, 3.6), vy: rnd(18, 70), ph: rnd(0, 6.28), c: pick(['#FF8C1A', '#FFB347', '#FF5E1A', '#C77DFF']) }; }
            for (var i = 0; i < (narrow ? 36 : 80); i++) ps.push(spawn(rnd(0, H)));
            return {
                step: function (dt) {
                    t += dt; ctx.clearRect(0, 0, W, H);
                    for (var i = 0; i < ps.length; i++) {
                        var p = ps[i]; p.y -= p.vy * dt; p.x += Math.sin(t * 1.3 + p.ph) * 26 * dt;
                        if (p.y < -10) { ps[i] = spawn(H + 10); continue; }
                        ctx.globalAlpha = .45 + .55 * Math.abs(Math.sin(t * 3 + p.ph));
                        ctx.fillStyle = p.c; ctx.shadowColor = p.c; ctx.shadowBlur = 10;
                        ctx.beginPath(); ctx.arc(p.x, p.y, p.r, 0, 6.283); ctx.fill();
                    }
                    ctx.globalAlpha = 1; ctx.shadowBlur = 0;
                }
            };
        }
    };

    function startCanvas() {
        cv = el('canvas', 'season-canvas', root);
        ctx = cv.getContext('2d');
        if (!ctx) return;
        sizeCanvas();
        effect = EFFECTS[cfg.canvas]();
        if (reduced) { for (var i = 0; i < 40; i++) effect.step(.05); return; } // un instantané figé
        var last = performance.now(), running = true;
        function frame(now) {
            if (!running) return;
            var dt = Math.min(.05, (now - last) / 1000); last = now;
            effect.step(dt);
            requestAnimationFrame(frame);
        }
        document.addEventListener('visibilitychange', function () {
            if (document.hidden) { running = false; }
            else if (!running) { running = true; last = performance.now(); requestAnimationFrame(frame); }
        });
        requestAnimationFrame(frame);
    }

    /* ------------------------------------------------------------------ décors */
    function wave(color) {
        var svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 240 40" preserveAspectRatio="none"><path d="M0 40V20Q30 4 60 18T120 16T180 18T240 20V40Z" fill="' + color + '"/></svg>';
        return 'url("data:image/svg+xml,' + encodeURIComponent(svg) + '")';
    }
    function skyline(color) {
        var x = 0, out = '';
        var w = Math.max(W, 600);
        while (x < w) {
            var bw = rnd(28, 64), bh = rnd(26, 70);
            out += '<rect x="' + x + '" y="' + (80 - bh) + '" width="' + bw + '" height="' + bh + '" fill="' + color + '"/>';
            for (var wy = 80 - bh + 6; wy < 74; wy += 9) for (var wx = x + 5; wx < x + bw - 6; wx += 9) {
                if (Math.random() < .45) out += '<rect x="' + wx + '" y="' + wy + '" width="3.5" height="4.5" fill="#FFD25A" opacity="' + rnd(.6, 1).toFixed(2) + '"/>';
            }
            x += bw + rnd(0, 6);
        }
        var svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + w + ' 80" preserveAspectRatio="none">' + out + '</svg>';
        return 'url("data:image/svg+xml,' + encodeURIComponent(svg) + '")';
    }

    function buildDecor() {
        // Frise suspendue
        var band = el('div', 'season-band' + (cfg.lights ? ' season-lights' : ''), root);
        var step = narrow ? 44 : 56, count = Math.ceil(W / step) + 1;
        for (var i = 0; i < count; i++) {
            var it = el('span', 'season-band-item', band, cfg.band[i % cfg.band.length]);
            it.style.left = (i * step + rnd(-4, 4)) + 'px';
            it.style.animationDelay = (-rnd(0, 4)).toFixed(2) + 's';
            it.style.setProperty('--drop', rnd(6, 16).toFixed(0) + 'px');
        }

        // Scène au sol
        var scene = el('div', 'season-scene', root);
        var g = el('div', 'season-ground season-ground-' + cfg.ground.kind, scene);
        g.style.backgroundImage = cfg.ground.kind === 'skyline' ? skyline(cfg.ground.color) : wave(cfg.ground.color);
        if (cfg.props.length) {
            var pstep = narrow ? 70 : 105, pc = Math.ceil(W / pstep);
            for (var j = 0; j < pc; j++) {
                var p = el('span', 'season-prop', scene, pick(cfg.props));
                p.style.left = (j * pstep + rnd(-18, 18)) + 'px';
                p.style.fontSize = rnd(narrow ? 22 : 28, narrow ? 34 : 46).toFixed(0) + 'px';
                p.style.animationDelay = (-rnd(0, 5)).toFixed(2) + 's';
            }
        }

        // Halloween : lune, brume, éclairs
        if (season === 'halloween') {
            el('div', 'season-moon', root);
            el('div', 'season-fog season-fog-a', root);
            el('div', 'season-fog season-fog-b', root);
            var fl = el('div', 'season-flash', root);
            if (!reduced) (function strike() {
                later(function () {
                    fl.animate([{ opacity: 0 }, { opacity: .6 }, { opacity: 0 }, { opacity: .35 }, { opacity: 0 }], { duration: 650 });
                    strike();
                }, rnd(9000, 22000));
            })();
        }
    }

    /* ------------------------------------------------------------------ acteurs */
    function trailSpawn(actor, glyph) {
        var iv = setInterval(function () {
            if (!actor.isConnected) { clearInterval(iv); return; }
            var r = actor.getBoundingClientRect();
            var t = el('span', 'season-trail', root, glyph);
            t.style.left = (r.left + r.width / 2) + 'px'; t.style.top = (r.top + r.height / 2) + 'px';
            t.animate([{ opacity: .9, transform: 'translateY(0) scale(1)' }, { opacity: 0, transform: 'translateY(26px) scale(.4)' }], { duration: 1100, easing: 'ease-out' }).onfinish = function () { t.remove(); };
        }, 140);
    }
    /** Fait traverser l'écran à un personnage. dir: 1 = vers la droite, -1 = vers la gauche. */
    function fly(text, o) {
        var a = el('span', 'season-actor', root, text);
        a.style.fontSize = (o.size || 38) + 'px';
        var top = o.top != null ? o.top : rnd(8, 40), dur = o.dur || 14000, dir = o.dir || 1;
        a.style.top = top + 'vh';
        var x0 = dir > 0 ? -25 : 112, x1 = dir > 0 ? 112 : -25, kf = [];
        for (var i = 0; i <= 6; i++) kf.push({ transform: 'translate(' + (x0 + (x1 - x0) * i / 6) + 'vw,' + (Math.sin(i * 1.6) * (o.amp || 40)).toFixed(0) + 'px) rotate(' + (Math.cos(i * 1.6) * 6 * dir).toFixed(1) + 'deg)' });
        a.animate(kf, { duration: dur, easing: 'linear' }).onfinish = function () { a.remove(); };
        if (o.trail) trailSpawn(a, o.trail);
    }
    function rise(text, o) {
        var a = el('span', 'season-actor', root, text);
        a.style.fontSize = (o.size || 40) + 'px'; a.style.top = '0'; a.style.left = rnd(8, 88) + 'vw';
        a.animate([{ transform: 'translate(0,' + (H + 80) + 'px)' }, { transform: 'translate(' + rnd(-40, 40) + 'px,' + (H * .45) + 'px)', offset: .5 }, { transform: 'translate(' + rnd(-60, 60) + 'px,-120px)' }], { duration: o.dur || 11000, easing: 'ease-in' }).onfinish = function () { a.remove(); };
    }
    function hop(text) {
        var a = el('span', 'season-actor season-hopper', root, text);
        a.style.fontSize = '36px'; a.style.top = 'auto';
        var kf = [], n = 14, base = 0;
        for (var i = 0; i <= n * 2; i++) {
            var x = -10 + (i / (n * 2)) * 120;
            kf.push({ transform: 'translate(' + x + 'vw,' + (i % 2 ? -34 : 0) + 'px)', easing: i % 2 ? 'ease-in' : 'ease-out' });
        }
        a.animate(kf, { duration: 15000, easing: 'linear' }).onfinish = function () { a.remove(); };
    }

    var ACTORS = {
        christmas: function () { fly('🦌🦌🛷🎅', { dir: -1, size: 40, dur: 12000, amp: 30, trail: '✨' }); },
        halloween: function () { Math.random() < .5 ? fly('🧙‍♀️', { dir: 1, size: 44, dur: 13000, trail: '🦇' }) : fly('🦇🦇🦇🦇', { dir: -1, size: 30, dur: 9000, amp: 70 }); },
        newyear: function () { rise('🎈🎈🎈', { size: 44 }); },
        valentine: function () { fly('👼💘', { dir: 1, size: 40, dur: 12000, trail: '💗' }); },
        easter: function () { hop(Math.random() < .5 ? '🐇' : '🐥🐥🐥'); }
    };
    function scheduleActors() {
        var act = ACTORS[season];
        (function loop(first) {
            later(function () { act(); loop(false); }, first ? 2500 : rnd(14000, 32000));
        })(true);
    }

    /* ------------------------------------------------------------------ accueil + gerbes au clic */
    function greeting() {
        var key = 'fb-season-greet-' + season;
        try { if (sessionStorage.getItem(key)) return; sessionStorage.setItem(key, '1'); } catch (e) {}
        var g = el('div', 'season-greeting', document.body);
        g.setAttribute('role', 'status');
        el('strong', null, g, cfg.greet[0]);
        el('span', null, g, cfg.greet[1]);
        var x = el('button', 'season-greeting-x', g, '×'); x.type = 'button'; x.setAttribute('aria-label', 'Fermer');
        var close = function () { g.classList.add('is-out'); setTimeout(function () { g.remove(); }, 500); };
        x.addEventListener('click', close);
        later(close, 7000);
    }

    function burstAt(x, y) {
        var n = narrow ? 6 : 9;
        for (var i = 0; i < n; i++) {
            var b = el('span', 'season-trail', root, pick(cfg.burst));
            b.style.left = x + 'px'; b.style.top = y + 'px'; b.style.fontSize = rnd(16, 28) + 'px';
            var a = rnd(0, 6.283), d = rnd(40, 110);
            b.animate([
                { opacity: 1, transform: 'translate(-50%,-50%) scale(.6)' },
                { opacity: 1, transform: 'translate(calc(-50% + ' + Math.cos(a) * d + 'px), calc(-50% + ' + (Math.sin(a) * d - 20) + 'px)) scale(1.1) rotate(' + rnd(-90, 90) + 'deg)', offset: .6 },
                { opacity: 0, transform: 'translate(calc(-50% + ' + Math.cos(a) * d * 1.2 + 'px), calc(-50% + ' + (Math.sin(a) * d + 30) + 'px)) scale(.7)' }
            ], { duration: 900, easing: 'ease-out' }).onfinish = (function (e) { return function () { e.remove(); }; })(b);
        }
        if (effect && effect.burst) effect.burst(x, y);
    }

    /* ------------------------------------------------------------------ démarrage */
    function build() {
        if (document.getElementById('season-fx')) return;
        root = el('div', reduced ? 'is-still' : '', document.body);
        root.id = 'season-fx';
        root.setAttribute('aria-hidden', 'true');
        buildDecor();
        startCanvas();
        if (!reduced) {
            scheduleActors();
            document.addEventListener('pointerdown', function (e) { burstAt(e.clientX, e.clientY); }, { passive: true });
        }
        greeting();
        var rz;
        window.addEventListener('resize', function () { clearTimeout(rz); rz = setTimeout(function () { if (cv) sizeCanvas(); }, 200); });
    }
    if (document.body) build(); else document.addEventListener('DOMContentLoaded', build);
})();
