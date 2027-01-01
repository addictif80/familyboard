-- Étapes de développement du bébé (premier sourire, premiers pas…). Une ligne = une étape notée par la famille.
-- code : étape du catalogue (App\Models\BabyMilestone::CATALOG), NULL pour une étape personnelle (label libre).
CREATE TABLE IF NOT EXISTS baby_milestones (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    baby_id     INT          NOT NULL,
    family_id   INT          NOT NULL,
    code        VARCHAR(40)  NULL DEFAULT NULL,
    label       VARCHAR(150) NOT NULL,
    achieved_on DATE         NOT NULL,
    note        VARCHAR(500) NULL DEFAULT NULL,
    created_by  INT          NULL DEFAULT NULL,
    created_at  DATETIME     DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (baby_id)   REFERENCES babies(id)   ON DELETE CASCADE,
    FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE,
    UNIQUE KEY uq_baby_milestone_code (baby_id, code),
    INDEX idx_baby_milestones_baby (baby_id, achieved_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
