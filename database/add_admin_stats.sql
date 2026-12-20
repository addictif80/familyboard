-- Statistiques de la plateforme (/admin/statistiques).
--
-- user_activity_daily : une ligne par utilisateur et par jour (UTC) où il a utilisé l'application
-- (écrite par BaseController::requireAuth, au plus une fois par jour et par session). Sert au
-- DAU/WAU/MAU et aux familles actives. Pas de rétro-remplissage possible : users.last_login_at ne
-- garde que la dernière connexion.
CREATE TABLE IF NOT EXISTS user_activity_daily (
    day       DATE NOT NULL,
    user_id   INT  NOT NULL,
    family_id INT  NOT NULL,
    PRIMARY KEY (day, user_id),
    INDEX idx_activity_family_day (family_id, day),
    INDEX idx_activity_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- platform_stats_daily : instantané quotidien (écrit par cron.php, voir App\Core\AdminStats::snapshot)
-- des chiffres qu'on ne peut pas reconstituer après coup (MRR, familles payantes, essais…).
CREATE TABLE IF NOT EXISTS platform_stats_daily (
    day               DATE NOT NULL PRIMARY KEY,
    families          INT NOT NULL DEFAULT 0,
    users             INT NOT NULL DEFAULT 0,
    paying_families   INT NOT NULL DEFAULT 0,
    trialing_families INT NOT NULL DEFAULT 0,
    mrr_cents         INT NOT NULL DEFAULT 0,
    storage_bytes     BIGINT NOT NULL DEFAULT 0,
    open_tickets      INT NOT NULL DEFAULT 0,
    updated_at        DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cache de calculs d'agrégats coûteux (un COUNT par module…), recalculés au plus toutes les 15 min.
CREATE TABLE IF NOT EXISTS admin_stats_cache (
    cache_key   VARCHAR(80) NOT NULL PRIMARY KEY,
    payload     MEDIUMTEXT NOT NULL,
    computed_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
