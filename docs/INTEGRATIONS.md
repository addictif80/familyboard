# Intégrations et interopérabilité : état réel et faisabilité

Objectif : que FamilyBoard ne soit pas un système fermé, sans promettre ce qui n'est pas vérifié. Chaque ligne dit **ce qui existe dans le
code**, **ce que j'ai effectivement testé** (instance d'essai avec Nextcloud 35, LDAP, Vaultwarden) et **ce qui reste à vérifier**.

## 1. État actuel

| Intégration | Existe ? | Sens | Vérifié | Remarques |
|---|---|---|---|---|
| **Flux ICS** (abonnement calendrier) | oui — `CalendarFeed`, `/calendar-feed/{jeton}.ics` | FamilyBoard → agenda | oui (analyseur `icalendar` indépendant, voir § 2) | jeton personnel révocable (`regenerate`) ; un co-parent restreint ne reçoit que ses plannings de garde |
| **Import CalDAV / ICS** | oui — `CalDAVSource` | agenda externe → FamilyBoard (lecture seule) | oui (validation d'URL, schémas http/https/webcal) | réservé aux administrateurs de famille ; adresses privées refusées |
| **Import d'un fichier .ics** (une fois) | oui — `IcsImport`, `POST /api/calendar/import-ics`, page `/migration` | fichier exporté (Google, Apple, Outlook, FamilyWall, Cozi…) → FamilyBoard | oui (`tests/IcsImportTest.php`, `tests/e2e/ics_import_ui.js`) | les événements deviennent de vrais événements modifiables ; **aperçu avant écriture** ; doublons ignorés (même titre, même début, même fin dans la famille) ; limites : 2 Mo, 2000 événements ; réservé à tout membre connecté |
| **Nextcloud : calendrier** | oui — `NextcloudCalendarSync` | FamilyBoard → Nextcloud, par membre | PUT CalDAV vérifié contre Nextcloud 35 (§ 2) | change detection par empreinte du VEVENT ; compte LDAP et mot de passe d'application requis |
| **Nextcloud : contacts, fichiers, dossiers de groupe, quotas** | oui | divers | audit précédent (instance d'essai) | délégation Group Folders : HTTP 500 puis état correct (point 13 de l'audit) |
| **LDAP** (Synology) | oui — `LdapService` | authentification, provisioning | audit précédent | |
| **Vaultwarden** | oui — proxy et provisioning | | audit précédent | |
| **Messagerie (ABMailServer)** | oui — `Abmail` | | audit précédent ; courrier non testé (pas de SMTP) | |
| **Stripe** | oui — checkout, portail, webhook | | essais locaux signés (lot 4) ; Stripe réel non joignable | voir `docs/STRIPE_WEBHOOK.md` |
| **OCR** | oui — `OcrHelper` (binaires locaux) | | non repassé | traitement local, pas de service externe |
| **Notifications** | Web Push (aes128gcm), e-mail, ntfy, Gotify | | push réel et réception ntfy / Gotify non testés (serveurs non joignables d'ici) | [NOTIFICATIONS_NTFY_GOTIFY.md](NOTIFICATIONS_NTFY_GOTIFY.md) ; pas de Telegram |
| **Webhooks sortants** | oui, signés (Premium) | | testé avec serveur local ; pas encore avec n8n / Home Assistant réels | [WEBHOOKS.md](WEBHOOKS.md) |
| **API publique / jetons d'API** | **non** | — | — | seule l'API interne liée à la session existe |
| **Écriture depuis un agenda (CalDAV serveur)** | **non** | agenda → FamilyBoard | — | voir § 3 |

## 2. Corrigé dans cette étude (flux ICS conforme RFC 5545)

Test du flux sur l'instance avec la bibliothèque Python `icalendar` : le flux était lu, mais **sans `DTSTAMP`** (propriété obligatoire de la
RFC 5545) et **sans pliage des lignes** à 75 octets. Nextcloud (Sabre) les accepte et les répare — vérifié en envoyant le VEVENT sans puis avec
`DTSTAMP` : 201 dans les deux cas — mais des clients plus stricts (Outlook, certaines applications Android, validateurs) peuvent refuser ou
tronquer. Correction : `CalendarFeed::finalizeVevent()` ajoute `DTSTAMP` et plie les lignes **à l'écriture** (flux ICS et envoi CalDAV).
L'empreinte utilisée par la synchronisation Nextcloud reste calculée **avant** cette étape : sinon un `DTSTAMP` à l'heure courante ferait ré-envoyer
tous les événements à chaque passage. `tests/CalendarFeedTest.php` (12 vérifications) ; contrôle sur l'instance : plus de ligne > 75 octets,
`DTSTAMP` présent, titre de 119 caractères relu intact, PUT Nextcloud 201 et `DTSTAMP` conservé à la relecture.

## 3. Google Calendar, Apple Calendar, Outlook

| Client | Ce qui fonctionne avec l'existant | À vérifier / limites connues |
|---|---|---|
| Apple Calendar (iOS, macOS) | abonnement au flux (`webcal://` ou lien https) | je n'ai pas d'appareil Apple ici : rafraîchissement réel à vérifier (`REFRESH-INTERVAL` d'une heure est publié) |
| Google Calendar | « Ajouter par URL » | **à vérifier** : Google rafraîchit les abonnements à son rythme (de l'ordre de plusieurs heures, d'après la documentation publique) et ignore `REFRESH-INTERVAL` ; lecture seule |
| Outlook / Thunderbird | abonnement ICS | non testé |
| Nextcloud / DAVx⁵ (Android) | calendrier poussé dans Nextcloud, lisible par tout client CalDAV | écriture depuis le client **non remontée** |

**Écriture depuis l'agenda du téléphone vers FamilyBoard** : non faite. Deux voies, par coût croissant :
1. *Via Nextcloud* (déjà en place d'un côté) : FamilyBoard publie dans Nextcloud ; l'import CalDAV existant peut relire un calendrier Nextcloud
   **distinct** (jamais le même, sous peine de boucle de synchronisation). Coût faible, mais nécessite Nextcloud.
2. *Serveur CalDAV natif* (par exemple `sabre/dav` dans l'application) : écriture directe depuis tout agenda. **Coût élevé** (droits par foyer et par
   planning de garde, gestion des conflits, des occurrences récurrentes de garde alternée sans ligne stable, tests d'isolation) et surface d'attaque
   supplémentaire : à n'engager que si des clients le demandent. Recommandation : **ne pas le faire pour l'instant**.

## 4. Webhooks sortants et automatisation (n8n, Home Assistant, Zapier…)

**Livrés** (voir [WEBHOOKS.md](WEBHOOKS.md) pour le fonctionnement réel). Conception d'origine :

- Table `webhook_endpoints` (famille, URL https, secret, événements choisis, actif) et `webhook_deliveries` (statut, code, date, tentatives).
- Événements de départ, stables et documentés : `event.created|updated|deleted`, `task.created|completed`, `shopping.item_added`, `document.added`,
  `custody.exchange_upcoming`. **Pas** d'événements de santé, de journal parental ni de position : trop sensibles pour sortir de l'application.
- Signature `X-FamilyBoard-Signature: sha256=HMAC(secret, corps)` et horodatage dans l'en-tête (anti-rejeu).
- Envoi asynchrone par la tâche planifiée, nouvelles tentatives espacées, désactivation après échecs répétés, journal consultable.
- Adresses de destination soumises à la même protection que `LinkPreview` / CalDAV (`safePublicIp` : adresses privées refusées, adresse fixée).
- Réservé à une offre payante : c'est du support et de la fiabilité à tenir.
- Effort estimé : 3 à 4 jours avec tests ; risque faible s'il reste sortant et limité aux événements ci-dessus.

Une **API en lecture** avec jetons personnels (portée par famille, révocables, limitées par débit) est la suite logique, mais elle élargit la
surface d'attaque : après les webhooks, et avec des tests d'isolation dédiés.

## 5. Notifications

Web Push et e-mail existent. **ntfy** et **Gotify** (auto-hébergés, cohérents avec le positionnement « maîtrise des données ») seraient un ajout
simple sur la même file d'envoi (un POST par notification) : effort 1 jour, utile aux utilisateurs sans PWA installée sur iOS.

## 6. Paiement, stockage, OCR

- **Stripe** : en place. Les autres moyens de paiement (SEPA, Apple/Google Pay) se configurent côté Stripe sans changement de code, à vérifier.
- **Stockage** : disque local ou Nextcloud ; pas de S3. Un adaptateur S3 serait possible derrière `FileStore`, à étudier seulement si l'hébergement le demande.
- **OCR** : binaires locaux. L'extraction d'informations (dates d'expiration de garanties, montants de factures) sur ce texte serait une amélioration
  de P3 ; un OCR externe poserait la question RGPD déjà traitée dans `docs/RGPD.md`.

## 7. Ordre recommandé

1. ✅ Flux ICS conforme (fait ici).
2. ✅ Webhooks sortants signés ([WEBHOOKS.md](WEBHOOKS.md)).
3. ✅ ntfy / Gotify ([NOTIFICATIONS_NTFY_GOTIFY.md](NOTIFICATIONS_NTFY_GOTIFY.md)).
3 bis. ✅ Import d'un fichier .ics avec aperçu (voir § 8).
4. Vérifier sur appareils réels : abonnement Apple et Google, rafraîchissement, caractères accentués et émojis dans les titres (à faire par vous ou avec un appareil).
5. Ne pas lancer de serveur CalDAV natif avant une demande réelle.

## 8. Import d'un fichier .ics (migration depuis une autre application)

Page `/migration`, carte « Un fichier .ics (import unique) ». Deux étapes : **Analyser** (aucune écriture, résumé et avertissements) puis **Importer** (après confirmation).

| Cas | Traitement |
|---|---|
| Heure UTC (`…Z`) ou fuseau nommé (`TZID`) | convertie dans le fuseau de la famille (été/hiver pris en compte) |
| Noms de fuseaux Windows (Outlook : « Romance Standard Time »…) | reconnus pour les plus courants ; sinon fuseau inconnu |
| Fuseau inconnu, heure flottante | heure gardée telle quelle ; l'événement est compté dans l'avertissement |
| Journée entière | `DTEND` est exclusive en iCalendar : on enregistre le dernier jour inclus |
| Récurrence simple (chaque jour/semaine/mois/an, intervalle 1, `UNTIL` ou `COUNT`) | reprise avec sa date de fin |
| Récurrence complexe (toutes les 2 semaines, plusieurs jours, « 2e lundi »…) | importée **une seule fois, sans répétition**, et signalée |
| `EXDATE`, occurrence modifiée (`RECURRENCE-ID`), événement annulé | non repris, signalés dans le résumé |
| Alarmes (`VALARM`), invités, pièces jointes | ignorés |
| Doublons | ignorés (comparaison dans la famille uniquement) ; réimporter le même fichier ne crée rien |
| Fichier hors limites, non iCalendar, en Windows-1252 | refusé avec un message / converti en UTF-8 |

Limite connue : les récurrences complexes sont perdues (un seul événement). Les gérer proprement demanderait un moteur de récurrence complet ; à décider selon la demande réelle.
