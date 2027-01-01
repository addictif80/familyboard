<?php
namespace App\Models;

use App\Core\Database;

/**
 * Packs souscrits par une famille (un abonnement Stripe par pack, metadata.kind = 'pack'). Même cycle de vie que les abonnements de stockage :
 * « active » et « past_due » (Stripe réessaie le paiement) donnent accès aux modules ; « canceled » les retire immédiatement.
 * Les données des modules ne sont JAMAIS supprimées par la fin d'un pack : elles redeviennent accessibles à la réactivation.
 */
class FamilyPack
{
    private const GRANTS_ACCESS = ['active', 'past_due'];

    public static function getForFamily(int $familyId): array
    {
        return Database::fetchAll(
            'SELECT fp.*, p.code AS pack_code, p.name AS pack_name, p.modules, p.price_monthly_cents
             FROM family_packs fp JOIN packs p ON p.id = fp.pack_id WHERE fp.family_id = ? ORDER BY fp.created_at, fp.id',
            [$familyId]
        );
    }

    /** @return list<string> modules débloqués par les packs en cours de cette famille */
    public static function coveredModules(int $familyId): array
    {
        $out = [];
        foreach (self::getForFamily($familyId) as $row) {
            if (in_array($row['status'], self::GRANTS_ACCESS, true)) $out = array_merge($out, Pack::modulesOf($row));
        }
        return array_values(array_unique($out));
    }

    public static function hasActive(int $familyId, int $packId): bool
    {
        return (bool)Database::fetch("SELECT 1 FROM family_packs WHERE family_id = ? AND pack_id = ? AND status IN ('active','past_due')", [$familyId, $packId]);
    }

    public static function create(int $familyId, ?int $payerId, int $packId, ?string $stripeSubscriptionId): int
    {
        return Database::insert("INSERT INTO family_packs (family_id, payer_id, pack_id, stripe_subscription_id, status) VALUES (?,?,?,?, 'active')", [$familyId, $payerId, $packId, $stripeSubscriptionId]);
    }

    public static function updateStatus(int $id, string $status): void
    {
        if (!in_array($status, ['active', 'past_due'], true)) return;
        Database::execute("UPDATE family_packs SET status = ?, canceled_at = NULL WHERE id = ?", [$status, $id]);
    }

    public static function cancel(int $id): void
    {
        Database::execute("UPDATE family_packs SET status = 'canceled', canceled_at = NOW() WHERE id = ?", [$id]);
    }

    public static function findByStripeSubscriptionId(string $subId): ?array
    {
        return Database::fetch('SELECT * FROM family_packs WHERE stripe_subscription_id = ?', [$subId]);
    }
}
