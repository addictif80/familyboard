/* FamilyBoard — actions déclaratives (remplace les gestionnaires en ligne onclick="…", interdits par la CSP).
 *
 * Un élément porte  data-on-click="nomDeFonction('arg', 12, this)"  (idem data-on-change, data-on-submit, data-on-input, data-on-keydown…).
 * Ce fichier N'EXÉCUTE PAS DE JAVASCRIPT : il analyse un appel de fonction à arguments simples, vérifie que la fonction figure dans la liste
 * d'actions autorisées (actions-allowed.js, générée depuis les sources et vérifiée par tests/InlineHandlersTest.php), puis l'appelle.
 * Un attribut injecté par un attaquant ne peut donc appeler que ces fonctions de l'application, avec des arguments littéraux : jamais du code arbitraire.
 *
 * Modificateurs (attributs) : data-stop (stopPropagation), data-prevent (preventDefault), data-key="Enter" (touche requise, pour keydown/keyup/keypress),
 * data-no-shift (ignore Maj+touche), data-confirm="question" (confirmation native ; annulée = action non exécutée), data-href="/chemin" (navigation relative).
 *
 * Grammaire :  [return] chemin.de.fonction( argument, … ) [;]   — plusieurs appels possibles, séparés par « ; » (« return » : un seul)
 *   argument : nombre (négatif possible), 'texte' ou "texte", true, false, null, undefined,
 *              this | event suivis de .propriété, [indice], .closest('sélecteur'), .querySelector('sélecteur'),
 *              document.getElementById('id'), JSON.parse(argument), littéral JSON {…} ou […] (données pures)
 */
(function (global) {
    'use strict';

    // Propriétés jamais lisibles depuis un attribut : elles mènent à du code (constructor), à la page entière ou à des données de session.
    var BLOCKED = { constructor: 1, __proto__: 1, prototype: 1, __defineGetter__: 1, __defineSetter__: 1, __lookupGetter__: 1, __lookupSetter__: 1,
        ownerDocument: 1, defaultView: 1, contentWindow: 1, contentDocument: 1, cookie: 1, location: 1, localStorage: 1, sessionStorage: 1,
        documentElement: 1, baseURI: 1, innerHTML: 1, outerHTML: 1, parentWindow: 1, top: 1, parent: 1, opener: 1, window: 1, self: 1, globalThis: 1 };
    var METHODS = { closest: 1, querySelector: 1, trim: 1, toString: 1, getAttribute: 1 };
    // Uniquement des évènements qui supposent un geste de la personne. Ni error, load, toggle ni focus : un attribut injecté ne doit jamais se déclencher seul.
    var EVENTS = ['click', 'dblclick', 'change', 'input', 'submit', 'keydown', 'keyup', 'keypress', 'dragover', 'dragenter', 'dragleave', 'drop', 'dragstart', 'dragend', 'blur'];
    var NON_BUBBLING = { blur: 1 };

    // ── Analyse ─────────────────────────────────────────────────

    function Parser(src) { this.s = src; this.i = 0; }
    Parser.prototype.ws = function () { while (this.i < this.s.length && /\s/.test(this.s[this.i])) this.i++; };
    Parser.prototype.peek = function () { this.ws(); return this.s[this.i]; };
    Parser.prototype.eat = function (ch) { this.ws(); if (this.s[this.i] !== ch) throw new Error('« ' + ch + ' » attendu à la position ' + this.i + ' dans : ' + this.s); this.i++; };
    Parser.prototype.ident = function () {
        this.ws();
        var m = /^[A-Za-z_$][\w$]*/.exec(this.s.slice(this.i));
        if (!m) throw new Error('identifiant attendu à la position ' + this.i + ' dans : ' + this.s);
        this.i += m[0].length;
        return m[0];
    };
    Parser.prototype.string = function () {
        var q = this.s[this.i++], out = '';
        while (this.i < this.s.length && this.s[this.i] !== q) {
            var c = this.s[this.i++];
            if (c === '\\') {
                var n = this.s[this.i++];
                out += n === 'n' ? '\n' : n === 't' ? '\t' : n;
            } else out += c;
        }
        if (this.s[this.i] !== q) throw new Error('chaîne non terminée dans : ' + this.s);
        this.i++;
        return out;
    };
    Parser.prototype.args = function () {
        var list = [];
        this.eat('(');
        if (this.peek() === ')') { this.i++; return list; }
        for (;;) {
            list.push(this.expr());
            if (this.peek() === ',') { this.i++; continue; }
            this.eat(')');
            return list;
        }
    };
    /** Littéral JSON {…} ou […] : données pures (json_encode côté serveur), lues par JSON.parse — jamais évaluées comme du code. */
    Parser.prototype.jsonLiteral = function () {
        var start = this.i, depth = 0, inStr = false;
        for (; this.i < this.s.length; this.i++) {
            var ch = this.s[this.i];
            if (inStr) { if (ch === '\\') this.i++; else if (ch === '"') inStr = false; continue; }
            if (ch === '"') inStr = true;
            else if (ch === '{' || ch === '[') depth++;
            else if (ch === '}' || ch === ']') { depth--; if (depth === 0) { this.i++; break; } }
        }
        try { return { lit: JSON.parse(this.s.slice(start, this.i)) }; }
        catch (e) { throw new Error('JSON invalide dans : ' + this.s); }
    };
    /** Expression d'argument → nœud : {lit:valeur} | {root:'this'|'event'|'document'|'JSON', steps:[…]} | {not:nœud} */
    Parser.prototype.expr = function () {
        var c = this.peek();
        if (c === '!') { this.i++; return { not: this.expr() }; }
        if (c === '{' || c === '[') return this.jsonLiteral();
        if (c === "'" || c === '"') return { lit: this.string() };
        if (c === '-' || /[0-9]/.test(c)) {
            var m = /^-?\d+(\.\d+)?/.exec(this.s.slice(this.i));
            if (!m) throw new Error('nombre invalide dans : ' + this.s);
            this.i += m[0].length;
            return { lit: parseFloat(m[0]) };
        }
        var id = this.ident();
        if (id === 'true') return { lit: true };
        if (id === 'false') return { lit: false };
        if (id === 'null') return { lit: null };
        if (id === 'undefined') return { lit: undefined };
        if (id !== 'this' && id !== 'event' && id !== 'document' && id !== 'JSON') throw new Error('identifiant non autorisé dans un argument : ' + id);
        var node = { root: id, steps: [] };
        if (id === 'document') {
            // document : uniquement document.getElementById('littéral') ; jamais document.cookie, document.write, etc.
            this.eat('.');
            if (this.ident() !== 'getElementById') throw new Error('seul document.getElementById(…) est admis');
            var gargs = this.args();
            if (gargs.length !== 1 || !('lit' in gargs[0]) || typeof gargs[0].lit !== 'string') throw new Error('document.getElementById attend un identifiant littéral');
            node.steps.push({ call: 'getElementById', args: gargs });
        }
        for (;;) {
            var ch = this.s[this.i];
            if (ch === '.') {
                this.i++;
                var name = this.ident();
                if (BLOCKED[name]) throw new Error('propriété interdite : ' + name);
                if (this.s[this.i] === '(') {
                    if (!(id === 'JSON' && name === 'parse') && !METHODS[name]) throw new Error('méthode non autorisée : ' + name);
                    if (id === 'JSON' && name !== 'parse') throw new Error('seul JSON.parse est admis');
                    node.steps.push({ call: name, args: this.args() });
                } else {
                    if (id === 'JSON') throw new Error('seul JSON.parse est admis');
                    node.steps.push({ prop: name });
                }
            } else if (ch === '[') {
                this.i++;
                var idx = this.expr();
                this.eat(']');
                if (!('lit' in idx) || typeof idx.lit !== 'number') throw new Error('indice numérique littéral attendu');
                node.steps.push({ index: idx });
            } else if (ch === '?' && this.s[this.i + 1] === '.') {
                this.i += 2;   // chaînage optionnel ?.
                node.steps.push({ optional: true });
            } else break;
        }
        return node;
    };
    /** Une ou plusieurs instructions d'appel séparées par « ; » : [return] chemin( args ) [;] … */
    function parse(src) {
        var p = new Parser(String(src));
        var calls = [], ret = false;
        for (;;) {
            p.ws();
            if (p.i >= p.s.length) break;
            var first = p.ident();
            if (first === 'return') { ret = true; first = p.ident(); }
            var path = [first];
            while (p.s[p.i] === '.') { p.i++; path.push(p.ident()); }
            path.forEach(function (seg) { if (BLOCKED[seg]) throw new Error('chemin interdit : ' + seg); });
            calls.push({ path: path.join('.'), segs: path, args: p.args() });
            p.ws();
            if (p.s[p.i] === ';') p.i++;
            else if (p.i < p.s.length) throw new Error('texte inattendu après l\'appel : « ' + p.s.slice(p.i) + ' » dans : ' + p.s);
        }
        if (!calls.length) throw new Error('aucun appel dans : ' + p.s);
        if (ret && calls.length > 1) throw new Error('« return » n\'est admis que pour un appel unique : ' + p.s);
        return { ret: ret, calls: calls, path: calls[0].path };
    }

    // ── Évaluation des arguments ───────────────────────────────

    function evalNode(n, env) {
        if ('lit' in n) return n.lit;
        if (n.not) return !evalNode(n.not, env);
        var v;
        if (n.root === 'this') v = env.el;
        else if (n.root === 'event') v = env.ev;
        else if (n.root === 'document') v = global.document;
        else v = global.JSON;
        var parent = null;
        for (var i = 0; i < n.steps.length; i++) {
            var st = n.steps[i];
            if (st.optional) { if (v == null) return undefined; continue; }
            if (v == null) return undefined;
            if (st.prop !== undefined) { parent = v; v = v[st.prop]; }
            else if (st.index) { parent = v; v = v[evalNode(st.index, env)]; }
            else if (st.call) {
                var fn = v[st.call];
                if (typeof fn !== 'function') return undefined;
                var a = st.args.map(function (x) { return evalNode(x, env); });
                v = fn.apply(v, a);
            }
        }
        void parent;
        return v;
    }

    // ── Résolution de la fonction (liste blanche) ──────────────

    var allowed = null;
    function isAllowed(path) {
        if (path.indexOf('fb.') === 0 && typeof global.fb[path.slice(3)] === 'function') return true;
        if (!allowed) {
            allowed = Object.create(null);
            (global.FBActionsAllowed || []).forEach(function (p) { allowed[p] = 1; });
        }
        return allowed[path] === 1;
    }
    function resolve(segs) {
        var obj = global, parent = null;
        for (var i = 0; i < segs.length; i++) {
            if (obj == null) return null;
            parent = obj;
            obj = obj[segs[i]];
        }
        return typeof obj === 'function' ? { fn: obj, self: segs.length > 1 ? parent : null } : null;
    }

    // ── Exécution ───────────────────────────────────────────────

    var cache = Object.create(null);
    function parsed(spec) { return cache[spec] || (cache[spec] = parse(spec)); }

    function fail(msg, el) {
        if (global.console) console.error('[actions] ' + msg, el || '');
    }

    /** Exécute l'action d'un élément. Renvoie 'stop' si la propagation doit s'arrêter. */
    function exec(el, ev, attr) {
        var key = el.getAttribute('data-key');
        if (key && ev.key !== key) return null;
        if (el.hasAttribute('data-no-shift') && ev.shiftKey) return null;
        if (el.hasAttribute('data-confirm') && !global.confirm(el.getAttribute('data-confirm'))) {
            ev.preventDefault();
            return 'stop';
        }
        if (el.hasAttribute('data-prevent')) ev.preventDefault();
        var stop = el.hasAttribute('data-stop');
        if (stop) ev.stopPropagation();
        var href = el.getAttribute('data-href');
        if (href && attr === 'data-on-click') {
            if (/^\/(?!\/)/.test(href) || href.indexOf(global.location.origin + '/') === 0) global.location.href = href;
            else fail('data-href refusé (adresse non relative)', el);
            return 'stop';
        }
        var spec = el.getAttribute(attr);
        if (spec && spec.trim() !== '') {
            var call;
            try { call = parsed(spec); } catch (e) { fail(e.message, el); return stop ? 'stop' : null; }
            var env = { el: el, ev: ev }, res, bad = null;
            for (var ci = 0; ci < call.calls.length && !bad; ci++) {
                var c = call.calls[ci];
                if (!isAllowed(c.path)) { bad = 'action non autorisée : ' + c.path; break; }
                var target = resolve(c.segs);
                if (!target) { bad = 'fonction introuvable : ' + c.path; break; }
                try { res = target.fn.apply(target.self, c.args.map(function (a) { return evalNode(a, env); })); }
                catch (e) { fail('erreur dans ' + c.path + ' : ' + (e && e.message), el); throw e; }
            }
            if (bad) { fail(bad, el); return stop ? 'stop' : null; }
            if (call.ret && res === false) ev.preventDefault();
        }
        return stop || ev.cancelBubble ? 'stop' : null;
    }

    function handler(ev) {
        var attr = 'data-on-' + ev.type;
        var el = ev.target;
        if (!el || el.nodeType !== 1) el = el && el.parentElement;
        if (NON_BUBBLING[ev.type]) {
            if (el && el.hasAttribute && el.hasAttribute(attr)) exec(el, ev, attr);
            return;
        }
        while (el && el !== global.document) {
            if (el.hasAttribute(attr)) {
                if (exec(el, ev, attr) === 'stop') {
                    // Reproduit stopPropagation() d'un gestionnaire en ligne : les autres écouteurs du document ne doivent plus voir l'évènement.
                    ev.stopImmediatePropagation();
                    return;
                }
            }
            el = el.parentElement;
        }
    }

    if (global.document && global.document.addEventListener) {
        EVENTS.forEach(function (t) { global.document.addEventListener(t, handler, !!NON_BUBBLING[t]); });
        // Les liens « # » déclenchent une action : pas de saut en haut de page.
        global.document.addEventListener('click', function (ev) {
            var a = ev.target && ev.target.closest ? ev.target.closest('a[href="#"][data-on-click]') : null;
            if (a) ev.preventDefault();
        });
    }

    // ── Aides génériques (remplacent les petits gestionnaires du type document.getElementById('x').style.display=…) ──
    var fb = {
        click: function (id) { var e = global.document.getElementById(id); if (e) e.click(); },
        focus: function (id) { var e = global.document.getElementById(id); if (e) e.focus(); },
        display: function (id, value) { var e = global.document.getElementById(id); if (e) e.style.display = value; },
        displayIf: function (id, cond, yes, no) { var e = global.document.getElementById(id); if (e) e.style.display = cond ? yes : no; },
        show: function (id) { fb.display(id, ''); },
        hide: function (id) { fb.display(id, 'none'); },
        toggle: function (id) { var e = global.document.getElementById(id); if (e) e.style.display = e.style.display === 'none' ? '' : 'none'; },
        hidden: function (id, value) { var e = global.document.getElementById(id); if (e) e.hidden = !!value; },
        disabledIf: function (id, cond) { var e = global.document.getElementById(id); if (e) e.disabled = !!cond; },
        checked: function (id, value) { var e = global.document.getElementById(id); if (e) e.checked = !!value; },
        setValue: function (id, value) { var e = global.document.getElementById(id); if (e) e.value = value; },
        background: function (id, value) { var e = global.document.getElementById(id); if (e) e.style.background = value; },
        scrollInto: function (id, behavior) { var e = global.document.getElementById(id); if (e) e.scrollIntoView({ behavior: behavior || 'smooth' }); },
        scrollTop: function () { global.scrollTo(0, 0); },
        submitById: function (id) { var f = global.document.getElementById(id); if (f) { if (f.requestSubmit) f.requestSubmit(); else f.submit(); } },
        submitForm: function (el) { var f = el && (el.form || (el.closest && el.closest('form'))); if (f) { if (f.requestSubmit) f.requestSubmit(); else f.submit(); } },
        addClass: function (el, cls) { if (el) el.classList.add(cls); },
        removeClass: function (el, cls) { if (el) el.classList.remove(cls); },
        toggleClass: function (el, cls, cond) { if (el) el.classList.toggle(cls, cond); },
        copyText: function (id) { var e = global.document.getElementById(id); if (e && global.navigator.clipboard) global.navigator.clipboard.writeText(e.textContent); },
        select: function (el) { if (el && el.select) el.select(); },
        remove: function (el) { if (el && el.remove) el.remove(); },
        /** Bascule entre deux vues : masque la première, affiche la seconde, remonte en haut de page. */
        swap: function (hideId, showId) { fb.hidden(hideId, true); fb.hidden(showId, false); global.scrollTo(0, 0); },
        goto: function (url) { if (/^\/(?!\/)/.test(url) || String(url).indexOf(global.location.origin + '/') === 0) global.location.href = url; }
    };

    /** Vérifie, sans rien exécuter, que chaque action du document est analysable, autorisée et résolue (tests navigateur). */
    function audit(root) {
        var bad = [];
        (root || global.document).querySelectorAll('*').forEach(function (el) {
            for (var i = 0; i < el.attributes.length; i++) {
                var a = el.attributes[i];
                if (a.name.indexOf('data-on-') !== 0 || !a.value.trim()) continue;
                try {
                    parse(a.value).calls.forEach(function (c) {
                        if (!isAllowed(c.path)) bad.push([a.name, a.value, 'non autorisée : ' + c.path]);
                        else if (!resolve(c.segs)) bad.push([a.name, a.value, 'fonction introuvable : ' + c.path]);
                    });
                } catch (e) { bad.push([a.name, a.value, e.message]); }
            }
        });
        return bad;
    }

    global.fb = fb;
    global.FBActions = { parse: parse, audit: audit, isAllowed: isAllowed, EVENTS: EVENTS };
    if (typeof module !== 'undefined' && module.exports) module.exports = global.FBActions;
})(typeof window !== 'undefined' ? window : globalThis);
