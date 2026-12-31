-- Chaîne d'empreintes du journal parental : chaque message est scellé avec l'empreinte du précédent (voir App\Core\CommLogChain).
-- chain_kind : 'live' = scellé à l'envoi ; 'backfill' = message antérieur à cette fonction, scellé après coup (n'atteste l'état
-- qu'à partir de chain_at, pas avant). Rien n'est supprimé ni réécrit : colonnes ajoutées, nullables.
ALTER TABLE comm_log_messages ADD COLUMN IF NOT EXISTS audio_sha256 CHAR(64) NULL DEFAULT NULL;
ALTER TABLE comm_log_messages ADD COLUMN IF NOT EXISTS chain_prev CHAR(64) NULL DEFAULT NULL;
ALTER TABLE comm_log_messages ADD COLUMN IF NOT EXISTS chain_hash CHAR(64) NULL DEFAULT NULL;
ALTER TABLE comm_log_messages ADD COLUMN IF NOT EXISTS chain_kind ENUM('live','backfill') NULL DEFAULT NULL;
ALTER TABLE comm_log_messages ADD COLUMN IF NOT EXISTS chain_at DATETIME NULL DEFAULT NULL;
