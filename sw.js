// FamilyBoard Service Worker
//
// Stratégie de cache (voir docs/SAUVEGARDE.md pour les sauvegardes, rien à voir) :
//   - FICHIERS STATIQUES (/public/ : CSS, JS, icônes, polices) : cache-first, vidés à chaque nouvelle version.
//   - PAGES ET RÉPONSES D'API : JAMAIS mises en cache. Elles contiennent des données familiales, financières ou médicales
//     liées à un compte ; un cache du navigateur n'a pas de notion de session, donc il les resservait hors ligne à
//     n'importe qui utilisant le même appareil après une expiration de session, une déconnexion à distance ou un
//     changement d'utilisateur (constaté : /documents et le JSON des documents relus hors ligne, sans session).
//   - HORS LIGNE : écran « hors ligne » précaché pour les pages, réponse JSON 503 explicite pour l'API. Aucune donnée
//     personnelle n'est jamais écrite dans le cache.
// Si un mode hors ligne limité devient nécessaire (ex. agenda du jour), il devra être décidé module par module, avec des
// données non sensibles et un cache propre à l'utilisateur, vidé dès qu'une réponse 401 ou une redirection vers /login
// est observée (voir tests/ServiceWorkerTest.php qui verrouille ce comportement).

const VERSION = new URL(location.href).searchParams.get('v') || 'dev';
const CACHE   = `familyboard-${VERSION}`;
// Préfixe de l'application (BASE_URL) déduit de la portée d'enregistrement : '' à la racine, '/familyboard' en sous-dossier.
const BASE    = new URL(self.registration.scope).pathname.replace(/\/$/, '');

self.addEventListener('install', e => {
    // skipWaiting unconditionally — cache pre-population is best-effort only
    self.skipWaiting();
    e.waitUntil(
        caches.open(CACHE).then(c => c.addAll([
            new URL(`${BASE}/public/css/app.css?v=${VERSION}`, location).href,
            new URL(`${BASE}/public/css/fonts.css?v=${VERSION}`, location).href,
            new URL(`${BASE}/public/fonts/inter-latin-var.woff2`, location).href,
            new URL(`${BASE}/public/js/actions-allowed.js?v=${VERSION}`, location).href,
            new URL(`${BASE}/public/js/actions.js?v=${VERSION}`, location).href,
            new URL(`${BASE}/public/js/app.js?v=${VERSION}`,  location).href,
            new URL(`${BASE}/public/offline.html`, location).href,
        ])).catch(() => { /* ignore cache errors, SW must activate regardless */ })
    );
});

self.addEventListener('activate', e => {
    // Supprime TOUS les caches autres que celui de cette version — y compris « familyboard-data », où les versions
    // précédentes de ce service worker gardaient des pages et des réponses d'API : la purge a lieu une fois chez chaque
    // utilisateur dès l'activation de cette version.
    e.waitUntil(
        caches.keys()
            .then(keys => Promise.all(keys.filter(k => k !== CACHE).map(k => caches.delete(k))))
            .then(() => self.clients.claim())
    );
});

// Réponse JSON synthétique quand le réseau est indisponible. On ne renvoie JAMAIS `undefined` depuis respondWith :
// le navigateur traduirait cela en erreur réseau opaque (« Load failed » sur Safari).
function jsonResponse(body, status) {
    return new Response(JSON.stringify(body), {
        status: status || 200,
        headers: { 'Content-Type': 'application/json; charset=utf-8', 'Cache-Control': 'no-store' },
    });
}

self.addEventListener('fetch', e => {
    const url = new URL(e.request.url);

    // Jamais les requêtes non-GET (les POST ne marchent pas hors-ligne, pas de file d'attente).
    if (e.request.method !== 'GET') return;

    // On n'intercepte que les ressources de l'application : le cross-origin (polices Google, Nominatim, tuiles
    // OpenStreetMap, iframes…) reste un fetch réseau direct, sans mise en cache ni repli.
    if (url.origin !== location.origin) return;

    const path = url.pathname.startsWith(BASE) ? url.pathname.slice(BASE.length) : url.pathname;

    // Téléversements d'utilisateurs (anciens chemins publics : avatars, photos) : jamais en cache.
    if (path.startsWith('/public/uploads/')) return;

    // Fichiers statiques de l'application : cache-first, puis réseau, puis 504 réel (jamais undefined).
    if (path.startsWith('/public/')) {
        e.respondWith(
            caches.match(e.request)
                .then(cached => {
                    if (cached) return cached;
                    return fetch(e.request).then(resp => {
                        if (resp && resp.ok) {
                            const clone = resp.clone();
                            caches.open(CACHE).then(c => c.put(e.request, clone)).catch(() => {});
                        }
                        return resp;
                    });
                })
                .catch(() => new Response('', { status: 504, statusText: 'Offline' }))
        );
        return;
    }

    // API : réseau seul. Hors ligne, une vraie réponse 503 JSON : le client affiche un message clair.
    if (path.startsWith('/api/')) {
        e.respondWith(
            fetch(e.request).catch(() => jsonResponse(
                { error: 'offline', message: 'Hors ligne — données indisponibles.' },
                503
            ))
        );
        return;
    }

    // Pages : réseau seul. Hors ligne, l'écran « hors ligne » précaché (jamais une page déjà visitée : elle contiendrait
    // les données d'un compte), sinon une page minimale.
    const accept = e.request.headers.get('accept') || '';
    if (e.request.mode === 'navigate' || accept.includes('text/html')) {
        e.respondWith(
            fetch(e.request).catch(async () => {
                const offline = await caches.match(`${BASE}/public/offline.html`);
                if (offline) return offline;
                return new Response(
                    '<!doctype html><meta charset="utf-8"><title>Hors ligne</title>' +
                    '<h1>Vous êtes hors ligne</h1><p>Reconnectez-vous à Internet puis réessayez.</p>',
                    { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' } }
                );
            })
        );
    }
});

// Web Push notifications
self.addEventListener('push', e => {
    let data = {};
    try { data = e.data ? e.data.json() : {}; } catch { data = { title: 'FamilyBoard', body: e.data ? e.data.text() : '' }; }

    const title = data.title || 'FamilyBoard';
    const options = {
        body: data.body || '',
        icon: `${BASE}/public/icons/icon-192.png`,
        badge: `${BASE}/public/icons/icon-192.png`,
        data: { url: data.url || `${BASE}/` },
    };
    // Badge natif sur l'icône de l'app (Badging API) — seul endroit qui tourne encore quand
    // l'app n'est pas ouverte, donc le seul moyen fiable de le tenir à jour en arrière-plan.
    // 'unread' vient de Push::sendToUser(), déjà compté après l'insertion de cette notification.
    const badgeCount = Promise.resolve()
        .then(() => {
            if (!('setAppBadge' in self)) return;
            return data.unread ? self.setAppBadge(data.unread) : self.clearAppBadge();
        })
        .catch(() => {});
    e.waitUntil(Promise.all([self.registration.showNotification(title, options), badgeCount]));
});

// Chrome fait parfois tourner/invalider l'abonnement push en silence (rotation interne, nettoyage
// système...), y compris quand l'app n'est pas ouverte. Sans ce handler, l'ancien endpoint devient
// mort côté serveur et l'utilisateur arrête de recevoir des notifications jusqu'à sa prochaine
// visite — où public/js/app.js::initPushSubscription() ne fait que RE-ENVOYER l'abonnement
// existant, sans jamais en recréer un nouveau. Ici, on se réabonne nous-mêmes avec la même clé
// serveur et on prévient FamilyBoard, sans attendre que quelqu'un rouvre l'app.
self.addEventListener('pushsubscriptionchange', e => {
    const applicationServerKey = e.oldSubscription && e.oldSubscription.options
        ? e.oldSubscription.options.applicationServerKey
        : null;
    if (!applicationServerKey) return;

    e.waitUntil(
        self.registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey })
            .then(newSub => fetch(`${BASE}/api/push/subscribe`, {
                method: 'POST',
                // X-Requested-With est ce qui fait passer cette requête pour de l'AJAX côté
                // serveur (voir BaseController::isAjax()) et donc dispense du jeton CSRF — sans
                // lui, le serveur répond success:false et rien n'est corrigé silencieusement.
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                body: JSON.stringify(Object.assign(newSub.toJSON(), {
                    contentEncoding: ((typeof PushManager !== 'undefined' && PushManager.supportedContentEncodings) || ['aes128gcm']).includes('aes128gcm') ? 'aes128gcm' : 'aesgcm',
                })),
            }).then(() => {
                if (e.oldSubscription) {
                    return fetch(`${BASE}/api/push/unsubscribe`, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                        body: JSON.stringify({ endpoint: e.oldSubscription.endpoint }),
                    });
                }
            }))
            .catch(() => { /* retentera au prochain déclenchement ou à la prochaine visite */ })
    );
});

self.addEventListener('notificationclick', e => {
    e.notification.close();
    const url = e.notification.data && e.notification.data.url ? e.notification.data.url : `${BASE}/`;
    e.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then(clientList => {
            for (const client of clientList) {
                if (client.url.includes(url) && 'focus' in client) return client.focus();
            }
            if (clients.openWindow) return clients.openWindow(url);
        })
    );
});

