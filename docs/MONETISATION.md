# Monétisation : état réel, modèle de coûts et recommandations

> **Ce document ne fixe aucun tarif.** Il décrit ce qui est en place, propose un **modèle de coûts paramétrable** et dit ce qu'il faut mesurer avant
> de décider. Les chiffres du § 3 reposent sur des **hypothèses explicites, à remplacer par vos coûts réels** (hébergement, régime de TVA,
> temps de support) : je ne les connais pas. Les repères de marché cités (frais Stripe, taux de conversion) sont ceux que je connais, non revérifiés
> ici (Stripe n'est pas joignable depuis l'environnement d'essai) : à confirmer sur la grille Stripe en vigueur.

## 1. Ce qui existe

| Élément | État dans le code |
|---|---|
| Offre gratuite | modules listés dans `sub_free_modules` (aujourd'hui : calendrier, tâches, mur, chat, contacts) ; stockage réduit (1 Go personnel et 1 Go familial par défaut, réglables) |
| Premium | 3 paliers **par nombre de membres** : 4 (4,99 €/mois), 8 (7,99 €), illimité (11,99 €) ; annuel à environ −20 % (`sub_annual_discount_pct`) ; table `plans`, éditable dans `/admin` |
| Essai | `sub_trial_days` (14 j) via **Stripe avec carte bancaire** (comportement par défaut, inchangé) ; **essai sans carte disponible** depuis ce lot (réglage, désactivé par défaut) |
| Fin d'essai ou d'abonnement | bascule en offre gratuite, délai de rétention des données (`sub_grace_days`, 30 j), relances par e-mail, choix Premium / Gratuit (`/abonnement/choix`) |
| Stockage supplémentaire | produits de stockage achetables (`StorageProduct`, `FamilyStorageSubscription`, `MemberStorageSubscription`) |
| Parrainage | présent (`referral_enabled`, récompense en jours) |
| Webhook Stripe | idempotent et ordonné (lot 4) ; **jamais testé contre le vrai Stripe** (voir `docs/STRIPE_WEBHOOK.md`) |

## 2. Essai sans carte (livré, désactivé par défaut)

**Réglage** : `/admin` > Facturation > Réglages > « Essai gratuit sans carte bancaire ». Décoché = comportement actuel exact (aucun changement
tant que vous ne l'activez pas).

**Comportement quand il est coché** : le fondateur d'une nouvelle famille obtient l'accès Premium immédiatement (`FamilySubscription::startLocalTrial`),
arrive directement sur le choix des modules, sans passer par Stripe. Un seul essai par famille (`trial_used` posé dans la même requête SQL : deux
envois simultanés n'en accordent qu'un). À la fin, le cron `expireUnconvertedTrials` bascule la famille en offre gratuite et elle voit le choix
Premium / Gratuit. Les relances « essai bientôt terminé » s'appliquent. Si elle s'abonne pendant l'essai, le premier prélèvement a lieu **à la fin de
l'essai** (les jours restants sont transmis à Stripe, `trial_period_days`) : elle ne perd rien. Les essais Stripe déjà en cours ne changent pas.

**Vérifié** : `tests/LocalTrialTest.php` (22 vérifications) ; parcours réel sur l'instance (`tests/e2e/trial_nocard.js`, 8 vérifications) :
inscription avec carte exigée (défaut) → page d'abonnement ; inscription sans carte → choix des modules, essai `trialing` de 14 jours, catalogue Premium,
module Premium (budget) accessible, puis expiration → choix Premium / Gratuit.
**Non vérifié** : la souscription Stripe pendant un essai local (Stripe non joignable) ; l'envoi réel des e-mails de relance (pas de SMTP).

**Compromis à connaître (repères généraux, pas des mesures sur FamilyBoard)** : sans carte, on obtient plus d'essais mais une part plus faible d'essais qui
paient ; avec carte, moins d'essais, plus qualifiés. Le bon choix dépend de votre goulot (nombre d'inscrits ou conversion). **Risque d'abus** : créer
plusieurs familles avec plusieurs adresses e-mail pour enchaîner des essais. Limites actuelles : une adresse = un compte, un essai par famille, pas de
vérification d'e-mail avant l'essai. À ajouter si nécessaire : confirmation d'adresse avant l'activation, plafond d'inscriptions par adresse IP et par jour.

## 3. Modèle de coûts (hypothèses à remplacer)

**Hypothèses retenues pour l'exemple** : cartes standard de l'EEE à 1,5 % + 0,25 € (à vérifier) ; stockage utilisé = 20 % du quota Premium
(50 Go familial + 5 Go par membre) à 0,03 €/Go/mois ; support = 0,40 €/mois et par famille payante ; palier « illimité » estimé à 10 membres ; prix
affichés TTC (TVA 20 %) ou sans TVA (franchise) : **je ne sais pas lequel s'applique à vous**.

| Palier | Frais Stripe mensuel | Frais Stripe annuel | Marge/mois (TVA 20 %) | Marge/mois (sans TVA) |
|---|---|---|---|---|
| Premium 4 (4,99 €) | 0,32 € (6,5 %) | 0,97 € (2,0 %) | 3,01 € (72 %) | 3,85 € (77 %) |
| Premium 8 (7,99 €) | 0,37 € (4,6 %) | 1,40 € (1,8 %) | 5,35 € (80 %) | 6,68 € (84 %) |
| Premium illimité (11,99 €) | 0,43 € (3,6 %) | 1,98 € (1,7 %) | 8,56 € (86 %) | 10,56 € (88 %) |

À facturation annuelle, la marge ramenée au mois est de 2,43 € (Premium 4, TVA 20 %) : la remise de 20 % coûte plus que l'économie de frais Stripe
(6,5 % → 2 %), elle se justifie par la **réduction du churn** et la trésorerie d'avance, pas par la marge unitaire.

**Ce que le modèle montre** :
- Le **coût marginal par famille est faible** (quelques dizaines de centimes de stockage). La rentabilité se joue sur les **charges fixes**, le **temps de
  support** et le **coût d'acquisition**, pas sur le stockage.
- **Seuil de rentabilité** (marge unitaire 3,01 €) : 7 familles payantes pour 20 €/mois de charges fixes, 17 pour 50 €, 33 pour 100 €.
- **Gratuit → payant** : à 2 / 4 / 6 % de conversion, il faut environ 1 000 / 500 / 333 familles gratuites pour 20 payantes. Le coût d'hébergement de
  ces comptes gratuits est faible (6 à 18 €/mois dans l'hypothèse ci-dessus), mais leur **support** ne l'est pas : c'est le vrai coût de l'offre gratuite.
- **Valeur d'un client (LTV)** = marge × durée de vie. Avec une marge de 3 €/mois et un abandon mensuel de 3 / 5 / 8 %, la LTV est d'environ
  100 / 60 / 38 € : **le coût d'acquisition ne doit pas dépasser ce montant**, sinon chaque client coûte de l'argent.
- **L'IA** : coût nul à la marge avec Ollama auto-hébergé (mais un serveur à payer et à dimensionner) ; avec un service externe (1min.ai), un coût par
  requête et un enjeu RGPD (`docs/RGPD.md`). À plafonner par famille avant de l'ouvrir au gratuit.

**Ce que je ne peux pas calculer sans vous** : votre coût d'hébergement réel, votre régime de TVA, le temps de support passé par client, votre canal
d'acquisition. Remplacez les hypothèses ci-dessus par ces valeurs avant toute décision de prix.

## 4. Recommandations

1. **Ne pas changer les prix maintenant.** Ils sont du même ordre que les abonnements familiaux grand public que je connais (comparaison à revérifier : je n'ai pas relu les tarifs en vigueur),
   et aucune donnée de conversion n'existe pour décider. Mesurer d'abord (§ 5).
2. **Mettre en avant l'annuel** (frais de paiement : environ 2 % au lieu de 6,5 % sur le palier d'entrée ; moins d'abandon).
3. **Tester l'essai sans carte** sur une période bornée (par exemple un mois) en comparant : inscriptions, familles actives à J7, conversion à J14. Un seul
   réglage à basculer, retour arrière immédiat en le décochant.
4. **Paliers par nombre de membres** : une famille tient rarement à plus de 4–6 personnes ; le palier « illimité » existe surtout pour les familles recomposées et
   les co-parents. À valider sur les données : si presque tout le monde prend « 4 », la distinction par membres ajoute de la complexité sans revenu.
5. **Offres par packs** (non faites, à décider) : « Coparentalité », « Maison et documents », « Famille complète ». Techniquement possible : le contrôle d'accès par module
   (`ModuleGate`, modules autorisés par famille) sait déjà dire « tel module est autorisé pour cette famille » ; il manquerait des produits et prix Stripe par pack,
   la correspondance pack → modules, et l'interface de choix. Effort : 3 à 5 jours **et surtout un test réel contre Stripe**, que je ne peux pas faire ici. Intérêt :
   la coparentalité est le segment qui paie le plus volontiers et qui n'a pas besoin du reste. **À ne lancer qu'après la mesure du § 5.**
6. **Plafonner l'IA et le stockage** par famille gratuite avant toute ouverture large.
7. **Valider le paiement réel** avec la CLI Stripe en mode test (`docs/STRIPE_WEBHOOK.md`) avant la mise en vente ; je ne l'ai jamais exécuté contre Stripe.

## 5. À mesurer avant de décider

Entonnoir : inscriptions → configuration terminée → de retour entre J+1 et J+7 → essai → paiement. **Disponible** dans `/admin` > Statistiques > Croissance
(`AdminStats::funnel`, testé par `tests/FunnelTest.php`). Précautions de lecture : petits effectifs ; le retour à J+7 n'est mesurable que pour les familles de
plus de 8 jours créées après le début de la collecte d'activité (son dénominateur est affiché) ; « payante » = abonnement actif ou en retard de paiement,
hors gestes commerciaux, à l'instant présent ; les familles créées avant le choix des modules sont comptées « configuration terminée » d'office. Sans ces chiffres,
toute décision de prix ou de pack reste une supposition : laissez tourner quelques semaines avant d'arbitrer.
