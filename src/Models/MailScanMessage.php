<?php
namespace App\Models;

use App\Core\Database;

/** Messages de scan reçus d'abmailserver : déduplication (anti-rejeu) et pièces jointes mises de côté. */
class MailScanMessage
{
    public const RETENTION_HOURS = 48; // au moins 24 h exigées par le contrat

    /** Réserve l'identifiant. false = déjà reçu (l'appel répété est sans effet). */
    public static function claim(string $messageId, int $familyId, string $sender): bool
    {
        try {
            Database::insert('INSERT INTO mail_scan_messages (message_id, family_id, sender) VALUES (?,?,?)', [$messageId, $familyId, $sender]);
            return true;
        } catch (\PDOException $e) {
            if ((string)$e->getCode() === '23000') return false;
            throw $e;
        }
    }

    /** Annule la réservation (traitement interrompu : abmailserver doit pouvoir réessayer). */
    public static function release(string $messageId): void
    {
        Database::execute('DELETE FROM mail_scan_messages WHERE message_id = ?', [$messageId]);
    }

    public static function purgeOld(): int
    {
        return Database::execute('DELETE FROM mail_scan_messages WHERE received_at < (NOW() - INTERVAL ' . self::RETENTION_HOURS . ' HOUR)');
    }

    public static function recordFile(int $familyId, string $messageId, ?int $userId, string $name, ?string $mime, string $sha256, string $status, ?string $reason, ?int $documentId = null, ?string $path = null): int
    {
        return (int)Database::insert(
            'INSERT INTO mail_scan_files (family_id, message_id, user_id, original_name, mime, sha256, status, reason, document_id, file_path) VALUES (?,?,?,?,?,?,?,?,?,?)',
            [$familyId, $messageId, $userId, mb_substr($name, 0, 255), $mime, $sha256, $status, $reason, $documentId, $path]
        );
    }

    public static function toReview(int $familyId): array
    {
        return Database::fetchAll("SELECT * FROM mail_scan_files WHERE family_id = ? AND status = 'to_review' ORDER BY id DESC", [$familyId]);
    }
}
