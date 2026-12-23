-- Messagerie par famille (backend abmailserver) : adresse de scan <scan-slug>-<suffixe>@domaine qui range
-- les pièces jointes reçues dans le module Documents (OCR). Le slug est généré une seule fois (dérivé du
-- nom de la famille) puis figé ; le suffixe aléatoire rend l'adresse de scan impossible à deviner.
ALTER TABLE families
    ADD COLUMN mail_slug VARCHAR(60) NULL UNIQUE AFTER invite_code,
    ADD COLUMN mail_scan_suffix VARCHAR(12) NULL AFTER mail_slug;

-- Un message de scan reçu d'abmailserver (clé de déduplication / anti-rejeu : au moins 24 h).
CREATE TABLE IF NOT EXISTS mail_scan_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    message_id VARCHAR(255) NOT NULL UNIQUE,
    family_id INT NOT NULL,
    sender VARCHAR(255) NULL,
    received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_mail_scan_received (received_at),
    FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Une pièce jointe reçue : rangée dans Documents, ou mise de côté (« à traiter » / refusée).
CREATE TABLE IF NOT EXISTS mail_scan_files (
    id INT AUTO_INCREMENT PRIMARY KEY,
    family_id INT NOT NULL,
    message_id VARCHAR(255) NOT NULL,
    user_id INT NULL,
    original_name VARCHAR(255) NOT NULL,
    mime VARCHAR(120) NULL,
    sha256 CHAR(64) NOT NULL,
    status ENUM('processed','to_review','rejected') NOT NULL,
    reason VARCHAR(255) NULL,
    document_id INT NULL,
    file_path VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_mail_scan_files_family (family_id, status),
    INDEX idx_mail_scan_files_msg (message_id),
    FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
