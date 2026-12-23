<?php
namespace App\Models;

use App\Core\Database;

/**
 * Préférences de notification d'un utilisateur : par catégorie et par canal (push / e-mail), plus des
 * heures calmes pour le push. Sans ligne en base, la valeur par défaut s'applique (tout activé sauf
 * l'alerte de nouvelle connexion) : rien ne change tant que l'utilisateur ne touche à rien.
 *
 * Appliqué en un point central par canal, pas dans chaque tâche de cron :
 *  - e-mail : Mail::send() consulte le TYPE de message (event_reminder, weekly_digest…) ;
 *  - push   : Notification::create() / Push::sendToUser() consultent la catégorie du type de notification.
 * Les messages de sécurité, de facturation et d'administration de la famille ne passent jamais par ce
 * filtre (types absents des tables ci-dessous) : ils ne sont pas désactivables.
 */
class NotificationPreference
{
    /**
     * clé → libellé, aide, canaux proposés, défauts, urgence (ignore les heures calmes), rôles concernés.
     * @var array<string,array{label:string,desc:string,group:string,channels:list<string>,push:bool,email:bool,urgent:bool,roles:?list<string>}>
     */
    public const CATEGORIES = [
        'events'        => ['label' => 'Événements du calendrier', 'desc' => 'Rappel des événements des prochaines 24 h.', 'group' => 'Agenda et rappels', 'channels' => ['email'], 'push' => true, 'email' => true, 'urgent' => false, 'roles' => null],
        'digest_tomorrow' => ['label' => 'Résumé de demain', 'desc' => 'Un e-mail la veille avec tous les événements du lendemain.', 'group' => 'Agenda et rappels', 'channels' => ['email'], 'push' => true, 'email' => true, 'urgent' => false, 'roles' => null],
        'birthdays'     => ['label' => 'Anniversaires', 'desc' => 'Rappel une semaine avant (membres, enfants, contacts).', 'group' => 'Agenda et rappels', 'channels' => ['email'], 'push' => true, 'email' => true, 'urgent' => false, 'roles' => null],
        'tasks'         => ['label' => 'Tâches', 'desc' => 'Tâches qui vous sont assignées et tâches en attente depuis plus d\'une semaine.', 'group' => 'Vie quotidienne', 'channels' => ['push', 'email'], 'push' => true, 'email' => true, 'urgent' => false, 'roles' => null],
        'shopping'      => ['label' => 'Courses', 'desc' => 'Listes de courses avec des articles en attente depuis plus d\'une semaine.', 'group' => 'Vie quotidienne', 'channels' => ['email'], 'push' => true, 'email' => true, 'urgent' => false, 'roles' => null],
        'expiry'        => ['label' => 'Échéances', 'desc' => 'Fin de garantie, documents à renouveler, produits qui périment.', 'group' => 'Vie quotidienne', 'channels' => ['email'], 'push' => true, 'email' => true, 'urgent' => false, 'roles' => null],
        'recurring'     => ['label' => 'Dépenses récurrentes', 'desc' => 'Prélèvements et échéances du budget à venir.', 'group' => 'Vie quotidienne', 'channels' => ['push', 'email'], 'push' => true, 'email' => true, 'urgent' => false, 'roles' => null],
        'digest_weekly' => ['label' => 'Résumé de la semaine', 'desc' => 'Le dimanche soir : la semaine à venir pour toute la famille.', 'group' => 'Résumés', 'channels' => ['email'], 'push' => true, 'email' => true, 'urgent' => false, 'roles' => null],
        'coparent_digest' => ['label' => 'Résumé co-parent', 'desc' => 'Résumé hebdomadaire des accès de garde partagée.', 'group' => 'Résumés', 'channels' => ['email'], 'push' => true, 'email' => true, 'urgent' => false, 'roles' => ['coparent']],
        'social'        => ['label' => 'Mur et messages', 'desc' => 'Nouveaux posts, commentaires, réactions, messages privés et demandes d\'abonnement.', 'group' => 'Échanges', 'channels' => ['push'], 'push' => true, 'email' => true, 'urgent' => false, 'roles' => null],
        'mail'          => ['label' => 'Messagerie de la famille', 'desc' => 'Un nouveau mail arrive dans la boîte de la famille.', 'group' => 'Échanges', 'channels' => ['push'], 'push' => true, 'email' => false, 'urgent' => false, 'roles' => null],
        'files'         => ['label' => 'Fichiers Nextcloud', 'desc' => 'Fichiers déposés directement dans Nextcloud, à rattacher à un module.', 'group' => 'Échanges', 'channels' => ['push'], 'push' => true, 'email' => true, 'urgent' => false, 'roles' => null],
        'medication'    => ['label' => 'Prise de médicaments', 'desc' => 'Rappels de traitement. Désactiver peut vous faire manquer une prise.', 'group' => 'Urgent', 'channels' => ['push'], 'push' => true, 'email' => true, 'urgent' => true, 'roles' => null],
        'timers'        => ['label' => 'Minuteurs familiaux', 'desc' => 'Alerte quand un minuteur arrive à échéance et que personne n\'est à la maison.', 'group' => 'Urgent', 'channels' => ['push'], 'push' => true, 'email' => true, 'urgent' => true, 'roles' => null],
        'official_alerts' => ['label' => 'Alertes officielles', 'desc' => 'Vigilance météo, alerte enlèvement, risques industriels dans votre zone.', 'group' => 'Urgent', 'channels' => ['push'], 'push' => true, 'email' => true, 'urgent' => true, 'roles' => null],
        'security_new_device' => ['label' => 'Connexion depuis un nouvel appareil', 'desc' => 'Un e-mail dès qu\'on se connecte à votre compte depuis un appareil inconnu.', 'group' => 'Sécurité', 'channels' => ['email'], 'push' => false, 'email' => false, 'urgent' => true, 'roles' => null],
    ];

    /** Type d'e-mail (Mail::send) → catégorie. Un type absent n'est jamais filtré. */
    public const EMAIL_TYPES = [
        'event_reminder' => 'events', 'event_tomorrow_digest' => 'digest_tomorrow', 'birthday_reminder' => 'birthdays',
        'task_reminder' => 'tasks', 'shopping_reminder' => 'shopping', 'expiry_reminder' => 'expiry',
        'budget_recurring' => 'recurring', 'weekly_digest' => 'digest_weekly', 'weekly_digest_coparent' => 'coparent_digest',
    ];

    /** Type de notification (Notification::create) → catégorie. Un type absent n'est jamais filtré. */
    public const NOTIFICATION_TYPES = [
        'wall' => 'social', 'post' => 'social', 'task' => 'tasks', 'medication' => 'medication',
        'nextcloud_inbox' => 'files', 'budget' => 'recurring', 'mail' => 'mail',
    ];

    /** @var array<int,array<string,array{push:bool,email:bool}>> cache par requête */
    private static array $cache = [];
    /** @var array<string,?int> */
    private static array $idByEmail = [];

    public static function reset(): void
    {
        self::$cache = [];
        self::$idByEmail = [];
    }

    /** Catégories applicables à un rôle (le résumé co-parent n'a de sens que pour un co-parent). */
    public static function categoriesFor(?string $role): array
    {
        return array_filter(self::CATEGORIES, fn($c) => $c['roles'] === null || in_array($role, $c['roles'], true));
    }

    /** @return array<string,array{push:bool,email:bool}> préférences effectives (défauts + choix de l'utilisateur) */
    public static function get(int $userId): array
    {
        if (isset(self::$cache[$userId])) return self::$cache[$userId];
        $prefs = [];
        foreach (self::CATEGORIES as $k => $c) $prefs[$k] = ['push' => $c['push'], 'email' => $c['email']];
        foreach (Database::fetchAll('SELECT category, push, email FROM notification_preferences WHERE user_id = ?', [$userId]) as $r) {
            if (isset($prefs[$r['category']])) $prefs[$r['category']] = ['push' => (bool)(int)$r['push'], 'email' => (bool)(int)$r['email']];
        }
        return self::$cache[$userId] = $prefs;
    }

    /** Enregistre le choix de l'utilisateur ; seules les catégories et canaux proposés sont acceptés. */
    public static function save(int $userId, array $posted, ?string $role): void
    {
        foreach (self::categoriesFor($role) as $key => $c) {
            $push = in_array('push', $c['channels'], true) ? !empty($posted[$key]['push']) : $c['push'];
            $email = in_array('email', $c['channels'], true) ? !empty($posted[$key]['email']) : $c['email'];
            Database::execute(
                'INSERT INTO notification_preferences (user_id, category, push, email) VALUES (?,?,?,?)
                 ON DUPLICATE KEY UPDATE push = VALUES(push), email = VALUES(email)',
                [$userId, $key, $push ? 1 : 0, $email ? 1 : 0]
            );
        }
        unset(self::$cache[$userId]);
    }

    public static function allows(int $userId, string $category, string $channel): bool
    {
        return self::get($userId)[$category][$channel] ?? true;
    }

    /** L'e-mail de ce type, à cette adresse, doit-il être retenu ? (Mail::send) */
    public static function emailSuppressed(string $to, string $type): bool
    {
        $category = self::EMAIL_TYPES[$type] ?? null;
        if ($category === null) return false;
        if (!array_key_exists($to, self::$idByEmail)) {
            $row = Database::fetch('SELECT id FROM users WHERE email = ? LIMIT 1', [$to]);
            self::$idByEmail[$to] = $row ? (int)$row['id'] : null;
        }
        $id = self::$idByEmail[$to];
        return $id !== null && !self::allows($id, $category, 'email');
    }

    /** Catégorie d'une notification d'après son type (null = jamais filtrée). */
    public static function categoryForNotification(string $type): ?string
    {
        return self::NOTIFICATION_TYPES[$type] ?? null;
    }

    /** Le push de cette catégorie peut-il partir maintenant ? (préférence + heures calmes hors urgence) */
    public static function pushAllowed(int $userId, string $category, ?\DateTimeImmutable $now = null): bool
    {
        if (!self::allows($userId, $category, 'push')) return false;
        if (self::CATEGORIES[$category]['urgent'] ?? false) return true;
        $row = Database::fetch(
            'SELECT u.quiet_hours_start s, u.quiet_hours_end e, f.timezone tz FROM users u LEFT JOIN families f ON f.id = u.family_id WHERE u.id = ?',
            [$userId]
        );
        if (!$row || !$row['s'] || !$row['e']) return true;
        try {
            $tz = new \DateTimeZone($row['tz'] ?: 'Europe/Paris');
        } catch (\Throwable) {
            $tz = new \DateTimeZone('Europe/Paris');
        }
        return !self::inQuietHours(($now ?? new \DateTimeImmutable('now', $tz))->setTimezone($tz)->format('H:i:s'), $row['s'], $row['e']);
    }

    /** Heure locale « HH:MM:SS » dans [début, fin[ ; la plage peut passer minuit (22:00 → 07:00). */
    public static function inQuietHours(string $time, string $start, string $end): bool
    {
        if ($start === $end) return false;
        return $start < $end ? ($time >= $start && $time < $end) : ($time >= $start || $time < $end);
    }
}
