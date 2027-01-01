// Canal ntfy / Gotify (Paramètres > Notifications) sur l'instance d'essai : refus d'URL privée/http, jeton chiffré et jamais affiché, test en file, isolation entre utilisateurs, CSRF, suppression. Efface user_push_channels de l'instance : jamais en production.
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const sql = q => execFileSync('mariadb', ['-uroot', '--default-character-set=utf8mb4', 'familyboard', '-N'], { input: q }).toString().trim();
(async () => {
  const b = await chromium.launch({ args: ['--ignore-certificate-errors', '--no-proxy-server'] });
  let ok = 0, ko = 0; const t = (l, c) => { console.log((c ? 'OK     ' : 'ÉCHEC  ') + l); c ? ok++ : ko++; };
  const login = async (email) => { const ctx = await b.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1280, height: 900 } }); const p = await ctx.newPage();
    await p.addInitScript(() => { document.addEventListener('DOMContentLoaded', () => { const st = document.createElement('style'); st.textContent = '#tour-modal{display:none !important}'; document.head.appendChild(st); }); });
    p.on('pageerror', e => console.log('   erreur JS :', e.message.slice(0, 160)));
    await p.goto('https://board.test/login'); await p.fill('input[name=email]', email); await p.fill('input[name=password]', 'Test-Passw0rd!2026');
    await Promise.all([p.waitForNavigation().catch(() => {}), p.click('form button[type=submit]')]); return [ctx, p]; };
  const body = async p => (await p.innerText('body')).replace(/\s+/g, ' ');
  sql('delete from user_push_channels');
  const [ca, pa] = await login('alice@famille-a.test');
  const uidA = sql("select id from users where email='alice@famille-a.test'");
  const save = async (p, kind, url, topic, token) => {
    await p.goto('https://board.test/settings/notifications', { waitUntil: 'domcontentloaded' });
    await p.selectOption('#push-channel-section select[name=kind]', kind); await p.fill('#push-channel-section input[name=server_url]', url);
    await p.fill('#push-channel-section input[name=topic]', topic); await p.fill('#push-channel-section input[name=token]', token);
    await Promise.all([p.waitForNavigation({ waitUntil: 'domcontentloaded' }), p.click('#push-channel-section button:has-text("Enregistrer")')]); };
  await pa.goto('https://board.test/settings/notifications', { waitUntil: 'domcontentloaded' });
  t('page Notifications : carte « ntfy ou Gotify » présente', /ntfy ou Gotify/.test(await body(pa)));
  await save(pa, 'ntfy', 'https://10.0.0.5', 'familyboard-abc', '');
  t('serveur privé refusé', /privée ou réservée/.test(await body(pa)) && sql('select count(*) from user_push_channels') === '0');
  await save(pa, 'ntfy', 'http://93.184.216.34', 'familyboard-abc', '');
  t('http refusé', sql('select count(*) from user_push_channels') === '0');
  await save(pa, 'gotify', 'https://93.184.216.34', '', '');
  t('Gotify sans jeton refusé', /jeton/i.test(await body(pa)) && sql('select count(*) from user_push_channels') === '0');
  await save(pa, 'ntfy', 'https://93.184.216.34', 'familyboard-abc', 'TOKEN-SECRET-123');
  let txt = await body(pa);
  t('canal ntfy enregistré, affiché actif', /Actif/.test(txt) && /93\.184\.216\.34\/familyboard-abc/.test(txt));
  t('le jeton n\'apparaît nulle part dans la page', !/TOKEN-SECRET-123/.test(await pa.content()));
  t('jeton chiffré en base', !sql(`select token_enc from user_push_channels where user_id=${uidA}`).includes('TOKEN-SECRET-123') && sql(`select token_enc from user_push_channels where user_id=${uidA}`).startsWith('v1:'));
  await Promise.all([pa.waitForNavigation({ waitUntil: 'domcontentloaded' }), pa.click('#push-channel-section button:has-text("Envoyer un test")')]);
  t('test mis en file', sql(`select count(*) from push_channel_outbox where user_id=${uidA}`) === '1');
  // Notification réelle : alice crée un événement → ses collègues de famille (pas elle) ; on crée plutôt une notif pour alice via bruno ? même famille : utilisons un événement par un autre membre.
  const [cb, pb] = await login('bruno@famille-b.test');
  await pb.goto('https://board.test/settings/notifications', { waitUntil: 'domcontentloaded' });
  t('bruno ne voit pas le canal d\'alice', !/familyboard-abc/.test(await body(pb)));
  const uidB = sql("select id from users where email='bruno@famille-b.test'");
  const post = async (p, path) => p.evaluate(async path => { const f = document.querySelector('form input[type=hidden]'); const fd = new URLSearchParams(); if (f) fd.set(f.name, f.value); return (await fetch(path, { method: 'POST', body: fd })).status; }, path);
  await post(pb, '/settings/notifications/channel/delete');
  t('bruno supprime « son » canal : celui d\'alice intact', sql(`select count(*) from user_push_channels where user_id=${uidA}`) === '1');
  await post(pb, '/settings/notifications/channel/test');
  t('bruno envoie un test : rien n\'est mis en file pour lui (pas de canal) ni pour alice', sql(`select count(*) from push_channel_outbox where user_id=${uidB}`) === '0' && sql(`select count(*) from push_channel_outbox where user_id=${uidA}`) === '1');
  const noCsrf = await pb.evaluate(async () => (await fetch('/settings/notifications/channel', { method: 'POST', body: new URLSearchParams({ kind: 'ntfy', server_url: 'https://93.184.216.34', topic: 'abc' }) })).status);
  t('POST sans jeton CSRF refusé (403), rien créé', noCsrf === 403 && sql(`select count(*) from user_push_channels where user_id=${uidB}`) === '0');
  // Changement de service : le jeton existant est conservé quand le champ est laissé vide
  await save(pa, 'ntfy', 'https://93.184.216.34', 'familyboard-xyz', '');
  t('jeton vide : jeton existant conservé, sujet mis à jour', sql(`select topic from user_push_channels where user_id=${uidA}`) === 'familyboard-xyz' && sql(`select token_enc from user_push_channels where user_id=${uidA}`).startsWith('v1:'));
  await Promise.all([pa.waitForNavigation({ waitUntil: 'domcontentloaded' }), (pa.on('dialog', d => d.accept()), pa.click('#push-channel-section button:has-text("Supprimer")'))]);
  t('suppression : canal et messages en file retirés', sql(`select count(*) from user_push_channels where user_id=${uidA}`) === '0' && sql(`select count(*) from push_channel_outbox where user_id=${uidA}`) === '0');
  await ca.close(); await cb.close();
  console.log(`${ok} ok, ${ko} échec(s)`); await b.close();
})();
