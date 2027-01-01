-- Packs thématiques : un ensemble de modules payants vendu séparément de l'abonnement Premium (qui reste « tout inclus »).
-- Une famille peut avoir plusieurs packs ; un pack ne donne QUE ses modules (jamais le reste de Premium : stockage, webhooks…).
-- Les packs sont créés inactifs et sans prix : rien n'est proposé tant que l'administrateur ne les active pas (et ne les relie pas à Stripe).
CREATE TABLE IF NOT EXISTS packs (
    id                      INT AUTO_INCREMENT PRIMARY KEY,
    code                    VARCHAR(40)  NOT NULL UNIQUE,
    name                    VARCHAR(100) NOT NULL,
    description             VARCHAR(255) NULL DEFAULT NULL,
    modules                 VARCHAR(500) NOT NULL DEFAULT '',
    price_monthly_cents     INT          NOT NULL DEFAULT 0,
    stripe_product_id       VARCHAR(100) NULL DEFAULT NULL,
    stripe_price_id_monthly VARCHAR(100) NULL DEFAULT NULL,
    sort_order              INT          NOT NULL DEFAULT 0,
    active                  TINYINT(1)   NOT NULL DEFAULT 0,
    created_at              DATETIME     DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS family_packs (
    id                     INT AUTO_INCREMENT PRIMARY KEY,
    family_id              INT          NOT NULL,
    payer_id               INT          NULL DEFAULT NULL,
    pack_id                INT          NOT NULL,
    stripe_subscription_id VARCHAR(100) NULL DEFAULT NULL,
    status                 ENUM('active','past_due','canceled') NOT NULL DEFAULT 'active',
    canceled_at            DATETIME     NULL DEFAULT NULL,
    created_at             DATETIME     DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_family_pack_stripe (stripe_subscription_id),
    INDEX idx_family_packs_family (family_id, status),
    FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE,
    FOREIGN KEY (pack_id)   REFERENCES packs(id)    ON DELETE RESTRICT,
    FOREIGN KEY (payer_id)  REFERENCES users(id)    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO packs (code, name, description, modules, sort_order, active) VALUES
    ('pack_garde',  'Pack Garde',  'Garde alternée, journal parental, dossiers de litige : tout pour la coparentalité.', 'custody,comm_log,disputes', 1, 0),
    ('pack_maison', 'Pack Maison', 'Véhicules, compteurs, animaux, projets, garanties : le suivi de la maison.', 'vehicles,meters,pets,projects,warranties', 2, 0),
    ('pack_papiers','Pack Papiers','Documents, coffre-fort, courriers et démarches administratives.', 'documents,vault,letters,admin_procedures', 3, 0)
ON DUPLICATE KEY UPDATE code = code;
