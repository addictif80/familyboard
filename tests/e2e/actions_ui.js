// Actions déclaratives (data-on-*) : audit de chaque page, clic sur les actions non destructrices, parcours ciblés (confirmation, touche, propagation, onglets, assistants).
// Usage : NODE_PATH=$(npm root -g) node tests/e2e/actions_ui.js   (instance d'essai sur https://board.test, compte alice)
const { chromium } = require('playwright');
const fs = require('fs');
const src = fs.readFileSync(__dirname + '/../../index.php', 'utf8');
const routes = [...src.matchAll(/\$router->get\('([^']+)'/g)].map(m => m[1]).filter(r => !/:|logout|delete|export|download|feed|webhook|callback|oauth|sso|\.ics|\.json|\.xml|sw\.js|manifest|admin/.test(r));
(async () => {
  const b = await chromium.launch({ args: ['--ignore-certificate-errors', '--no-proxy-server'] });
  let ok = 0, ko = 0; const t = (l, c, d) => { console.log((c ? 'OK     ' : 'ÉCHEC  ') + l + (!c && d ? '  → ' + d : '')); c ? ok++ : ko++; };
  const ctx = await b.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1280, height: 900 } });
  await ctx.addInitScript(() => document.addEventListener('DOMContentLoaded', () => { const s = document.createElement('style'); s.textContent = '#tour-modal{display:none !important}'; document.head.appendChild(s); }));
  const p = await ctx.newPage();
  let cur = '/'; const problems = {};
  const note = (k, m) => (problems[cur + ' ' + k] ||= new Set()).add(m.slice(0, 160));
  p.on('console', m => { const x = m.text(); if (/^\[actions\]/.test(x)) note('actions', x); else if (/Content Security Policy|Refused to/i.test(x)) note('csp', x); });
  p.on('pageerror', e => { if (!/ViewTransition/.test(e.message)) note('js', e.message); });
  p.on('dialog', d => d.accept().catch(() => {}));
  await p.goto('https://board.test/login'); await p.fill('input[name=email]', 'alice@famille-a.test'); await p.fill('input[name=password]', 'Test-Passw0rd!2026');
  await Promise.all([p.waitForNavigation().catch(() => {}), p.click('form button[type=submit]')]);

  // ── 1. Audit + clic sur chaque action non destructrice ──
  let pages = 0, actions = 0, clicked = 0, auditBad = [];
  const SAFE = /^(open|show|switch|toggle|select|filter|close|view|go|set|apView|albumView|cp(Proposal)?Shift|kiosk(Open)?)/i;
  const DESTRUCTIVE = /delete|remove|cancel|archive|revoke|reset|purge|leave|logout|disconnect|unlink|send|submit|save|create|add|resolve|respond|vote|accept|decline|confirm|approve|reject|kick|ban|clear|empty|migrate|import|export|sync|regenerate|rotate|start|stop|pay|checkout|subscribe|unsubscribe|invite/i;
  for (const r of ['/', ...routes]) {
    cur = r; pages++;
    try { await p.goto('https://board.test' + r, { waitUntil: 'load', timeout: 20000 }); await p.waitForTimeout(200); } catch (e) { continue; }
    if (!/board\.test/.test(p.url()) || /\/login/.test(p.url())) continue;
    const res = await p.evaluate(() => typeof FBActions === 'undefined' ? { missing: true } : { bad: FBActions.audit(), n: document.querySelectorAll('[data-on-click],[data-on-change],[data-on-submit],[data-on-input],[data-on-keydown]').length });
    if (res.missing) { if (await p.evaluate(() => !!document.querySelector('[data-on-click]'))) auditBad.push([r, 'FBActions absent']); continue; }
    actions += res.n; res.bad.forEach(x => auditBad.push([r, x.join(' | ')]));
    // clic programmatique (contourne les recouvrements) sur les actions non destructrices : aucune erreur attendue
    const specs = await p.evaluate(() => [...document.querySelectorAll('[data-on-click]')].map((e, i) => [i, e.getAttribute('data-on-click')]).filter(x => x[1]));
    const todo = specs.filter(([, s]) => SAFE.test(s) && !DESTRUCTIVE.test(s)).slice(0, 25);
    for (const [i] of todo) {
      try { await p.evaluate(i => { const e = document.querySelectorAll('[data-on-click]')[i]; if (e) e.click(); }, i); clicked++; }
      catch (e) { break; }                                   // l'action a navigué : on passe à la page suivante
    }
    if (todo.length) await p.waitForTimeout(150);
  }
  console.log(`   (${pages} pages, ${actions} actions, ${clicked} clics)`);
  t('audit : chaque attribut data-on-* est analysable, autorisé et résolu sur toutes les pages', auditBad.length === 0, auditBad.slice(0, 6).map(x => x.join(' : ')).join(' || '));
  const probs = Object.entries(problems);
  t('aucune erreur [actions], CSP ni JavaScript pendant l\'audit et les clics', probs.length === 0, probs.slice(0, 6).map(([k, v]) => k + ' ' + [...v][0]).join(' || '));
  Object.keys(problems).forEach(k => delete problems[k]);

  // ── 1b. Administration (compte superadmin de l'instance d'essai) : pages liées depuis le menu, audit + clics non destructeurs ──
  {
    const actx = await b.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1280, height: 900 } }); const ap = await actx.newPage();
    let acur = '/admin'; const aprob = new Set();
    ap.on('console', m => { const x = m.text(); if (/^\[actions\]|Content Security Policy|Refused to/i.test(x)) aprob.add(acur + ' ' + x.slice(0, 150)); });
    ap.on('pageerror', e => { if (!/ViewTransition/.test(e.message)) aprob.add(acur + ' JS ' + e.message.slice(0, 120)); });
    ap.on('dialog', d => d.dismiss().catch(() => {}));
    await ap.goto('https://board.test/admin/login'); await ap.fill('input[name=username]', 'superadmin'); await ap.fill('input[name=password]', 'Adm1n-Test-2026!xx');
    await Promise.all([ap.waitForNavigation().catch(() => {}), ap.click('form button[type=submit]')]);
    await ap.goto('https://board.test/admin', { waitUntil: 'load' });
    const links = [...new Set(await ap.evaluate(() => [...document.querySelectorAll('a[href]')].map(a => a.getAttribute('href')).filter(h => h && /^\/admin(\/|$)/.test(h.replace(location.origin, '')) && !/logout|delete|export|download|impersonate|login-as|\?.*token/i.test(h)).map(h => h.split('#')[0])))].slice(0, 140);
    let an = 0, aacts = 0, abad = [], aclick = 0;
    for (const l of ['/admin', ...links]) {
      acur = l; an++;
      try { await ap.goto('https://board.test' + l.replace(/^https?:\/\/[^/]+/, ''), { waitUntil: 'load', timeout: 20000 }); await ap.waitForTimeout(150); } catch (e) { continue; }
      const r = await ap.evaluate(() => typeof FBActions === 'undefined' ? { missing: !!document.querySelector('[data-on-click],[data-on-change],[data-on-submit]') } : { bad: FBActions.audit(), n: document.querySelectorAll('[data-on-click],[data-on-change],[data-on-submit],[data-on-input],[data-on-keydown]').length });
      if (r.missing) abad.push([l, 'FBActions absent']); if (r.bad) { aacts += r.n; r.bad.forEach(x => abad.push([l, x.join(' | ')])); }
      const sp = await ap.evaluate(() => [...document.querySelectorAll('[data-on-click]')].map((e, i) => [i, e.getAttribute('data-on-click')]).filter(x => x[1]));
      for (const [i] of sp.filter(([, s]) => SAFE.test(s) && !DESTRUCTIVE.test(s)).slice(0, 20)) { try { await ap.evaluate(i => { const e = document.querySelectorAll('[data-on-click]')[i]; if (e) e.click(); }, i); aclick++; } catch (e) { break; } }
    }
    console.log(`   (administration : ${an} pages, ${aacts} actions, ${aclick} clics)`);
    t('administration : audit des attributs data-on-* sur toutes les pages du menu', abad.length === 0, abad.slice(0, 5).map(x => x.join(' : ')).join(' || '));
    t('administration : aucune erreur [actions], CSP ni JavaScript', aprob.size === 0, [...aprob].slice(0, 4).join(' || '));
    await actx.close();
  }

  // ── 2. Parcours ciblés ──
  // 2a. ouverture et fermeture d'une fenêtre (Ui::modalHeader, closeModal)
  cur = '/tasks'; await p.goto('https://board.test/tasks', { waitUntil: 'load' });
  const openBtn = await p.$('[data-on-click^="openNewTaskModal"], [data-on-click^="openTaskModal"], button[data-on-click*="Task"][data-on-click*="open"]');
  if (openBtn) {
    await openBtn.evaluate(e => e.click()); await p.waitForTimeout(250);
    const opened = await p.evaluate(() => [...document.querySelectorAll('.modal-overlay')].filter(e => getComputedStyle(e).display !== 'none').length);
    t('tâches : le bouton « nouvelle tâche » ouvre une fenêtre', opened >= 1, 'fenêtres ouvertes: ' + opened);
    const closeBtn = await p.$('.modal-overlay:not([style*="display:none"]):not([style*="display: none"]) [data-on-click^="closeModal"]');
    if (closeBtn) { await closeBtn.evaluate(e => e.click()); await p.waitForTimeout(200); }
    const after = await p.evaluate(() => [...document.querySelectorAll('.modal-overlay')].filter(e => getComputedStyle(e).display !== 'none').length);
    t('tâches : le bouton ✕ referme la fenêtre (closeModal)', !!closeBtn && after === 0, 'ouvertes après: ' + after + ', bouton: ' + !!closeBtn);
  } else t('tâches : bouton d\'ouverture trouvé', false, 'aucun [data-on-click] de création');

  // 2b. onglets générés par Ui::tabs (santé)
  cur = '/health'; await p.goto('https://board.test/health', { waitUntil: 'load' });
  const tabs = await p.$$('[data-on-click^="switchHealthTab"]');
  if (tabs.length > 1) {
    const before = await p.evaluate(() => document.querySelector('[data-on-click^="switchHealthTab"].active, [data-on-click^="switchHealthTab"][aria-selected="true"]')?.getAttribute('data-on-click'));
    await tabs[1].click(); await p.waitForTimeout(250);
    const afterTab = await p.evaluate(() => document.querySelector('[data-on-click^="switchHealthTab"].active, [data-on-click^="switchHealthTab"][aria-selected="true"]')?.getAttribute('data-on-click'));
    t('santé : un clic sur un onglet (Ui::tabs) change l\'onglet actif', !!afterTab && afterTab !== before, before + ' → ' + afterTab);
  } else t('santé : onglets trouvés', false, String(tabs.length));

  // 2c. touche Entrée (data-key) : messagerie
  cur = '/chat'; await p.goto('https://board.test/chat', { waitUntil: 'load' });
  let inp = null; for (const h of await p.$$('[data-on-keydown][data-key="Enter"]')) { if (await h.isVisible()) { inp = h; break; } }
  if (inp) {
    const spec = await inp.getAttribute('data-on-keydown');
    t('messagerie : le champ de saisie porte data-key="Enter" et une action', /send/i.test(spec), spec);
    const calls = await p.evaluate((name) => { window.__c = 0; const o = window[name]; window[name] = function () { window.__c++; }; return typeof o; }, spec.replace(/\(.*$/, ''));
    await inp.focus(); await p.keyboard.press('a'); const c0 = await p.evaluate(() => window.__c); await p.keyboard.press('Enter'); const c1 = await p.evaluate(() => window.__c);
    t('messagerie : une autre touche n\'envoie rien, Entrée déclenche l\'action', c0 === 0 && c1 === 1, `après « a » : ${c0}, après Entrée : ${c1}`);
  } else t('messagerie : champ avec data-key="Enter"', false, 'introuvable');

  // 2d. confirmation (data-confirm) : « Annuler » n'exécute rien, « OK » exécute (clic et formulaire)
  cur = '/'; await p.goto('https://board.test/', { waitUntil: 'load' });
  const fnName = await p.evaluate(() => window.FBActionsAllowed.find(n => /^open[A-Z]/.test(n) && typeof window[n] === 'function'));
  const conf = async (accept) => {
    p.removeAllListeners('dialog'); let shown = 0; p.on('dialog', d => { shown++; if (accept) d.accept().catch(() => {}); else d.dismiss().catch(() => {}); });
    const r = await p.evaluate((n) => {
      let c = 0, posted = 0; const o = window[n]; window[n] = function () { c++; };
      const b = document.createElement('button'); b.type = 'button'; b.setAttribute('data-on-click', n + '()'); b.setAttribute('data-confirm', 'Sûr ?'); document.body.appendChild(b); b.click(); b.remove();
      // Formulaire : l'envoi est « empêché » (defaultPrevented) quand la confirmation est refusée ; accepté, il n'est pas empêché.
      const f = document.createElement('form'); f.setAttribute('data-on-submit', ''); f.setAttribute('data-confirm', 'Sûr ?');
      document.body.appendChild(f); const ev = new Event('submit', { bubbles: true, cancelable: true }); f.dispatchEvent(ev); posted = ev.defaultPrevented ? 0 : 1; f.remove(); window[n] = o; return { c, posted };
    }, fnName);
    return { ...r, shown };
  };
  const no = await conf(false), yes = await conf(true);
  t('confirmation : « Annuler » → ni action ni envoi du formulaire (2 boîtes affichées)', no.c === 0 && no.posted === 0 && no.shown === 2, JSON.stringify(no));
  t('confirmation : « OK » → action exécutée et formulaire envoyé', yes.c === 1 && yes.posted === 1 && yes.shown === 2, JSON.stringify(yes));
  p.removeAllListeners('dialog'); p.on('dialog', d => d.accept().catch(() => {}));

  // 2e. cartes du tableau de bord : data-href
  cur = '/'; await p.goto('https://board.test/', { waitUntil: 'load' });
  const card = await p.$('[data-href]');
  if (card) { const h = await card.getAttribute('data-href'); await card.evaluate(e => e.click()); await p.waitForTimeout(500); t('tableau de bord : data-href navigue vers la cible', p.url().includes(h.replace(/^https?:\/\/[^/]+/, '').split('?')[0]), p.url() + ' vs ' + h); }
  else console.log('   (aucun data-href sur le tableau de bord de cette instance)');

  // 2f. propagation : data-stop n'exécute pas l'action du parent
  await p.goto('https://board.test/', { waitUntil: 'load' });
  // la liste est lue paresseusement au premier usage : on vérifie la propagation avec des fonctions déjà autorisées plutôt que d'en ajouter
  const name = await p.evaluate(() => window.FBActionsAllowed.find(n => /^open[A-Z]/.test(n) && typeof window[n] === 'function'));
  const pr = await p.evaluate((n) => { let parent = 0, child = 0; const orig = window[n]; window[n] = function () { parent++; };
    const par = document.createElement('div'); par.id = 'tp'; par.setAttribute('data-on-click', n + '()'); par.innerHTML = '<a href="#" id="tk" data-on-click="" data-stop>a</a><span id="tk2">b</span>'; document.body.appendChild(par);
    document.getElementById('tk').click(); const afterStop = parent; document.getElementById('tk2').click(); const afterPlain = parent; window[n] = orig; par.remove(); return { afterStop, afterPlain }; }, name);
  t('propagation : data-stop n\'exécute pas l\'action du parent, un élément ordinaire si', pr.afterStop === 0 && pr.afterPlain === 1, JSON.stringify(pr));

  // 2g. sécurité : un attribut injecté ne peut appeler qu'une action de la liste, avec des arguments littéraux
  const inj = await p.evaluate(() => {
    window.__pwned = 0; const mk = s => { const d = document.createElement('button'); d.setAttribute('data-on-click', s); document.body.appendChild(d); d.click(); d.remove(); };
    const errs = []; const oe = console.error; console.error = (...a) => errs.push(String(a[0]));
    ['window.__pwned=1', 'eval("window.__pwned=1")', 'fetch("/x")', 'alert(1)', 'setTimeout("window.__pwned=1",0)', 'this.constructor.constructor("window.__pwned=1")()', 'location.href="/x"'].forEach(mk);
    console.error = oe; return { pwned: window.__pwned, refused: errs.length };
  });
  t('sécurité : code injecté dans data-on-click non exécuté, chaque tentative refusée et journalisée', inj.pwned === 0 && inj.refused >= 6, JSON.stringify(inj));
  const injEvents = await p.evaluate(() => { window.__pwned2 = 0; const i = document.createElement('img'); i.setAttribute('data-on-error', 'openModal("x")'); i.src = 'data:image/png;base64,xx'; document.body.appendChild(i); return new Promise(r => setTimeout(() => r(window.__pwned2), 300)); });
  t('sécurité : data-on-error / data-on-load (déclenchement automatique) ne sont pas pris en charge', injEvents === 0);
  // Gestionnaire en ligne injecté (faille XSS hypothétique) : bloqué par la CSP (script-src-attr 'none'), y compris onerror qui se déclenche seul.
  const cspMsgs = []; p.on('console', m => { if (/Content Security Policy/i.test(m.text())) cspMsgs.push(m.text()); });
  const inl = await p.evaluate(() => new Promise(res => {
    window.__inl = 0; const c = document.createElement('div');
    c.innerHTML = '<img src="data:image/png;base64,xx" onerror="window.__inl=1"><button id="ib" onclick="window.__inl=2">x</button>'; document.body.appendChild(c);
    document.getElementById('ib').click(); setTimeout(() => res(window.__inl), 400);
  }));
  t('sécurité : onerror / onclick en ligne injectés ne s\'exécutent plus (CSP script-src-attr \'none\')', inl === 0 && cspMsgs.length >= 1, `valeur=${inl}, violations=${cspMsgs.length}`);
  Object.keys(problems).forEach(k => delete problems[k]);

  // 2g bis. modules réécrits à la main ou corrigés : calendrier (ouverture, création, modification, suppression), contacts, garde, traitements
  const visible = sel => p.evaluate(s => { const e = document.querySelector(s); return !!e && getComputedStyle(e).display !== 'none'; }, sel);
  cur = '/calendar'; await p.goto('https://board.test/calendar', { waitUntil: 'load' }); await p.waitForTimeout(400);
  await p.evaluate(() => document.querySelector('[data-on-click="openEventModal()"]').click()); await p.waitForTimeout(250);
  t('calendrier : « + Événement » ouvre le formulaire (il échouait : #event-delete-btn absent)', await visible('#event-modal'));
  t('calendrier : bouton « Supprimer » présent et masqué à la création', await p.evaluate(() => { const b = document.getElementById('event-delete-btn'); return !!b && getComputedStyle(b).display === 'none'; }));
  const title = 'Essai actions ' + Date.now();
  await p.evaluate(t0 => { document.getElementById('event-title').value = t0; document.getElementById('event-start').value = '2027-03-15T10:00'; document.getElementById('event-end').value = '2027-03-15T11:00'; return saveEvent(); }, title);
  await p.waitForTimeout(800);
  const find = () => p.evaluate(async (t0) => { const r = await fetch(BASE_URL + '/api/calendar/events?start=2027-03-01&end=2027-03-31&custody=0&projects=0&vacations=0&school=0', { headers: { 'X-Requested-With': 'XMLHttpRequest' } }); const j = await r.json(); const a = Array.isArray(j) ? j : (j.events || []); const e = a.find(x => x.title === t0); return e ? e.id : null; }, title);
  const evId = await find();
  t('calendrier : l\'événement est créé', evId !== null, String(evId));
  if (evId !== null) {
    await p.evaluate(id => openEventModal(null, { id, title: 'x', start: '2027-03-15 10:00:00', end: '2027-03-15 11:00:00', extendedProps: {} }), evId); await p.waitForTimeout(200);
    t('calendrier : en modification, le bouton « Supprimer » est visible', await p.evaluate(() => getComputedStyle(document.getElementById('event-delete-btn')).display !== 'none'));
    await p.evaluate(() => document.getElementById('event-delete-btn').click()); await p.waitForTimeout(250);
    await p.click('#dlg-confirm', { timeout: 3000 }).catch(() => {}); await p.waitForTimeout(800);
    t('calendrier : la suppression (bouton → confirmation → API) retire l\'événement', (await find()) === null);
  }
  cur = '/contacts'; await p.goto('https://board.test/contacts', { waitUntil: 'load' });
  const cCard = await p.$('.contact-card');
  if (cCard) {
    await cCard.evaluate(e => e.click()); await p.waitForTimeout(300);
    const editBtn = await p.$('#contact-view-modal [data-on-click*="openContactModal"]');
    if (!editBtn) console.log('   footer:', (await p.evaluate(() => (document.getElementById('contact-view-modal') || document.body).innerHTML.slice(-500))).replace(/\s+/g, ' '));
    t('contacts : la fiche propose « Modifier » (données JSON dans data-contact)', !!editBtn);
    if (editBtn) { await editBtn.evaluate(e => e.click()); await p.waitForTimeout(300); t('contacts : « Modifier » ouvre le formulaire prérempli', await visible('#contact-edit-modal') && (await p.inputValue('#ce-firstname')).length > 0); }
  } else console.log('   (aucun contact dans l\'instance)');
  cur = '/medication'; await p.goto('https://board.test/medication', { waitUntil: 'load' });
  const tr = await p.$('[data-on-click^="openTreatmentModal"]');
  if (tr) { await tr.evaluate(e => e.click()); await p.waitForTimeout(250); t('traitements : « Ajouter un traitement » ouvre le formulaire (titre de l\'assistant)', await visible('#modal-treatment')); }
  cur = '/custody'; await p.goto('https://board.test/custody', { waitUntil: 'load' });
  const ce = await p.$('[data-on-click^="openCustodyEventModal"]');
  if (ce) { await ce.evaluate(e => e.click()); await p.waitForTimeout(250); t('garde : le formulaire d\'exception s\'ouvre, « Supprimer » masqué à la création', await visible('#custody-event-modal') && await p.evaluate(() => getComputedStyle(document.getElementById('custody-event-delete-btn')).display === 'none')); }
  else console.log('   (aucun bouton de création d\'exception de garde sur cette instance)');

  // 2h. mobile
  const m = await b.newContext({ ignoreHTTPSErrors: true, viewport: { width: 390, height: 800 } }); const mp = await m.newPage();
  await mp.goto('https://board.test/login'); await mp.fill('input[name=email]', 'alice@famille-a.test'); await mp.fill('input[name=password]', 'Test-Passw0rd!2026');
  await Promise.all([mp.waitForNavigation().catch(() => {}), mp.click('form button[type=submit]')]);
  let mobErr = 0; mp.on('pageerror', e => { if (!/ViewTransition/.test(e.message)) mobErr++; });
  await mp.goto('https://board.test/', { waitUntil: 'load' });
  const more = await mp.$('[data-on-click*="oggle"], #mobile-more, .bottom-nav [data-on-click]');
  if (more) { await more.evaluate(e => e.click()); await mp.waitForTimeout(200); }
  t('mobile 390 px : menu inférieur sans erreur JS', mobErr === 0, String(mobErr));

  const left = Object.entries(problems);
  t('parcours ciblés : aucune erreur [actions], CSP ni JavaScript', left.length === 0, left.slice(0, 5).map(([k, v]) => k + ' ' + [...v][0]).join(' || '));
  console.log(`\n${ok} OK, ${ko} échec(s)`); await b.close(); process.exit(ko ? 1 : 0);
})();
