-- Modèle commercial : essai 14 jours (déjà en place) donnant accès à tous les modules et au
-- quota premium, puis bascule automatique vers l'offre gratuite (quota réduit, modules premium
-- bloqués) si aucun abonnement actif n'a pris le relais — voir
-- App\Models\FamilySubscription::isPremium() et App\Core\StorageQuota::freeQuotaGb()/
-- familyQuotaGb($familyId), qui utilisent ces deux nouveaux réglages à la place des quotas
-- "premium" habituels dès qu'une famille n'est plus en essai/abonnement actif.
INSERT INTO app_settings (`key`, `value`) VALUES
    ('storage_personal_quota_free_gb', '1'),
    ('storage_family_quota_free_gb', '1')
ON DUPLICATE KEY UPDATE `key` = `key`;

-- Délai de grâce après la fin de l'essai (ou un paiement en échec) avant suppression définitive
-- des données des modules premium, porté de 30 à 60 jours (voir PremiumDataPurge, cron.php).
UPDATE app_settings SET `value` = '60' WHERE `key` = 'sub_grace_days';
