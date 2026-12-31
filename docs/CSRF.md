# Protection contre les requêtes inter-sites (CSRF)

`App\Core\CrossSiteGuard` est appelée par le routeur avant toute route : une écriture (POST, PUT, PATCH, DELETE) émise par un **autre
site** reçoit un 403 « Requête inter-sites refusée ».

| En-tête reçu | Décision |
|---|---|
| `Sec-Fetch-Site: same-origin` ou `none` | acceptée |
| `Sec-Fetch-Site: same-site` (autre sous-domaine) ou `cross-site` | **refusée** |
| pas de `Sec-Fetch-Site`, `Origin` ou `Referer` d'un autre hôte, ou `Origin: null` | **refusée** |
| aucun de ces en-têtes (webhook Stripe, scan de courrier, cron, outil en ligne de commande) | acceptée : pas un scénario de navigateur |

- Aucun formulaire ni appel JavaScript à modifier : le navigateur ajoute ces en-têtes lui-même, un site tiers ne peut pas les falsifier.
- S'ajoute au cookie `SameSite=Lax` et au jeton `_csrf` des formulaires classiques (connexion, déconnexion, administration), sans les remplacer.
- Les webhooks n'ont pas d'exception à maintenir : ils n'envoient pas ces en-têtes.
- Pour les navigateurs sans `Sec-Fetch-Site` (avant Safari 16.4), la comparaison se fait sur l'hôte de `Origin` : définir `APP_URL`
  (voir `config/config.local.php.example`) pour que l'hôte attendu soit celui de l'application même derrière un proxy qui réécrit `Host`.
- `/logout` et `/admin/logout` : POST avec jeton ; en GET, page de confirmation.
- Tests : `tests/CrossSiteGuardTest.php` (40 vérifications), section CSRF de `tests/IsolationTest.php` (requêtes réelles), et
  `tests/e2e/csrf.js` (navigateur : écriture depuis l'application acceptée, formulaire d'un autre site refusé, déconnexion admin).
- Limite : un site « même origine » compromis (XSS) n'est pas arrêté par cette garde ; c'est le rôle de la CSP et de l'échappement.
