-- Comptes bancaires pour le module Budget : une transaction/charge récurrente peut être
-- rattachée à un compte précis, et un compte peut appartenir à plusieurs membres à la fois
-- (compte joint) — voir App\Models\BudgetAccount. account_id reste nullable partout : les
-- transactions existantes restent valides sans compte renseigné, c'est un ajout additif.

CREATE TABLE IF NOT EXISTS budget_accounts (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    family_id  INT          NOT NULL,
    name       VARCHAR(100) NOT NULL,
    color      VARCHAR(7)   NOT NULL DEFAULT '#4A90D9',
    icon       VARCHAR(50)  NOT NULL DEFAULT '🏦',
    is_closed  TINYINT(1)   NOT NULL DEFAULT 0,
    created_at DATETIME     DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Many-to-many dès le départ : un compte joint est simplement un compte avec 2 propriétaires
-- au lieu d'un seul, pas un cas particulier à gérer ailleurs dans le code.
CREATE TABLE IF NOT EXISTS budget_account_owners (
    account_id INT NOT NULL,
    user_id    INT NOT NULL,
    PRIMARY KEY (account_id, user_id),
    FOREIGN KEY (account_id) REFERENCES budget_accounts(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id)    REFERENCES users(id)           ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Colonne et contrainte en deux ALTER TABLE distincts : MariaDB ne supporte pas
-- "ADD CONSTRAINT IF NOT EXISTS ... FOREIGN KEY", donc un seul ALTER combinant les deux
-- échouerait sur un deuxième passage (déjà vu en production sur ce dépôt, voir
-- add_family_albums_share_links.sql) alors que l'ajout de colonne, lui, est idempotent.
ALTER TABLE budget_transactions ADD COLUMN IF NOT EXISTS account_id INT NULL DEFAULT NULL;
ALTER TABLE budget_recurring    ADD COLUMN IF NOT EXISTS account_id INT NULL DEFAULT NULL;

ALTER TABLE budget_transactions ADD CONSTRAINT fk_budget_transactions_account FOREIGN KEY (account_id) REFERENCES budget_accounts(id) ON DELETE SET NULL;
ALTER TABLE budget_recurring    ADD CONSTRAINT fk_budget_recurring_account    FOREIGN KEY (account_id) REFERENCES budget_accounts(id) ON DELETE SET NULL;
