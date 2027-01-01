-- Canaux de notification supplémentaires par utilisateur : ntfy et Gotify (auto-hébergeables). Voir docs/NOTIFICATIONS_NTFY_GOTIFY.md.
-- user_push_channels : au plus un canal par utilisateur ; jeton chiffré (App\Core\Crypto).
-- push_channel_outbox : file d'envoi (jamais de requête réseau pendant l'action de l'utilisateur), vidée par cron.
CREATE TABLE IF NOT EXISTS user_push_channels (
    user_id              INT           NOT NULL PRIMARY KEY,
    kind                 ENUM('ntfy','gotify') NOT NULL,
    server_url           VARCHAR(300)  NOT NULL,
    topic                VARCHAR(100)  NULL DEFAULT NULL,
    token_enc            TEXT          NULL DEFAULT NULL,
    is_active            TINYINT(1)    NOT NULL DEFAULT 1,
    consecutive_failures INT           NOT NULL DEFAULT 0,
    disabled_reason      VARCHAR(150)  NULL DEFAULT NULL,
    last_success_at      DATETIME      NULL DEFAULT NULL,
    created_at           DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS push_channel_outbox (
    id              BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id         INT           NOT NULL,
    title           VARCHAR(200)  NOT NULL,
    message         VARCHAR(600)  NOT NULL,
    link            VARCHAR(500)  NULL DEFAULT NULL,
    status          ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
    attempts        TINYINT       NOT NULL DEFAULT 0,
    next_attempt_at DATETIME      NOT NULL,
    error           VARCHAR(255)  NULL DEFAULT NULL,
    created_at      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_outbox_due (status, next_attempt_at),
    INDEX idx_outbox_user (user_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
