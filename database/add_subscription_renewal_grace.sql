-- Délai de grâce AVANT bascule en offre Gratuite, spécifique à un échec de renouvellement d'un
-- abonnement déjà actif (Stripe retente le prélèvement, statut "past_due") — distinct du délai de
-- rétention des données après bascule (sub_grace_days, déjà existant). Un essai qui se termine
-- sans conversion n'a jamais été "actif" : lapsed_from_active reste à 0 pour lui, donc pas de
-- délai supplémentaire avant bascule (comportement déjà en place, inchangé) — voir
-- FamilySubscription::isPremium()/syncFromStripe().
ALTER TABLE family_subscriptions ADD COLUMN IF NOT EXISTS lapsed_from_active TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE family_subscriptions ADD COLUMN IF NOT EXISTS reminder_payment_failed_sent_at DATETIME NULL DEFAULT NULL;

INSERT INTO app_settings (`key`, `value`) VALUES ('sub_renewal_grace_days', '14')
ON DUPLICATE KEY UPDATE `key` = `key`;
