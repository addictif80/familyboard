-- Jours offerts par le programme de parrainage (voir Referral/FamilySubscription) : au lieu de
-- modifier status/plan_id/current_period_end (écrasés au webhook Stripe suivant, voir
-- FamilySubscription::syncFromStripe()), la récompense est désormais un délai d'accès Premium
-- garanti STOCKÉ À PART, jamais touché par la synchronisation Stripe, qui s'ajoute à l'accès
-- normal plutôt que de s'y substituer (voir FamilySubscription::isPremium()/grantReferralBonusDays()).
ALTER TABLE family_subscriptions ADD COLUMN IF NOT EXISTS bonus_access_until DATETIME NULL DEFAULT NULL;

-- Nombre de jours promis au parrain pour CE parrainage précis, figé à l'inscription du filleul
-- (indépendant d'un changement ultérieur du réglage admin) — appliqué dès que le parrain est
-- en abonnement payant actif (immédiatement si c'est déjà le cas, sinon différé, voir
-- Referral::getUnrewarded()/FamilySubscription::syncFromStripe()).
ALTER TABLE referrals ADD COLUMN IF NOT EXISTS reward_days INT NOT NULL DEFAULT 0;
