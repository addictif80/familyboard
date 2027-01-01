/**
 * Test de bout en bout : la garde de module s'applique à l'API, pas seulement aux pages.
 *
 * Trois comptes sur une instance de test :
 *   - FREE    : famille en offre gratuite (aucun abonnement) ;
 *   - PREMIUM : famille Premium ;
 *   - ADO     : compte au rôle « ado » d'une famille Premium.
 * Pour chaque route d'API d'un module : FREE doit recevoir 402 hors modules gratuits ; PREMIUM jamais 402/403 ; ADO 403 sur les
 * modules réservés aux adultes. Vérifie aussi que les routes à jeton restent atteignables par un membre d'une autre famille.
 *
 * Usage :
 *   FB_URL=https://board.example FB_FREE_EMAIL=… FB_FREE_PASSWORD=… FB_PREMIUM_EMAIL=… FB_PREMIUM_PASSWORD=… \
 *   FB_ADO_EMAIL=… FB_ADO_PASSWORD=… node tests/e2e/module_gate.js
 * Facultatif : FB_FREE_MODULES (défaut « calendar,tasks,wall,chat,contacts »), NODE_TLS_REJECT_UNAUTHORIZED=0 (certificat auto-signé).
 * Les POST créent quelques lignes de test (catégorie, article de stock…) dans les familles Premium : instance de test seulement.
 */
const BASE = (process.env.FB_URL || '').replace(/\/$/, '');
const need = ['FB_URL', 'FB_FREE_EMAIL', 'FB_FREE_PASSWORD', 'FB_PREMIUM_EMAIL', 'FB_PREMIUM_PASSWORD', 'FB_ADO_EMAIL', 'FB_ADO_PASSWORD'];
if (need.some(k => !process.env[k])) { console.error('Variables requises : ' + need.join(', ')); process.exit(2); }
const FREE_MODULES = (process.env.FB_FREE_MODULES || 'calendar,tasks,wall,chat,contacts').split(',');
const ADO_RESTRICTED = ['budget', 'vault', 'admin_procedures', 'disputes', 'letters', 'employment', 'nanny', 'comm_log', 'additions', 'mail'];

let failures = 0, passes = 0;
const check = (ok, label, detail = '') => { if (ok) { passes++; } else { failures++; console.log(`✗ ${label}${detail ? ' — ' + detail : ''}`); } };

async function login(email, password) {
  const jar = {};
  const take = r => { for (const c of (r.headers.getSetCookie ? r.headers.getSetCookie() : [])) { const [kv] = c.split(';'); const i = kv.indexOf('='); jar[kv.slice(0, i)] = kv.slice(i + 1); } };
  const cookie = () => Object.entries(jar).map(([k, v]) => `${k}=${v}`).join('; ');
  let r = await fetch(BASE + '/login', { redirect: 'manual' }); take(r);
  const token = ((await r.text()).match(/name="_csrf" value="([^"]+)"/) || [])[1];
  r = await fetch(BASE + '/login', { method: 'POST', redirect: 'manual', headers: { Cookie: cookie(), 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ _csrf: token, email, password }) });
  take(r);
  if (!(r.headers.get('location') || '').match(/^(\/|https?:\/\/[^/]+\/?)$/)) throw new Error(`connexion refusée pour ${email} : ${r.status} ${r.headers.get('location')}`);
  return async (method, path, body) => {
    const x = await fetch(BASE + path, { method, redirect: 'manual', headers: { Cookie: cookie(), 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json', 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined });
    return { status: x.status, text: (await x.text()).slice(0, 200) };
  };
}

// [module, verbe, chemin, corps]
const PROBES = [
  ['budget', 'GET', '/api/budget/data'], ['budget', 'POST', '/api/budget/category', { name: 'Test garde', type: 'expense' }],
  ['documents', 'GET', '/api/documents/search?q=a'], ['warranties', 'GET', '/api/warranties/search?q=a'],
  ['family-wall', 'GET', '/api/family-wall/data'], ['location', 'GET', '/api/location/current'],
  ['comm_log', 'GET', '/api/comm-log/poll'], ['albums', 'GET', '/api/annual-recap/data'],
  ['mail', 'GET', '/api/mail/unread'], ['vault', 'GET', '/api/vault/download-all'],
  ['baby', 'GET', '/api/birth-list'], ['projects', 'GET', '/api/projects/calendar'],
  ['stock', 'POST', '/api/stock/items', { name: 'Test garde', quantity: 1 }],
  ['pets', 'POST', '/api/pets', { name: 'Test garde' }], ['vehicles', 'POST', '/api/vehicles', { name: 'Test garde' }],
  ['calendar', 'GET', '/api/calendar/events'], ['chat', 'GET', '/api/chat/poll'], ['wall', 'GET', '/api/wall/more'],
];

(async () => {
  const free = await login(process.env.FB_FREE_EMAIL, process.env.FB_FREE_PASSWORD);
  const premium = await login(process.env.FB_PREMIUM_EMAIL, process.env.FB_PREMIUM_PASSWORD);
  const ado = await login(process.env.FB_ADO_EMAIL, process.env.FB_ADO_PASSWORD);

  for (const [mod, verb, path, body] of PROBES) {
    const f = await free(verb, path, body);
    if (FREE_MODULES.includes(mod)) check(f.status !== 402 && f.status !== 403, `FREE ${verb} ${path} (module gratuit « ${mod} ») ne doit pas être refusé`, `${f.status} ${f.text}`);
    else check(f.status === 402, `FREE ${verb} ${path} (« ${mod} » hors offre gratuite) doit répondre 402`, `${f.status} ${f.text}`);

    const p = await premium(verb, path, body);
    check(p.status !== 402 && p.status !== 403, `PREMIUM ${verb} ${path} ne doit pas être refusé`, `${p.status} ${p.text}`);

    const a = await ado(verb, path, body);
    if (ADO_RESTRICTED.includes(mod)) check(a.status === 403, `ADO ${verb} ${path} (« ${mod} » réservé aux adultes) doit répondre 403`, `${a.status} ${a.text}`);
    else check(a.status !== 402 && a.status !== 403, `ADO ${verb} ${path} (« ${mod} ») ne doit pas être refusé`, `${a.status} ${a.text}`);
  }

  // Routes à jeton : un membre d'une AUTRE famille (offre gratuite) doit atteindre le contrôleur, qui répond lui-même (404 jeton inconnu), jamais 402/403
  for (const path of ['/album/zz', '/emergency/public/zz', '/share/dispute/zz', '/kiosk/zz/data', '/health-share/zz', '/calendar-feed/zz.ics']) {
    const r = await free('GET', path);
    check(r.status !== 402 && r.status !== 403 && !(r.status === 302 && /upsell/.test(r.text)), `FREE ${path} (lien public) n'est pas bloqué par la garde de module`, `${r.status}`);
  }

  console.log(`Garde de module (navigateur/HTTP) : ${passes} vérification(s) réussie(s), ${failures} échec(s)`);
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e.message); process.exit(2); });
