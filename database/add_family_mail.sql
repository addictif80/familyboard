-- Messagerie par famille (backend abmailserver) : une boîte « famille » et une boîte de scan dont les
-- pièces jointes sont rangées dans le module Documents (OCR). Le slug est généré une seule fois (dérivé du
-- nom de la famille) puis figé : il fait partie des adresses. Les adresses elles-mêmes (dont le suffixe
-- aléatoire de l'adresse de scan) sont fournies par abmailserver à la création et conservées ici.
ALTER TABLE families
    ADD COLUMN mail_slug VARCHAR(32) NULL UNIQUE AFTER invite_code,
    ADD COLUMN mail_address VARCHAR(255) NULL AFTER mail_slug,
    ADD COLUMN mail_scan_address VARCHAR(255) NULL AFTER mail_address,
    ADD COLUMN mail_provisioned_at DATETIME NULL AFTER mail_scan_address;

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
