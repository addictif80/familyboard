-- Add weekend-only recurrence types to custody schedules.
-- La liste inclut déjà 'weekends_every_2_plus_weekday' (ajoutée par add_custody_weekday_extra.sql) : les migrations
-- s'appliquent par ordre alphabétique, donc ce fichier passe APRÈS add_custody_weekday_extra.sql sur une installation
-- neuve et son MODIFY COLUMN supprimait sinon cette valeur (voir z_repair_enum_values.sql).
ALTER TABLE custody_schedules
MODIFY COLUMN recurrence_type
ENUM('none','every_other_day','every_other_week','every_2weeks','every_month','weekends_every_2','weekends_monthly','weekends_every_2_plus_weekday')
NOT NULL DEFAULT 'none';
