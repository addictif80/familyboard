<?php
/**
 * Verrouille la stratégie de cache du service worker (sw.js) et la déconnexion par POST. Analyse statique, sans base.
 *
 * Contexte : les versions précédentes mettaient en cache les pages HTML et les réponses GET /api/ (documents, budget,
 * santé, réglages de sécurité) et ne les vidaient qu'au clic sur « Déconnexion ». Hors ligne et sans session, elles étaient
 * relues par n'importe qui utilisant le même appareil. Ce test échoue si un cache de données authentifiées réapparaît.
 * Le comportement réel dans un navigateur est vérifié par tests/e2e/logout_and_cache.js.
 *
 * Usage : php tests/ServiceWorkerTest.php
 */
$root = dirname(__DIR__);
$sw = (string)file_get_contents($root . '/sw.js');
$fail = 0; $pass = 0;
$check = function (bool $ok, string $msg) use (&$fail, &$pass) { if ($ok) { $pass++; } else { echo "✗ $msg\n"; $fail++; } };

// Retire les commentaires pour ne pas confondre explications et code.
$code = preg_replace('#/\*.*?\*/#s', '', $sw);
$code = preg_replace('#^\s*//.*$#m', '', $code);

// 1. Une seule écriture dans un cache, dans la branche des fichiers statiques (/public/)
$check(substr_count($code, '.put(') === 1, "une seule écriture de cache attendue (.put), trouvé : " . substr_count($code, '.put('));
$staticStart = strpos($code, "if (path.startsWith('/public/')) {");
$apiStart = strpos($code, "if (path.startsWith('/api/')) {");
$putPos = strpos($code, '.put(');
$check($staticStart !== false && $apiStart !== false && $putPos > $staticStart && $putPos < $apiStart, "l'écriture de cache est dans la branche /public/ (fichiers statiques) uniquement");

// 2. Jamais de lecture du cache pour une page ou l'API (caches.match seulement : statique + écran hors ligne)
$matches = [];
preg_match_all('/caches\.match\(([^)]*)\)/', $code, $matches);
foreach ($matches[1] as $arg) {
    $ok = $arg === 'e.request' || str_contains($arg, 'offline.html');
    $check($ok, "caches.match($arg) : seulement la requête statique ou offline.html");
}
$beforeApi = substr($code, $staticStart, $apiStart - $staticStart);
$check(substr_count($code, 'caches.match(e.request)') === 1 && str_contains($beforeApi, 'caches.match(e.request)'), "la lecture du cache par requête n'existe que dans la branche statique");

// 3. Plus de cache de données ; tous les caches autres que la version courante sont supprimés à l'activation
$check(!str_contains($code, 'DATA_CACHE'), 'plus de DATA_CACHE');
$check(!preg_match("/caches\.open\((?!CACHE\))/", $code), 'caches.open() ne reçoit que le cache de version (CACHE)');
$check(str_contains($code, 'keys.filter(k => k !== CACHE).map(k => caches.delete(k))'), "l'activation supprime tous les caches sauf celui de la version (purge de familyboard-data)");

// 4. Téléversements jamais mis en cache ; chemins relatifs à BASE_URL
$check(str_contains($code, "path.startsWith('/public/uploads/')") && strpos($code, "/public/uploads/") < $staticStart, 'les téléversements (/public/uploads/) ne sont pas interceptés');
$check(!preg_match("#fetch\(\s*['\"]/#", $code), 'aucun fetch() vers un chemin absolu codé en dur (BASE_URL)');
$check(str_contains($code, 'self.registration.scope'), "le préfixe d'application est déduit de la portée du service worker");

// 5. Hors ligne : écran précaché pour les pages, 503 JSON pour l'API
$check(str_contains($code, 'offline.html') && str_contains($code, "error: 'offline'"), "repli hors ligne : offline.html (pages) et 503 JSON (API)");

// 6. Déconnexion par POST + jeton CSRF
$index = (string)file_get_contents($root . '/index.php');
$check(str_contains($index, "\$router->post('/logout'"), 'route POST /logout déclarée');
$auth = (string)file_get_contents($root . '/src/Controllers/AuthController.php');
$logout = substr($auth, strpos($auth, 'public function logout'));
$logout = substr($logout, 0, strpos($logout, "\n    }\n") ?: 1500);
$check(str_contains($logout, "REQUEST_METHOD") && str_contains($logout, 'Csrf::verify()'), 'logout() exige un POST et un jeton CSRF valide');
$check(strpos($logout, 'Session::destroy()') > strpos($logout, 'Csrf::verify()'), 'la session est détruite seulement après la vérification du jeton');
$layout = (string)file_get_contents($root . '/templates/layout.php');
$check(str_contains($layout, 'id="logout-form"') && str_contains($layout, 'method="POST"'), 'le gabarit pose le formulaire #logout-form (POST + jeton)');
$app = (string)file_get_contents($root . '/public/js/app.js');
$check(str_contains($app, 'function submitLogout()') && !str_contains($app, "window.location.href = link.href"), 'app.js soumet le formulaire de déconnexion au lieu de naviguer en GET');

echo "Service worker et déconnexion : $pass vérification(s) réussie(s), $fail échec(s)\n";
exit($fail ? 1 : 0);
