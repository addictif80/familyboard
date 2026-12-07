<?php
namespace App\Models;

use App\Core\Database;

/**
 * Notes personnelles façon Apple Notes : chaque note appartient à son auteur (user_id) et n'est
 * visible QUE par lui, sauf partage explicite avec un ou plusieurs membres précis de la famille
 * (note_members, même mécanisme que document_members — voir Document::attachMembers()). Un
 * membre partagé peut lire/modifier le contenu, mais seul l'auteur peut la supprimer ou changer
 * le partage (voir setMembers()/delete()).
 */
class Note
{
    /** Notes que CET utilisateur peut voir : les siennes + celles partagées avec lui. */
    public static function getForUser(int $familyId, int $userId): array
    {
        $rows = Database::fetchAll(
            'SELECT n.*, u.name AS author_name
             FROM notes n JOIN users u ON u.id = n.user_id
             WHERE n.family_id = ? AND (n.user_id = ? OR EXISTS (
                 SELECT 1 FROM note_members nm WHERE nm.note_id = n.id AND nm.user_id = ?
             ))
             ORDER BY n.pinned DESC, n.updated_at DESC',
            [$familyId, $userId, $userId]
        );
        self::attachMembers($rows);
        foreach ($rows as &$row) {
            $row['is_owner'] = (int)$row['user_id'] === $userId;
        }
        unset($row);
        return $rows;
    }

    public static function getById(int $id): ?array
    {
        $row = Database::fetch(
            'SELECT n.*, u.name AS author_name FROM notes n JOIN users u ON u.id = n.user_id WHERE n.id = ?',
            [$id]
        );
        if (!$row) return null;
        $rows = [$row];
        self::attachMembers($rows);
        return $rows[0];
    }

    /** Vrai si $userId peut voir/éditer cette note (auteur ou partagée avec lui). */
    public static function hasAccess(int $noteId, int $userId): bool
    {
        $row = Database::fetch(
            'SELECT 1 FROM notes n WHERE n.id = ? AND (n.user_id = ? OR EXISTS (
                 SELECT 1 FROM note_members nm WHERE nm.note_id = n.id AND nm.user_id = ?
             ))',
            [$noteId, $userId, $userId]
        );
        return (bool)$row;
    }

    public static function create(int $familyId, int $userId, string $title, string $content): int
    {
        return Database::insert(
            'INSERT INTO notes (family_id, user_id, title, content) VALUES (?,?,?,?)',
            [$familyId, $userId, $title, $content]
        );
    }

    /** L'accès (auteur ou membre partagé) est vérifié par l'appelant — voir hasAccess(). */
    public static function update(int $id, string $title, string $content): void
    {
        Database::execute('UPDATE notes SET title=?, content=? WHERE id=?', [$title, $content, $id]);
    }

    public static function togglePinned(int $id, int $userId): void
    {
        if (!self::hasAccess($id, $userId)) return;
        Database::execute('UPDATE notes SET pinned = NOT pinned WHERE id=?', [$id]);
    }

    /** Suppression réservée à l'auteur — un membre avec qui la note est seulement partagée ne
     *  peut pas la supprimer pour tout le monde. */
    public static function delete(int $id, int $ownerId): void
    {
        Database::execute('DELETE FROM notes WHERE id=? AND user_id=?', [$id, $ownerId]);
    }

    /** Partage réservé à l'auteur — remplace la liste complète des membres partagés. */
    public static function setMembers(int $noteId, int $ownerId, array $memberIds): void
    {
        if (!Database::fetch('SELECT 1 FROM notes WHERE id=? AND user_id=?', [$noteId, $ownerId])) return;
        Database::execute('DELETE FROM note_members WHERE note_id=?', [$noteId]);
        foreach (array_unique($memberIds) as $uid) {
            $uid = (int)$uid;
            if ($uid > 0 && $uid !== $ownerId) {
                Database::execute('INSERT IGNORE INTO note_members (note_id, user_id) VALUES (?, ?)', [$noteId, $uid]);
            }
        }
    }

    /** Attache un tableau 'members' à chaque ligne (1 requête supplémentaire quel que soit le
     *  nombre de lignes) — même principe que Document::attachMembers(). */
    private static function attachMembers(array &$rows): void
    {
        if (empty($rows)) return;
        $ids = array_column($rows, 'id');
        $ph  = implode(',', array_fill(0, count($ids), '?'));
        $memberRows = Database::fetchAll(
            "SELECT nm.note_id, u.id, u.name, u.color, u.avatar
             FROM note_members nm JOIN users u ON u.id = nm.user_id
             WHERE nm.note_id IN ($ph) ORDER BY u.name",
            $ids
        );
        $byNote = [];
        foreach ($memberRows as $mr) {
            $byNote[$mr['note_id']][] = [
                'id' => (int)$mr['id'], 'name' => $mr['name'], 'color' => $mr['color'], 'avatar' => $mr['avatar'],
            ];
        }
        foreach ($rows as &$row) {
            $row['members'] = $byNote[$row['id']] ?? [];
        }
        unset($row);
    }
}
