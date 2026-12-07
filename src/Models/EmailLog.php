<?php
namespace App\Models;

use App\Core\Database;

class EmailLog
{
    public static function add(int $familyId, ?int $sentBy, string $toEmail, string $toName, string $subject, string $body, string $type, bool $success, string $error = ''): void
    {
        Database::insert(
            'INSERT INTO email_logs (family_id, sent_by, to_email, to_name, subject, body, type, status, error_message)
             VALUES (?,?,?,?,?,?,?,?,?)',
            [$familyId, $sentBy, $toEmail, $toName, $subject, $body, $type,
             $success ? 'sent' : 'failed', $error ?: null]
        );
    }

    public static function getByFamily(int $familyId, int $limit = 50): array
    {
        return Database::fetchAll(
            'SELECT el.*, u.name as sender_name FROM email_logs el
             LEFT JOIN users u ON u.id = el.sent_by
             WHERE el.family_id = ?
             ORDER BY el.created_at DESC LIMIT ?',
            [$familyId, $limit]
        );
    }

    public static function getLastSent(int $familyId, string $type, string $reference): ?array
    {
        return Database::fetch(
            'SELECT * FROM email_logs WHERE family_id = ? AND type = ? AND to_email = ? ORDER BY created_at DESC LIMIT 1',
            [$familyId, $type, $reference]
        );
    }

    /** Historique admin, toutes familles confondues — rétroactif : email_logs existe depuis la
     *  toute première version de l'application (schema.sql) et Mail::send() y journalise CHAQUE
     *  envoi (succès ou échec), donc cette vue couvre aussi tout ce qui a été envoyé avant que ce
     *  panneau admin n'existe. Voir AdminController::index() (tab=history) /
     *  templates/admin/tabs/history.php. */
    public static function getAllAdmin(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = self::buildAdminWhere($filters);
        // LEFT JOIN families : family_id vaut 0 pour les e-mails envoyés hors contexte d'une
        // famille précise (newsletter, rapport URSSAF, alerte de litige commercial à l'admin
        // système — voir Mail::send(0, ...) dans ces flux) ; un JOIN classique les aurait
        // silencieusement exclus de l'historique.
        return Database::fetchAll(
            "SELECT el.*, u.name as sender_name, f.name as family_name
             FROM email_logs el
             LEFT JOIN users u ON u.id = el.sent_by
             LEFT JOIN families f ON f.id = el.family_id
             WHERE $where ORDER BY el.created_at DESC LIMIT ? OFFSET ?",
            [...$params, $limit, $offset]
        );
    }

    public static function countAllAdmin(array $filters): int
    {
        [$where, $params] = self::buildAdminWhere($filters);
        $row = Database::fetch("SELECT COUNT(*) c FROM email_logs el LEFT JOIN families f ON f.id = el.family_id WHERE $where", $params);
        return (int)($row['c'] ?? 0);
    }

    public static function getDistinctTypes(): array
    {
        return array_column(Database::fetchAll('SELECT DISTINCT type FROM email_logs ORDER BY type'), 'type');
    }

    private static function buildAdminWhere(array $filters): array
    {
        $where  = ['1=1'];
        $params = [];
        if (!empty($filters['family_id'])) {
            $where[] = 'el.family_id = ?';
            $params[] = (int)$filters['family_id'];
        }
        if (!empty($filters['type'])) {
            $where[] = 'el.type = ?';
            $params[] = $filters['type'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'el.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['q'])) {
            $where[] = '(el.subject LIKE ? OR el.to_email LIKE ? OR el.to_name LIKE ?)';
            $like = '%' . $filters['q'] . '%';
            $params[] = $like; $params[] = $like; $params[] = $like;
        }
        if (!empty($filters['date_from'])) {
            $where[] = 'el.created_at >= ?';
            $params[] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'el.created_at <= ?';
            $params[] = $filters['date_to'] . ' 23:59:59';
        }
        return [implode(' AND ', $where), $params];
    }
}
