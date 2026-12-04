-- Parcours "faites votre choix" affiché à l'administrateur de la famille dès que son essai se
-- termine sans conversion (status='canceled', lapsed_from_active=0 — voir
-- FamilySubscription::needsTrialChoice()) : tant que ce choix n'est pas fait, le tableau de
-- bord redirige vers /abonnement/choix (voir DashboardController::index()).
ALTER TABLE family_subscriptions ADD COLUMN IF NOT EXISTS free_tier_confirmed_at DATETIME NULL DEFAULT NULL;
