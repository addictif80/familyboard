# Packs thématiques

Un **pack** débloque une liste de modules pour une famille **sans passer en Premium** (Premium reste « tout inclus »). Il répond à la famille qui n'a besoin que de la garde alternée, ou que des papiers.

## Règles

- Un pack ne donne **que ses modules**. La famille n'est pas « Premium » : le quota de stockage, les webhooks sortants et les autres avantages Premium restent réservés à l'offre Premium.
- Une famille peut cumuler plusieurs packs. Les modules gratuits de la plateforme (réglages admin) restent gratuits.
- Un pack est proposé **seulement si** : la facturation est activée, Stripe est configuré, la famille n'est pas déjà Premium, et le pack est **actif, non vide, avec un prix et un prix Stripe**. Les trois packs de départ (Garde : `custody, comm_log, disputes` ; Maison : `vehicles, meters, pets, projects, warranties` ; Papiers : `documents, vault, letters, admin_procedures`) sont créés **inactifs et sans prix** : rien n'est vendu tant que vous ne les avez pas réglés.
- Seul l'**administrateur de la famille** peut acheter ou résilier.
- Le pack n'est **jamais activé avant la confirmation du paiement** par le webhook Stripe.

## Cycle de vie

| Statut Stripe | Statut du pack | Accès aux modules |
|---|---|---|
| `active`, `trialing` | actif | oui |
| `past_due`, `unpaid` (Stripe réessaie le paiement) | impayé | **oui** (le temps de régulariser) |
| `canceled`, `incomplete_expired` | résilié | non, immédiatement |
| `incomplete` (premier paiement pas encore abouti) | — | rien n'est créé |

**Les données ne sont jamais supprimées par la fin d'un pack** : elles redeviennent accessibles à la réactivation. Et la purge des données Premium (impayé d'un abonnement Premium, cron) **épargne les modules couverts par un pack encore actif** (`PremiumDataPurge::premiumModulesWithData($familyId)`) : un test réel de purge le vérifie.

## Mise en place (administration)

1. *Administration › Facturation › Packs thématiques* : choisissez les modules, saisissez le prix mensuel, cochez « Actif ». Le Produit et le Prix Stripe sont créés à l'enregistrement.
2. Le webhook Stripe existant (`/stripe/webhook`) suffit : les abonnements de pack portent `metadata.kind = pack`, `family_id`, `pack_id` (même mécanisme que le stockage additionnel). Il faut que l'événement `customer.subscription.*` soit déjà coché dans Stripe.
3. Côté client : *Réglages › Offre et facturation › Packs thématiques* (achat par Stripe Checkout, gestion et résiliation par le portail Stripe).

Désactiver un pack ne le retire pas aux familles qui l'ont déjà : il disparaît seulement de l'offre.

## Sécurité

- Le webhook de pack exige que le **payeur (client Stripe) appartienne à la famille indiquée dans les métadonnées** : un événement incohérent est ignoré et journalisé.
- Les routes d'administration (`/admin/packs…`) sont réservées au super-administrateur ; l'achat à l'administrateur de la famille ; les formulaires portent un jeton CSRF.
- Ordre et déduplication des événements : journal `stripe_webhook_events` (voir [STRIPE_WEBHOOK.md](STRIPE_WEBHOOK.md)).

## Tests

- `tests/PacksTest.php` (45) : droits, cycle de vie, purge réelle, webhooks invalides, cascade. Les mutations (retirer la protection de la purge, ouvrir `isEntitled`) font échouer le test.
- `tests/e2e/packs_ui.js` (27) : administration, client, webhooks **signés** (création, rejeu, impayé, résiliation, ancien événement livré après), accès aux pages et à l'API, utilisateur ordinaire refusé, mobile.

## Limites

- **Non testé avec le vrai Stripe** (inaccessible depuis l'environnement d'essai) : la création du Produit/Prix et le Checkout réel. Validez avec la CLI Stripe en mode test avant d'activer un pack en production : `stripe listen --forward-to https://<votre-domaine>/stripe/webhook`, achat avec la carte `4242 4242 4242 4242`, puis résiliation par le portail.
- **Pas de prix par défaut** : à fixer avec vos coûts ([MONETISATION.md](MONETISATION.md)).
- Pas de pack annuel, pas d'essai gratuit sur un pack, pas de remise sur plusieurs packs : à ajouter selon la demande.
- Un pack acheté par un administrateur est facturé à son client Stripe ; si cet administrateur quitte la famille, le pack reste actif tant que Stripe le facture.
