-- Synthèse IA d'un document (voir DocumentController::summarize()) : générée à la demande (bouton
-- "Synthèse du document"), jamais automatiquement à l'envoi — un appel IA est trop lent pour
-- bloquer l'upload, et tous les documents n'ont pas besoin d'être résumés.
ALTER TABLE documents ADD COLUMN IF NOT EXISTS ai_summary MEDIUMTEXT NULL DEFAULT NULL;
ALTER TABLE documents ADD COLUMN IF NOT EXISTS ai_summary_generated_at DATETIME NULL DEFAULT NULL;
