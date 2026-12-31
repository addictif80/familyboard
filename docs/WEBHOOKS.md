# Webhooks sortants

FamilyBoard peut envoyer un message HTTP signé à l'adresse de votre choix (n8n, Home Assistant, Zapier, Node-RED, un script…) quand un événement
se produit dans la famille. C'est **sortant uniquement** : rien ne permet de lire ou de modifier des données depuis l'extérieur.

**Où** : Paramètres > Famille > *Automatisations (webhooks)* (réservé à l'administrateur de la famille). **Fonction Premium** : les points d'accès
existants sont conservés si l'abonnement s'arrête, mais plus rien n'est envoyé.

## Événements

| Clé | Quand | Contenu de `data` |
|---|---|---|
| `event.created` / `event.updated` / `event.deleted` | événement du calendrier ajouté, modifié, supprimé | `id`, `title`, `start_datetime`, `end_datetime`, `all_day`, `location` |
| `task.created` | tâche ajoutée à une liste de type « tâches » | `id`, `list_id`, `list_name`, `title`, `due_date` |
| `task.completed` | tâche cochée comme terminée | idem + `completed: true` |
| `shopping.item_added` | article ajouté à une liste de type « courses » | `id`, `list_id`, `list_name`, `title`, `due_date` |
| `document.added` | document ajouté | `id`, `title` |
| `ping` | bouton « Tester » | `message` |

**Jamais envoyés** : les modules santé et carnet de santé, le journal parental, la position, la garde partagée (un événement ou un document lié à un planning de
garde n'émet rien), les notes et descriptions. **Attention** : les *titres* que vous saisissez sont transmis tels quels. Si un titre contient une information
sensible, ne vous abonnez pas à cet événement ou n'utilisez qu'un service que vous maîtrisez.

## Enveloppe

```json
{
  "id": "9f2c1a7e4b0d3a68",
  "event": "event.created",
  "created_at": "2026-12-31T14:03:22+00:00",
  "family_id": 12,
  "data": { "id": 481, "title": "Dentiste", "start_datetime": "2026-01-08 10:00:00", "end_datetime": "2026-01-08 11:00:00", "all_day": false, "location": null }
}
```

En-têtes : `Content-Type: application/json`, `User-Agent: FamilyBoard-Webhook/1`, `X-FamilyBoard-Event`, `X-FamilyBoard-Delivery` (= `id`, identique à chaque nouvelle tentative :
dédupliquez dessus), `X-FamilyBoard-Timestamp` (secondes Unix), `X-FamilyBoard-Signature`.

## Vérifier la signature

`X-FamilyBoard-Signature` = `sha256=` + HMAC-SHA256 hexadécimal de `horodatage + "." + corps brut`, avec le secret du point d'accès (`whsec_…`, affiché **une seule fois** à la
création ; « Nouveau secret » en génère un autre et invalide l'ancien). Refusez aussi un horodatage vieux de plus de 5 minutes (anti-rejeu).

```php
// PHP
$body = file_get_contents('php://input');
$ts = (int)($_SERVER['HTTP_X_FAMILYBOARD_TIMESTAMP'] ?? 0);
$expected = 'sha256=' . hash_hmac('sha256', $ts . '.' . $body, $secret);
if (abs(time() - $ts) > 300 || !hash_equals($expected, $_SERVER['HTTP_X_FAMILYBOARD_SIGNATURE'] ?? '')) { http_response_code(401); exit; }
```

```python
# Python
import hmac, hashlib, time
def verifier(secret: str, body: bytes, ts: str, signature: str) -> bool:
    attendu = "sha256=" + hmac.new(secret.encode(), ts.encode() + b"." + body, hashlib.sha256).hexdigest()
    return abs(time.time() - int(ts)) <= 300 and hmac.compare_digest(attendu, signature)
```

```js
// Node.js
const crypto = require('crypto');
const verifier = (secret, body, ts, signature) =>
  Math.abs(Date.now() / 1000 - Number(ts)) <= 300 &&
  crypto.timingSafeEqual(Buffer.from('sha256=' + crypto.createHmac('sha256', secret).update(ts + '.' + body).digest('hex')), Buffer.from(signature));
```

## Livraison

- Réponse **2xx** = reçu. Toute autre réponse, ou une absence de réponse (5 s pour se connecter, 10 s au total), est un échec.
- **5 tentatives** au plus, espacées de 1 min, 5 min, 30 min, 2 h ; puis l'envoi est abandonné (« Échec » dans le journal).
- **5 envois abandonnés d'affilée** désactivent le point d'accès (« En pause », avec la raison) ; un succès remet le compteur à zéro. « Réactiver » le remet en service.
- L'envoi est fait par la tâche planifiée (chaque minute), jamais pendant votre action : un destinataire lent ne ralentit pas l'application. L'ordre d'arrivée n'est
  pas garanti entre deux événements ; utilisez `created_at`.
- Journal : les 8 derniers envois par point d'accès dans la page ; conservé 30 jours.
- Limite : 5 points d'accès par famille.

## Sécurité

- **https uniquement**, certificat vérifié, pas d'identifiant dans l'URL (utilisez la signature).
- Adresses **privées, locales ou réservées refusées** (réseau interne, `localhost`, métadonnées cloud `169.254.169.254`…), contrôle fait à la création **et à chaque envoi** ;
  la connexion est fixée sur l'adresse vérifiée (pas de seconde résolution DNS) et **aucune redirection n'est suivie**.
  Conséquence : un service qui n'est joignable que dans votre réseau local (Home Assistant sur `192.168.x.x`) ne peut pas être appelé directement ; passez par une adresse
  publique en https (tunnel, reverse proxy) ou par n8n hébergé.
- Seule l'IPv4 est prise en charge pour la destination.
- Le secret est chiffré en base (`APP_ENCRYPTION_KEY`) : sans cette clé, les secrets existants deviennent illisibles et les envois échouent (message dans le journal).

## Limites connues

- Un événement du calendrier **récurrent** n'émet qu'un événement pour la série, pas une occurrence par jour.
- Les événements importés (CalDAV, ICS) et ceux créés par les co-parents ou par les sondages n'émettent rien pour l'instant ; seuls ceux saisis dans le calendrier, les tâches, les courses et les documents le font.
- Pas de ré-émission manuelle d'un envoi abandonné.
