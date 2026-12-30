-- Répare les colonnes ENUM dont une migration plus ancienne, appliquée APRÈS une plus récente (ordre alphabétique des
-- fichiers sur une installation neuve), avait retiré des valeurs :
--   users.role                         : 'ado' (z_add_ado_role.sql puis add_custody_coparent.sql)
--   custody_schedules.recurrence_type  : 'weekends_every_2_plus_weekday' (add_custody_weekday_extra.sql puis add_custody_weekends.sql)
-- Les deux fichiers fautifs incluent désormais la liste complète ; ce script corrige les bases déjà installées de cette façon.
-- Il ne retire jamais de valeur : sans effet sur une base déjà correcte. Placé en « z_ » pour passer après les autres.
ALTER TABLE users MODIFY COLUMN role ENUM('admin','member','coparent','ado') NOT NULL DEFAULT 'member';
ALTER TABLE custody_schedules MODIFY COLUMN recurrence_type
  ENUM('none','every_other_day','every_other_week','every_2weeks','every_month','weekends_every_2','weekends_monthly','weekends_every_2_plus_weekday')
  NOT NULL DEFAULT 'none';
