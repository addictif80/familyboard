-- Module Notes façon Apple Notes : chaque note appartient à son auteur (user_id) et n'est
-- visible QUE par lui, sauf partage explicite avec un ou plusieurs membres précis de la famille
-- (note_members, même mécanisme que document_members — voir Document::attachMembers()).
CREATE TABLE IF NOT EXISTS notes (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    family_id  INT NOT NULL,
    user_id    INT NOT NULL,
    title      VARCHAR(200) NOT NULL DEFAULT '',
    content    MEDIUMTEXT NOT NULL,
    pinned     TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id)   REFERENCES users(id)    ON DELETE CASCADE,
    INDEX idx_notes_family (family_id),
    INDEX idx_notes_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS note_members (
    note_id INT NOT NULL,
    user_id INT NOT NULL,
    PRIMARY KEY (note_id, user_id),
    FOREIGN KEY (note_id) REFERENCES notes(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
