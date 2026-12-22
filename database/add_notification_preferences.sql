-- Préférences de notification par utilisateur (Paramètres › Notifications), thème du compte,
-- heures calmes. Aucune ligne = comportement par défaut (tout activé) : rien ne change tant que
-- l'utilisateur ne touche à rien.
CREATE TABLE IF NOT EXISTS notification_preferences (
    user_id  INT NOT NULL,
    category VARCHAR(40) NOT NULL,
    push     TINYINT(1) NOT NULL DEFAULT 1,
    email    TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (user_id, category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE users ADD COLUMN IF NOT EXISTS theme ENUM('auto','light','dark') NOT NULL DEFAULT 'auto';
-- Heures calmes : pas de notification push (hors urgences) entre ces heures, à l'heure de la famille.
ALTER TABLE users ADD COLUMN IF NOT EXISTS quiet_hours_start TIME NULL DEFAULT NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS quiet_hours_end TIME NULL DEFAULT NULL;

-- Appareil à l'origine de l'abonnement push (pour la liste « appareils notifiés »).
ALTER TABLE push_subscriptions ADD COLUMN IF NOT EXISTS user_agent VARCHAR(255) NULL DEFAULT NULL;
