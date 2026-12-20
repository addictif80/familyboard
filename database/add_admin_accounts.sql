-- Comptes administrateurs nominatifs avec rôles, sessions révocables et journal d'audit
-- (remplace l'unique couple identifiant/mot de passe stocké dans app_settings : ce couple est
-- converti en compte « super » à la première connexion, voir App\Core\AdminAuth::bootstrapFromLegacy).
CREATE TABLE IF NOT EXISTS admin_accounts (
    id                   INT AUTO_INCREMENT PRIMARY KEY,
    username             VARCHAR(100) NOT NULL,
    email                VARCHAR(150) NOT NULL DEFAULT '',
    password_hash        VARCHAR(255) NOT NULL,
    role                 ENUM('super','support','billing') NOT NULL DEFAULT 'support',
    active               TINYINT(1) NOT NULL DEFAULT 1,
    must_change_password TINYINT(1) NOT NULL DEFAULT 0,
    totp_secret          VARCHAR(255) NULL DEFAULT NULL,   -- chiffré (App\Core\Crypto)
    totp_enabled         TINYINT(1) NOT NULL DEFAULT 0,
    last_totp_counter    BIGINT NULL DEFAULT NULL,         -- anti-rejeu d'un code déjà accepté
    recovery_codes       TEXT NULL DEFAULT NULL,           -- JSON : empreintes (SHA-256) des codes de secours restants
    last_login_at        DATETIME NULL DEFAULT NULL,
    last_login_ip        VARCHAR(45) NULL DEFAULT NULL,
    password_changed_at  DATETIME NULL DEFAULT NULL,
    created_by           INT NULL DEFAULT NULL,
    created_at           DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_admin_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_sessions (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    admin_id     INT NOT NULL,
    token_hash   CHAR(64) NOT NULL,
    ip           VARCHAR(45) NULL DEFAULT NULL,
    user_agent   VARCHAR(255) NULL DEFAULT NULL,
    created_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
    last_seen_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    revoked_at   DATETIME NULL DEFAULT NULL,
    revoked_by   INT NULL DEFAULT NULL,
    UNIQUE KEY uq_admin_session_token (token_hash),
    INDEX idx_admin_sessions_admin (admin_id, revoked_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Journal d'audit : écrit seulement (aucune route de modification ni de suppression ; purge
-- automatique des entrées de plus de 24 mois par cron.php).
CREATE TABLE IF NOT EXISTS admin_audit_log (
    id             BIGINT AUTO_INCREMENT PRIMARY KEY,
    admin_id       INT NULL DEFAULT NULL,
    admin_username VARCHAR(100) NOT NULL DEFAULT '',
    role           VARCHAR(20) NOT NULL DEFAULT '',
    action         VARCHAR(100) NOT NULL,
    summary        VARCHAR(500) NOT NULL DEFAULT '',
    method         VARCHAR(8) NOT NULL DEFAULT '',
    path           VARCHAR(300) NOT NULL DEFAULT '',
    target_type    VARCHAR(40) NULL DEFAULT NULL,
    target_id      VARCHAR(40) NULL DEFAULT NULL,
    details        TEXT NULL DEFAULT NULL,
    result         ENUM('ok','denied','failed') NOT NULL DEFAULT 'ok',
    ip             VARCHAR(45) NULL DEFAULT NULL,
    user_agent     VARCHAR(255) NULL DEFAULT NULL,
    created_at     DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_audit_created (created_at),
    INDEX idx_audit_admin (admin_id, created_at),
    INDEX idx_audit_action (action, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
