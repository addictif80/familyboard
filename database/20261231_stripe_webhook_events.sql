-- Journal des événements Stripe reçus (déduplication et ordre). Stripe relivre un événement tant qu'il n'a pas reçu de 2xx et ne
-- garantit pas l'ordre de livraison : sans ce journal, un ancien « active » livré après une annulation réactivait l'abonnement.
CREATE TABLE IF NOT EXISTS stripe_webhook_events (
    event_id     VARCHAR(255) NOT NULL PRIMARY KEY,
    event_type   VARCHAR(100) NOT NULL,
    object_id    VARCHAR(255) NULL,
    created_at_stripe INT UNSIGNED NOT NULL DEFAULT 0,
    status       VARCHAR(12)  NOT NULL DEFAULT 'processing',
    attempts     INT NOT NULL DEFAULT 1,
    last_error   TEXT NULL,
    received_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_object (object_id, status),
    INDEX idx_received (received_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
