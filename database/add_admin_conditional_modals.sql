-- Modales conditionnelles affichées sur le tableau de bord — voir App\Models\AdminModal,
-- AdminController (onglet /admin?tab=modals) et templates/partials/admin_modal.php.
-- Distinct de AbhdHighlight (promotion des services ABHD) et Announcement (centre d'annonces,
-- page dédiée) : ici un message libre, mis en forme (titre, icône, couleur, bouton), affiché en
-- fenêtre modale à l'arrivée sur le tableau de bord, selon des conditions au choix de l'admin
-- (famille(s) ciblée(s), abonnement, intégrations, module, rôle...).
CREATE TABLE IF NOT EXISTS admin_modals (
    id                 INT AUTO_INCREMENT PRIMARY KEY,
    title              VARCHAR(200) NOT NULL,
    content            TEXT NOT NULL,
    icon               VARCHAR(20) NULL DEFAULT NULL,
    accent_color       VARCHAR(20) NULL DEFAULT NULL,
    button_label       VARCHAR(100) NULL DEFAULT NULL,
    button_url         VARCHAR(500) NULL DEFAULT NULL,
    -- 'all' : toutes les conditions doivent être vraies (ET) — 'any' : au moins une (OU).
    match_mode         ENUM('all','any') NOT NULL DEFAULT 'all',
    -- Ciblage direct par famille(s), au choix de l'admin — JSON d'ids, ou NULL = toutes familles
    -- (les conditions ci-dessous s'appliquent en plus, pas à la place).
    target_family_ids  TEXT NULL DEFAULT NULL,
    starts_at          DATETIME NULL DEFAULT NULL,
    ends_at            DATETIME NULL DEFAULT NULL,
    is_active          TINYINT(1) NOT NULL DEFAULT 0,
    created_at         DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Une ligne = une condition ; toutes les conditions d'une modale sont combinées selon son
-- match_mode. 'operator' permet d'inverser n'importe quelle condition ("ou inversement").
-- 'type' reconnus par AdminModal::conditionTrue() :
--   role               : valeur = 'admin' | 'member' (rôle de l'utilisateur courant)
--   subscription_status: valeur = 'none'|'trialing'|'active'|'past_due'|'canceled'
--   nextcloud_connected: pas de valeur — "Espace de stockage connecté" (voir
--                        User::hasNextcloudAppPassword()) pour le membre courant
--   module_enabled     : valeur = slug de module (voir Family::getDisabledModules())
--   app_setting        : valeur = "cle=valeur_attendue" — couvre tout réglage/intégration
--                        générique stocké dans app_settings (Nextcloud, SMTP, newsletter...)
CREATE TABLE IF NOT EXISTS admin_modal_conditions (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    modal_id  INT NOT NULL,
    type      VARCHAR(40) NOT NULL,
    operator  ENUM('is','is_not') NOT NULL DEFAULT 'is',
    value     VARCHAR(200) NULL DEFAULT NULL,
    FOREIGN KEY (modal_id) REFERENCES admin_modals(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
