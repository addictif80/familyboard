-- Notification à l'arrivée d'un mail dans la boîte de la famille : état du dernier relevé (tâche planifiée
-- « mail_notify », voir App\Core\MailNotifier). Le premier relevé d'une famille initialise ces valeurs sans
-- jamais notifier (pas de rafale à l'activation).
ALTER TABLE families
    ADD COLUMN mail_notify_unread INT NULL AFTER mail_provisioned_at,
    ADD COLUMN mail_notify_max_uid INT NULL AFTER mail_notify_unread,
    ADD COLUMN mail_notify_checked_at DATETIME NULL AFTER mail_notify_max_uid;
