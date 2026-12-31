<?php
namespace App\Core;

/**
 * Chaîne d'empreintes du journal parental.
 *
 * Chaque message reçoit, à l'envoi, une empreinte SHA-256 de ses champs immuables ET de l'empreinte du message précédent de la famille.
 * Modifier, retirer ou insérer un message en base après coup casse la chaîne à cet endroit : verify() le détecte et dit lequel.
 *
 * CE QUE CELA PROUVE — et ne prouve pas :
 *  - détecte : modification du texte, de la date, de l'auteur d'origine, du fichier audio ; suppression ou ajout d'un message au milieu ;
 *  - ne détecte PAS : la suppression des DERNIERS messages, ni une réécriture complète de la chaîne par quelqu'un qui maîtrise la base
 *    ET connaît l'algorithme. D'où l'« empreinte de tête » (head) : la conserver ailleurs (l'autre parent, un courrier, un constat) ancre
 *    l'état du journal à une date. Seule cette ancre extérieure donne une valeur probante ; la chaîne seule est un indice technique.
 *  - jamais une preuve juridique en soi : c'est au juge d'apprécier (un constat de commissaire de justice reste la voie la plus sûre).
 *
 * Champs hachés (immuables par conception) : id, famille, auteur d'origine (user_id, sinon former_user_id : un compte supprimé ne casse
 * pas la chaîne), date de création, planning de garde, contenu, empreinte du fichier audio. NON hachés, car modifiés légitimement :
 * user_id (détaché à la suppression d'un compte), former_user_name, audio_path (déplacement de stockage).
 *
 * Un message supprimé légitimement (purge à la demande d'un ancien membre, suppression de la famille) rompt la chaîne : verify() le
 * signale comme « lien rompu » — c'est un constat, pas forcément une fraude.
 */
final class CommLogChain
{
    private const VERSION = 'FBCHAIN1';

    /** Empreinte d'un message. $prev = empreinte du message précédent ('' pour le premier de la famille). */
    public static function hashRow(array $m, string $prev): string
    {
        $author = $m['user_id'] ?? null;
        if ($author === null || $author === '') $author = $m['former_user_id'] ?? '';
        return hash('sha256', implode('|', [
            self::VERSION,
            $prev,
            (int)$m['family_id'],
            (int)$m['id'],
            (string)$author,
            (string)$m['created_at'],
            $m['custody_schedule_id'] === null || ($m['custody_schedule_id'] ?? '') === '' ? '' : (int)$m['custody_schedule_id'],
            hash('sha256', (string)$m['content']),
            (string)($m['audio_sha256'] ?? ''),
        ]));
    }

    /**
     * Scelle les messages sans empreinte, dans l'ordre des id. $liveId : le message qui vient d'être envoyé (scellé 'live') ; les
     * autres, antérieurs à la fonction, sont scellés 'backfill'. Doit tourner sous le verrou de la famille.
     * @return int nombre de messages scellés
     */
    public static function sealPending(int $familyId, ?int $liveId = null): int
    {
        $prev = (string)(Database::fetch(
            'SELECT chain_hash FROM comm_log_messages WHERE family_id=? AND chain_hash IS NOT NULL ORDER BY id DESC LIMIT 1', [$familyId]
        )['chain_hash'] ?? '');
        $rows = Database::fetchAll('SELECT * FROM comm_log_messages WHERE family_id=? AND chain_hash IS NULL ORDER BY id ASC', [$familyId]);
        $n = 0;
        foreach ($rows as $m) {
            if (!empty($m['audio_path']) && empty($m['audio_sha256'])) {
                $p = FileStore::resolveLocalPath($m['audio_path']);
                if ($p && is_file($p)) { $m['audio_sha256'] = hash_file('sha256', $p); }
            }
            $kind = ($liveId !== null && (int)$m['id'] === $liveId) ? 'live' : 'backfill';
            $h = self::hashRow($m, $prev);
            Database::execute(
                'UPDATE comm_log_messages SET chain_prev=?, chain_hash=?, chain_kind=?, chain_at=UTC_TIMESTAMP(), audio_sha256=COALESCE(audio_sha256, ?) WHERE id=? AND chain_hash IS NULL',
                [$prev, $h, $kind, $m['audio_sha256'] ?? null, $m['id']]
            );
            $prev = $h;
            $n++;
        }
        return $n;
    }

    /** Scelle les messages en attente d'une famille (tâche planifiée, sous verrou). */
    public static function sealFamily(int $familyId): int
    {
        $pdo = Database::getInstance();
        $own = !$pdo->inTransaction();
        if ($own) $pdo->beginTransaction();
        try {
            Database::fetch('SELECT id FROM families WHERE id=? FOR UPDATE', [$familyId]);
            $n = self::sealPending($familyId);
            if ($own) $pdo->commit();
            return $n;
        } catch (\Throwable $e) {
            if ($own && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Vérifie toute la chaîne d'une famille (lecture seule).
     * @return array{ok:bool, count:int, sealed:int, unsealed:int, backfilled:int, head:?string, problems:list<array{id:int,type:string,detail:string}>}
     */
    public static function verify(int $familyId): array
    {
        $rows = Database::fetchAll('SELECT * FROM comm_log_messages WHERE family_id=? ORDER BY id ASC', [$familyId]);
        $prev = ''; $problems = []; $sealed = 0; $unsealed = 0; $back = 0; $head = null; $seenSealed = false;
        foreach ($rows as $m) {
            if ($m['chain_hash'] === null) {
                $unsealed++;
                // Un message non scellé APRÈS des messages scellés est anormal (écriture directe en base, ou scellement échoué).
                if ($seenSealed) $problems[] = ['id' => (int)$m['id'], 'type' => 'sans_empreinte', 'detail' => 'Message sans empreinte inséré après des messages scellés.'];
                continue;
            }
            $seenSealed = true; $sealed++;
            if ($m['chain_kind'] === 'backfill') $back++;
            if ((string)$m['chain_prev'] !== $prev) {
                $problems[] = ['id' => (int)$m['id'], 'type' => 'lien_rompu', 'detail' => 'Un ou plusieurs messages précédents ont été supprimés, ajoutés ou déplacés.'];
            }
            if (!hash_equals(self::hashRow($m, (string)$m['chain_prev']), (string)$m['chain_hash'])) {
                $problems[] = ['id' => (int)$m['id'], 'type' => 'modifie', 'detail' => 'Le contenu, la date, l\'auteur ou le planning de ce message ne correspondent plus à son empreinte.'];
            }
            if (!empty($m['audio_sha256']) && !empty($m['audio_path'])) {
                $p = FileStore::resolveLocalPath($m['audio_path']);
                if (!$p || !is_file($p)) $problems[] = ['id' => (int)$m['id'], 'type' => 'audio_absent', 'detail' => 'Fichier audio introuvable.'];
                elseif (!hash_equals($m['audio_sha256'], hash_file('sha256', $p))) $problems[] = ['id' => (int)$m['id'], 'type' => 'audio_modifie', 'detail' => 'Le fichier audio ne correspond plus à son empreinte.'];
            }
            $prev = (string)$m['chain_hash'];
            $head = $prev;
        }
        return ['ok' => !$problems, 'count' => count($rows), 'sealed' => $sealed, 'unsealed' => $unsealed, 'backfilled' => $back, 'head' => $head, 'problems' => $problems];
    }
}
