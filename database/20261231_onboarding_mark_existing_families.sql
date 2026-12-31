-- Le configurateur familial (/onboarding) est désormais proposé automatiquement au fondateur d'une famille tant que
-- families.onboarding_completed_at est vide. Les familles déjà existantes utilisent l'application depuis longtemps : on les marque
-- comme terminées pour ne pas leur imposer un parcours d'accueil. Elles le relancent à la demande (Réglages > Famille).
UPDATE families SET onboarding_completed_at = COALESCE(created_at, UTC_TIMESTAMP()) WHERE onboarding_completed_at IS NULL;
