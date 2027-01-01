/* Assistant de saisie en étapes (voir App\Core\Ui::wizardStart). Une question par étape, progression, validation des
   champs [required] et récapitulatif final. Les champs gardent leurs id : le script de la page les lit comme avant. */
(function () {
    const wizards = new WeakMap();

    function init(root) {
        if (wizards.has(root)) return wizards.get(root);
        const steps = Array.from(root.querySelectorAll('.wiz-step'));
        const bar = root.querySelector('.wiz-progress-bar');
        const prog = root.querySelector('.wiz-progress');
        const count = root.querySelector('.wiz-count');
        const prev = root.querySelector('.wiz-prev');
        const next = root.querySelector('.wiz-next');
        const recap = root.querySelector('.wiz-recap');
        const submitLabel = root.dataset.submitLabel || 'Enregistrer';
        const state = { i: 0 };

        function visibleFields(step) {
            return Array.from(step.querySelectorAll('input, select, textarea')).filter(f => f.offsetParent !== null || f.type === 'hidden');
        }
        function fieldValue(f) {
            if (f.tagName === 'SELECT') return f.selectedOptions[0] ? f.selectedOptions[0].textContent.trim() : '';
            if (f.type === 'checkbox') return f.checked ? 'Oui' : '';
            if (f.type === 'date' && f.value) { const [y, m, d] = f.value.split('-'); return `${d}/${m}/${y}`; }
            return (f.value || '').trim();
        }
        function buildRecap() {
            if (!recap) return;
            recap.innerHTML = '';
            root.querySelectorAll('[data-recap]').forEach(f => {
                const v = fieldValue(f);
                if (!v) return;
                const dt = document.createElement('dt'); dt.textContent = f.dataset.recap;
                const dd = document.createElement('dd'); dd.textContent = v;
                recap.append(dt, dd);
            });
            if (!recap.children.length) recap.innerHTML = '<dd class="u-muted-sm">Rien à signaler.</dd>';
        }
        function show(i, dir) {
            state.i = Math.max(0, Math.min(steps.length - 1, i));
            steps.forEach((s, k) => {
                s.classList.toggle('is-current', k === state.i);
                s.dataset.dir = dir || 'fwd';
            });
            const n = steps.length;
            bar.style.width = ((state.i + 1) / n * 100) + '%';
            prog.setAttribute('aria-valuenow', state.i + 1);
            prog.setAttribute('aria-valuemax', n);
            count.innerHTML = `<strong>Étape ${state.i + 1} sur ${n}</strong> · ${steps[state.i].dataset.label}`;
            prev.style.visibility = state.i === 0 ? 'hidden' : 'visible';
            const last = state.i === n - 1;
            next.textContent = last ? '✓ ' + submitLabel : 'Continuer →';
            if (last) buildRecap();
            const first = visibleFields(steps[state.i]).find(f => f.type !== 'hidden' && !f.disabled);
            if (first && !('ontouchstart' in window)) setTimeout(() => first.focus({ preventScroll: true }), 60);
        }
        function validate() {
            let ok = true;
            visibleFields(steps[state.i]).forEach(f => {
                const bad = f.required && !f.value.trim();
                f.classList.toggle('wiz-invalid', bad);
                if (bad && ok) { ok = false; f.focus(); }
            });
            if (!ok) { const st = steps[state.i]; st.classList.remove('wiz-shake'); void st.offsetWidth; st.classList.add('wiz-shake'); }
            return ok;
        }
        function advance() {
            if (!validate()) return;
            if (state.i === steps.length - 1) {
                // Soumission : exécute l'appel du script de page (ex. « addHealthEntry() »).
                next.disabled = true;
                // Pas de new Function() : la CSP du site n'autorise pas unsafe-eval. L'appel passe par un attribut data-on-click, exécuté par
                // public/js/actions.js (fonction de la liste blanche uniquement ; liste alimentée par les appels Ui::wizardStart).
                const trigger = document.createElement('button');
                trigger.type = 'button';
                trigger.hidden = true;
                trigger.setAttribute('data-on-click', root.dataset.submit);
                root.appendChild(trigger);
                try { trigger.click(); } finally { trigger.remove(); setTimeout(() => { next.disabled = false; }, 1500); }
                return;
            }
            show(state.i + 1, 'fwd');
        }
        next.addEventListener('click', advance);
        prev.addEventListener('click', () => show(state.i - 1, 'back'));
        root.addEventListener('input', e => e.target.classList && e.target.classList.remove('wiz-invalid'));
        root.addEventListener('keydown', e => {
            if (e.key === 'Enter' && !e.shiftKey && e.target.tagName !== 'TEXTAREA' && e.target.tagName !== 'BUTTON') { e.preventDefault(); advance(); }
        });
        const api = { reset: () => show(0, 'fwd'), show };
        wizards.set(root, api);
        api.reset();
        return api;
    }

    // À chaque ouverture de la fenêtre, on revient à la première étape.
    const origOpen = window.openModal;
    window.openModal = function (id) {
        const r = origOpen.apply(this, arguments);
        const root = document.querySelector('#' + CSS.escape(id) + ' .wiz');
        if (root) init(root).reset();
        return r;
    };
    // Ouverture par un autre chemin que openModal() (style.display écrit par un script de page) : même remise à zéro.
    function watch(root) {
        const overlay = root.parentElement;
        let was = overlay.style.display !== 'none';
        new MutationObserver(() => {
            const now = overlay.style.display !== 'none';
            if (now && !was) init(root).reset();
            was = now;
        }).observe(overlay, { attributes: true, attributeFilter: ['style'] });
    }
    document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('.wiz').forEach(r => { init(r); watch(r); }));
})();
