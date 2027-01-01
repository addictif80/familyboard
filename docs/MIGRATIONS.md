# Migrations SQL

Les scripts de `database/` sont appliqués par `App\Core\Migrator`, une seule fois chacun (suivi dans la table `_migrations`).

## Écrire une migration
- Nom **daté** : `AAAAMMJJ_description.sql` (ex. `20270115_add_invoice_notes.sql`). Un test (`tests/MigrationOrderTest.php`) refuse tout
  nouveau script sans date. Les scripts datés passent après tous les scripts historiques, dans l'ordre de leur date.
- **Rejouable** : `CREATE TABLE IF NOT EXISTS`, `ADD COLUMN IF NOT EXISTS`, `MODIFY COLUMN` avec la liste COMPLÈTE d'un `ENUM`
  (jamais seulement la valeur ajoutée : un `MODIFY` plus ancien exécuté après retire les valeurs qu'il ne connaît pas).
- Une instruction par `;`. Pas de `DELIMITER`, pas de procédure stockée.
- Une migration qui lit une table facultative (héritage) la teste d'abord : voir `add_global_smtp.sql` (instruction préparée).
- Ne jamais modifier un script déjà publié, sauf pour le rendre indépendant de l'ordre ; ajouter un nouveau script.

## Ordre
`schema.sql`, puis les scripts historiques (sans date) par ordre alphabétique, puis les scripts datés par date. Les dépendances entre
scripts sont résolues par **plusieurs passes dans la même exécution** : une base vide est entièrement migrée en une exécution (180
scripts, 1,6 s).

## En cas d'échec
Un script qui échoue encore après la dernière passe est noté **une fois** (erreur, nombre d'essais) et retenté après 1 min, 5 min,
30 min, 6 h puis 24 h, sans bruit dans le journal. Les instructions « déjà faites » (colonne, index, table ou clé étrangère existants)
sont tenues pour un succès : un script appliqué en partie ou à la main se termine tout seul. Une vraie erreur reste un échec et
déclenche une alerte critique dans `/admin`.

## Outil
```bash
php tools/migrate.php --status   # appliqués / en attente / en échec (erreur, essais, prochain essai)
php tools/migrate.php --list     # ordre d'application
php tools/migrate.php --run      # applique maintenant, sans attendre les délais
```
Code de sortie 1 s'il reste des scripts non appliqués.

## Exécution automatique
Par défaut l'application migre au premier passage après une mise à jour ; le chemin rapide (dossier inchangé et nombre de scripts
appliqués conforme) ne fait ensuite aucune requête de migration, et détecte une base restaurée plus ancienne que le code.
Pour ne migrer qu'au déploiement : `AUTO_MIGRATE=0` (variable d'environnement) ou `define('AUTO_MIGRATE', false);` dans
`config.local.php`, puis `php tools/migrate.php --run` à chaque mise à jour.
