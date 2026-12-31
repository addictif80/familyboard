# Webhook Stripe : ordre, doublons et erreurs

`POST /stripe/webhook` vérifie d'abord la signature (`Stripe-Signature`, tolérance de Stripe : 5 minutes), puis journalise chaque
événement dans `stripe_webhook_events` (`App\Core\StripeEventLog`).

| Situation | Réponse | Effet |
|---|---|---|
| Signature fausse ou horodatage périmé | 400 | rien |
| Événement déjà traité (relivraison) | 200 `duplicate` | rien, pas rejoué |
| Instantané plus ancien qu'un événement déjà appliqué pour le même abonnement ou litige, ou événement après une suppression d'abonnement | 200 `stale` | écarté |
| Même événement en cours de traitement par une autre requête | 409 | Stripe relivre |
| Traitement réussi | 200 `ok` | appliqué, marqué `done` |
| Erreur de traitement (Stripe injoignable, base…) | **500** | marqué `failed`, Stripe relivre jusqu'à 3 jours |

Avant : l'erreur était avalée avec une réponse 200 (Stripe ne relivrait jamais), un événement relivré était rejoué, et un ancien
`customer.subscription.updated` « active » livré après une annulation réactivait l'abonnement.

- `/admin` affiche une alerte critique tant que des événements sont en échec sur les 7 derniers jours.
- Les lignes de plus de 60 jours sont purgées au fil de l'eau.
- Un événement dont le traitement s'est interrompu (processus tué) est repris après 2 minutes.
- `checkout.session.completed` n'est jamais écarté : il relit l'abonnement courant chez Stripe.
- Limite : l'ordre se juge sur `created` (précision d'une seconde). Deux instantanés de la même seconde sont tous deux appliqués,
  sauf après une suppression, qui est définitive.
- Non testé ici : Stripe réel (l'hôte est bloqué dans l'environnement d'essai). Les essais ont utilisé des événements signés
  localement, y compris le cas « Stripe injoignable » (réponse 500 puis reprise à la relivraison). À valider avec la CLI Stripe en
  mode test : `stripe listen --forward-to https://…/stripe/webhook` puis `stripe trigger customer.subscription.updated`.
