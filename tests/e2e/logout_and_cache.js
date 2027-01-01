/**
 * Test de bout en bout (navigateur) : cache hors ligne et déconnexion.
 *
 * Vérifie, avec un vrai Chromium (Playwright) :
 *   1. aucune page ni réponse d'API n'est écrite dans le Cache Storage ;
 *   2. hors ligne et SANS session, on ne relit aucune donnée (écran « hors ligne » / 503 JSON) ;
 *   3. un ancien cache « familyboard-data » (versions précédentes du service worker) est supprimé à l'activation ;
 *   4. GET /logout ne déconnecte pas, un POST sans jeton non plus, le lien « Déconnexion » déconnecte (POST + CSRF).
 *
 * Usage (instance de test, compte existant) :
 *   FB_URL=https://board.example FB_EMAIL=alice@example.test FB_PASSWORD='…' node tests/e2e/logout_and_cache.js
 * Variables facultatives : FB_IGNORE_TLS=1 (certificat auto-signé), FB_NO_PROXY=1 (ignorer le proxy du système).
 * Prérequis : npm i playwright (ou Playwright déjà installé). Code de sortie non nul en cas d'échec.
 */
const { chromium } = require('playwright');

const BASE = (process.env.FB_URL || '').replace(/\/$/, '');
const EMAIL = process.env.FB_EMAIL;
const PASSWORD = process.env.FB_PASSWORD;
if (!BASE || !EMAIL || !PASSWORD) {
  console.error('FB_URL, FB_EMAIL et FB_PASSWORD sont requis.');
  process.exit(2);
}

let failures = 0, passes = 0;
const check = (ok, label, detail = '') => { if (ok) { passes++; } else { failures++; console.log(`✗ ${label}${detail ? ' — ' + detail : ''}`); } };

(async () => {
  const args = [];
  if (process.env.FB_IGNORE_TLS) args.push('--ignore-certificate-errors');
  if (process.env.FB_NO_PROXY) args.push('--no-proxy-server');
  const browser = await chromium.launch({ args });
  const ctx = await browser.newContext({ ignoreHTTPSErrors: !!process.env.FB_IGNORE_TLS, serviceWorkers: 'allow' });
  const page = await ctx.newPage();

  async function login() {
    await page.goto(BASE + '/login');
    await page.fill('input[name=email]', EMAIL);
    await page.fill('input[name=password]', PASSWORD);
    await Promise.all([page.waitForNavigation().catch(() => {}), page.click('form button[type=submit]')]);
  }
  const cacheKeys = () => page.evaluate(async () => {
    const out = {};
    for (const k of await caches.keys()) out[k] = (await (await caches.open(k)).keys()).map(r => new URL(r.url).pathname + new URL(r.url).search);
    return out;
  });
  const isLoggedIn = async () => {
    const r = await page.goto(BASE + '/settings/profil', { waitUntil: 'domcontentloaded' });
    return !/\/login/.test(page.url()) && r && r.status() === 200;
  };

  // ── 1. Aucun cache de données authentifiées ──
  await login();
  await page.waitForTimeout(1500);
  for (const p of ['/', '/calendar', '/documents', '/settings/profil', '/settings/securite', '/api/notifications?filter=unread&limit=15', '/api/calendar/events']) {
    await page.goto(BASE + p, { waitUntil: 'networkidle' }).catch(() => {});
  }
  await page.waitForTimeout(1000);
  const keys = await cacheKeys();
  const entries = Object.values(keys).flat();
  const sensitive = entries.filter(u => !/\/public\//.test(u));
  check(sensitive.length === 0, 'aucune page ni réponse API dans le Cache Storage', sensitive.slice(0, 5).join(' '));
  check(!('familyboard-data' in keys), "pas de cache « familyboard-data »");
  check(entries.some(u => /\/public\//.test(u)), 'les fichiers statiques restent en cache (le service worker est actif)');

  // ── 2. Hors ligne, sans session : aucune donnée ──
  await ctx.clearCookies();
  await ctx.setOffline(true);
  const r = await page.goto(BASE + '/documents', { waitUntil: 'domcontentloaded' }).catch(() => null);
  const text = r ? await page.evaluate(() => document.body.innerText.replace(/\s+/g, ' ').slice(0, 300)) : '';
  check(/hors ligne|hors connexion/i.test(text), "page hors ligne : écran « hors ligne » et non la page mise en cache", text.slice(0, 120));
  check(!/Documents|Famille/.test(text.replace(/FamilyBoard/g, '')), 'aucun contenu de compte affiché hors ligne');
  const api = await page.evaluate(async () => { try { const x = await fetch('/api/documents/search?q=a'); return { s: x.status, t: (await x.text()).slice(0, 120) }; } catch (e) { return { s: 0, t: String(e) }; } });
  check(api.s === 503 && /offline/.test(api.t), 'API hors ligne : 503 JSON explicite, sans donnée', JSON.stringify(api));
  await ctx.setOffline(false);

  // ── 3. Purge de l'ancien cache à l'activation ──
  await page.goto(BASE + '/login', { waitUntil: 'networkidle' });
  await page.evaluate(async () => {
    for (const r of await navigator.serviceWorker.getRegistrations()) await r.unregister();
    const c = await caches.open('familyboard-data'); await c.put('/documents', new Response('ANCIENNES DONNEES'));
  });
  await page.reload({ waitUntil: 'networkidle' });
  await page.waitForTimeout(2500);
  const after = await cacheKeys();
  check(!('familyboard-data' in after), "l'ancien cache « familyboard-data » est supprimé à l'activation du nouveau service worker", Object.keys(after).join(','));

  // ── 4. Déconnexion ──
  await login();
  check(await isLoggedIn(), 'connecté avant les essais de déconnexion');
  await page.goto(BASE + '/logout', { waitUntil: 'domcontentloaded' });
  const confirmText = await page.evaluate(() => document.body.innerText.replace(/\s+/g, ' '));
  check(/Se déconnecter \?/.test(confirmText), 'GET /logout affiche une page de confirmation');
  check(await isLoggedIn(), 'GET /logout ne déconnecte PAS');
  const noToken = await page.evaluate(async b => { const x = await fetch(b + '/logout', { method: 'POST', body: new URLSearchParams({}), redirect: 'manual' }); return x.status + ' ' + x.type; }, BASE);
  check(await isLoggedIn(), 'POST /logout sans jeton CSRF ne déconnecte PAS', noToken);
  await page.goto(BASE + '/', { waitUntil: 'networkidle' });
  const link = await page.$('a[href$="/logout"]');
  check(!!link, 'le lien « Déconnexion » est présent');
  if (link) {
    await page.evaluate(() => { const a = document.querySelector('a[href$="/logout"]'); a.click(); });
    await page.waitForURL(/\/login/, { timeout: 15000 }).catch(() => {});
    check(/\/login/.test(page.url()), 'le lien « Déconnexion » déconnecte (POST + jeton)', page.url());
    check(!(await isLoggedIn()), 'session fermée après déconnexion');
  }

  await browser.close();
  console.log(`Cache et déconnexion (navigateur) : ${passes} vérification(s) réussie(s), ${failures} échec(s)`);
  process.exit(failures ? 1 : 0);
})();
