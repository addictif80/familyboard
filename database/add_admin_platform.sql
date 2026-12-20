-- Phase « plateforme » de /admin : suivi des tâches planifiées, historique des opérations de
-- maintenance, résultats des tests d'intégrations, registre des demandes RGPD.

-- Une ligne par exécution d'une tâche de cron.php (voir App\Core\CronJobs::run) ; conservées 30 jours.
CREATE TABLE IF NOT EXISTS cron_job_runs (
    id          BIGINT AUTO_INCREMENT PRIMARY KEY,
    job_key     VARCHAR(60) NOT NULL,
    started_at  DATETIME NOT NULL,
    duration_ms INT NOT NULL DEFAULT 0,
    status      ENUM('ok','error') NOT NULL DEFAULT 'ok',
    summary     VARCHAR(255) NULL DEFAULT NULL,
    error       VARCHAR(1000) NULL DEFAULT NULL,
    INDEX idx_cron_runs_job (job_key, started_at),
    INDEX idx_cron_runs_started (started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rapports des opérations de maintenance lancées depuis /admin (avant : flash de session perdu à la
-- lecture). report = JSON du rapport complet.
CREATE TABLE IF NOT EXISTS admin_operation_runs (
    id             BIGINT AUTO_INCREMENT PRIMARY KEY,
    operation      VARCHAR(60) NOT NULL,
    label          VARCHAR(150) NOT NULL,
    mode           VARCHAR(20) NOT NULL DEFAULT 'run',     -- simulation | apply | run
    admin_id       INT NULL DEFAULT NULL,
    admin_username VARCHAR(100) NOT NULL DEFAULT '',
    summary        VARCHAR(500) NOT NULL DEFAULT '',
    has_errors     TINYINT(1) NOT NULL DEFAULT 0,
    report         MEDIUMTEXT NULL DEFAULT NULL,
    created_at     DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_operation_runs_created (created_at),
    INDEX idx_operation_runs_op (operation, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dernier résultat du test de chaque intégration (centre de connectivité).
CREATE TABLE IF NOT EXISTS integration_checks (
    check_key  VARCHAR(40) NOT NULL PRIMARY KEY,
    ok         TINYINT(1) NOT NULL DEFAULT 0,
    detail     VARCHAR(500) NOT NULL DEFAULT '',
    duration_ms INT NOT NULL DEFAULT 0,
    checked_at DATETIME NOT NULL,
    checked_by VARCHAR(100) NOT NULL DEFAULT ''          -- identifiant admin, ou 'cron'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Registre des demandes RGPD reçues (accès/export, effacement…) : délai légal de réponse d'un mois.
CREATE TABLE IF NOT EXISTS gdpr_requests (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    family_id      INT NULL DEFAULT NULL,
    family_name    VARCHAR(150) NOT NULL DEFAULT '',
    type           ENUM('access','erasure','rectification','other') NOT NULL DEFAULT 'access',
    requester      VARCHAR(190) NOT NULL DEFAULT '',
    notes          TEXT NULL DEFAULT NULL,
    received_at    DATE NOT NULL,
    due_at         DATE NOT NULL,
    handled_at     DATETIME NULL DEFAULT NULL,
    handled_by     VARCHAR(100) NULL DEFAULT NULL,
    created_by     VARCHAR(100) NOT NULL DEFAULT '',
    created_at     DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_gdpr_open (handled_at, due_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
