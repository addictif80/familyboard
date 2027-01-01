# Ancien client Android — archivé

FamilyBoard est une **application web** (site responsive + PWA installable sur Android et iOS). Le client Android natif
(Kotlin / Jetpack Compose) et la tentative d'enveloppe TWA ne sont plus développés ni maintenus.

Ce dossier conserve leur code et leurs deux workflows GitHub Actions **à titre d'archive uniquement** :
- les workflows ne sont plus dans `.github/workflows/`, donc ne s'exécutent plus (ils échouaient : `gradle/wrapper` absent,
  fichiers et secrets TWA inexistants) ;
- rien dans l'application PHP n'en dépend (vérifié par recherche dans `src/`, `templates/`, `public/js/`, `index.php`) ;
- le serveur web refuse d'ailleurs de servir ce dossier (`.htaccess`, testé par `tests/HtaccessRulesTest.php`).

Pour restaurer l'ancien comportement : `git revert` du commit d'archivage. Ne rien reprendre ici sans décision explicite.
