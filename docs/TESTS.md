# Tests et intégration continue

## Tout lancer
```bash
mariadb -e "CREATE DATABASE familyboard_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
FB_TEST_DB_OK=1 DB_HOST=127.0.0.1 DB_NAME=familyboard_test DB_USER=… DB_PASS=… tools/run-tests.sh
```
- La base doit être **jetable** et son nom contenir « test » : les tests créent et suppriment des familles, des utilisateurs et des
  réglages, et l'essai de sauvegarde crée une seconde base temporaire (l'utilisateur doit pouvoir créer des bases).
- Le script applique les migrations (`tools/migrate.php --run`), crée un certificat jetable pour le faux abmailserver, vérifie la
  syntaxe PHP et JS, puis lance chaque `tests/*Test.php`. Code de sortie 1 au moindre échec.
- Un test seul : `DB_NAME=familyboard_test php tests/MigratorTest.php`.
- Sans base accessible, les tests et les outils en ligne de commande s'arrêtent avec le code 2 (avant, ils sortaient avec 0 et
  paraissaient réussis).

## Intégration continue
`.github/workflows/ci.yml` lance la même commande à chaque push et chaque pull request, sur une base MariaDB 10.11 vide : c'est aussi
la preuve qu'une **installation neuve** converge (180 migrations, 0 échec). Aucun secret requis.

## Ce qui n'est pas couvert
- `tests/e2e/*.js` (navigateur, Playwright) : exigent une instance en marche avec comptes de test (variables `FB_URL`, `FB_EMAIL`,
  `FB_PASSWORD`, voir l'en-tête de chaque fichier). Parcours couverts : déconnexion et cache, garde des modules gratuit/Premium.
- Stripe réel, notifications push sur iPhone, envoi vers de vrais serveurs de messagerie, IA : à vérifier à la main.
- Pas de mesure de couverture. Les tests de droits entre familles (`CoparentScopingTest`, `ModuleGateTest`) couvrent des cas précis ;
  un test automatique sur **toutes** les routes à identifiant reste à écrire (roadmap P0-5).

## Écrire un test
Un fichier `tests/NomTest.php`, sans framework : assertions directes, une ligne par échec, code de sortie non nul s'il y en a. Il
nettoie ce qu'il crée. S'il a besoin d'une base, il refuse de tourner si elle n'est pas jetable (voir `MailScanIngestTest`).
