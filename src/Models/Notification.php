<?php
namespace App\Models;

use App\Core\Database;

class Notification
{
    /** $entityType/$entityId : l'enregistrement précis concerné (ex. 'event'/12), pour que le
     *  clic sur la notification ouvre sa prévisualisation lecture seule (voir
     *  NotificationController::preview()) au lieu de simplement renvoyer vers le module via
     *  $link — qui reste affiché comme lien "page complète" de secours dans cette modal. */
    public static function create(
        int $userId, string $type, string $title, string $message, ?string $link = null,
        ?string $entityType = null, ?int $entityId = null
    ): int {
        $id = Database::insert(
            'INSERT INTO notifications (user_id, type, title, message, link, entity_type, entity_id) VALUES (?,?,?,?,?,?,?)',
            [$userId, $type, $title, $message, $link, $entityType, $entityId]
        );
        try {
            \App\Core\Push::sendToUser($userId, $title, $message, $link, NotificationPreference::categoryForNotification($type), $type);
        } catch (\Throwable $e) {
            error_log('Push notification error: ' . $e->getMessage());
        }
        return $id;
    }

    public static function getById(int $id): ?array
    {
        return Database::fetch('SELECT * FROM notifications WHERE id=?', [$id]);
    }

    public static function getByUser(int $userId, int $limit = 20): array
    {
        return Database::fetchAll(
            'SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT ?',
            [$userId, $limit]
        );
    }

    /**
     * Une page de notifications pour le centre de notifications (plus récentes d'abord).
     * $filter : 'unread' | 'all' ; $type : un type précis ou null ; $beforeId : curseur (id de la dernière reçue).
     * @return array{items: array, has_more: bool}
     */
    public static function getPage(int $userId, string $filter = 'all', ?string $type = null, ?int $beforeId = null, int $limit = 20): array
    {
        $limit = max(1, min(50, $limit));
        $sql = 'SELECT * FROM notifications WHERE user_id = ?';
        $args = [$userId];
        if ($filter === 'unread') $sql .= ' AND is_read = 0';
        if ($type !== null && $type !== '') { $sql .= ' AND type = ?'; $args[] = $type; }
        if ($beforeId !== null && $beforeId > 0) { $sql .= ' AND id < ?'; $args[] = $beforeId; }
        $sql .= ' ORDER BY id DESC LIMIT ' . ($limit + 1);
        $rows = Database::fetchAll($sql, $args);
        $hasMore = count($rows) > $limit;
        return ['items' => array_slice($rows, 0, $limit), 'has_more' => $hasMore];
    }

    /** Types présents dans les notifications de l'utilisateur, avec le nombre de non lues : alimente les filtres. */
    public static function typeCounts(int $userId): array
    {
        return Database::fetchAll(
            'SELECT type, COUNT(*) AS total, SUM(is_read = 0) AS unread FROM notifications WHERE user_id = ? GROUP BY type ORDER BY total DESC',
            [$userId]
        );
    }

    public static function markUnread(int $id, int $userId): void
    {
        Database::execute('UPDATE notifications SET is_read = 0 WHERE id = ? AND user_id = ?', [$id, $userId]);
    }

    public static function delete(int $id, int $userId): void
    {
        Database::execute('DELETE FROM notifications WHERE id = ? AND user_id = ?', [$id, $userId]);
    }

    /** Efface les notifications déjà lues (les non lues sont conservées). */
    public static function deleteRead(int $userId): int
    {
        return Database::execute('DELETE FROM notifications WHERE user_id = ? AND is_read = 1', [$userId]);
    }

    public static function markRead(int $id, int $userId): void
    {
        Database::execute('UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?', [$id, $userId]);
    }

    public static function markAllRead(int $userId): void
    {
        Database::execute('UPDATE notifications SET is_read=1 WHERE user_id=?', [$userId]);
    }

    public static function getUnreadCount(int $userId): int
    {
        $row = Database::fetch('SELECT COUNT(*) as cnt FROM notifications WHERE user_id=? AND is_read=0', [$userId]);
        return (int)($row['cnt'] ?? 0);
    }

    /**
     * $custodyScheduleId : quand l'évènement concerne un enfant en garde partagée précis (garde,
     * proposition, journal parental…), passer l'ID du planning concerné pour que les comptes à
     * accès restreint (role=coparent) ne reçoivent que les évènements pertinents pour eux — ils
     * ne doivent jamais être notifiés d'un évènement familial générique (mur, chat, document,
     * calendrier...) sans rapport avec la garde.
     */
    public static function notifyFamily(
        int $familyId, int $excludeUserId, string $type, string $title, string $message, ?string $link = null,
        ?int $custodyScheduleId = null, ?string $entityType = null, ?int $entityId = null
    ): void {
        $users = User::getByFamily($familyId);
        foreach ($users as $user) {
            if ($user['id'] === $excludeUserId) continue;
            if ($user['role'] === 'coparent') {
                if ($custodyScheduleId === null || !Custody::userHasAccessToSchedule((int)$user['id'], $custodyScheduleId)) {
                    continue;
                }
            }
            self::create((int)$user['id'], $type, $title, $message, $link, $entityType, $entityId);
        }
    }

    /**
     * Notification envoyée à ma famille ET à toutes mes familles amies (scope "familles amies"
     * du mur social) — réutilise notifyFamily() pour ma propre famille (mêmes règles co-parent),
     * puis notifie tous les membres non co-parent de chaque famille amie.
     */
    public static function notifyNetwork(
        int $familyId, int $excludeUserId, string $type, string $title, string $message, ?string $link = null,
        ?string $entityType = null, ?int $entityId = null
    ): void {
        self::notifyFamily($familyId, $excludeUserId, $type, $title, $message, $link, null, $entityType, $entityId);
        foreach (\App\Models\FamilyFriend::getAcceptedFor($familyId) as $friendFamily) {
            foreach (User::getByFamily((int)$friendFamily['family_id']) as $member) {
                if ($member['role'] === 'coparent') continue;
                self::create((int)$member['id'], $type, $title, $message, $link, $entityType, $entityId);
            }
        }
    }

    /**
     * Notification système envoyée par un administrateur à tous les utilisateurs, toutes
     * familles confondues. Le contenu long (WYSIWYG) est stocké une seule fois dans
     * system_notifications ; chaque destinataire reçoit une notification pointant vers sa page
     * dédiée (/notifications/{id}), affichée au clic depuis la cloche du site ou le push navigateur.
     */
    public static function broadcastToAll(string $title, string $shortText, string $contentHtml): int
    {
        $userIds = array_map(fn($row) => (int)$row['id'], Database::fetchAll('SELECT id FROM users'));
        return self::sendSystemNotification($userIds, $title, $shortText, $contentHtml);
    }

    /**
     * Variante ciblée de broadcastToAll() : même mécanique (contenu stocké une seule fois dans
     * system_notifications, page dédiée au clic) mais réservée aux comptes listés dans
     * $userIds — pour un administrateur système qui veut prévenir un ou quelques utilisateurs
     * précis plutôt que tout FamilyBoard. Les ids invalides (utilisateur supprimé entre-temps,
     * id qui n'existe pas) sont silencieusement ignorés plutôt que de faire échouer l'envoi aux
     * destinataires valides.
     */
    public static function sendToUsers(array $userIds, string $title, string $shortText, string $contentHtml): int
    {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));
        if (!$userIds) return 0;
        $ph = implode(',', array_fill(0, count($userIds), '?'));
        $validIds = array_map(fn($row) => (int)$row['id'], Database::fetchAll("SELECT id FROM users WHERE id IN ($ph)", $userIds));
        return self::sendSystemNotification($validIds, $title, $shortText, $contentHtml);
    }

    /** Historique admin, toutes familles confondues — rétroactif : la table notifications existe
     *  depuis la toute première version de l'application (schema.sql), donc cette vue couvre
     *  aussi tout ce qui a été envoyé avant que ce panneau admin n'existe. Les notifications
     *  "système" (broadcast admin, voir sendSystemNotification()) sont enrichies du contenu HTML
     *  complet (system_notifications.content_html) pour l'aperçu — les autres (générées par
     *  l'activité courante de l'app : tâche assignée, post mur...) n'ont qu'un message court.
     *  Voir AdminController::index() (tab=history) / templates/admin/tabs/history.php. */
    public static function getAllAdmin(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = self::buildAdminWhere($filters);
        return Database::fetchAll(
            "SELECT n.*, u.name as recipient_name, u.email as recipient_email, f.id as family_id, f.name as family_name,
                    sn.content_html as system_content_html
             FROM notifications n
             JOIN users u ON u.id = n.user_id
             JOIN families f ON f.id = u.family_id
             LEFT JOIN system_notifications sn ON n.entity_type = 'system' AND sn.id = n.entity_id
             WHERE $where ORDER BY n.created_at DESC LIMIT ? OFFSET ?",
            [...$params, $limit, $offset]
        );
    }

    public static function countAllAdmin(array $filters): int
    {
        [$where, $params] = self::buildAdminWhere($filters);
        $row = Database::fetch(
            "SELECT COUNT(*) c FROM notifications n JOIN users u ON u.id = n.user_id JOIN families f ON f.id = u.family_id WHERE $where",
            $params
        );
        return (int)($row['c'] ?? 0);
    }

    public static function getDistinctTypes(): array
    {
        return array_column(Database::fetchAll('SELECT DISTINCT type FROM notifications ORDER BY type'), 'type');
    }

    private static function buildAdminWhere(array $filters): array
    {
        $where  = ['1=1'];
        $params = [];
        if (!empty($filters['family_id'])) {
            $where[] = 'f.id = ?';
            $params[] = (int)$filters['family_id'];
        }
        if (!empty($filters['type'])) {
            $where[] = 'n.type = ?';
            $params[] = $filters['type'];
        }
        if (!empty($filters['q'])) {
            $where[] = '(n.title LIKE ? OR n.message LIKE ? OR u.name LIKE ?)';
            $like = '%' . $filters['q'] . '%';
            $params[] = $like; $params[] = $like; $params[] = $like;
        }
        if (!empty($filters['date_from'])) {
            $where[] = 'n.created_at >= ?';
            $params[] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'n.created_at <= ?';
            $params[] = $filters['date_to'] . ' 23:59:59';
        }
        return [implode(' AND ', $where), $params];
    }

    private static function sendSystemNotification(array $userIds, string $title, string $shortText, string $contentHtml): int
    {
        if (!$userIds) return 0;
        $sysId = SystemNotification::create($title, $shortText, $contentHtml);
        $link  = BASE_URL . '/notifications/' . $sysId;

        foreach ($userIds as $id) {
            self::create($id, 'system', $title, $shortText, $link, 'system', $sysId);
        }
        return count($userIds);
    }
}
