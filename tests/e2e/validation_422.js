// Réponses 422 sur saisies incomplètes (Playwright) : FB_URL ; compte de l'instance d'essai. Crée puis laisse 3 lignes « VALID-422 » à supprimer.
const { chromium } = require('playwright');
const BASE = process.env.FB_URL || 'https://board.test';
(async () => {
  const b = await chromium.launch(); let ok = 0, ko = 0;
  const t = (l, c) => { if (c) ok++; else { ko++; console.log('ÉCHEC', l); } };
  const ctx = await b.newContext({ ignoreHTTPSErrors: true }); const p = await ctx.newPage();
  await p.goto(BASE + '/login'); await p.fill('input[name=email]', 'alice@famille-a.test'); await p.fill('input[name=password]', 'Test-Passw0rd!2026');
  await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
  const post = async (path, data) => { const r = await ctx.request.post(BASE + path, { data, headers: { 'X-Requested-With': 'XMLHttpRequest' } }); let j = {}; try { j = await r.json(); } catch {} return [r.status(), j]; };
  const cases = [
    ['/api/calendar/events', {}, 'événement sans champs', ['title', 'start_datetime', 'end_datetime']],
    ['/api/calendar/events', { title: 'T', end_datetime: '2026-12-31 11:00:00' }, 'événement sans début', ['start_datetime']],
    ['/api/calendar/caldav', { name: 'n' }, 'CalDAV sans url', ['url']],
    ['/api/calendar/caldav', { name: 'n', url: 'file:///etc/passwd' }, 'CalDAV file://', ['url']],
    ['/api/budget/transaction', { title: 'x', amount: 5, date: '2026-12-31' }, 'transaction sans type', ['type']],
    ['/api/budget/goal', { name: 'g' }, 'objectif sans montant cible', ['target_amount']],
    ['/api/budget/recurring', { title: 'x', amount: 5 }, 'récurrent sans type', ['type']],
  ];
  for (const [path, data, label, fields] of cases) {
    const [s, j] = await post(path, data);
    t(`${label} : HTTP 422 (reçu ${s})`, s === 422);
    t(`${label} : message lisible`, typeof j.error === 'string' && j.error.length > 5 && !/Une erreur est survenue/.test(j.error));
    t(`${label} : champs ${fields}`, JSON.stringify(j.fields) === JSON.stringify(fields));
  }
  // régressions : des saisies valides passent toujours
  const e = await post('/api/calendar/events', { title: 'VALID-422', start_datetime: '2026-12-31 10:00:00', end_datetime: '2026-12-31 11:00:00' });
  t('événement valide créé', e[0] === 200 && e[1].success === true);
  const tx = await post('/api/budget/transaction', { title: 'VALID-422', amount: '12,50', type: 'expense', date: '2026-12-31' });
  t('transaction valide créée', tx[0] === 200 && tx[1].success === true);
  const g = await post('/api/budget/goal', { name: 'VALID-422', target_amount: 100 });
  t('objectif valide créé', g[0] === 200 && g[1].success === true);
  await b.close(); console.log(ok, 'ok,', ko, 'échec(s)'); process.exit(ko ? 1 : 0);
})();
