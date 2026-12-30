# Sauvegarde et restauration de FamilyBoard

Trois scripts, aucun service à installer :

| Script | Rôle |
|---|---|
| `scripts/backup.sh` | Sauvegarde complète chiffrée, relecture, rotation, copie hors site, état pour `/admin` |
| `scripts/restore.sh` | Restauration **sans rien écraser par défaut** (nouvelle base, dossier de travail) |
| `scripts/restore-drill.sh` | Exercice mensuel : restaure dans une base jetable et vérifie que tout est réellement utilisable |

Pourquoi un exercice : une sauvegarde qu'on n'a jamais restaurée n'est qu'une espérance. L'exercice prouve, chaque mois, que
l'archive se déchiffre, que les tables et leurs nombres de lignes sont là, et que les secrets chiffrés se déchiffrent avec la
clé sauvegardée.

## 1. Ce qui est sauvegardé

| Élément | Contenu | Obligatoire |
|---|---|---|
| Base FamilyBoard | dump cohérent (`--single-transaction`), nombre de lignes par table | oui |
| Fichiers locaux | `storage/` et `public/uploads/` | oui |
| Configuration | `config/config.local.php` (mots de passe, clé) | oui |
| **Clé de chiffrement applicative** | `app_key.json` : APP_ENCRYPTION_KEY / `APP_KEY`, ou `storage/app_key.bin` | oui |
| Annuaire LDAP | `slapcat` (si `LDAP_BACKUP=1`) | facultatif |
| Vaultwarden | dossier de données, base copiée par `sqlite3 .backup` | facultatif |
| Base Nextcloud | dump (si `NEXTCLOUD_DB`) | facultatif |
| **Fichiers des familles (Nextcloud)** | archive **séparée** `familyboard-nextcloud-data-*.tar.gz.gpg` | à faire |

> **Important.** Les documents, photos et pièces des familles sont dans Nextcloud (`data/__groupfolders/…`), pas dans
> FamilyBoard. Sans `NEXTCLOUD_DATA_DIR`, **ils ne sont pas sauvegardés** et l'état dans `/admin` le signale. Pour un gros volume,
> préférez `restic` ou `rsync` vers un autre serveur (voir §4) plutôt que cette archive.

Non couvert ici : le serveur de messagerie **ABMailServer** a ses propres sauvegardes (restic, `docs/` de ce dépôt) ; l'annuaire
Synology se sauvegarde avec le NAS (le script ne sait pas lire un Synology à distance).

## 2. Installation

```bash
# 1. Phrase secrète de chiffrement (la SEULE chose à conserver à part : gestionnaire de mots de passe, coffre, papier)
install -d -m 700 /etc/familyboard
openssl rand -base64 48 > /etc/familyboard/backup.pass && chmod 600 /etc/familyboard/backup.pass
#    → copiez-la MAINTENANT hors du serveur. Perdue, toutes les sauvegardes sont définitivement illisibles.

# 2. Configuration
cp scripts/backup.env.example /etc/familyboard/backup.env && chmod 600 /etc/familyboard/backup.env
$EDITOR /etc/familyboard/backup.env

# 3. Premier essai, puis le premier exercice
scripts/backup.sh
scripts/restore-drill.sh

# 4. Planification (/etc/cron.d/familyboard-backup)
17 2 * * *  root  /var/www/familyboard/scripts/backup.sh        >> /var/log/familyboard-backup.log 2>&1
43 4 1 * *  root  /var/www/familyboard/scripts/restore-drill.sh  >> /var/log/familyboard-backup.log 2>&1
```

Les scripts s'exécutent en **root** (ou un compte qui lit toute l'installation, la base et, le cas échéant, `slapcat` et le
dossier de données Nextcloud). Prérequis : `bash`, `php` (en ligne de commande), `gpg`, `tar`, `gzip`, `flock`,
`mariadb`/`mysql` et `mariadb-dump`/`mysqldump` ; `sqlite3` pour Vaultwarden.

Les identifiants de la base sont lus dans la configuration de l'application et transmis par un fichier d'options temporaire
(mode 600) : **aucun mot de passe sur une ligne de commande**.

## 3. Configuration (`/etc/familyboard/backup.env`)

Une variable passée dans l'environnement de la commande l'emporte sur le fichier.

| Variable | Défaut | Rôle |
|---|---|---|
| `FB_APP_DIR` | dossier parent de `scripts/` | installation de FamilyBoard |
| `BACKUP_DIR` | `/var/backups/familyboard` | où écrire les archives (mode 700) |
| `BACKUP_PASSPHRASE_FILE` | `/etc/familyboard/backup.pass` | phrase secrète (mode 600 exigé) |
| `RETENTION_DAILY` / `_WEEKLY` / `_MONTHLY` | 14 / 8 / 6 | 14 dernières, puis 1 par semaine (8), puis 1 par mois (6) |
| `RETENTION_NEXTCLOUD_DATA` | 3 | copies des fichiers Nextcloud conservées |
| `OFFSITE_CMD` | *(vide)* | commande de copie hors site (voir §4) |
| `LDAP_BACKUP`, `LDAP_SLAPCAT_CMD` | 0, `slapcat` | sauvegarde de l'annuaire |
| `VAULTWARDEN_DATA_DIR` | *(vide)* | dossier de données Vaultwarden |
| `NEXTCLOUD_DB`, `NEXTCLOUD_DB_DEFAULTS` | *(vide)* | base Nextcloud et fichier d'options client de son compte |
| `NEXTCLOUD_DATA_DIR` | *(vide)* | dossier `data` de Nextcloud (fichiers des familles) |
| `NEXTCLOUD_OCC` | *(vide)* | commande `occ` (ex. `docker exec -u www-data nextcloud php occ`) : mode maintenance pendant la copie |
| `RESTORE_DB_DEFAULTS_FILE` | identifiants de l'application | compte pouvant créer/supprimer des bases (restauration, exercice) |
| `BACKUP_ALLOW_PLAINTEXT` | 0 | **essais seulement** : pas de chiffrement |

`NEXTCLOUD_OCC` : si renseigné, Nextcloud passe en mode maintenance le temps de copier sa base et ses fichiers (cohérence), et en
sort **toujours**, même si le script échoue.

## 4. Copie hors site (indispensable)

Une sauvegarde qui reste sur le même serveur disparaît avec lui (panne, incendie, vol, rançongiciel). `OFFSITE_CMD` est une
commande libre ; les variables `ARCHIVE` (archive du jour) et `ARCHIVE_NEXTCLOUD_DATA` (fichiers Nextcloud, peut être vide) sont
disponibles. L'archive est déjà chiffrée : le dépôt distant peut ne pas être de confiance.

```bash
OFFSITE_CMD='rclone copy "$ARCHIVE" remote:familyboard/ && rclone copy "$BACKUP_DIR" remote:familyboard/ --include "*.sha256"'
OFFSITE_CMD='rsync -a "$ARCHIVE" "$ARCHIVE.sha256" sauvegarde@autre-serveur:/srv/familyboard/'
OFFSITE_CMD='restic -r sftp:sauvegarde@nas:/restic backup "$BACKUP_DIR" --password-file /etc/familyboard/restic.pass'
```

Un échec de cette commande est un **échec de la sauvegarde** (code de sortie 1, alerte dans `/admin`).

## 5. Ce que vous voyez dans `/admin`

Configuration → *Vérification de configuration*, groupe **Sauvegardes**, et alerte critique sur le bandeau si un contrôle échoue :
ancienneté de la dernière sauvegarde réussie (alerte au-delà de 30 h, échec au-delà de 72 h), dernière tentative en échec avec le
composant fautif, clé de chiffrement présente, chiffrement actif, copie hors site, dernier exercice de restauration (alerte au-delà
de 40 jours). L'état vient du fichier `storage/backup_status.json`, écrit par les scripts.

## 6. Restaurer

### 6.1 Vérifier sans rien risquer (recommandé en premier)
```bash
scripts/restore.sh /var/backups/familyboard/familyboard-AAAAMMJJTHHMMSSZ.tar.gz.gpg
```
La base est rechargée dans une **nouvelle** base `<base>_restore_<date>`, les fichiers sont extraits dans
`./familyboard-restore-<date>/`. Rien de la production n'est modifié. Contrôlez, puis basculez vous-même.

### 6.2 Reprise après sinistre (serveur neuf)
1. Installer le code (même version, ou plus récente), PHP, MariaDB, Apache/Nginx, `gpg`.
2. Remettre la **phrase secrète** (`/etc/familyboard/backup.pass`, mode 600) et récupérer les archives.
3. `scripts/restore.sh ARCHIVE --target-dir /root/restore` pour obtenir la base et `set/` (manifeste, `config.local.php`,
   `app_key.json`).
4. **Clé de chiffrement** : remettez-la avant de démarrer l'application — `app_key.json` indique la source :
   `constant` (valeur à remettre dans `config.local.php` ou la variable `APP_KEY`) ou `file` (valeur en base64 à décoder dans
   `storage/app_key.bin`, mode 600). Sans elle, mot de passe LDAP et secrets 2FA sont illisibles.
5. Configuration : reprenez `set/config.local.php` (les identifiants de base peuvent changer).
6. Basculer la base : soit pointer `DB_NAME` vers la base restaurée, soit `scripts/restore.sh ARCHIVE --production`
   (écrase la base **en service** et les fichiers ; exige la saisie du nom de la base).
7. Annuaire LDAP (`set/ldap.ldif.gz`, `slapadd` sur un annuaire vide, service arrêté), Nextcloud (`set/nextcloud.sql.gz` et
   l'archive de fichiers), Vaultwarden (`set/vaultwarden.tar.gz` dans son dossier de données, service arrêté).
8. Vérifier `/admin` → Vérification de configuration, puis lancer `scripts/backup.sh` et `scripts/restore-drill.sh`.

### 6.3 Perte de la clé de chiffrement
Les données restent lisibles, mais les valeurs chiffrées en base ne le sont plus : mot de passe de liaison LDAP, mot de passe
Synology et administrateur Nextcloud enregistrés dans `/admin` (à ressaisir), **secrets 2FA des utilisateurs** (à réinitialiser
un par un, ils se reconnectent par e-mail ou code de secours). C'est pourquoi la clé est incluse dans chaque archive.

## 7. Limites connues

- **Point de reprise : 24 h au pire** (une sauvegarde par nuit). Pas de reprise à la seconde (pas de journaux binaires).
- Les fichiers Nextcloud sont archivés en entier à chaque fois (pas d'incrémental) : adapté à quelques dizaines de Go ; au-delà,
  utilisez `restic`/`rsync` à la place.
- L'exercice vérifie les tables, les lignes, les secrets et la lisibilité des archives ; il ne démarre pas l'application complète
  sur la base restaurée.
- Un Vaultwarden dont la base n'est pas SQLite, ou sans `sqlite3` installé, est copié à chaud (cohérence non garantie : le script
  le signale par un avertissement).
- Le script ne sauvegarde pas le serveur de messagerie ni le NAS Synology (voir §1).

## 8. En cas de problème

| Message | Cause probable |
|---|---|
| `phrase secrète illisible` / `doit être en mode 600` | fichier absent ou permissions trop ouvertes (`chmod 600`) |
| `une sauvegarde est déjà en cours` | verrou `BACKUP_DIR/.lock` : un autre passage tourne encore |
| `mysqldump a échoué` | droits du compte de la base, serveur arrêté, disque plein (voir le détail dans le message) |
| `déchiffrement impossible` | mauvaise phrase secrète, ou archive corrompue (la somme de contrôle est testée avant) |
| `somme de contrôle incorrecte` | archive altérée ou copie incomplète : prenez la copie hors site |
| `création de la base … impossible` | le compte n'a pas le droit `CREATE` : renseignez `RESTORE_DB_DEFAULTS_FILE` |
