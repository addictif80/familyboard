# FamilyBoard

Espace numérique familial **web** : agenda partagé, tâches et courses, documents, budget, garde alternée et coparentalité, santé,
maison… dans un seul outil, hébergeable chez soi.

FamilyBoard est un **site responsive et une PWA** (installable sur Android et iOS depuis le navigateur). Il n'existe plus
d'application Android native : l'ancien client Kotlin est archivé dans [`archive/android/`](archive/android/README.md) et n'est plus
maintenu. Une seule application à faire évoluer, utilisable sur ordinateur, tablette et smartphone.

## Ce que fait FamilyBoard

Une quarantaine de modules, que chaque famille active ou non (Réglages > Modules, ou le choix guidé à l'inscription), rangés dans six
univers dans le menu :

| Univers | Modules |
|---|---|
| **Famille** | Calendrier, tâches et courses, repas, stock frigo, notes, mur familial, chat, messages privés, messagerie e-mail, portail de liens, albums, récap annuel, listes de cadeaux, sondages, voyages, congés |
| **Coparentalité** | Garde alternée, accès restreint de l'autre parent, journal parental, dossiers de litige |
| **Maison** | Répertoire, projets, véhicules, animaux, compteurs, suivi d'un salarié |
| **Enfants** | Bébé, scolarité, nounou, santé, traitements, fiches d'urgence, position |
| **Finances** | Budget, additions, bons plans, cartes de fidélité |
| **Documents** | Documents, garanties, courriers, coffre-fort, gestionnaire de mots de passe, démarches administratives |

S'y ajoutent un tableau de bord personnalisable, un écran mural et un mode kiosque, un accès baby-sitter limité, un assistant IA
optionnel et une recherche globale.

**Axe différenciant : la coparentalité.** Chaque foyer ne voit que ses données ; l'autre parent reçoit un accès restreint, explicite et
séparé. Le journal parental est un historique horodaté et un outil d'organisation : ce n'est pas une preuve juridique incontestable.

## Offres

La facturation est optionnelle (réglages d'administration). Activée, l'offre gratuite se limite à la liste de modules définie par
l'administrateur (`sub_free_modules`) ; Premium ouvre tout ; un essai est possible. Le paiement passe par Stripe. Désactivée, tous les
modules sont ouverts. Voir [docs/STRIPE_WEBHOOK.md](docs/STRIPE_WEBHOOK.md).

## Technologies

- **Serveur :** PHP 8.2+ sans framework (routeur maison `index.php`, `src/Core`, `src/Models`, `src/Controllers`), MariaDB/MySQL.
- **Client :** HTML rendu côté serveur, JavaScript sans framework, CSS maison ; service worker (`sw.js`) et manifeste PWA.
- **Dépendances Composer :** `minishlink/web-push`, `dompdf/dompdf`, `stripe/stripe-php`, `maxmind-db/reader`.
- **Intégrations facultatives :** Nextcloud (fichiers), annuaire LDAP, Vaultwarden, ABMailServer (messagerie), Stripe, notifications Web Push,
  Ollama (IA locale), géolocalisation d'IP hors ligne (GeoLite2). Aucune n'est requise pour démarrer.

## Installation

Résumé ; la procédure complète est dans [docs/INSTALLATION.md](docs/INSTALLATION.md).

```bash
git clone https://github.com/addictif80/familyboard.git && cd familyboard
composer install --no-dev
cp config/config.local.php.example config/config.local.php   # base de données, APP_URL, clé de chiffrement
```

Les migrations s'appliquent seules à la première requête (`php tools/migrate.php --status` pour les consulter). Servez le dossier avec
Apache (`.htaccess` fourni) et programmez la tâche planifiée :

```
* * * * * php /chemin/familyboard/cron.php >> /var/log/familyboard-cron.log 2>&1
```

Au premier lancement, connectez-vous à `/admin` avec `ADMIN_USER` / `ADMIN_PASS` (`admin` / `changeme` par défaut, changement imposé) :
**définissez `ADMIN_PASS` avant toute mise en ligne.**

## Exploitation

| Sujet | Document |
|---|---|
| Installation et mise à jour | [docs/INSTALLATION.md](docs/INSTALLATION.md) |
| Sauvegarde et restauration (base, fichiers, clé) | [docs/SAUVEGARDE.md](docs/SAUVEGARDE.md) |
| Migrations de base de données | [docs/MIGRATIONS.md](docs/MIGRATIONS.md) |
| Monétisation : modèle de coûts, essai sans carte | [docs/MONETISATION.md](docs/MONETISATION.md) |
| Webhooks sortants signés (n8n, Home Assistant…) | [docs/WEBHOOKS.md](docs/WEBHOOKS.md) |
| Politique de sécurité du contenu (CSP, nonce) et actions de l'interface (`data-on-*`) | [docs/CSP.md](docs/CSP.md) |
| Packs thématiques (modules à l'unité) | [docs/PACKS.md](docs/PACKS.md) |
| Notifications ntfy et Gotify | [docs/NOTIFICATIONS_NTFY_GOTIFY.md](docs/NOTIFICATIONS_NTFY_GOTIFY.md) |
| Intégrations (ICS, CalDAV, Nextcloud, webhooks) : état et faisabilité | [docs/INTEGRATIONS.md](docs/INTEGRATIONS.md) |
| Journal parental : chaîne d'empreintes et ses limites | [docs/JOURNAL_INTEGRITE.md](docs/JOURNAL_INTEGRITE.md) |
| RGPD : registre des traitements et AIPD (base technique) | [docs/RGPD.md](docs/RGPD.md) |
| Migration des anciennes images hors du dossier web | [docs/MIGRATION_UPLOADS.md](docs/MIGRATION_UPLOADS.md) |
| Webhook Stripe | [docs/STRIPE_WEBHOOK.md](docs/STRIPE_WEBHOOK.md) |
| Protection contre les requêtes inter-sites | [docs/CSRF.md](docs/CSRF.md) |
| Tests (unitaires, isolation entre familles, navigateur) | [docs/TESTS.md](docs/TESTS.md) |
| Contrat de réception des scans de courrier | [docs/abmailserver-scan-contract.md](docs/abmailserver-scan-contract.md) |
| Feuille de route | [docs/ROADMAP.md](docs/ROADMAP.md) |

## Sécurité et données personnelles

- Chaque requête est rattachée à la famille de la session ; un test automatique (`tests/IsolationTest.php`) vérifie qu'une famille ne lit
  ni n'écrit les données d'une autre sur plusieurs centaines d'URL.
- Mots de passe hachés, double authentification (TOTP), jetons CSRF sur les formulaires, garde anti-requêtes inter-sites sur toutes les
  écritures, secrets de configuration chiffrés au repos (`APP_ENCRYPTION_KEY`), accès aux fichiers contrôlé par route.
- Le service worker ne met jamais en cache de pages ni de données de l'espace connecté.
- Les données sont hébergées chez vous. Les informations de santé et de garde sont sensibles : voir la section RGPD de la feuille de route
  (analyse d'impact à mener avant une exploitation commerciale).
- Signaler une faille : ouvrez une alerte de sécurité privée sur le dépôt GitHub plutôt qu'une issue publique.

## Développement et tests

```bash
FB_TEST_DB_OK=1 DB_NAME=familyboard_test bash tools/run-tests.sh
```

La CI GitHub (`.github/workflows/ci.yml`) exécute la même commande sur MariaDB 10.11 et PHP 8.3. Détails dans
[docs/TESTS.md](docs/TESTS.md). Les dossiers `design/` (notes de conception) et `archive/` (ancien client Android) sont conservés
pour mémoire.

## Licence

Aucun fichier de licence n'est présent dans le dépôt : tous droits réservés tant qu'il n'en est pas ajouté un.
