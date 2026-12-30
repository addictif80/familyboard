-- SMTP is configured once, system-wide, by the platform administrator —
-- not per family. Migrate the first per-family config found (if any) into
-- the global app_settings store, then drop the now-unused table.
--
-- La table smtp_settings est un héritage d'avant ce dépôt : aucun script ne la crée. Sur une installation neuve elle n'existe pas,
-- et les INSERT ... SELECT échouaient donc pour toujours (1 642 lignes d'erreur par jour de journal). Chaque copie n'est
-- maintenant tentée que si la table existe (instruction préparée) ; sinon elle ne fait rien. Sans effet sur une base où ce
-- script est déjà appliqué.
SET @fb_has_smtp_settings = (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'smtp_settings');

SET @fb_sql = IF(@fb_has_smtp_settings > 0,
    'INSERT INTO app_settings (`key`, `value`) SELECT ''smtp_host'', host FROM smtp_settings ORDER BY id ASC LIMIT 1 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)',
    'DO 0');
PREPARE fb_stmt FROM @fb_sql;
EXECUTE fb_stmt;
DEALLOCATE PREPARE fb_stmt;

SET @fb_sql = IF(@fb_has_smtp_settings > 0,
    'INSERT INTO app_settings (`key`, `value`) SELECT ''smtp_port'', port FROM smtp_settings ORDER BY id ASC LIMIT 1 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)',
    'DO 0');
PREPARE fb_stmt FROM @fb_sql;
EXECUTE fb_stmt;
DEALLOCATE PREPARE fb_stmt;

SET @fb_sql = IF(@fb_has_smtp_settings > 0,
    'INSERT INTO app_settings (`key`, `value`) SELECT ''smtp_username'', username FROM smtp_settings ORDER BY id ASC LIMIT 1 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)',
    'DO 0');
PREPARE fb_stmt FROM @fb_sql;
EXECUTE fb_stmt;
DEALLOCATE PREPARE fb_stmt;

SET @fb_sql = IF(@fb_has_smtp_settings > 0,
    'INSERT INTO app_settings (`key`, `value`) SELECT ''smtp_password'', password FROM smtp_settings ORDER BY id ASC LIMIT 1 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)',
    'DO 0');
PREPARE fb_stmt FROM @fb_sql;
EXECUTE fb_stmt;
DEALLOCATE PREPARE fb_stmt;

SET @fb_sql = IF(@fb_has_smtp_settings > 0,
    'INSERT INTO app_settings (`key`, `value`) SELECT ''smtp_from_email'', from_email FROM smtp_settings ORDER BY id ASC LIMIT 1 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)',
    'DO 0');
PREPARE fb_stmt FROM @fb_sql;
EXECUTE fb_stmt;
DEALLOCATE PREPARE fb_stmt;

SET @fb_sql = IF(@fb_has_smtp_settings > 0,
    'INSERT INTO app_settings (`key`, `value`) SELECT ''smtp_from_name'', from_name FROM smtp_settings ORDER BY id ASC LIMIT 1 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)',
    'DO 0');
PREPARE fb_stmt FROM @fb_sql;
EXECUTE fb_stmt;
DEALLOCATE PREPARE fb_stmt;

SET @fb_sql = IF(@fb_has_smtp_settings > 0,
    'INSERT INTO app_settings (`key`, `value`) SELECT ''smtp_encryption'', encryption FROM smtp_settings ORDER BY id ASC LIMIT 1 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)',
    'DO 0');
PREPARE fb_stmt FROM @fb_sql;
EXECUTE fb_stmt;
DEALLOCATE PREPARE fb_stmt;

DROP TABLE IF EXISTS smtp_settings;
