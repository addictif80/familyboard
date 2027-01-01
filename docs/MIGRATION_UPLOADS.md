# Migration des images legacy (`public/uploads/` → `storage/images/`)

## Pourquoi

Avant l'introduction de `FileStore`, les avatars et les photos du mur, des albums et de la grossesse étaient écrits dans
`public/uploads/` et **servis directement par Apache, sans aucun contrôle d'accès** : quiconque connaît ou devine l'URL lit le fichier,
sans compte. Les noms sont aléatoires (128 bits), donc non devinables, mais une URL transmise, mise en cache ou publiée reste valide
pour toujours. La migration déplace ces fichiers hors du dossier web et remplace la référence par `/files/{id}`, qui vérifie la session
et la famille.

Les nouveaux envois utilisent déjà `/files/{id}` : seules les **anciennes** images sont concernées.

## Ce qui est déplacé, ce qui ne l'est pas

| Colonne | Module | Déplacé |
|---|---|---|
| `users.avatar`, `babies.avatar`, `contacts.avatar` | avatar | oui |
| `posts.image_path` | mur | oui |
| `album_photos.image_path` | albums | oui |
| `pregnancy_images.file_path` commençant par `/public/` | bébé | oui |
| Images de contenu de la plateforme (`/admin`, aperçus de liens) | — | non : elles restent publiques par conception |

Seuls les chemins de la forme `/public/uploads/<nom>` sont suivis ; toute autre valeur en base est ignorée et signalée (un chemin
altéré ne peut pas désigner un autre fichier du serveur).

## Prérequis (déjà livrés dans ce dépôt)

1. **Albums publics.** Une photo derrière `/files/{id}` n'est pas lisible sans session : les pages d'album partagé par lien
   (`/album/{jeton}`) affichaient la page de connexion à la place de l'image pour toute photo déjà migrée ou ajoutée depuis le lien
   (constaté). Le correctif sert maintenant les photos par `/album/{jeton}/photo/{id}` : le jeton doit être valide, non révoqué, et la
   photo appartenir à l'album du lien. **Ne pas migrer avant d'avoir déployé ce correctif.**
2. **Retour arrière automatique.** Chaque fichier est déplacé, enregistré et référencé en une seule étape : si l'une échoue, le fichier
   retourne à sa place et la ligne est retirée. L'ancienne valeur n'est écrasée que si elle n'a pas changé depuis la lecture.
3. **Manifeste.** Chaque déplacement est écrit dans `storage/backfill-manifests/uploads-AAAAMMJJ-HHMMSS-xxxxxx.jsonl`.

## Pré-vol (10 minutes, sans rien modifier)

À lancer sur le serveur, avec l'utilisateur du serveur web (ici `www-data`), avant le créneau de migration :

```bash
cd /chemin/de/familyboard
# 1. Combien de fichiers et quel volume sont concernés ? (la migration déplace, ne duplique pas : pas d'espace supplémentaire à prévoir hors manifeste)
find public/uploads -type f | wc -l ; du -sh public/uploads
# 2. Le dossier cible existe-t-il et est-il inscriptible par PHP ?
sudo -u www-data test -w storage && echo "storage : inscriptible" || echo "storage : NON inscriptible"
# 3. La sauvegarde la plus récente contient-elle bien public/uploads/ et est-elle récente ?
sudo -u www-data php scripts/backup-status.php
# 4. Simulation (n'écrit rien) : lire le rapport
sudo -u www-data php scripts/backfill_stored_files.php
```

Décision : si « chemins inattendus » ou « fichiers manquants » sont nombreux, les examiner avant d'appliquer (ils sont ignorés, pas supprimés). Choisir un créneau
peu chargé : la migration est reprenable et sans coupure, mais une image en cours de déplacement peut s'afficher en erreur pendant quelques millisecondes.

## Procédure

Tout se lance **avec l'utilisateur du serveur web** (sinon les dossiers créés dans `storage/images/` ne seraient pas lisibles par PHP) :
`sudo -u www-data php …` (adapter le nom d'utilisateur).

1. **Sauvegarde.** `scripts/backup.sh` (voir [SAUVEGARDE.md](SAUVEGARDE.md)) : base **et** `public/uploads/`. C'est le filet de sécurité
   ultime, avant toute autre chose.
2. **Déployer** la version contenant la route d'album public, puis vérifier une page `/album/{jeton}` existante dans un navigateur
   sans session (les images s'affichent).
3. **Simulation :** `sudo -u www-data php scripts/backfill_stored_files.php`. Lire le rapport : nombre de fichiers par module,
   « fichiers manquants » (références vers des fichiers déjà absents : ils sont ignorés, pas supprimés), « chemins inattendus ».
4. **Lot de contrôle :** `sudo -u www-data php scripts/backfill_stored_files.php --apply --limit=20`. Ouvrir les écrans concernés
   (mur, albums, profils) avec un compte de la famille : les images s'affichent. Noter le chemin du manifeste affiché.
5. **Application complète :** `sudo -u www-data php scripts/backfill_stored_files.php --apply`. Elle est reprenable : les fichiers déjà
   migrés sont ignorés.
6. **Contrôles après migration** (5 minutes) : l'image d'un avatar et d'un post s'affichent pour la bonne famille ; une ancienne URL
   `/public/uploads/<nom>` répond 404 ; un album public s'ouvre sans session ; `/admin` > Maintenance n'affiche pas d'échec.

La même opération est disponible dans `/admin` > Plateforme > Maintenance (simulation, puis application) ; la ligne de commande est
préférable pour garder le manifeste et le choix du lot.

## Retour arrière

- **Un fichier en échec pendant la migration :** rien à faire, il est remis en place automatiquement (ligne « annulé » dans le rapport).
- **Annuler tout ou partie d'une exécution :**
  `sudo -u www-data php scripts/rollback_uploads_migration.php storage/backfill-manifests/<manifeste>.jsonl` (simulation), puis
  `--apply`. Pour chaque ligne, dans l'ordre inverse, le fichier retourne dans `public/uploads/`, la colonne retrouve son ancienne
  valeur et la ligne `stored_files` est retirée. Une ligne dont l'état a changé depuis (référence modifiée, fichier absent, emplacement
  occupé) est laissée telle quelle et signalée.
- **Sinistre :** restaurer la sauvegarde de l'étape 1.

## Limites

- Les images **déjà supprimées** du disque avant la migration restent des références cassées : elles sont signalées, pas réparées.
- Les liens directs vers `/public/uploads/<nom>` enregistrés ailleurs (e-mails envoyés, favoris, sites tiers) cessent de fonctionner : c'est
  l'effet recherché.
- Un site avec Nextcloud : les nouvelles images suivent la migration Nextcloud existante (`scripts/migrate_files_to_nextcloud.php`) ; cette
  procédure ne la remplace pas.
- Je n'ai pas exécuté cette procédure sur la production : elle a été validée sur l'instance d'essai (déplacement, lecture par famille,
  refus inter-familles et anonyme, album public, retour arrière) et par `tests/UploadsMigrationTest.php`.
