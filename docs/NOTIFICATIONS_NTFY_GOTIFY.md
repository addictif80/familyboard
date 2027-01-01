# Notifications ntfy et Gotify

En plus du Web Push (navigateur / PWA) et de l'e-mail, chaque utilisateur peut recevoir ses notifications dans **ntfy** ou **Gotify** : deux applications de notification
simples, auto-hébergeables, qui existent sur Android et iOS. Utile sur iPhone quand la PWA n'est pas installée, ou pour qui veut garder ses notifications chez soi.

**Où** : Paramètres > Notifications > *ntfy ou Gotify* (chaque personne configure le sien, tous rôles confondus). Gratuit, sans abonnement.

## Configuration

| | ntfy | Gotify |
|---|---|---|
| Adresse du serveur | `https://ntfy.sh` ou votre serveur | votre serveur (`https://gotify.exemple.fr`) |
| Sujet | obligatoire (lettres, chiffres, `-`, `_`, 64 caractères au plus) | sans objet |
| Jeton | facultatif (serveur protégé) | obligatoire (jeton de l'*application* Gotify) |

Le jeton est chiffré en base (`APP_ENCRYPTION_KEY`), jamais réaffiché ; laissé vide à l'enregistrement, le jeton actuel est conservé. « Envoyer un test » met un message en file (il part dans la minute).

## Ce qui est envoyé

Seulement : **agenda, tâches, documents, garanties, budget, projets, alertes officielles, minuteurs**, c'est-à-dire les notifications de l'application (nouvel événement ajouté, tâche assignée,
document ajouté, rappel de prélèvement du budget, alerte météo…).
**Limite importante** : les *rappels* d'événements, d'anniversaires, de courses, de tâches en retard et d'échéances sont envoyés aujourd'hui **par e-mail seulement** (pas de notification push) ; ils ne passent donc pas par ntfy / Gotify.
**Jamais** : messages privés et chat, mur, journal parental, garde partagée, position, médicaments, courrier, notifications de sécurité.
Les réglages « Push » de la page (catégories désactivées, heures calmes) s'appliquent aussi à ce canal : c'est un autre tuyau du même Push.

**Confidentialité** : le titre et le texte des notifications partent *tels quels* vers le serveur choisi. Sur le service public ntfy.sh, tout sujet est lisible par quiconque le connaît : choisissez un
sujet long et imprévisible, ou un serveur à vous avec un jeton. Ne pas en faire un usage sur un serveur que vous ne maîtrisez pas si vos titres d'événements sont sensibles.

## Fonctionnement et limites

- Mise en file au moment de la notification (aucune requête réseau pendant votre action), envoi par la tâche planifiée (chaque minute).
- 3 tentatives (1 min, 10 min) ; 5 messages abandonnés d'affilée **désactivent** le canal (« En pause » avec la raison) ; enregistrer à nouveau le réactive.
- Même protection des destinations que les webhooks (`docs/WEBHOOKS.md`) : **https uniquement**, hôte public (adresses privées, locales ou réservées refusées, vérifié à l'enregistrement **et** à chaque envoi), connexion fixée sur l'adresse vérifiée, aucune redirection suivie, IPv4 uniquement.
  Conséquence : un serveur ntfy ou Gotify uniquement accessible sur votre réseau local ne peut pas être appelé depuis un FamilyBoard hébergé sur Internet.
- Format ntfy : POST JSON à la racine du serveur (`topic`, `title`, `message`, `click`). Format Gotify : POST `/message` avec `X-Gotify-Key`, `priority` 5 et le lien dans `extras.client::notification.click`.
- Journal : les 5 derniers messages sont affichés ; purgés après 7 jours. Supprimer le canal supprime aussi les messages en attente.
- Pas de UnifiedPush ni de Telegram pour l'instant.

## Vérifié / non vérifié

Testé : liste blanche, validation, chiffrement, filtrage par réglages Push, construction des requêtes, tentatives, désactivation (`tests/PushChannelsTest.php`) ; page et isolation (`tests/e2e/push_channel_ui.js`).
**Non testé** : l'envoi vers un vrai serveur ntfy / Gotify (non joignables depuis l'environnement d'essai) et la réception dans leurs applications mobiles ; à vérifier avec votre serveur (envoyez un test).
