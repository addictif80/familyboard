# Installation et mise à jour

## Prérequis

- PHP 8.2 ou plus (testé en 8.3) avec `pdo_mysql`, `mbstring`, `curl`, `dom`, `gd`, `openssl`, `zip` (`gmp` ou `bcmath` recommandées pour les notifications push). `composer install` signale toute extension manquante.
- MariaDB 10.5+ ou MySQL 8 (testé en MariaDB 10.11), jeu de caractères `utf8mb4`.
- Apache avec `mod_rewrite` et `AllowOverride All` (les règles de protection sont dans `.htaccess`). Derrière un proxy TLS
  (nginx proxy manager, Traefik…), transmettre `X-Forwarded-For`/`X-Forwarded-Proto` et déclarer le proxy dans `TRUSTED_PROXIES`.
- Composer 2.
- HTTPS obligatoire en production (cookies sécurisés, PWA, notifications push).

## Première installation

1. Créer la base : `CREATE DATABASE familyboard CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;` et un utilisateur dédié.
2. Récupérer le code puis `composer install --no-dev`.
3. `cp config/config.local.php.example config/config.local.php` et renseigner :
   - `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` ;
   - **`APP_URL`** : adresse publique (tous les liens des e-mails, invitations et retours de paiement en dépendent) ;
   - **`APP_ENCRYPTION_KEY`** : `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`. À copier hors du serveur : sans elle, les secrets
     chiffrés sont illisibles ;
   - **`ADMIN_PASS`** : mot de passe initial de `/admin` (sinon `changeme`, changement forcé à la première connexion) ;
   - `TRUSTED_PROXIES` si un proxy est devant l'application (voir `src/Core/ClientIp.php`).
4. Rendre `storage/` et `public/uploads/` inscriptibles par l'utilisateur du serveur web.
5. Les migrations s'appliquent à la première requête. Vérification : `php tools/migrate.php --status`.
6. Ajouter la tâche planifiée : `* * * * * php /chemin/familyboard/cron.php >> /var/log/familyboard-cron.log 2>&1`.
7. Ouvrir `/admin` : l'écran « Configuration » signale ce qui manque (clé, SMTP, sauvegarde, intégrations).
8. Programmer les sauvegardes : [SAUVEGARDE.md](SAUVEGARDE.md).

Réglages d'administration (e-mail SMTP, Stripe, Web Push, Nextcloud, LDAP, ABMailServer, IA…) : tout se configure dans `/admin`,
sans modifier de fichier.

## Mise à jour

1. Sauvegarder (`scripts/backup.sh`).
2. `git pull` puis `composer install --no-dev`.
3. Les migrations s'appliquent seules ; `php tools/migrate.php --status` doit afficher 0 échec.
4. Retour arrière : restaurer la sauvegarde ([SAUVEGARDE.md](SAUVEGARDE.md)) et revenir au commit précédent. Les migrations ajoutent des
   colonnes ou tables sans supprimer de données ; seul le chiffrement des secrets (`tools/encrypt-secrets.php`) rend un retour vers une
   très ancienne version impossible.

## PWA

L'installation se fait depuis le navigateur (Android : « Installer l'application » ; iOS : Partager > Sur l'écran d'accueil, notifications
push à partir d'iOS 16.4). Hors ligne, seul un écran d'information s'affiche : aucune donnée familiale n'est conservée dans le cache.
