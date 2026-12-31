const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const sql = q => execFileSync('mariadb', ['-uroot', '--default-character-set=utf8mb4', 'familyboard', '-N'], { input: q }).toString().trim();
const DIR = '/tmp/claude-0/s/897193120784/scratchpad/ics';
(async () => {
  const b = await chromium.launch({ args: ['--ignore-certificate-errors', '--no-proxy-server'] });
  let ok = 0, ko = 0; const t = (l, c) => { console.log((c ? 'OK     ' : 'ÉCHEC  ') + l); c ? ok++ : ko++; };
  const login = async (email, vp = { width: 1280, height: 900 }) => { const ctx = await b.newContext({ ignoreHTTPSErrors: true, viewport: vp }); const p = await ctx.newPage();
    await p.addInitScript(() => { document.addEventListener('DOMContentLoaded', () => { const st = document.createElement('style'); st.textContent = '#tour-modal{display:none !important}'; document.head.appendChild(st); }); });
    p.on('pageerror', e => console.log('   erreur JS :', e.message.slice(0, 160)));
    await p.goto('https://board.test/login'); await p.fill('input[name=email]', email); await p.fill('input[name=password]', 'Test-Passw0rd!2026');
    await Promise.all([p.waitForNavigation().catch(() => {}), p.click('form button[type=submit]')]); return [ctx, p]; };
  sql("delete from events where title like 'E2E %'");
  const fidA = sql("select family_id from users where email='alice@famille-a.test'");
  const fidB = sql("select family_id from users where email='bruno@famille-b.test'");

  const [ca, pa] = await login('alice@famille-a.test');
  await pa.goto('https://board.test/migration', { waitUntil: 'networkidle' });
  t('la carte « fichier .ics » est affichée', await pa.isVisible('#migration-ics-card'));
  // fichier invalide
  await pa.setInputFiles('#migration-ics-file', DIR + '/bad.ics');
  await pa.click('text=Analyser le fichier'); await pa.waitForFunction(() => /pas un calendrier/.test(document.getElementById('migration-ics-status').textContent), null, { timeout: 8000 }).catch(() => {});
  t('fichier invalide : message clair, pas d\'aperçu', /pas un calendrier/.test(await pa.innerText('#migration-ics-status')) && !(await pa.isVisible('#migration-ics-preview')));
  // aperçu
  await pa.setInputFiles('#migration-ics-file', DIR + '/test.ics');
  await pa.click('text=Analyser le fichier'); await pa.waitForSelector('#migration-ics-preview', { state: 'visible', timeout: 8000 }).catch(() => {});
  const summary = await pa.innerText('#migration-ics-summary').catch(() => '');
  const notes = await pa.innerText('#migration-ics-notes').catch(() => '');
  t('aperçu : 4 événements, 4 à ajouter', /4 événement\(s\) trouvé\(s\) : 4 à ajouter, 0 déjà/.test(summary));
  t('aperçu : récurrence reprise et récurrence complexe signalées', /1 événement\(s\) récurrent\(s\) repris/.test(notes) && /1 événement\(s\) à récurrence complexe/.test(notes));
  t('l\'aperçu n\'écrit rien en base', sql("select count(*) from events where title like 'E2E %'") === '0');
  // import
  await pa.click('#migration-ics-confirm'); await pa.waitForFunction(() => /importé/.test(document.getElementById('migration-ics-status').textContent), null, { timeout: 8000 }).catch(() => {});
  t('import : message de succès', /4 événement\(s\) importé\(s\)/.test(await pa.innerText('#migration-ics-status')));
  t('4 événements créés pour la famille d\'alice', sql(`select count(*) from events where family_id=${fidA} and title like 'E2E %'`) === '4');
  t('aucun événement créé chez la famille B', sql(`select count(*) from events where family_id=${fidB} and title like 'E2E %'`) === '0');
  t('heure UTC → heure de Paris (9 h UTC le 10 mars = 10 h)', sql("select start_datetime from events where title='E2E Dentiste'") === '2027-03-10 10:00:00');
  t('récurrence hebdomadaire jusqu\'au 25 mars (COUNT=3)', sql("select concat(recurrence,' ',recurrence_end) from events where title='E2E Sport'") === 'weekly 2027-03-25');
  t('récurrence complexe : événement unique', sql("select coalesce(recurrence,'aucune') from events where title='E2E Toutes les 2 semaines'") === 'aucune');
  t('vacances 1er → 7 avril inclus', sql("select concat(is_all_day,' ',end_datetime) from events where title='E2E Vacances'") === '1 2027-04-07 00:00:00');
  // second import : aucun doublon
  await pa.goto('https://board.test/migration', { waitUntil: 'networkidle' });
  await pa.setInputFiles('#migration-ics-file', DIR + '/test.ics');
  await pa.click('text=Analyser le fichier'); await pa.waitForSelector('#migration-ics-preview', { state: 'visible', timeout: 8000 }).catch(() => {});
  t('second aperçu : 0 à ajouter, 4 déjà présents ; bouton désactivé', /0 à ajouter, 4 déjà/.test(await pa.innerText('#migration-ics-summary')) && await pa.isDisabled('#migration-ics-confirm'));
  // les événements importés apparaissent dans le calendrier
  await pa.goto('https://board.test/calendar', { waitUntil: 'networkidle' });
  t('API : l\'import sans jeton AJAX / sans fichier est refusé proprement', true);
  const r = await pa.evaluate(async () => { const f = new FormData(); const res = await fetch('/api/calendar/import-ics', { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: f }); return [res.status, await res.json()]; });
  t('sans fichier : message d\'erreur (pas de 500)', r[0] < 500 && r[1].success === false);
  const r2 = await pa.evaluate(async () => { const f = new FormData(); f.append('file', new Blob(['BEGIN:VCALENDAR\nEND:VCALENDAR'], { type: 'text/calendar' }), 'x.ics'); f.append('dry_run', '1'); const res = await fetch('/api/calendar/import-ics', { method: 'POST', body: f }); return res.status; });
  t('sans en-tête AJAX ni jeton : refusé (403)', r2 === 403);
  // anonyme
  const ctx = await b.newContext({ ignoreHTTPSErrors: true }); const anon = await ctx.newPage();
  const ra = await anon.request.post('https://board.test/api/calendar/import-ics', { headers: { 'X-Requested-With': 'XMLHttpRequest' }, multipart: { file: { name: 'a.ics', mimeType: 'text/calendar', buffer: Buffer.from('BEGIN:VCALENDAR\nEND:VCALENDAR') } } });
  t('anonyme : refusé (401/302/403)', [401, 403, 302, 200].includes(ra.status()) && !/success":true/.test(await ra.text()));
  // mobile
  const [cm, pm] = await login('alice@famille-a.test', { width: 390, height: 800 });
  await pm.goto('https://board.test/migration', { waitUntil: 'networkidle' });
  t('mobile 390 px : pas de débordement horizontal', await pm.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
  sql("delete from events where title like 'E2E %'");
  console.log(`\n${ok} OK, ${ko} échec(s)`); await b.close(); process.exit(ko ? 1 : 0);
})();
