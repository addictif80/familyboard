-- Appareils connectés, journal de sécurité et consentements d'un utilisateur (Paramètres › Sécurité /
-- Données et confidentialité).

-- Une ligne par session ouverte (connexion directe, 2FA ou « se souvenir de moi ») ; device_id est
-- l'identifiant stable d'un navigateur (cookie fb_did) : plusieurs sessions d'un même appareil se
-- regroupent sous un seul « appareil ». Le lieu est approximatif (voir App\Core\GeoIp).
CREATE TABLE IF NOT EXISTS user_sessions (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    user_id        INT NOT NULL,
    device_id      CHAR(32) NOT NULL,
    token_hash     CHAR(64) NOT NULL,
    ip             VARCHAR(45) NULL DEFAULT NULL,
    last_ip        VARCHAR(45) NULL DEFAULT NULL,
    user_agent     VARCHAR(255) NULL DEFAULT NULL,
    device_label   VARCHAR(120) NOT NULL DEFAULT '',
    country_code   CHAR(2) NULL DEFAULT NULL,
    location_label VARCHAR(190) NOT NULL DEFAULT '',
    via_remember   TINYINT(1) NOT NULL DEFAULT 0,
    created_at     DATETIME DEFAULT CURRENT_TIMESTAMP,
    last_seen_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
    revoked_at     DATETIME NULL DEFAULT NULL,
    revoked_reason VARCHAR(30) NULL DEFAULT NULL,
    UNIQUE KEY uq_user_session_token (token_hash),
    INDEX idx_user_sessions_user (user_id, revoked_at),
    INDEX idx_user_sessions_device (user_id, device_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Événements de sécurité visibles par l'utilisateur (connexions, échecs, changements de mot de passe, 2FA…).
CREATE TABLE IF NOT EXISTS user_security_events (
    id             BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id        INT NOT NULL,
    type           VARCHAR(40) NOT NULL,
    ip             VARCHAR(45) NULL DEFAULT NULL,
    device_label   VARCHAR(120) NOT NULL DEFAULT '',
    location_label VARCHAR(190) NOT NULL DEFAULT '',
    details        VARCHAR(255) NOT NULL DEFAULT '',
    created_at     DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_security_events_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Le jeton « se souvenir de moi » est rattaché à l'appareil : retirer un appareil supprime aussi ses jetons.
ALTER TABLE auth_tokens ADD COLUMN IF NOT EXISTS device_id CHAR(32) NULL DEFAULT NULL;

-- Historique des consentements (localisation, newsletter, alerte de nouvel appareil…) : date de chaque choix.
CREATE TABLE IF NOT EXISTS user_consent_log (
    id         BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NOT NULL,
    type       VARCHAR(40) NOT NULL,
    value      TINYINT(1) NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_consent_user (user_id, type, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
