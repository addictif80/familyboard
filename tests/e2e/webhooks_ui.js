// Webhooks (paramètres > Automatisations) sur l'instance d'essai : refus d'URL privée/http/métadonnées, secret affiché une fois et chiffré, mise en file d'un événement réel, isolation entre familles (bruno ne peut ni lire ni modifier le point d'accès d'alice), refus hors Premium et sans jeton CSRF. Efface les webhook_endpoints de l'instance : jamais en production.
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
  const submitCreate = async (p, label, url, events) => {
    await p.goto('https://board.test/settings/integrations', { waitUntil: 'networkidle' });
    await p.fill('input[name=label]', label); await p.evaluate(u => { const i = document.querySelector('input[name=url]'); i.type = 'text'; i.value = u; }, url);
    await p.evaluate(() => document.querySelectorAll('button[disabled]').forEach(x => x.removeAttribute('disabled')));
    for (const e of events) await p.check(`input[name="events[]"][value="${e}"]`);
    await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), p.click('button:has-text("Créer le point d\'accès")')]); };
  sql("delete from webhook_endpoints");

  // ── alice : administratrice de la famille Premium ──
  const [ca, pa] = await login('alice@famille-a.test');
  await pa.goto('https://board.test/settings/integrations', { waitUntil: 'networkidle' });
  let txt = await body(pa);
  t('alice : page « Webhooks sortants » affichée', /Webhooks sortants/.test(txt) && /Ajouter un point d'accès/.test(txt));
  t('alice : la page est listée dans le hub des paramètres', /Automatisations/.test(await (async () => { await pa.goto('https://board.test/settings'); return body(pa); })()));
  await submitCreate(pa, 'Test privé', 'https://192.168.1.10/h', ['event.created']);
  t('URL privée refusée avec un message clair', /privée ou réservée/.test(await body(pa)) && sql('select count(*) from webhook_endpoints') === '0');
  await submitCreate(pa, 'Test http', 'http://93.184.216.34/h', ['event.created']);
  t('URL http refusée', /https:\/\//.test(await body(pa)) && sql('select count(*) from webhook_endpoints') === '0');
  await submitCreate(pa, 'Test metadata', 'https://169.254.169.254/latest', ['event.created']);
  t('adresse de métadonnées cloud refusée', sql('select count(*) from webhook_endpoints') === '0');
  await submitCreate(pa, 'Ma domotique', 'https://93.184.216.34/hooks/fb', ['event.created', 'task.created']);
  txt = await body(pa);
  const m = txt.match(/whsec_[0-9a-f]{48}/);
  t('création : secret whsec_… affiché une fois', !!m && /affiché une seule fois/.test(txt));
  t('création : point d\'accès listé, actif', /Ma domotique/.test(txt) && /Actif/.test(txt));
  const stored = sql("select secret_enc from webhook_endpoints limit 1");
  t('secret stocké chiffré en base (absent en clair)', !!m && stored && !stored.includes(m[0]) && stored.startsWith('v1:'));
  await pa.goto('https://board.test/settings/integrations', { waitUntil: 'networkidle' });
  t('rechargement : le secret n\'est plus affiché', !/whsec_[0-9a-f]{20}/.test(await body(pa)));
  const epId = sql('select id from webhook_endpoints limit 1');

  // Événement réel : création d'une tâche → mise en file
  await pa.goto('https://board.test/tasks', { waitUntil: 'domcontentloaded' });
  const csrf = '';
  const listId = sql("select id from task_lists where family_id=1 and type='tasks' order by id limit 1");
  const r = await pa.evaluate(async ([lid, c]) => { const res = await fetch(`/api/tasks/list/${lid}/task`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ title: 'Tâche webhook e2e' }) }); return [res.status, await res.text()]; }, [listId, csrf]);
  console.log('   réponse API :', r[0], String(r[1]).slice(0,200)); t('tâche créée par l\'API (HTTP 200)', r[0] === 200);
  t('événement task.created mis en file pour le point d\'accès', sql(`select count(*) from webhook_deliveries where endpoint_id=${epId} and event='task.created'`) === '1');
  const pay = sql(`select payload from webhook_deliveries where endpoint_id=${epId} and event='task.created' limit 1`);
  t('charge utile : titre et list_id, aucune autre donnée privée', /Tâche webhook e2e/.test(pay) && !/password|email/i.test(pay));
  // Un événement non choisi (shopping) ne part pas
  const shopList = sql("select id from task_lists where family_id=1 and type='shopping' order by id limit 1");
  if (shopList) { await pa.evaluate(async ([lid, c]) => fetch(`/api/tasks/list/${lid}/task`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ title: 'Lait' }) }), [shopList, csrf]);
    t('article de courses : non choisi, rien en file', sql(`select count(*) from webhook_deliveries where endpoint_id=${epId} and event='shopping.item_added'`) === '0'); }

  // Bouton Tester
  await pa.goto('https://board.test/settings/integrations', { waitUntil: 'networkidle' });
  await Promise.all([pa.waitForNavigation({ waitUntil: 'networkidle' }), pa.click('button:has-text("Tester")')]);
  t('« Tester » met un ping en file', sql(`select count(*) from webhook_deliveries where endpoint_id=${epId} and event='ping'`) === '1');
  t('journal affiché dans la page (En attente)', /En attente/.test(await body(pa)));

  // ── bruno : famille gratuite et autre famille ──
  const [cb, pb] = await login('bruno@famille-b.test');
  await pb.goto('https://board.test/settings/integrations', { waitUntil: 'networkidle' });
  txt = await body(pb);
  t('bruno (autre famille) : ne voit pas le point d\'accès d\'alice', !/Ma domotique/.test(txt));
  t('bruno (famille gratuite) : mention Premium', /Fonction Premium/.test(txt));
  await submitCreate(pb, 'Tentative gratuite', 'https://93.184.216.34/x', ['event.created']);
  t('bruno : création refusée hors Premium (rien créé pour sa famille)', sql('select count(*) from webhook_endpoints where family_id=2') === '0' && /Premium/.test(await body(pb)));
  const csrfB = await pb.evaluate(() => (document.querySelector('input[name=_csrf], input[name=csrf_token]') || {}).value || '');
  const field = await pb.evaluate(() => { const i = document.querySelector('form input[type=hidden]'); return i ? [i.name, i.value] : null; });
  for (const action of ['delete', 'toggle', 'secret', 'test']) {
    const res = await pb.evaluate(async ([id, a, f]) => { const fd = new URLSearchParams(); fd.set(f[0], f[1]); const r = await fetch(`/settings/webhooks/${id}/${a}`, { method: 'POST', body: fd, redirect: 'follow' }); return r.status; }, [epId, action, field]);
    t(`bruno : POST /settings/webhooks/{id}/${action} sur le point d'accès d'alice sans effet`, res < 500);
  }
  t('point d\'accès d\'alice intact (actif, secret inchangé, aucun envoi test ajouté)', sql(`select is_active from webhook_endpoints where id=${epId}`) === '1' && sql(`select secret_enc from webhook_endpoints where id=${epId}`) === stored && sql(`select count(*) from webhook_deliveries where endpoint_id=${epId} and event='ping'`) === '1');
  // Sans jeton CSRF
  const noCsrf = await pb.evaluate(async id => (await fetch(`/settings/webhooks/${id}/delete`, { method: 'POST' })).status, epId);
  t('POST sans jeton CSRF refusé et point d\'accès conservé', noCsrf >= 400 && sql(`select count(*) from webhook_endpoints where id=${epId}`) === '1');

  // Pause / réactivation / nouveau secret côté alice
  await pa.goto('https://board.test/settings/integrations', { waitUntil: 'networkidle' });
  await Promise.all([pa.waitForNavigation({ waitUntil: 'networkidle' }), pa.click('button:has-text("Mettre en pause")')]);
  t('pause : point d\'accès inactif', sql(`select is_active from webhook_endpoints where id=${epId}`) === '0' && /En pause/.test(await body(pa)));
  await Promise.all([pa.waitForNavigation({ waitUntil: 'networkidle' }), pa.click('button:has-text("Réactiver")')]);
  t('réactivation', sql(`select is_active from webhook_endpoints where id=${epId}`) === '1');
  pa.on('dialog', d => d.accept());
  await Promise.all([pa.waitForNavigation({ waitUntil: 'networkidle' }), pa.click('button:has-text("Nouveau secret")')]);
  const m2 = (await body(pa)).match(/whsec_[0-9a-f]{48}/);
  t('nouveau secret affiché et différent, base mise à jour', !!m2 && m2[0] !== m[0] && sql(`select secret_enc from webhook_endpoints where id=${epId}`) !== stored);
  await ca.close(); await cb.close();
  console.log(`${ok} ok, ${ko} échec(s)`); await b.close();
})();
