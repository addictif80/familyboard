# Contrat abmailserver → FamilyBoard : messages de scan

Une adresse `scan-<slug>-<suffixe>@<domaine>` par famille. **abmailserver** lit la boîte de scan et envoie
chaque message à FamilyBoard (aucun accès IMAP côté FamilyBoard). Désactivé par défaut des deux côtés
(`abmail_enabled` = `1` dans `app_settings` côté FamilyBoard).

## Requête
`POST {BASE_URL}/api/mail-scan/ingest` — HTTPS, `multipart/form-data`, une pièce jointe par champ `files[]`
**dans l'ordre signé**. Un seul appel par message.

| En-tête | Contenu |
|---|---|
| `X-AB-Timestamp` | secondes Unix de l'envoi |
| `X-AB-Message-Id` | identifiant du message dans la boîte de scan (max 255 car.) |
| `X-AB-Family` | slug de la famille (`families.mail_slug`, partie de l'adresse sans `scan-` ni suffixe) |
| `X-AB-Sender` | adresse de l'expéditeur **vérifiée** par abmailserver |
| `X-AB-Sender-Verified` | `1` si le serveur a vérifié l'expéditeur (SPF/DKIM/DMARC…), sinon `0` |
| `X-AB-Signature` | HMAC-SHA256 hexadécimal (voir ci-dessous) |

## Signature
Secret partagé par installation (`abmail_webhook_secret`). Chaîne signée, lignes séparées par `\n` :

```
<timestamp>
<message-id>
<slug>
<expéditeur en minuscules>
<1 si vérifié, sinon 0>
<sha256>:<mime en minuscules>:<base64(nom de fichier)>      ← une ligne par fichier, dans l'ordre d'envoi
```

FamilyBoard recalcule les empreintes sur ce qu'il a **réellement reçu** (jamais sur des valeurs annoncées) :
modifier un fichier, son nom, son type, l'expéditeur ou la famille invalide la signature.
Implémentation de référence : `src/Core/MailScanSignature.php` (test : `tests/MailScanSignatureTest.php`).

## Anti-rejeu
Horodatage à ±5 min ; identifiants de message retenus 48 h (un doublon répond `200`, sans effet).

## Réponses
| Code | Sens | Action d'abmailserver |
|---|---|---|
| `200` | accepté ou déjà reçu | corps : `{"ok":true,"duplicate":bool,"files":[{"name","status","reason","document_id"}]}` |
| `400` | requête malformée (en-tête manquant, fichier incomplet) | définitif |
| `401` | signature fausse ou horodatage périmé | définitif |
| `404` | intégration désactivée ou famille inconnue | définitif |
| `5xx` (dont `503` maintenance) | échec de traitement, **rien n'a été retenu** | réessayer avec délais croissants |

`status` par fichier : `processed` (rangé dans Documents, `document_id`), `to_review` (illisible pour l'OCR :
conservé côté FamilyBoard, la famille est notifiée), `rejected` (abmailserver garde le message dans « refusés »).
`reason` des refus : `sender_not_verified`, `sender_not_member`, `macros`, `type_not_allowed`,
`content_mismatch`, `too_large`, `empty`, `conversion_failed`.

## Ce que FamilyBoard accepte
Expéditeur vérifié **et** membre de cette famille. PDF, JPG/PNG/WebP, et Office (doc/docx/xls/xlsx/ppt/pptx/odt/ods/odp,
converti en PDF par LibreOffice). Macros refusées (extensions `.docm`/`.xlsm`… et projets VBA détectés dans le contenu). 20 Mo max par fichier.

## Tableau de bord : derniers non lus et ouverture d'un message (FamilyBoard → abmailserver)

FamilyBoard affiche sur son tableau de bord les 5 plus récents messages non lus (expéditeur + titre) ; un clic ouvre ce message dans le webmail. Deux ajouts attendus côté abmailserver (sans eux, FamilyBoard n'affiche que le compteur et ouvre le webmail à la racine).

**1. `GET /api/v1/familyboard/families/{slug}/unread/messages?limit=5`** (droit `familyboard:read`) :
```json
{ "unread": 7, "messages": [ { "folder": "INBOX", "uid": 101, "subject": "Facture mars", "from": { "name": "EDF", "address": "noreply@edf.fr" }, "date": "2026-12-23T08:00:00+01:00" } ] }
```
Les plus récents d'abord, non lus seulement, boîte de la famille uniquement (jamais la boîte de scan). `from` peut aussi être une chaîne. `uid` est l'UID IMAP du dossier (le webmail l'adresse par `#/<dossier>/<uid>`). Ne rien marquer comme lu en lisant cette liste. FamilyBoard écarte toute entrée dont l'`uid` n'est pas un entier positif ou dont le dossier contient des caractères hors lettres/chiffres/espace/`. _ - /`.

**2. Lien profond dans la connexion unique** : la charge du jeton peut contenir
```json
"open": { "folder": "INBOX", "uid": 101 }
```
(signé avec le reste). Si `open` est présent et valide (mêmes règles de dossier, `uid` entier > 0), rediriger (303) vers `/webmail#/<dossier encodé avec encodeURIComponent>/<uid>` au lieu de `/webmail`. Sinon (absent ou invalide) : comportement actuel. Le dossier doit appartenir à la boîte de famille (le webmail s'ouvre de toute façon sur cette seule boîte).
