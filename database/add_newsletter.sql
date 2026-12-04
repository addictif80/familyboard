CREATE TABLE IF NOT EXISTS newsletter_subscribers (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    email             VARCHAR(255) NOT NULL,
    name              VARCHAR(120) NULL DEFAULT NULL,
    user_id           INT NULL DEFAULT NULL,
    source            ENUM('public','account') NOT NULL DEFAULT 'public',
    status            ENUM('subscribed','unsubscribed') NOT NULL DEFAULT 'subscribed',
    unsubscribe_token VARCHAR(64) NOT NULL,
    subscribed_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    unsubscribed_at   DATETIME NULL DEFAULT NULL,
    UNIQUE KEY uniq_newsletter_email (email),
    UNIQUE KEY uniq_newsletter_token (unsubscribe_token),
    INDEX idx_newsletter_user (user_id),
    INDEX idx_newsletter_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS newsletter_campaigns (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    subject          VARCHAR(255) NOT NULL,
    body_html        MEDIUMTEXT NOT NULL,
    status           ENUM('draft','sending','sent') NOT NULL DEFAULT 'draft',
    recipient_count  INT NOT NULL DEFAULT 0,
    created_by       INT NULL DEFAULT NULL,
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    sent_at          DATETIME NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
