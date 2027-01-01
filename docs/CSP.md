# Politique de sécurité du contenu (CSP) et actions de l'interface

Code : `src/Core/Csp.php` (politique et nonce, appliquée à toutes les réponses par `index.php`), `public/js/actions.js` (actions déclaratives), `public/js/actions-allowed.js` (liste blanche générée), `src/Core/ActionsAllowed.php` + `tools/gen-actions-allowed.php` (générateur).
Tests : `tests/CspTest.php`, `tests/InlineHandlersTest.php`, `tests/DomIdsTest.php` ; navigateur : `tests/e2e/csp_crawl.js`, `tests/e2e/actions_ui.js`.

## Ce qui est en place

| Directive | Valeur | Effet |
|---|---|---|
| `script-src` | `'self'` + nonce aléatoire par requête | Un bloc `<script>` injecté (faille XSS) **ne s'exécute pas** : il n'a pas le nonce. Ni `'unsafe-inline'` ni `'unsafe-eval'`. |
| `script-src-attr` | `'none'` | **Aucun gestionnaire en ligne** (`onclick="…"`, `onerror="…"`) ne s'exécute : un attribut injecté ne lance plus de code. |
| `style-src` | `'self' 'unsafe-inline'` | Environ 1 300 attributs `style="…"` ; risque bien plus faible que le script. |
| `object-src`, `base-uri`, `form-action`, `frame-ancestors` | `'none'` / `'self'` | Pas de plug-ins, pas de détournement de `<base>` ni de formulaire vers un autre site, pas d'intégration par un tiers. |
| `connect-src`, `frame-src` | `'self'` + météo (open-meteo) et cartes (OpenStreetMap/Nominatim) | Seuls domaines externes autorisés ; aucun script tiers. |

Chaque `<script>` en ligne des gabarits s'écrit `<script nonce="<?= \App\Core\Csp::nonce() ?>">` (`CspTest` échoue sinon).

## Les actions de l'interface : `data-on-click` à la place de `onclick`

Les 866 gestionnaires en ligne ont été remplacés, module par module (un commit par module), par des attributs lus par `public/js/actions.js` :

```html
<button data-on-click="openNewTaskModal()">Nouvelle tâche</button>
<select data-on-change="budgetSelectAccount(this)" data-month="2027-03">…</select>
<form data-on-submit="" data-confirm="Supprimer cette annonce ?">…</form>
<input data-on-keydown="bwClearFilter(this)" data-key="Escape">
<div data-on-click="" data-stop>…</div>   <!-- n'exécute rien, mais empêche l'action du parent -->
```

**`actions.js` n'exécute aucun JavaScript.** Il lit l'attribut comme un appel de fonction, vérifie la grammaire, puis appelle la fonction **seulement si elle figure dans `actions-allowed.js`** :

- Grammaire : `fonction(arg, …)` ou `objet.méthode(arg, …)`, plusieurs appels séparés par `;`, `return` pour un appel unique. Arguments : nombres, chaînes, `true/false/null`, `this`, `event`, `this.value`, `this.checked`, `this.dataset.x`, `this.closest('.x')`, `document.getElementById('x')`, `JSON.parse(…)` et littéraux JSON `{…}` / `[…]` (données pures).
- Refusés : `eval`, `function`, flèches, modèles `` `…` ``, affectations, `constructor`, `__proto__`, `document.cookie`, `window`, `location`, index non numériques…
- Modificateurs : `data-stop` (arrête la propagation), `data-prevent`, `data-key="Enter"` (touche requise), `data-no-shift`, `data-confirm="question"` (boîte native ; refus = rien n'est exécuté, formulaire non envoyé), `data-href="/chemin"` (navigation relative).
- Aides génériques `fb.*` (`fb.click('id')`, `fb.display('id','none')`, `fb.displayIf(…)`, `fb.toggleClass(…)`, `fb.submitForm(this)`, `fb.submitById('id')`, `fb.copyText('id')`, `fb.goto('/x')`…) : toujours permises.
- Évènements pris en charge : uniquement ceux qui supposent un geste (`click`, `change`, `input`, `submit`, `keydown`, `drag*`, `blur`…). Ni `error`, `load` ni `focus` : un attribut injecté ne peut jamais se déclencher seul.

### Ajouter un bouton

1. Écrire `data-on-click="maFonction('x')"` (la fonction doit être globale : `function maFonction` ou `var X = {…}` ; **pas de `const`/`let` de premier niveau**, invisibles depuis `window` — `InlineHandlersTest` le vérifie).
2. `php tools/gen-actions-allowed.php` met à jour `public/js/actions-allowed.js` (à committer). `InlineHandlersTest` échoue si le fichier n'est pas à jour.
3. Un attribut construit entièrement à l'exécution (`data-on-click="${action}"`) n'est pas lisible par le générateur : déclarer la fonction avec un commentaire `fb-action: nomDeFonction`.
4. Les boutons des assistants de saisie (`Ui::wizardStart(…, 'saveX()')`), des onglets (`Ui::tabs`) et des puces (`Ui::chips`) sont repérés automatiquement.

## Ce qui reste possible à un attaquant qui injecterait du HTML

Les trois « reliquats » d'avant sont réduits :

- `<script>` injecté, `onerror="…"`, `onclick="…"`, `javascript:` : **bloqués** (testé dans un navigateur : `tests/e2e/actions_ui.js`).
- `data-on-click="uneFonctionDeLaListe(…)"` injecté : **fonctionne**, sur un clic de la personne (l'élément injecté peut couvrir la page), avec des arguments littéraux. L'attaquant ne peut choisir que parmi les ~600 fonctions que l'interface appelle déjà depuis ses boutons (jamais `fetch`, `eval`, `setTimeout`… : un test l'interdit), sur une page où elles existent. C'est un niveau bien inférieur à l'exécution de code arbitraire, **pas** une garantie. La défense principale reste l'échappement des sorties (`htmlspecialchars`) ; la CSP est une seconde ligne.

## Vérifications faites

- 113 pages de l'application (connecté) et 62 pages d'administration explorées dans un navigateur : **0 violation de CSP**, 0 erreur `[actions]`, 0 erreur JavaScript, avec `script-src-attr 'none'` actif. Environ 1 400 actions non destructrices déclenchées.
- Scénarios : ouverture/fermeture de fenêtres, onglets, touche Entrée, confirmation (refus / accord), propagation, navigation, calendrier (création, modification, suppression), contacts, traitements, garde.
- Attributs injectés (code arbitraire, `onerror`, `data-on-error`) : refusés ou bloqués.

## Limites

- Les pages nécessitant des données particulières ou un état précis ne sont explorées que si l'instance d'essai les affiche ; le balayage couvre surtout les pages sans identifiant dans l'adresse.
- Le balayage ne déclenche pas les actions destructrices (suppression, envoi, enregistrement) : leur branchement est vérifié par l'analyse statique (`InlineHandlersTest`) et par l'audit d'attributs, pas par exécution.
- `public/offline.html` (page de repli hors ligne, fichier statique servi sans en-tête CSP par PHP) garde un `onclick="location.reload()"` : il n'est pas concerné par la politique de l'application.
- `style-src` garde `'unsafe-inline'`.

## Compatibilité

`script-src-attr` est reconnu par Chrome/Edge 75+, Firefox 105+, Safari 15.4+. Comme il n'y a plus de gestionnaire en ligne, un navigateur plus ancien n'est pas pénalisé. `actions.js` n'utilise que `addEventListener`, `closest` et `dataset`.

## Retour arrière

- Politique : remettre `'unsafe-inline'` à la place de `'none'` dans `script-src-attr` de `Csp::policy()`. Les `data-on-*` continuent de fonctionner (ils ne dépendent pas de la politique).
- Conversion : chaque module a son commit (`Gestionnaires en ligne → data-on-* : <module>`) ; `git revert` le rétablit.

## Effet de bord utile : des régressions trouvées au passage

Le balayage d'actions a révélé des fonctions cassées depuis l'assistant de saisie du 23/12, sans rapport avec la CSP, corrigées dans le même lot :

- **Calendrier** : « + Événement » échouait (`#event-delete-btn` supprimé du gabarit) ; et plus aucun bouton ne supprimait un événement.
- **Garde** : même défaut pour les exceptions (`#custody-event-delete-btn`).
- **Traitements** : « Ajouter un traitement » échouait (`#treatment-modal-title` renommé).
- **Albums, liens, documents, garanties, liens de coparentalité** : l'enregistrement échouait après validation (bouton d'envoi sans identifiant).
- **Administration** : les confirmations de suppression (annonces, liens, témoignages, mises en avant, envoi URSSAF) appelaient `confirmSubmit`, fonction absente de l'administration : aucune confirmation n'était demandée.

`tests/DomIdsTest.php` relit maintenant les sources : un élément disparu d'un gabarit alors que le script le déréférence fait échouer la suite.
