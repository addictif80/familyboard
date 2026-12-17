<?php
namespace App\Models;

use App\Core\Database;

/** État de réconciliation de la synchronisation contacts → Nextcloud (voir
 *  App\Core\NextcloudContactSync) : quel contact a déjà été poussé pour quelle famille, avec quel
 *  contenu — permet de détecter un changement (hash différent) ou une suppression (UID plus
 *  présent dans l'état désiré) sans dépendre d'un hook par écriture. Même principe que
 *  NextcloudCalendarItem, à l'échelle de la famille plutôt que du membre (un seul carnet
 *  d'adresses partagé, pas un par membre). */
class NextcloudContactItem
{
    /** @return array<string, string> uid => hash */
    public static function getForFamily(int $familyId): array
    {
        $rows = Database::fetchAll('SELECT item_uid, content_hash FROM nextcloud_contact_items WHERE family_id = ?', [$familyId]);
        $map = [];
        foreach ($rows as $row) {
            $map[$row['item_uid']] = $row['content_hash'];
        }
        return $map;
    }

    public static function upsert(int $familyId, string $uid, string $hash): void
    {
        Database::execute(
            'INSERT INTO nextcloud_contact_items (family_id, item_uid, content_hash) VALUES (?,?,?)
             ON DUPLICATE KEY UPDATE content_hash = VALUES(content_hash), synced_at = NOW()',
            [$familyId, $uid, $hash]
        );
    }

    public static function delete(int $familyId, string $uid): void
    {
        Database::execute('DELETE FROM nextcloud_contact_items WHERE family_id = ? AND item_uid = ?', [$familyId, $uid]);
    }
}
