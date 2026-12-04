<?php
namespace App\Models;

use App\Core\Database;

/** Litige commercial (chargeback) Stripe — voir SubscriptionController::webhook()
 *  (événements charge.dispute.*) et database/add_commercial_disputes.sql. Répondre à un litige
 *  avec des preuves se fait toujours depuis le tableau de bord Stripe ; cette classe ne sert qu'à
 *  la visibilité/suivi côté admin FamilyBoard. */
class CommercialDispute
{
    /** Créé ou met à jour depuis un événement Stripe (charge.dispute.created/updated/closed) —
     *  toujours le même stripe_dispute_id, donc un UPSERT plutôt qu'un create/update séparé. */
    public static function upsertFromStripe(
        ?int $familyId,
        string $stripeDisputeId,
        string $stripeChargeId,
        int $amountCents,
        string $currency,
        ?string $reason,
        string $status,
        ?string $evidenceDueBy
    ): void {
        $resolvedStatuses = ['won', 'lost', 'warning_closed'];
        $resolvedAt = in_array($status, $resolvedStatuses, true) ? 'NOW()' : 'NULL';
        Database::execute(
            "INSERT INTO commercial_disputes (family_id, stripe_dispute_id, stripe_charge_id, amount_cents, currency, reason, status, evidence_due_by, resolved_at)
             VALUES (?,?,?,?,?,?,?,?,$resolvedAt)
             ON DUPLICATE KEY UPDATE status=VALUES(status), evidence_due_by=VALUES(evidence_due_by),
               resolved_at=" . ($resolvedAt === 'NOW()' ? 'COALESCE(resolved_at, NOW())' : 'NULL'),
            [$familyId, $stripeDisputeId, $stripeChargeId, $amountCents, $currency, $reason, $status, $evidenceDueBy]
        );
    }

    public static function getAll(): array
    {
        return Database::fetchAll(
            'SELECT cd.*, f.name as family_name FROM commercial_disputes cd
             LEFT JOIN families f ON f.id = cd.family_id
             ORDER BY cd.resolved_at IS NULL DESC, cd.created_at DESC'
        );
    }

    public static function countOpen(): int
    {
        $row = Database::fetch('SELECT COUNT(*) as c FROM commercial_disputes WHERE resolved_at IS NULL');
        return (int)($row['c'] ?? 0);
    }
}
