-- Synchronisation à sens unique Contacts → Nextcloud (carnet d'adresses CardDAV), à l'échelle de
-- la FAMILLE (pas par membre, contrairement au calendrier) — un seul carnet "familyboard" partagé,
-- possédé par le fondateur de la famille (users.is_founder) une fois son espace de stockage
-- connecté (voir SettingsController::connectNextcloudStorage), jamais par le compte admin
-- technique partagé. Voir App\Core\NextcloudContactSync / NextcloudCardDavClient.
CREATE TABLE IF NOT EXISTS nextcloud_contact_items (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    family_id    INT NOT NULL,
    item_uid     VARCHAR(190) NOT NULL,
    content_hash CHAR(64) NOT NULL,
    synced_at    DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE,
    UNIQUE KEY uq_family_item (family_id, item_uid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO app_settings (`key`, `value`) VALUES ('nextcloud_contacts_sync_enabled', '0') ON DUPLICATE KEY UPDATE `key` = `key`;
