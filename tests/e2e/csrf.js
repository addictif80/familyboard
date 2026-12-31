/**
 * CSRF dans un vrai navigateur : une écriture faite depuis la page de l'application passe, un formulaire envoyé depuis un AUTRE site
 * est refusé, et la déconnexion de l'administration est un POST (GET = page de confirmation).
 * Usage : FB_URL=https://board.example FB_EMAIL=… FB_PASSWORD=… FB_ADMIN_USER=… FB_ADMIN_PASSWORD=… node tests/e2e/csrf.js
 * (compte famille avec le module animaux ; compte administrateur sans double authentification). FB_IGNORE_TLS=1 pour un certificat auto-signé.
 */
const { chromium } = require('playwright');
const URL0 = process.env.FB_URL, EMAIL = process.env.FB_EMAIL, PASS = process.env.FB_PASSWORD, AU = process.env.FB_ADMIN_USER, AP = process.env.FB_ADMIN_PASSWORD;
if (!URL0 || !EMAIL || !PASS || !AU || !AP) { console.error('FB_URL, FB_EMAIL, FB_PASSWORD, FB_ADMIN_USER et FB_ADMIN_PASSWORD sont requis.'); process.exit(2); }
(async () => {
  const b = await chromium.launch({ args: ['--no-sandbox'] });
  let ok = 0, ko = 0; const t = (c, m) => { c ? ok++ : (ko++, console.log('✗', m)); };
  // Utilisateur : une écriture depuis la page de l'application passe
  const ctx = await b.newContext({ ignoreHTTPSErrors: !!process.env.FB_IGNORE_TLS });
  const p = await ctx.newPage();
  await p.goto(`${URL0}/login`);
  await p.fill('input[name=email]', EMAIL); await p.fill('input[name=password]', PASS);
  await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
  const same = await p.evaluate(async () => { const r = await fetch('/api/pets', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ name: 'CSRF-E2E', species: 'cat' }) }); return [r.status, (await r.text()).slice(0, 60)]; });
  t(same[0] !== 403 || !/inter-sites/.test(same[1]), 'fetch depuis la page : bloqué à tort ' + JSON.stringify(same));
  console.log('écriture depuis l\'application :', JSON.stringify(same));
  // Page d'un AUTRE site (origine différente) : même requête, même cookies
  const evil = await ctx.newPage();
  await evil.route('http://attaquant.test/**', r => r.fulfill({ status: 200, contentType: 'text/html', body: '<html><body>x</body></html>' }));
  await evil.goto('http://attaquant.test/');
  const cross = await evil.evaluate(async (u) => { try { const r = await fetch(`${u}/api/pets`, { method: 'POST', credentials: 'include', headers: { 'Content-Type': 'text/plain' }, body: JSON.stringify({ name: 'CSRF-ATTAQUE', species: 'cat' }) }); return [r.status, (await r.text()).slice(0, 80)]; } catch (e) { return ['erreur', String(e).slice(0, 80)]; } }, URL0);
  console.log('écriture depuis un autre site :', JSON.stringify(cross));
  // Le cookie SameSite=Lax ne part pas, ou le serveur refuse : dans les deux cas la ligne ne doit pas exister
  // Formulaire HTML auto-soumis depuis l'autre site
  await evil.setContent(`<form id=f method=POST action="${URL0}/logout"><input name=_csrf value=x></form><script>f.submit()</script>`).catch(() => {});
  await evil.waitForTimeout(1500);
  const home = await p.goto(`${URL0}/`); t(!/\/login/.test(p.url()), 'la session d\'alice a été fermée par un formulaire d\'un autre site');
  // Administration : déconnexion par formulaire POST
  const actx = await b.newContext({ ignoreHTTPSErrors: !!process.env.FB_IGNORE_TLS }); const a = await actx.newPage();
  await a.goto(`${URL0}/admin/login`);
  await a.fill('input[name=username]', AU); await a.fill('input[name=password]', AP);
  await Promise.all([a.waitForNavigation(), a.click('button[type=submit]')]);
  t(/\/admin/.test(a.url()) && !/login/.test(a.url()), 'connexion admin : ' + a.url());
  const g = await a.goto(`${URL0}/admin/logout`); const gtxt = await a.textContent('body');
  t(/Se déconnecter de l'administration/.test(gtxt), 'GET /admin/logout doit afficher la confirmation');
  const still = await a.goto(`${URL0}/admin`); t(!/login/.test(a.url()), 'GET /admin/logout a déconnecté (il ne doit plus)');
  await a.click('.admin-menu-pop button.danger, details.admin-menu summary').catch(() => {});
  await a.evaluate(() => document.querySelector('form[action$="/admin/logout"] button')?.click());
  await a.waitForURL(/admin\/login/, { timeout: 8000 }).catch(() => {});
  t(/admin\/login/.test(a.url()), 'POST /admin/logout depuis le menu : doit renvoyer à la connexion (' + a.url() + ')');
  console.log(`CSRF navigateur : ${ok} vérification(s) réussie(s), ${ko} échec(s)`);
  await b.close();
  process.exit(ko ? 1 : 0);
})();
