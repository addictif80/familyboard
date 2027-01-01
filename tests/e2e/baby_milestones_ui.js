const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const sql = q => execFileSync('mariadb', ['-uroot', '--default-character-set=utf8mb4', 'familyboard', '-N'], { input: q }).toString().trim();
(async () => {
  const b = await chromium.launch({ args: ['--ignore-certificate-errors', '--no-proxy-server'] });
  let ok = 0, ko = 0; const t = (l, c) => { console.log((c ? 'OK     ' : 'ÉCHEC  ') + l); c ? ok++ : ko++; };
  const login = async (email, vp = { width: 1280, height: 900 }) => { const ctx = await b.newContext({ ignoreHTTPSErrors: true, viewport: vp }); const p = await ctx.newPage();
    await p.addInitScript(() => { document.addEventListener('DOMContentLoaded', () => { const st = document.createElement('style'); st.textContent = '#tour-modal{display:none !important}'; document.head.appendChild(st); }); });
    p.on('pageerror', e => console.log('   erreur JS :', e.message.slice(0, 160)));
    p.on('dialog', d => d.accept());
    await p.goto('https://board.test/login'); await p.fill('input[name=email]', email); await p.fill('input[name=password]', 'Test-Passw0rd!2026');
    await Promise.all([p.waitForNavigation().catch(() => {}), p.click('form button[type=submit]')]); return [ctx, p]; };
  const babyId = sql("select id from babies where family_id=1 limit 1");
  sql(`update babies set birth_date = date_sub(curdate(), interval 14 month) where id=${babyId}`);
  sql("delete from baby_milestones");
  const [ca, pa] = await login('alice@famille-a.test');
  await pa.goto('https://board.test/baby', { waitUntil: 'networkidle' });
  await pa.evaluate(id => BabyApp.selectBaby(id), Number(babyId)).catch(() => {});
  await pa.click('.baby-tab[data-tab=milestones]');
  await pa.waitForSelector('#milestones-list .milestone-row', { timeout: 8000 }).catch(() => {});
  const txt = async () => (await pa.innerText('#tab-milestones')).replace(/\s+/g, ' ');
  let x = await txt();
  t('onglet « Étapes » : avertissement « repères indicatifs / pas un diagnostic »', /repères indicatifs/.test(x) && /pas un outil de diagnostic/.test(x));
  t('catalogue affiché par domaine (Motricité, Langage…)', /Motricité/.test(x) && /Langage/.test(x) && /Vie quotidienne/.test(x));
  t('repère d\'âge affiché, aucune mention de « retard »', /repère : 1 mois à 3 mois/.test(x) && !/retard/i.test(x));
  const today = new Date().toISOString().slice(0, 10);
  // noter une étape
  await pa.click('#ms-date-first_words ~ button');
  await pa.waitForFunction(() => /Premiers mots/.test(document.querySelector('.milestone-row.done')?.textContent || ''), null, { timeout: 8000 }).catch(() => {});
  x = await txt();
  t('étape notée : ✅, date et âge affichés', /✅ Premiers mots/.test(x) && /à 14 mois/.test(x));
  t('enregistrée en base pour la famille 1', sql(`select concat(family_id,'|',code,'|',achieved_on) from baby_milestones where code='first_words'`) === '1|first_words|' + today);
  // étape personnelle
  await pa.fill('#ms-custom-label', 'Premier bain <b>à la mer</b>');
  await pa.click('#milestone-custom-form button');
  await pa.waitForFunction(() => /Étapes personnelles/.test(document.getElementById('milestones-list').textContent), null, { timeout: 8000 }).catch(() => {});
  x = await txt();
  t('étape personnelle ajoutée', /⭐ Premier bain/.test(x));
  t('HTML échappé à l\'affichage (aucune balise <b> injectée)', await pa.evaluate(() => !document.querySelector('#milestones-list b')));
  // date future refusée côté serveur
  const fut = await pa.evaluate(async (id) => { const r = await fetch('/api/baby/' + id + '/milestones', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ code: 'walk_alone', achieved_on: '2999-01-01' }) }); return [r.status, await r.json()]; }, Number(babyId));
  t('date future refusée (422) avec message', fut[0] === 422 && /futur/.test(fut[1].error || ''));
  const bad = await pa.evaluate(async (id) => { const r = await fetch('/api/baby/' + id + '/milestones', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ code: 'vole', achieved_on: '2026-01-01' }) }); return r.status; }, Number(babyId));
  t('code inconnu refusé (422)', bad === 422);
  // retirer
  await pa.click('.milestone-row.done button >> nth=0');
  await pa.waitForTimeout(800);
  t('retirer une étape la supprime', sql('select count(*) from baby_milestones') === '1');
  // bruno (autre famille) : lecture, écriture et suppression refusées
  const mid = sql('select id from baby_milestones limit 1');
  const [cb, pb] = await login('bruno@famille-b.test');
  await pb.goto('https://board.test/baby', { waitUntil: 'networkidle' }).catch(() => {});
  const call = (url, method, body) => pb.evaluate(async ([u, m, bd]) => { const r = await fetch(u, { method: m, headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: bd }); let j = null; try { j = await r.json(); } catch (e) {} return [r.status, j]; }, [url, method, body]);
  const rl = await call(`/api/baby/${babyId}/milestones`, 'GET');
  t('bruno ne lit pas les étapes du bébé d\'alice', !(rl[1] && rl[1].catalog) && !JSON.stringify(rl[1] || {}).includes('Premier bain'));
  const rw = await call(`/api/baby/${babyId}/milestones`, 'POST', JSON.stringify({ code: 'babble', achieved_on: today }));
  t('bruno n\'écrit pas chez alice', !(rw[1] && rw[1].success) && sql(`select count(*) from baby_milestones where code='babble'`) === '0');
  const rd = await call(`/api/baby/${babyId}/milestones/${mid}/delete`, 'POST');
  t('bruno ne supprime pas l\'étape d\'alice', !(rd[1] && rd[1].success) && sql('select count(*) from baby_milestones') === '1');
  // mobile
  const [cm, pm] = await login('alice@famille-a.test', { width: 390, height: 800 });
  await pm.goto('https://board.test/baby', { waitUntil: 'networkidle' });
  await pm.evaluate(id => BabyApp.selectBaby(id), Number(babyId)).catch(() => {});
  await pm.click('.baby-tab[data-tab=milestones]');
  await pm.waitForSelector('#milestones-list .milestone-row', { timeout: 8000 }).catch(() => {});
  t('mobile 390 px : pas de débordement horizontal', await pm.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
  await pm.screenshot({ path: '/tmp/claude-0/s/897193120784/scratchpad/baby_milestones_mobile.png' });
  sql("delete from baby_milestones"); sql(`update babies set birth_date = null where id=${babyId} and 0`);
  console.log(`\n${ok} OK, ${ko} échec(s)`); await b.close(); process.exit(ko ? 1 : 0);
})();
