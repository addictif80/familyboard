# Journal parental : chaîne d'empreintes

## Ce que fait la fonction

Chaque message du journal parental est « scellé » à l'envoi : l'application calcule une empreinte SHA-256 de ses champs immuables
(identifiant, famille, auteur d'origine, date de création, planning de garde, contenu, empreinte du fichier audio) **et de l'empreinte du
message précédent** de la famille. Les messages forment ainsi une chaîne. Code : `src/Core/CommLogChain.php`, scellement dans
`CommLogMessage::create()` (sous verrou de la famille : deux envois simultanés ne se lient pas au même précédent).

La vérification est disponible à tout moment :
- bouton **« 🔒 Vérifier l'intégrité »** en haut du journal (`GET /api/comm-log/integrity`, lecture seule) ;
- résultat et **empreinte de tête** imprimés dans l'**export judiciaire** (PDF), avec les limites ci-dessous.

## Ce qui est détecté

| Altération directe en base | Détectée ? |
|---|---|
| texte, date, auteur d'origine ou planning d'un message modifié | oui (`modifie`) |
| message supprimé ou ajouté **au milieu** | oui (`lien_rompu` sur le message suivant, ou `sans_empreinte`) |
| fichier audio remplacé | oui (`audio_modifie`) ; fichier absent : `audio_absent` |
| suppression des **derniers** messages | **non** par la chaîne seule |
| réécriture complète de la chaîne par quelqu'un qui maîtrise la base et connaît l'algorithme | **non** |

Un compte supprimé n'affecte pas la chaîne (l'auteur d'origine est conservé). En revanche, une **suppression légitime** (purge à la demande
d'un ancien membre, suppression de la famille) rompt la chaîne : elle est signalée comme `lien_rompu`, ce qui n'est pas forcément une fraude.

## Pourquoi l'« empreinte de tête »

Les deux derniers cas ne se détectent que si l'empreinte de tête a été **conservée ailleurs** (envoyée à l'autre parent, à l'avocat,
inscrite dans un constat). Cette ancre extérieure est ce qui donne de la valeur au dispositif ; la chaîne seule n'est qu'un indice technique.

## Messages antérieurs à la fonction

Ils sont scellés « après coup » (`chain_kind = 'backfill'`) lors du premier envoi ou par la tâche planifiée `comm_log_seal` (nocturne). Leur
scellement atteste l'état du message **à partir de ce moment seulement** (`chain_at`), pas avant : on ne peut pas prouver rétroactivement
qu'ils n'avaient pas été modifiés. L'export indique combien de messages sont dans ce cas.

## Valeur juridique

Ce n'est **pas** une preuve juridique en soi : c'est au juge d'apprécier. Les textes affichés à l'utilisateur ne disent plus « jamais
modifiables » (ce qui était inexact : la table est aussi écrite par la suppression de compte, la purge et le déplacement de stockage).
Pour un litige, un constat de commissaire de justice reste la voie la plus sûre.

## Pistes (non faites)

- envoyer chaque jour l'empreinte de tête par e-mail aux deux parents (ancre automatique hors serveur) ;
- horodatage qualifié (RFC 3161) de l'empreinte de tête : service tiers, coût et contrat à étudier.
