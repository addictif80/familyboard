<?php
namespace App\Core;

use App\Models\CalendarFeed;
use App\Models\User;

/**
 * Synchronisation à sens unique FamilyBoard → Nextcloud (calendrier), par membre — voir
 * App\Core\NextcloudCalDavClient. Le calendrier dédié ("familyboard") est possédé par le membre
 * lui-même (son propre mot de passe d'application Nextcloud), jamais par le compte admin
 * partagé : réduit la portée d'une éventuelle fuite des identifiants admin stockés à seulement
 * les membres n'ayant pas encore connecté leur espace (voir
 * Settings\StorageController::connectNextcloudStorage) — ces membres sont `skipped`, pas en erreur,
 * exactement comme ceux sans compte LDAP provisionné.
 *
 * Fonctionne par RÉCONCILIATION plutôt que par hook sur chaque écriture : les occurrences
 * récurrentes de garde alternée (voir Custody::generateRecurringEvents) n'ont pas de ligne DB
 * stable, seulement un identifiant déterministe recalculé à chaque appel de
 * CalendarFeed::buildItems() — exactement la même fonction déjà utilisée par le flux ICS mobile
 * existant, qui gère donc déjà la visibilité par rôle (coparent restreint aux plannings
 * autorisés). nextcloud_calendar_items garde la trace de ce qui a été poussé pour détecter les
 * changements (hash) et les suppressions (UID plus présent dans l'état désiré).
 */
class NextcloudCalendarSync
{
    public static function isEnabled(): bool
    {
        return \App\Models\AppSetting::get('nextcloud_calendar_sync_enabled', '0') === '1';
    }

    /** @return array{pushed:int, updated:int, deleted:int, skipped:bool, error:?string} */
    public static function syncMember(array $user): array
    {
        $result = ['pushed' => 0, 'updated' => 0, 'deleted' => 0, 'skipped' => false, 'error' => null];

        if (!self::isEnabled() || empty($user['ldap_username'])) {
            $result['skipped'] = true;
            return $result;
        }
        $username = $user['ldap_username']; // identifiant de connexion (toujours l'uid LDAP, le seul résolu via LDAP)
        $davUsername = User::nextcloudUsername($user); // espace DAV réel — distinct en cas de collision d'uid (voir docblock de la méthode)

        $appPassword = User::getNextcloudAppPassword((int)$user['id']);
        if (!$appPassword) {
            // Pas encore connecté (voir Settings\StorageController::connectNextcloudStorage) — pas une
            // erreur, rattrapé dès qu'il se connecte (comme les autres conditions ci-dessus).
            $result['skipped'] = true;
            return $result;
        }
        $actAs = ['username' => $username, 'password' => $appPassword];

        $calendarError = null;
        if (!NextcloudCalDavClient::ensureCalendar($davUsername, $actAs, $calendarError)) {
            $result['error'] = 'Impossible de créer/joindre le calendrier Nextcloud : ' . ($calendarError ?: 'erreur inconnue') . '.';
            return $result;
        }

        $desired = CalendarFeed::buildItems($user); // uid => contenu VEVENT
        $tracked = \App\Models\NextcloudCalendarItem::getForUser((int)$user['id']); // uid => hash

        foreach ($desired as $uid => $vevent) {
            $hash = hash('sha256', $vevent);
            if (!isset($tracked[$uid])) {
                if (NextcloudCalDavClient::putEvent($davUsername, $actAs, $uid, self::wrapVevent($vevent))) {
                    \App\Models\NextcloudCalendarItem::upsert((int)$user['id'], $uid, $hash);
                    $result['pushed']++;
                }
            } elseif ($tracked[$uid] !== $hash) {
                if (NextcloudCalDavClient::putEvent($davUsername, $actAs, $uid, self::wrapVevent($vevent))) {
                    \App\Models\NextcloudCalendarItem::upsert((int)$user['id'], $uid, $hash);
                    $result['updated']++;
                }
            }
        }

        foreach ($tracked as $uid => $hash) {
            if (!isset($desired[$uid])) {
                if (NextcloudCalDavClient::deleteEvent($davUsername, $actAs, $uid)) {
                    \App\Models\NextcloudCalendarItem::delete((int)$user['id'], $uid);
                    $result['deleted']++;
                }
            }
        }

        return $result;
    }

    /** Un VEVENT seul n'est pas un fichier .ics valide pour un client CalDAV : il doit être
     *  enveloppé dans son propre VCALENDAR (une ressource DAV = un objet calendrier complet). */
    private static function wrapVevent(string $vevent): string
    {
        return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//FamilyBoard//Calendrier global//FR\r\n"
            . CalendarFeed::finalizeVevent($vevent) . "\r\nEND:VCALENDAR\r\n";
    }

    /** Synchronise tous les membres éligibles (compte LDAP provisionné) — utilisé par le cron
     *  (throttlé) et par le déclenchement manuel admin. */
    public static function syncAllMembers(): array
    {
        $totals = ['members' => 0, 'pushed' => 0, 'updated' => 0, 'deleted' => 0, 'errors' => []];
        if (!self::isEnabled()) return $totals;

        foreach (\App\Core\Database::fetchAll("SELECT * FROM users WHERE ldap_username IS NOT NULL") as $user) {
            $r = self::syncMember($user);
            if ($r['skipped']) continue;
            $totals['members']++;
            $totals['pushed'] += $r['pushed'];
            $totals['updated'] += $r['updated'];
            $totals['deleted'] += $r['deleted'];
            if ($r['error']) $totals['errors'][] = $user['name'] . ' : ' . $r['error'];
        }
        return $totals;
    }
}
