# Feuille de route

Priorités issues de l'audit de décembre 2026. ✅ = livré, ⏳ = à faire.

## P0 et P1 : sécurité et fiabilité (livrés)
✅ Sauvegarde et restauration testée · ✅ service worker sans cache de données sensibles · ✅ ordre des migrations et migrateur robuste ·
✅ 2FA · ✅ test d'isolation entre familles · ✅ webhook Stripe idempotent · ✅ liens absolus (`APP_URL`) · ✅ garde de modules côté API ·
✅ secrets chiffrés au repos · ✅ CSRF sur toutes les écritures, déconnexion en POST · ✅ intégration continue · ✅ Android archivé.

## P2 : expérience
✅ Choix guidé des modules à l'inscription · ✅ README et documentation d'installation ·
⏳ navigation par univers (Famille, Coparentalité, Maison, Enfants, Finances, Documents) · ⏳ premier écran après connexion plus léger ·
⏳ en-tête de la page d'accueil mobile · ⏳ réponses 422 plutôt que 500 sur champs manquants · ⏳ migration des fichiers legacy de
`public/uploads/` vers `/files/{id}` (`scripts/backfill_stored_files.php`).

## P3 : fonctions
⏳ Tableaux de bord financiers · ⏳ chaîne d'intégrité du journal parental (jamais présentée comme preuve juridique) ·
⏳ étude des intégrations CalDAV / ICS / webhooks · ⏳ polices hébergées localement · ⏳ AIPD et registre des traitements.

## P4 : offre
⏳ Analyse de coûts et de marge · ⏳ essai sans carte · ⏳ offres par packs.
