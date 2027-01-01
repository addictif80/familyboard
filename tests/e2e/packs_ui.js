const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const crypto = require('crypto');
const sql = q => execFileSync('mariadb', ['-uroot', '--default-character-set=utf8mb4', 'familyboard', '-N'], { input: q }).toString().trim();
const setting = (k, v) => execFileSync('runuser', ['-u', 'www-data', '--', 'php', '-r', `require '/home/user/fbenv/app/config/config.php'; require '/home/user/fbenv/app/vendor/autoload.php'; spl_autoload_register(function($c){ if(str_starts_with($c,'App\\\\')){ $f='/home/user/fbenv/app/src/'.str_replace('\\\\','/',substr($c,4)).'.php'; if(file_exists($f)) require $f; } }); App\\Models\\AppSetting::set('${k}', '${v}');`], { env: { ...process.env, https_proxy: '', HTTPS_PROXY: '' } });
const RUN = Date.now();
const WH = 'whsec_e2e_test_secret';
const webhook = async (p, type, sub, eventId, created) => {
  const body = JSON.stringify({ id: eventId, object: 'event', api_version: '2024-06-20', created, type, data: { object: sub } });
  const t = Math.floor(Date.now() / 1000); const sig = crypto.createHmac('sha256', WH).update(`${t}.${body}`).digest('hex');
  const r = await p.request.post('https://board.test/stripe/webhook', { data: body, headers: { 'Content-Type': 'application/json', 'Stripe-Signature': `t=${t},v1=${sig}` } });
  return r.status();
};
(async () => {
  const b = await chromium.launch({ args: ['--ignore-certificate-errors', '--no-proxy-server'] });
  let ok = 0, ko = 0; const t = (l, c) => { console.log((c ? 'OK     ' : 'ÉCHEC  ') + l); c ? ok++ : ko++; };
  const hideTour = async p => p.addInitScript(() => { document.addEventListener('DOMContentLoaded', () => { const st = document.createElement('style'); st.textContent = '#tour-modal{display:none !important}'; document.head.appendChild(st); }); });
  const userLogin = async (email, vp = { width: 1280, height: 900 }) => { const ctx = await b.newContext({ ignoreHTTPSErrors: true, viewport: vp }); const p = await ctx.newPage(); await hideTour(p);
    p.on('pageerror', e => { if (!/ViewTransition/.test(e.message)) console.log('   erreur JS :', e.message.slice(0, 160)); });
    await p.goto('https://board.test/login'); await p.fill('input[name=email]', email); await p.fill('input[name=password]', 'Test-Passw0rd!2026');
    await Promise.all([p.waitForNavigation().catch(() => {}), p.click('form button[type=submit]')]); return p; };
  sql("delete from family_packs; update packs set active=0, price_monthly_cents=0, stripe_price_id_monthly=null, stripe_product_id=null");
  sql("update users set stripe_customer_id='cus_e2e_bruno' where email='bruno@famille-b.test'");
  setting('stripe_webhook_secret', WH);

  // ── Administration ──
  const actx = await b.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1280, height: 900 } }); const ap = await actx.newPage(); await hideTour(ap);
  await ap.goto('https://board.test/admin/login'); await ap.fill('input[name=username]', 'superadmin'); await ap.fill('input[name=password]', 'Adm1n-Test-2026!xx');
  await Promise.all([ap.waitForNavigation().catch(() => {}), ap.click('form button[type=submit]')]);
  await ap.goto('https://board.test/admin/facturation/packs', { waitUntil: 'networkidle' });
  let x = (await ap.innerText('body')).replace(/\s+/g, ' ');
  t('admin : page Packs avec les 3 packs de départ, prix « à définir »', /Pack Garde/.test(x) && /Pack Maison/.test(x) && /Pack Papiers/.test(x) && /à définir/.test(x));
  await ap.click('[data-pack] >> nth=0');
  t('admin : « Modifier » remplit le formulaire (modules cochés)', (await ap.inputValue('#pack-name')) === 'Pack Garde' && await ap.isChecked('input[name="modules[]"][value=custody]'));
  await ap.fill('#pack-price', '2,99'); await ap.check('#pack-active');
  await Promise.all([ap.waitForNavigation({ waitUntil: 'networkidle' }), ap.click('#pack-form button[type=submit]')]);
  x = (await ap.innerText('body')).replace(/\s+/g, ' ');
  t('admin : enregistrement confirmé', /Pack enregistré/.test(x));
  t('admin : prix en base = 299 centimes, pack actif', sql("select concat(price_monthly_cents,'|',active) from packs where code='pack_garde'") === '299|1');
  t('admin : actif mais pas relié à Stripe → « incomplet », pas vendable', /incomplet/.test(x));
  // pack gratuit forcé inactif ; module inconnu écarté
  const r = await ap.evaluate(async () => { const f = new URLSearchParams(); f.append('_csrf', document.querySelector('#pack-form input[name=_csrf]').value); f.append('name', 'Test'); f.append('code', 'pack_zz'); f.append('price_monthly', '0'); f.append('active', '1'); f.append('modules[]', 'vehicles'); f.append('modules[]', 'inconnu<script>'); const res = await fetch('/admin/packs', { method: 'POST', body: f, redirect: 'manual' }); return res.type; });
  t('admin : pack gratuit forcé inactif, module inconnu écarté', sql("select concat(active,'|',modules) from packs where code='pack_zz'") === '0|vehicles');
  sql("delete from packs where code='pack_zz'");
  // utilisateur ordinaire : accès refusé aux routes d'administration des packs
  const alice = await userLogin('alice@famille-a.test');
  const before = sql("select md5(group_concat(price_monthly_cents order by id)) from packs");
  const resA = await alice.evaluate(async () => { const f = new URLSearchParams(); f.append('name', 'Piraté'); f.append('code', 'pack_garde'); f.append('id', '1'); f.append('price_monthly', '0.01'); f.append('active', '1'); const r = await fetch('/admin/packs', { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: f, redirect: 'manual' }); return r.status; });
  t('utilisateur ordinaire : /admin/packs refusé, base inchangée', sql("select md5(group_concat(price_monthly_cents order by id)) from packs") === before && sql("select name from packs where id=1") !== 'Piraté');

  // ── Client : bruno (offre gratuite, administrateur de la famille B) ──
  sql("update packs set stripe_price_id_monthly='price_e2e_garde', stripe_product_id='prod_e2e' where code='pack_garde'");
  const bruno = await userLogin('bruno@famille-b.test');
  await bruno.goto('https://board.test/settings/offre', { waitUntil: 'networkidle' });
  t('Stripe non configuré : aucun pack proposé', !(await bruno.isVisible('#packs')));
  setting('stripe_secret_key', 'sk_test_e2efake');
  await bruno.goto('https://board.test/settings/offre', { waitUntil: 'networkidle' });
  x = (await bruno.innerText('#packs').catch(() => '')).replace(/\s+/g, ' ');
  t('pack vendable proposé : nom, prix, modules', /Pack Garde/.test(x) && /2,99 €\/mois/.test(x) && /Garde alternée/.test(x));
  t('seul le pack complet est proposé (Maison et Papiers non vendables)', !/Pack Maison/.test(x) && !/Pack Papiers/.test(x));
  const lockedBefore = await bruno.goto('https://board.test/custody', { waitUntil: 'load' }).then(() => bruno.url());
  t('avant achat : /custody renvoie vers l\'offre', /upsell=custody/.test(lockedBefore));
  await bruno.goto('https://board.test/settings/offre', { waitUntil: 'networkidle' });
  await Promise.all([bruno.waitForNavigation({ waitUntil: 'networkidle' }).catch(() => {}), bruno.click('#packs button:has-text("Choisir")')]);
  x = (await bruno.innerText('body')).replace(/\s+/g, ' ');
  t('achat : échec Stripe géré (message, aucune activation sans paiement)', /Impossible de contacter Stripe/.test(x) && sql('select count(*) from family_packs') === '0');
  // webhook signé : activation
  const sub = (status) => ({ id: `sub_e2e_${RUN}`, object: 'subscription', status, customer: 'cus_e2e_bruno', metadata: { kind: 'pack', family_id: '2', pack_id: sql("select id from packs where code='pack_garde'") } });
  const now = Math.floor(Date.now() / 1000);
  t('webhook : signature invalide refusée (400)', await (async () => { const rr = await bruno.request.post('https://board.test/stripe/webhook', { data: '{}', headers: { 'Content-Type': 'application/json', 'Stripe-Signature': 't=1,v1=00' } }); return rr.status() === 400; })());
  t('webhook : customer.subscription.created accepté (200)', await webhook(bruno, 'customer.subscription.created', sub('active'), `evt_e2e_${RUN}_1`, now) === 200);
  t('pack actif pour la famille B (et pas pour A)', sql("select count(*) from family_packs where family_id=2 and status='active'") === '1' && sql('select count(*) from family_packs where family_id=1') === '0');
  await bruno.goto('https://board.test/custody', { waitUntil: 'load' });
  t('après achat : /custody accessible', /\/custody/.test(bruno.url()));
  await bruno.goto('https://board.test/vehicles', { waitUntil: 'load' });
  t('après achat : les modules hors pack restent verrouillés (/vehicles)', /upsell=vehicles/.test(bruno.url()));
  const api = await bruno.evaluate(async () => { const r = await fetch('/api/budget/data', { headers: { 'X-Requested-With': 'XMLHttpRequest' } }); return r.status; });
  t('API d\'un module hors pack : 402', api === 402);
  await bruno.goto('https://board.test/settings/offre', { waitUntil: 'networkidle' });
  x = (await bruno.innerText('#packs')).replace(/\s+/g, ' ');
  t('offre : le pack apparaît comme souscrit, avec « Gérer / résilier »', /✅ Pack Garde/.test(x) && /Gérer \/ résilier/.test(x));
  t('webhook rejoué (même événement) : 200 sans doublon', await webhook(bruno, 'customer.subscription.created', sub('active'), `evt_e2e_${RUN}_1`, now) === 200 && sql('select count(*) from family_packs') === '1');
  t('webhook : impayé puis accès maintenu', await webhook(bruno, 'customer.subscription.updated', sub('past_due'), `evt_e2e_${RUN}_2`, now + 5) === 200 && sql("select status from family_packs") === 'past_due');
  await bruno.goto('https://board.test/custody', { waitUntil: 'load' });
  t('impayé : /custody toujours accessible', /\/custody/.test(bruno.url()));
  t('webhook : résiliation', await webhook(bruno, 'customer.subscription.deleted', sub('canceled'), `evt_e2e_${RUN}_3`, now + 10) === 200 && sql("select status from family_packs") === 'canceled');
  await bruno.goto('https://board.test/custody', { waitUntil: 'load' });
  t('résilié : /custody reverrouillé', /upsell=custody/.test(bruno.url()));
  t('événement ancien livré après la résiliation : ne réactive pas (ordre des événements)', await webhook(bruno, 'customer.subscription.updated', sub('active'), `evt_e2e_${RUN}_4`, now + 2) === 200 && sql("select status from family_packs") === 'canceled');
  // alice : famille Premium → aucun pack proposé
  await alice.goto('https://board.test/settings/offre', { waitUntil: 'networkidle' });
  t('famille Premium : aucun pack proposé', !(await alice.isVisible('#packs')));
  // mobile
  sql("delete from family_packs");
  const m = await userLogin('bruno@famille-b.test', { width: 390, height: 800 });
  await m.goto('https://board.test/settings/offre', { waitUntil: 'networkidle' });
  t('mobile 390 px : pas de débordement horizontal', await m.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
  await (await m.$('#packs'))?.screenshot({ path: '/tmp/claude-0/s/897193120784/scratchpad/packs_mobile.png' });
  // nettoyage
  sql("delete from family_packs; update packs set active=0, price_monthly_cents=0, stripe_price_id_monthly=null, stripe_product_id=null; update users set stripe_customer_id=null where email='bruno@famille-b.test'");
  setting('stripe_secret_key', ''); setting('stripe_webhook_secret', '');
  console.log(`\n${ok} OK, ${ko} échec(s)`); await b.close(); process.exit(ko ? 1 : 0);
})();
