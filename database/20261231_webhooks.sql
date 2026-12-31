-- Webhooks sortants signés (n8n, Home Assistant, Zapier…). Voir docs/WEBHOOKS.md.
-- webhook_endpoints : une URL https par ligne, secret de signature chiffré (App\Core\Crypto), événements choisis.
-- webhook_deliveries : file d'envoi et journal ; envoi par cron (jamais dans la requête de l'utilisateur).
CREATE TABLE IF NOT EXISTS webhook_endpoints (
    id                   INT AUTO_INCREMENT PRIMARY KEY,
    family_id            INT           NOT NULL,
    created_by           INT           NULL DEFAULT NULL,
    label                VARCHAR(100)  NOT NULL,
    url                  VARCHAR(500)  NOT NULL,
    secret_enc           TEXT          NOT NULL,
    events               VARCHAR(500)  NOT NULL DEFAULT '',
    is_active            TINYINT(1)    NOT NULL DEFAULT 1,
    consecutive_failures INT           NOT NULL DEFAULT 0,
    disabled_reason      VARCHAR(150)  NULL DEFAULT NULL,
    last_success_at      DATETIME      NULL DEFAULT NULL,
    last_failure_at      DATETIME      NULL DEFAULT NULL,
    created_at           DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE,
    INDEX idx_webhook_family (family_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS webhook_deliveries (
    id              BIGINT AUTO_INCREMENT PRIMARY KEY,
    endpoint_id     INT           NOT NULL,
    family_id       INT           NOT NULL,
    event           VARCHAR(40)   NOT NULL,
    payload         MEDIUMTEXT    NOT NULL,
    status          ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
    attempts        TINYINT       NOT NULL DEFAULT 0,
    next_attempt_at DATETIME      NOT NULL,
    response_code   SMALLINT      NULL DEFAULT NULL,
    error           VARCHAR(255)  NULL DEFAULT NULL,
    created_at      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    delivered_at    DATETIME      NULL DEFAULT NULL,
    FOREIGN KEY (endpoint_id) REFERENCES webhook_endpoints(id) ON DELETE CASCADE,
    INDEX idx_webhook_due (status, next_attempt_at),
    INDEX idx_webhook_endpoint (endpoint_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
