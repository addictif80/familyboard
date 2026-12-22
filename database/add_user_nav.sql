-- Menu principal personnalisable : favoris (étoile), sections repliées et modules récents, par utilisateur.
-- Remplace le réglage « Barre rapide » : la barre du bas sur mobile reprend les favoris.
ALTER TABLE users ADD COLUMN IF NOT EXISTS nav_favorites VARCHAR(500) NULL DEFAULT NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS nav_collapsed VARCHAR(255) NULL DEFAULT NULL;

-- Derniers modules ouverts (un seul enregistrement par module ; purgé à 10 par utilisateur).
CREATE TABLE IF NOT EXISTS user_recent_modules (
    user_id        INT NOT NULL,
    slug           VARCHAR(40) NOT NULL,
    last_opened_at DATETIME NOT NULL,
    PRIMARY KEY (user_id, slug),
    INDEX idx_recent_modules_user (user_id, last_opened_at)
);

-- Reprise du réglage existant : les modules choisis pour l'ancienne barre rapide deviennent des favoris.
UPDATE users SET nav_favorites = quick_nav WHERE nav_favorites IS NULL AND quick_nav IS NOT NULL AND quick_nav <> '';
