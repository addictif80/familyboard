-- Rappel "votre essai se termine bientôt" (email + notification push + bandeau), distinct des
-- relances après la fin de l'essai (reminder_downgrade_sent_at et suivants) — voir
-- FamilySubscription::getTrialEndingSoon(), cron.php::processTrialEndingSoon().
ALTER TABLE family_subscriptions ADD COLUMN IF NOT EXISTS reminder_trial_ending_sent_at DATETIME NULL DEFAULT NULL;

-- Délai avant la fin de l'essai à partir duquel ce rappel est envoyé.
INSERT INTO app_settings (`key`, `value`) VALUES ('sub_trial_ending_soon_days', '3')
ON DUPLICATE KEY UPDATE `key` = `key`;
