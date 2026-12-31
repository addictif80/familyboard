# Politique de sécurité du contenu (CSP)

Code : `src/Core/Csp.php` (politique et nonce), appliquée à toutes les réponses par `index.php`. Tests : `tests/CspTest.php`, exploration navigateur `tests/e2e/csp_crawl.js`.

## Ce qui est en place

| Directive | Valeur | Effet |
|---|---|---|
| `script-src` | `'self'` + nonce aléatoire par requête | Un bloc `<script>` injecté (faille XSS) **ne s'exécute pas** : il n'a pas le nonce. Plus de `'unsafe-inline'` ni de `'unsafe-eval'`. |
| `script-src-attr` | `'unsafe-inline'` | **Reliquat** : les gestionnaires en ligne (`onclick="…"`) restent permis. |
| `style-src` | `'self' 'unsafe-inline'` | Environ 1 300 attributs `style="…"` ; risque bien plus faible que le script. |
| `object-src`, `base-uri`, `form-action`, `frame-ancestors` | `'none'` / `'self'` | Pas de plug-ins, pas de détournement de `<base>` ni de formulaire vers un autre site, pas d'intégration par un tiers. |
| `connect-src`, `frame-src` | `'self'` + météo (open-meteo) et cartes (OpenStreetMap/Nominatim) | Seuls domaines externes autorisés ; aucun script tiers. |

Chaque `<script>` en ligne des gabarits s'écrit `<script nonce="<?= \App\Core\Csp::nonce() ?>">`. `CspTest` échoue si un gabarit ou `src/` en contient un sans nonce. La page de transfert vers la messagerie (`MailController`) porte aussi le nonce.

## Vérifications faites

- 113 pages de l'application explorées dans un navigateur, connecté : **0 violation de CSP**, aucune nouvelle erreur JavaScript.
- Script injecté sans nonce : **bloqué** (message `Executing inline script violates the following Content Security Policy directive`).
- En-tête réel envoyé par le serveur, nonce différent à chaque requête et identique entre l'en-tête et les balises.

## Reliquat connu : les gestionnaires en ligne

Une balise injectée avec un attribut (`<img src=x onerror="…">`) s'exécuterait encore. Il y a environ **870 gestionnaires** : ~780 dans les gabarits, ~80 dans des chaînes de `public/js/*.js`, dont une grande partie avec des valeurs interpolées (`onclick="ouvrir(<?= $id ?>)"`).

Ce que j'ai écarté, et pourquoi :

- **Interpréter les attributs à l'exécution** (délégation d'événements qui lit `onclick` et l'exécute) : sans `eval`, cela revient à réécrire un interpréteur JavaScript, et surtout il exécuterait aussi les attributs injectés par un attaquant. Il ne protège donc de rien.
- **Transformer la sortie HTML côté serveur** : même défaut, la transformation s'appliquerait aussi au code injecté.

La seule voie qui ferme réellement le reliquat est de supprimer les gestionnaires **des sources**, un module à la fois : `data-action="nom"` avec les paramètres en `data-*`, un registre explicite de fonctions autorisées dans `public/js`, puis retrait de `script-src-attr`. Chantier estimé à 4–6 jours, avec un risque de régression sur chaque bouton ; il devrait se faire page par page avec les tests de navigateur, et seulement si une faille XSS réelle motive ce coût.

La défense principale reste l'échappement des sorties (`htmlspecialchars`) : la CSP est une seconde ligne.

## Compatibilité

`script-src-attr` est reconnu par Chrome/Edge 75+, Firefox 105+, Safari 15.4+. Un navigateur plus ancien appliquerait `script-src` aux gestionnaires en ligne et les bloquerait (boutons inertes) ; ces versions ne sont plus supportées par leurs éditeurs.

## Retour arrière

Remettre `'unsafe-inline'` dans `script-src` de `Csp::policy()` rétablit l'ancien comportement sans toucher aux gabarits (les nonces sont alors ignorés).
