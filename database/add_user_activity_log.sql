-- Journal d'audit des actions des membres (pendant côté /admin de admin_audit_log, qui ne
-- couvre que les administrateurs de la plateforme) : qui a fait quoi dans l'appli, quand,
-- depuis quelle IP — utile au diagnostic support (voir AdminController::familySheet,
-- Core\UserActivityLog, AdminPageData::userActivityLog).
CREATE TABLE IF NOT EXISTS user_activity_log (
    id          BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NULL DEFAULT NULL,
    family_id   INT NULL DEFAULT NULL,
    user_name   VARCHAR(100) NOT NULL DEFAULT '',
    role        VARCHAR(20) NOT NULL DEFAULT '',
    action      VARCHAR(100) NOT NULL,
    summary     VARCHAR(500) NOT NULL DEFAULT '',
    method      VARCHAR(8) NOT NULL DEFAULT '',
    path        VARCHAR(300) NOT NULL DEFAULT '',
    target_type VARCHAR(40) NULL DEFAULT NULL,
    target_id   VARCHAR(40) NULL DEFAULT NULL,
    details     TEXT NULL DEFAULT NULL,
    result      ENUM('ok','denied','failed') NOT NULL DEFAULT 'ok',
    ip          VARCHAR(45) NULL DEFAULT NULL,
    user_agent  VARCHAR(255) NULL DEFAULT NULL,
    created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE SET NULL,
    INDEX idx_user_activity_created (created_at),
    INDEX idx_user_activity_user (user_id, created_at),
    INDEX idx_user_activity_family (family_id, created_at),
    INDEX idx_user_activity_action (action, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
