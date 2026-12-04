-- Chiffres définitifs du modèle commercial (une seule offre premium, essai 14 jours sans carte,
-- offre gratuite après) :
--   - stockage familial : 5 Go en offre premium/essai (au lieu du défaut générique 50),
--     1 Go en offre gratuite (déjà réglé dans add_subscription_free_tier_storage.sql)
--   - stockage perso    : 1 Go/membre en offre premium/essai (au lieu du défaut générique 5),
--     0 Go/membre en offre gratuite (corrige le 1 Go posé par erreur dans la migration précédente)
-- UPDATE plutôt que de modifier les migrations précédentes : une migration déjà appliquée ne doit
-- jamais être éditée a posteriori (même principe que sub_grace_days dans
-- add_subscription_free_tier_storage.sql).
UPDATE app_settings SET `value` = '5' WHERE `key` = 'storage_family_quota_gb';
UPDATE app_settings SET `value` = '1' WHERE `key` = 'storage_free_quota_gb';
UPDATE app_settings SET `value` = '0' WHERE `key` = 'storage_personal_quota_free_gb';
