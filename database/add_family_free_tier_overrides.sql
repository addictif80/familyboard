-- Gestion de l'offre gratuite au cas par cas, par famille (geste commercial/support) : modules
-- autorisés en plus de la liste globale (sub_free_modules), et quotas de stockage spécifiques à
-- cette famille qui remplacent les réglages globaux "offre gratuite" quand ils sont renseignés —
-- voir FamilySubscription::freeModulesForFamily() et App\Core\StorageQuota.
ALTER TABLE families ADD COLUMN IF NOT EXISTS free_tier_extra_modules VARCHAR(255) NULL DEFAULT NULL;
ALTER TABLE families ADD COLUMN IF NOT EXISTS free_tier_family_storage_gb INT NULL DEFAULT NULL;
ALTER TABLE families ADD COLUMN IF NOT EXISTS free_tier_personal_storage_gb INT NULL DEFAULT NULL;
