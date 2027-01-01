# Feuille de route

Priorités issues de l'audit de décembre 2026. ✅ = livré, ⏳ = à faire.

## P0 et P1 : sécurité et fiabilité (livrés)
✅ Sauvegarde et restauration testée · ✅ service worker sans cache de données sensibles · ✅ ordre des migrations et migrateur robuste ·
✅ 2FA · ✅ test d'isolation entre familles · ✅ webhook Stripe idempotent · ✅ liens absolus (`APP_URL`) · ✅ garde de modules côté API ·
✅ secrets chiffrés au repos · ✅ CSRF sur toutes les écritures, déconnexion en POST · ✅ intégration continue · ✅ Android archivé.

## P2 : expérience
✅ Choix guidé des modules à l'inscription · ✅ README et documentation d'installation · ✅ navigation en 6 univers (Famille, Coparentalité,
Maison, Enfants, Finances, Documents) · ✅ premier écran après connexion allégé · ✅ en-tête de la page d'accueil sur mobile ·
✅ album public servi par jeton (les photos derrière `/files/{id}` ne s'affichaient pas sans session) · ✅ procédure de migration des
fichiers legacy de `public/uploads/` vers `/files/{id}`, avec manifeste et retour arrière ([MIGRATION_UPLOADS.md](MIGRATION_UPLOADS.md)) ;
⏳ à exécuter en production · ✅ réponses 422 plutôt que 500 sur champs manquants · ✅ catégories de la page d'accueil publique alignées
sur les 6 univers du menu.

## P3 : fonctions
✅ Budget : chiffres de tête corrigés (les récurrents annuels comptaient pour leur montant complet dans le mois) — la page offrait déjà reste à vivre, règle 50/30/20, par compte, tendance sur 12 mois, objectifs ; ✅ vue « échéances à venir » (30 jours, `Budget::getUpcoming`) et projection de fin de mois si vous les voulez · ✅ chaîne d'empreintes du journal parental ([JOURNAL_INTEGRITE.md](JOURNAL_INTEGRITE.md) ; jamais présentée comme preuve juridique ; ancre quotidienne par e-mail à étudier) ·
✅ étude des intégrations ([INTEGRATIONS.md](INTEGRATIONS.md) ; flux ICS rendu conforme) · ✅ webhooks sortants signés ([WEBHOOKS.md](WEBHOOKS.md), Premium) · ✅ ntfy / Gotify ([NOTIFICATIONS_NTFY_GOTIFY.md](NOTIFICATIONS_NTFY_GOTIFY.md)) · ✅ import d'un fichier .ics avec aperçu (P3-4, [INTEGRATIONS.md](INTEGRATIONS.md) § 8) · ✅ étapes de développement du bébé (P3-7 ; le carnet de vaccination existait déjà dans Santé) · ✅ **correctif** : le module Bébé était inerte depuis le 23/12 (`baby.js` n'était plus chargé) · ✅ CSP : plus de `unsafe-inline` pour les blocs `<script>` (nonce par requête) **ni pour les gestionnaires en ligne** (`script-src-attr 'none'` ; 866 `onclick` remplacés par `data-on-*`, liste blanche générée, [CSP.md](CSP.md)) · ✅ polices hébergées localement (plus aucun appel à Google Fonts) · ✅ AIPD et registre des traitements (base technique, [RGPD.md](RGPD.md) ; relecture juridique à faire).

## P4 : offre
✅ Analyse de coûts et de marge ([MONETISATION.md](MONETISATION.md) : modèle paramétrable, hypothèses à remplacer par vos coûts réels) ·
✅ essai sans carte (réglage désactivé par défaut, retour arrière immédiat) · ✅ offres par packs ([PACKS.md](PACKS.md) ; livrées inactives, sans prix ; test Stripe réel requis avant activation) ·
✅ entonnoir inscription → configuration → retour J+7 → essai → paiement dans `/admin` > Statistiques > Croissance.
