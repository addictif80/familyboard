-- Historique admin des envois (e-mails + notifications), toutes familles confondues — voir
-- EmailLog::getAllAdmin()/Notification::getAllAdmin() (AdminController, tab=history). Les deux
-- tables existent depuis schema.sql (rien à rendre rétroactif : les données sont déjà là),
-- seul cet index manquait pour un tri chronologique multi-familles efficace (l'index existant
-- sur notifications est composite (user_id, is_read, created_at), inutile ici).
ALTER TABLE notifications ADD INDEX IF NOT EXISTS idx_created (created_at);
