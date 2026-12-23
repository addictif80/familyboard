<?php
namespace App\Core;

use App\Models\StorageSettings;

/**
 * Client CalDAV minimal pour la synchronisation à sens unique du calendrier FamilyBoard vers
 * Nextcloud (voir NextcloudCalendarSync) — distinct de NextcloudService (API OCS, utilisée
 * uniquement pour les quotas) : ici on parle DAV brut (MKCALENDAR, PUT, DELETE).
 *
 * Le calendrier dédié ("familyboard") est créé et possédé par le membre lui-même, avec son
 * propre mot de passe d'application (voir users.nextcloud_app_password /
 * Settings\StorageController::connectNextcloudStorage) — jamais par le compte admin partagé : il
 * apparaît directement dans son espace personnel, sans aucun partage à mettre en place.
 */
class NextcloudCalDavClient
{
    private const TIMEOUT = 15;

    private static function calendarName(): string
    {
        return 'familyboard';
    }

    private static function calendarUrl(string $memberUsername): ?string
    {
        $settings = StorageSettings::get();
        if (!$settings['nextcloud_url']) return null;
        return rtrim($settings['nextcloud_url'], '/') . '/remote.php/dav/calendars/'
            . rawurlencode($memberUsername) . '/' . rawurlencode(self::calendarName()) . '/';
    }

    /** @param array{username:string,password:string} $actAs Identité du membre — jamais le compte admin. */
    private static function request(string $method, string $url, array $actAs, ?string $body = null, array $extraHeaders = []): array
    {
        $ch = curl_init($url);
        $headers = array_merge(['Content-Type: application/xml; charset=utf-8'], $extraHeaders);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_USERPWD        => $actAs['username'] . ':' . $actAs['password'],
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_USERAGENT      => 'FamilyBoard/1.0',
            // Même précaution que NextcloudService : évite un "Upgrade: h2" invalide renvoyé
            // par certains reverse-proxies une fois négocié en HTTP/2 via ALPN.
            CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
            // Une connexion persistante réutilisée à travers un reverse-proxy mal configuré peut
            // désynchroniser requête/réponse (la réponse d'un appel précédent "fuit" dans le
            // suivant) — observé en conditions réelles (deux familles traitées à la suite dans un
            // même run recevaient des réponses croisées). Force une connexion neuve à chaque appel.
            CURLOPT_FORBID_REUSE   => true,
            CURLOPT_FRESH_CONNECT  => true,
        ]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);

        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            return ['ok' => false, 'status' => 0, 'body' => '', 'error' => 'Connexion impossible : ' . $curlError];
        }
        return ['ok' => $status >= 200 && $status < 300, 'status' => $status, 'body' => $response, 'error' => $status >= 300 ? "HTTP $status" : ''];
    }

    /** Extrait le message d'erreur SabreDAV (`<s:exception>`/`<s:message>`) d'une réponse DAV en
     *  échec, bien plus exploitable que le code HTTP seul (ex. "OC\ServerNotAvailableException:
     *  Lost connection to LDAP server", déjà rencontré en conditions réelles) — jamais remonté
     *  jusqu'ici, où seul un message générique arrivait à l'admin. */
    private static function describeFailure(array $r): string
    {
        if ($r['error'] && str_starts_with($r['error'], 'Connexion impossible')) return $r['error'];
        if (preg_match('/<s:message>(.*?)<\/s:message>/s', (string)$r['body'], $m)) {
            return trim($m[1]) . ' (HTTP ' . $r['status'] . ')';
        }
        return $r['error'] ?: "HTTP {$r['status']}";
    }

    /** Crée le calendrier dédié de ce membre s'il n'existe pas déjà (idempotent : un calendrier
     *  déjà présent répond 405, traité comme un succès). Possédé par le membre lui-même : pas
     *  besoin de PROPPATCH de contournement ni de partage, contrairement à l'ancien modèle où le
     *  compte admin le possédait et le partageait en lecture seule. */
    public static function ensureCalendar(string $memberUsername, array $actAs, ?string &$error = null): bool
    {
        $url = self::calendarUrl($memberUsername);
        if (!$url) { $error = 'Nextcloud non configuré.'; return false; }

        $r = self::request('MKCALENDAR', $url, $actAs, '<?xml version="1.0" encoding="utf-8" ?>
<mkcalendar xmlns="urn:ietf:params:xml:ns:caldav">
  <set><prop>
    <displayname xmlns="DAV:">Calendrier familial</displayname>
  </prop></set>
</mkcalendar>');
        if ($r['ok'] || $r['status'] === 405) return true; // 405 = déjà existant
        $error = self::describeFailure($r);
        return false;
    }

    public static function putEvent(string $memberUsername, array $actAs, string $uid, string $icsContent): bool
    {
        $url = self::calendarUrl($memberUsername);
        if (!$url) return false;
        $r = self::request('PUT', $url . rawurlencode($uid) . '.ics', $actAs, $icsContent, ['Content-Type: text/calendar; charset=utf-8']);
        return $r['ok'];
    }

    public static function deleteEvent(string $memberUsername, array $actAs, string $uid): bool
    {
        $url = self::calendarUrl($memberUsername);
        if (!$url) return false;
        $r = self::request('DELETE', $url . rawurlencode($uid) . '.ics', $actAs);
        return $r['ok'] || $r['status'] === 404; // déjà absent = résultat voulu
    }

    /** Diagnostic admin générique (app Calendrier bien activée côté serveur) — utilise encore le
     *  compte admin : ne crée/n'écrit rien, simple vérification de connectivité DAV. */
    public static function testConnection(): array
    {
        $settings = StorageSettings::get();
        $admin = $settings['nextcloud_admin_user'] ?: null;
        if (!$settings['nextcloud_url'] || !$admin) {
            return ['ok' => false, 'error' => 'URL et utilisateur administrateur Nextcloud requis.'];
        }
        $r = self::request(
            'PROPFIND',
            rtrim($settings['nextcloud_url'], '/') . '/remote.php/dav/calendars/' . rawurlencode($admin) . '/',
            ['username' => $admin, 'password' => $settings['nextcloud_admin_password']],
            '<?xml version="1.0" encoding="utf-8" ?><d:propfind xmlns:d="DAV:"><d:prop><d:displayname/></d:prop></d:propfind>',
            ['Depth: 1']
        );
        if (!$r['ok']) {
            return ['ok' => false, 'error' => "Connexion DAV refusée (" . ($r['error'] ?: 'HTTP ' . $r['status']) . ") — vérifiez que l'app Calendrier Nextcloud est activée."];
        }
        return ['ok' => true, 'error' => ''];
    }
}
