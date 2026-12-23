-- Raccourcis clavier à une touche (g puis lettre, n, /, ?) : activés par défaut, désactivables par l'utilisateur
-- (les raccourcis à une seule touche gênent certaines technologies d'assistance — critère WCAG 2.1.4).
ALTER TABLE users ADD COLUMN IF NOT EXISTS nav_shortcuts TINYINT(1) NOT NULL DEFAULT 1;
