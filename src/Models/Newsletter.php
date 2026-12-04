<?php
namespace App\Models;

use App\Core\Database;

/**
 * Newsletter grand public + abonnés FamilyBoard : une seule table d'abonnés (email comme clé
 * naturelle), alimentée soit par le formulaire public de la landing page (source='public'),
 * soit par la case "Recevoir la newsletter" des paramètres du compte (source='account',
 * user_id renseigné). L'admin compose et envoie des campagnes (newsletter_campaigns) à tous
 * les abonnés au statut 'subscribed', via App\Core\Mail (même mécanisme que les autres
 * e-mails système). Chaque abonné a un token de désinscription unique, requis dans chaque
 * campagne envoyée (lien en pied d'e-mail).
 */
class Newsletter
{
    public static function subscribePublic(string $email, ?string $name = null): void
    {
        $email = trim(mb_strtolower($email));
        $token = bin2hex(random_bytes(24));
        Database::execute(
            'INSERT INTO newsletter_subscribers (email, name, source, status, unsubscribe_token)
             VALUES (?, ?, "public", "subscribed", ?)
             ON DUPLICATE KEY UPDATE status = "subscribed", unsubscribed_at = NULL, name = COALESCE(VALUES(name), name)',
            [$email, $name ?: null, $token]
        );
    }

    public static function subscribeAccount(int $userId, string $email, string $name): void
    {
        $email = trim(mb_strtolower($email));
        $token = bin2hex(random_bytes(24));
        Database::execute(
            'INSERT INTO newsletter_subscribers (email, name, user_id, source, status, unsubscribe_token)
             VALUES (?, ?, ?, "account", "subscribed", ?)
             ON DUPLICATE KEY UPDATE status = "subscribed", unsubscribed_at = NULL, user_id = ?, name = ?',
            [$email, $name, $userId, $token, $userId, $name]
        );
    }

    public static function unsubscribeAccount(int $userId): void
    {
        Database::execute(
            'UPDATE newsletter_subscribers SET status = "unsubscribed", unsubscribed_at = NOW() WHERE user_id = ?',
            [$userId]
        );
    }

    public static function isSubscribedByUser(int $userId): bool
    {
        $row = Database::fetch('SELECT status FROM newsletter_subscribers WHERE user_id = ?', [$userId]);
        return ($row['status'] ?? null) === 'subscribed';
    }

    public static function unsubscribeByToken(string $token): bool
    {
        Database::execute(
            'UPDATE newsletter_subscribers SET status = "unsubscribed", unsubscribed_at = NOW() WHERE unsubscribe_token = ? AND status = "subscribed"',
            [$token]
        );
        return (bool)Database::fetch('SELECT id FROM newsletter_subscribers WHERE unsubscribe_token = ?', [$token]);
    }

    public static function getAll(int $limit = 500): array
    {
        return Database::fetchAll(
            'SELECT * FROM newsletter_subscribers ORDER BY subscribed_at DESC LIMIT ' . (int)$limit
        );
    }

    public static function countByStatus(string $status): int
    {
        return (int)(Database::fetch('SELECT COUNT(*) c FROM newsletter_subscribers WHERE status = ?', [$status])['c'] ?? 0);
    }

    /** Destinataires actifs d'une campagne : abonnés au statut "subscribed", avec leur token
     *  de désinscription (requis dans chaque e-mail envoyé). */
    public static function getActiveRecipients(): array
    {
        return Database::fetchAll('SELECT email, name, unsubscribe_token FROM newsletter_subscribers WHERE status = "subscribed"');
    }

    public static function deleteSubscriber(int $id): void
    {
        Database::execute('DELETE FROM newsletter_subscribers WHERE id = ?', [$id]);
    }

    // ── Campagnes ────────────────────────────────────────────────

    public static function getCampaigns(): array
    {
        return Database::fetchAll('SELECT * FROM newsletter_campaigns ORDER BY created_at DESC');
    }

    public static function getCampaign(int $id): ?array
    {
        return Database::fetch('SELECT * FROM newsletter_campaigns WHERE id = ?', [$id]);
    }

    public static function saveDraft(?int $id, string $subject, string $bodyHtml, ?int $createdBy): int
    {
        if ($id) {
            Database::execute('UPDATE newsletter_campaigns SET subject=?, body_html=? WHERE id=? AND status="draft"', [$subject, $bodyHtml, $id]);
            return $id;
        }
        return Database::insert(
            'INSERT INTO newsletter_campaigns (subject, body_html, created_by) VALUES (?, ?, ?)',
            [$subject, $bodyHtml, $createdBy]
        );
    }

    public static function markSent(int $id, int $recipientCount): void
    {
        Database::execute(
            'UPDATE newsletter_campaigns SET status="sent", recipient_count=?, sent_at=NOW() WHERE id=?',
            [$recipientCount, $id]
        );
    }

    public static function deleteCampaign(int $id): void
    {
        Database::execute('DELETE FROM newsletter_campaigns WHERE id = ? AND status = "draft"', [$id]);
    }
}
