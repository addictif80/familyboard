-- Suivi des litiges commerciaux Stripe (chargebacks) — reçus via webhook (charge.dispute.*),
-- voir SubscriptionController::webhook()/CommercialDispute. Répondre à un litige avec des
-- preuves se fait toujours depuis le tableau de bord Stripe (hors scope ici) : cette table sert
-- uniquement à la visibilité/suivi côté admin FamilyBoard et à l'alerte immédiate.
CREATE TABLE IF NOT EXISTS commercial_disputes (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    family_id         INT NULL,
    stripe_dispute_id VARCHAR(100) NOT NULL UNIQUE,
    stripe_charge_id  VARCHAR(100) NOT NULL,
    amount_cents      INT NOT NULL,
    currency          VARCHAR(10) NOT NULL DEFAULT 'eur',
    reason            VARCHAR(100) NULL DEFAULT NULL,
    status            VARCHAR(50) NOT NULL,
    evidence_due_by    DATETIME NULL DEFAULT NULL,
    resolved_at        DATETIME NULL DEFAULT NULL,
    created_at         DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
