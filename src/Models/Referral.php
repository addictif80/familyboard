<?php
namespace App\Models;

use App\Core\Database;

class Referral
{
    /** Trace un parrainage à l'inscription d'une nouvelle famille — idempotent (une famille ne
     *  peut être parrainée qu'une seule fois, contrainte uq_referred en base). $rewardDays est
     *  figé ici (réglage admin au moment de l'inscription du filleul), pas recalculé plus tard.
     *  Retourne l'id créé, ou null si déjà tracé / auto-parrainage. */
    public static function create(int $referrerFamilyId, int $referredFamilyId, int $rewardDays = 0): ?int
    {
        if ($referrerFamilyId === $referredFamilyId) return null;
        try {
            return Database::insert(
                'INSERT INTO referrals (referrer_family_id, referred_family_id, reward_days) VALUES (?,?,?)',
                [$referrerFamilyId, $referredFamilyId, $rewardDays]
            );
        } catch (\Throwable) {
            return null; // uq_referred : déjà parrainée par quelqu'un d'autre
        }
    }

    /** Parrainages de cette famille dont la récompense n'a pas encore été offerte — soit parce
     *  qu'elle n'était pas en abonnement payant actif au moment de l'inscription du filleul (voir
     *  FamilySubscription::isEligibleReferrer()), soit qu'aucun jour n'était configuré à l'époque
     *  (reward_days=0, jamais récompensable). Appelé dès qu'elle (re)devient éligible — voir
     *  FamilySubscription::syncFromStripe(). */
    public static function getUnrewarded(int $referrerFamilyId): array
    {
        return Database::fetchAll(
            'SELECT * FROM referrals WHERE referrer_family_id=? AND reward_granted_at IS NULL AND reward_days > 0',
            [$referrerFamilyId]
        );
    }

    public static function getByReferrer(int $familyId): array
    {
        return Database::fetchAll(
            'SELECT r.*, f.name as referred_family_name
             FROM referrals r JOIN families f ON f.id = r.referred_family_id
             WHERE r.referrer_family_id=? ORDER BY r.created_at DESC',
            [$familyId]
        );
    }

    public static function countByReferrer(int $familyId): int
    {
        $row = Database::fetch('SELECT COUNT(*) c FROM referrals WHERE referrer_family_id=?', [$familyId]);
        return (int)($row['c'] ?? 0);
    }

    public static function getAll(): array
    {
        return Database::fetchAll(
            'SELECT r.*, fr.name as referrer_family_name, fd.name as referred_family_name
             FROM referrals r
             JOIN families fr ON fr.id = r.referrer_family_id
             JOIN families fd ON fd.id = r.referred_family_id
             ORDER BY r.created_at DESC LIMIT 500'
        );
    }

    public static function markRewarded(int $id): void
    {
        Database::execute('UPDATE referrals SET reward_granted_at=NOW() WHERE id=?', [$id]);
    }
}
