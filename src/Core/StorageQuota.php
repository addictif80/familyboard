<?php
namespace App\Core;

use App\Models\AppSetting;
use App\Models\FamilySubscription;
use App\Models\MemberStorageSubscription;

/**
 * Calcul du quota de stockage perso (Go) d'un membre : quota gratuit + somme des abonnements
 * additionnels actifs/en grâce (App\Models\MemberStorageSubscription::totalAddonGbForBeneficiary).
 * Le quota familial partagé (storage_family_quota_gb) est séparé et ne dépend d'aucun membre.
 * Tous les réglages viennent de app_settings, rien n'est en dur (voir add_storage_billing.sql).
 *
 * Les deux quotas de base (perso et familial) dépendent aussi du modèle d'abonnement
 * (FamilySubscription::isPremium()) : une famille en essai ou abonnée à l'offre premium a droit
 * au quota "normal" (storage_free_quota_gb / storage_family_quota_gb), une famille passée en
 * offre gratuite (essai terminé sans paiement, ou abonnement en défaut) retombe sur un quota
 * réduit dédié (storage_personal_quota_free_gb / storage_family_quota_free_gb) — voir le modèle
 * commercial (essai 14j → premium ou gratuit, données premium supprimées après le délai de
 * grâce). Sans $familyId (affichage admin hors contexte d'une famille précise), on retombe
 * toujours sur le quota premium, comme avant.
 */
class StorageQuota
{
    public static function freeQuotaGb(?int $familyId = null): int
    {
        if ($familyId !== null && !FamilySubscription::isPremium($familyId)) {
            // Un override propre à cette famille (geste commercial/support, voir
            // AdminController::updateFamilyFreeTierOverrides()) prime sur le réglage global.
            $override = Database::fetch('SELECT free_tier_personal_storage_gb FROM families WHERE id=?', [$familyId])['free_tier_personal_storage_gb'] ?? null;
            if ($override !== null) return (int)$override;
            return (int)AppSetting::get('storage_personal_quota_free_gb', '1');
        }
        return (int)AppSetting::get('storage_free_quota_gb', '5');
    }

    /** Quota familial partagé total (Go) : réglage de base (premium ou gratuit selon
     *  FamilySubscription::isPremium(), avec un éventuel override propre à la famille pour la
     *  base "gratuite") + somme des abonnements d'add-on familiaux actifs/en grâce (voir
     *  FamilyStorageSubscription::totalAddonGbForFamily) quand $familyId est fourni. Sans
     *  $familyId, ne retourne que le réglage de base premium (affichage global du panneau admin,
     *  hors contexte d'une famille précise). */
    public static function familyQuotaGb(?int $familyId = null): int
    {
        $base = (int)AppSetting::get('storage_family_quota_gb', '50');
        if ($familyId !== null && !FamilySubscription::isPremium($familyId)) {
            $override = Database::fetch('SELECT free_tier_family_storage_gb FROM families WHERE id=?', [$familyId])['free_tier_family_storage_gb'] ?? null;
            $base = $override !== null ? (int)$override : (int)AppSetting::get('storage_family_quota_free_gb', '1');
        }
        if ($familyId === null) return $base;
        return $base + \App\Models\FamilyStorageSubscription::totalAddonGbForFamily($familyId);
    }

    /** Quota familial illimité — soit par le réglage admin global (storage_family_quota_unlimited,
     *  s'applique à toutes les familles), soit par familles.storage_quota_unlimited propre à UNE
     *  famille (si $familyId fourni) — l'un ou l'autre suffit. familyQuotaGb() reste
     *  affiché/stocké tel quel dans les deux cas, mais n'est plus opposé à personne (voir
     *  FileStore::enforceQuota). Sans $familyId, ne reflète que le réglage global (affichage du
     *  panneau admin général, hors contexte d'une famille précise). */
    public static function familyQuotaUnlimited(?int $familyId = null): bool
    {
        if (AppSetting::get('storage_family_quota_unlimited', '0') === '1') return true;
        if ($familyId === null) return false;
        $row = \App\Core\Database::fetch('SELECT storage_quota_unlimited FROM families WHERE id = ?', [$familyId]);
        return !empty($row['storage_quota_unlimited']);
    }

    /** Plafond d'add-ons par membre (Go) — le réglage individuel users.storage_addon_cap_gb
     *  prime s'il est renseigné, sinon le plafond admin global s'applique. */
    public static function memberAddonCapGb(?int $userCap): int
    {
        return $userCap ?? (int)AppSetting::get('storage_member_addon_cap_gb', '1024');
    }

    /** Quota perso total (Go) actuellement dû à un membre : gratuit (premium ou offre gratuite
     *  selon l'abonnement de SA famille) + add-ons actifs/en grâce. */
    public static function totalQuotaGbForMember(int $userId): int
    {
        $familyId = (int)(\App\Core\Database::fetch('SELECT family_id FROM users WHERE id = ?', [$userId])['family_id'] ?? 0) ?: null;
        return self::freeQuotaGb($familyId) + MemberStorageSubscription::totalAddonGbForBeneficiary($userId);
    }

    /** Quota perso illimité pour ce membre (réglage admin par compte, users.storage_quota_unlimited)
     *  — quand actif, remplace totalQuotaGbForMember() pour le provisioning (voir
     *  StorageProvisioningRunner::runSyncQuota), propagé aux backends comme "pas de limite". */
    public static function isMemberUnlimited(int $userId): bool
    {
        $row = \App\Core\Database::fetch('SELECT storage_quota_unlimited FROM users WHERE id = ?', [$userId]);
        return !empty($row['storage_quota_unlimited']);
    }

    public static function gracePeriodDays(): int
    {
        return (int)AppSetting::get('storage_grace_days', '30');
    }

    public static function capacityAlertThresholdPct(): int
    {
        return (int)AppSetting::get('storage_capacity_alert_threshold_pct', '70');
    }

    public static function billingEnabled(): bool
    {
        return AppSetting::get('storage_billing_enabled', '0') === '1';
    }

    /** Dépassement du quota familial (ex. 4 Go stockés pendant l'essai, retombés à 1 Go en offre
     *  Gratuite) : jamais traité en supprimant quoi que ce soit — les fichiers déjà là restent
     *  intacts et consultables, seuls les NOUVEAUX envois sont bloqués (voir
     *  FileStore::enforceQuota()). Cette méthode sert uniquement à prévenir la famille via un
     *  bandeau (voir templates/layout.php) : null si pas de dépassement. */
    public static function familyOverQuota(int $familyId): ?array
    {
        if (self::familyQuotaUnlimited($familyId)) return null;
        $quotaGb = self::familyQuotaGb($familyId);
        $usedBytes = \App\Models\StoredFile::totalBytesForFamily($familyId, FileStore::excludedModules());
        $usedGb = $usedBytes / (1024 * 1024 * 1024);
        if ($usedGb <= $quotaGb) return null;
        return ['used_gb' => $usedGb, 'quota_gb' => $quotaGb];
    }
}
