-- Le calendrier affiche désormais les congés depuis leave_requests exclusivement (voir
-- CalendarController::apiEvents() et LeaveRequest::getForRange() — l'ancienne table "vacations",
-- propre au bouton "+ Congé" du calendrier, est abandonnée au profit du module /leave existant,
-- pour qu'un congé posé d'un endroit soit visible à l'autre). Sans cette copie, les congés déjà
-- enregistrés dans "vacations" disparaîtraient simplement du calendrier au déploiement.
--
-- Copie pure (aucune suppression dans "vacations" : voir add_budget_accounts.sql pour le même
-- principe de prudence — on ne supprime jamais une table qui pourrait encore servir de filet de
-- sécurité). leave_type='autre' par défaut : "vacations" n'avait pas de notion de type de congé.
INSERT INTO leave_requests (family_id, user_id, leave_type, title, start_date, end_date, notes, created_by, created_at)
SELECT family_id, user_id, 'autre', NULLIF(title, 'Congé'), start_date, end_date, NULL, user_id, created_at
FROM vacations;
