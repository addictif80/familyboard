<?php
namespace App\Core;

use App\Models\StorageSettings;

/**
 * Client CardDAV minimal pour la synchronisation à sens unique du carnet de contacts
 * FamilyBoard vers Nextcloud (voir NextcloudContactSync) — même principe que
 * NextcloudCalDavClient (calendrier), mais un seul carnet d'adresses PARTAGÉ par famille
 * ("familyboard"), pas un par membre : possédé par le fondateur de la famille
 * (users.is_founder) une fois son espace connecté, jamais par le compte admin technique
 * partagé — FamilyBoard reste la seule source de vérité, aucune écriture depuis Nextcloud ne
 * revient dans FamilyBoard.
 */
class NextcloudCardDavClient
{
    private const TIMEOUT = 15;

    private static function addressBookName(): string
    {
        return 'familyboard';
    }

    private static function addressBookUrl(string $ownerUsername): ?string
    {
        $settings = StorageSettings::get();
        if (!$settings['nextcloud_url']) return null;
        return rtrim($settings['nextcloud_url'], '/') . '/remote.php/dav/addressbooks/users/'
            . rawurlencode($ownerUsername) . '/' . rawurlencode(self::addressBookName()) . '/';
    }

    /** @param array{username:string,password:string} $actAs Identité du fondateur de la famille — jamais le compte admin. */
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
            CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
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
     *  échec — voir NextcloudCalDavClient::describeFailure(), même raisonnement. */
    private static function describeFailure(array $r): string
    {
        if ($r['error'] && str_starts_with($r['error'], 'Connexion impossible')) return $r['error'];
        if (preg_match('/<s:message>(.*?)<\/s:message>/s', (string)$r['body'], $m)) {
            return trim($m[1]) . ' (HTTP ' . $r['status'] . ')';
        }
        return $r['error'] ?: "HTTP {$r['status']}";
    }

    /** Crée le carnet d'adresses "familyboard" s'il n'existe pas déjà (idempotent — 405 = déjà
     *  existant). Extended MKCOL (RFC 5689) avec le resourcetype CardDAV, seule façon standard de
     *  créer un carnet d'adresses (contrairement au calendrier, qui a sa propre méthode MKCALENDAR
     *  dédiée). */
    public static function ensureAddressBook(string $ownerUsername, array $actAs, ?string &$error = null): bool
    {
        $url = self::addressBookUrl($ownerUsername);
        if (!$url) { $error = 'Nextcloud non configuré.'; return false; }

        $r = self::request('MKCOL', $url, $actAs, '<?xml version="1.0" encoding="utf-8" ?>
<mkcol xmlns="DAV:" xmlns:card="urn:ietf:params:xml:ns:carddav">
  <set><prop>
    <resourcetype><collection/><card:addressbook/></resourcetype>
    <displayname xmlns="DAV:">Carnet d\'adresses familial</displayname>
  </prop></set>
</mkcol>');
        if ($r['ok'] || $r['status'] === 405) return true; // 405 = déjà existant
        $error = self::describeFailure($r);
        return false;
    }

    public static function putContact(string $ownerUsername, array $actAs, string $uid, string $vcardContent): bool
    {
        $url = self::addressBookUrl($ownerUsername);
        if (!$url) return false;
        $r = self::request('PUT', $url . rawurlencode($uid) . '.vcf', $actAs, $vcardContent, ['Content-Type: text/vcard; charset=utf-8']);
        return $r['ok'];
    }

    public static function deleteContact(string $ownerUsername, array $actAs, string $uid): bool
    {
        $url = self::addressBookUrl($ownerUsername);
        if (!$url) return false;
        $r = self::request('DELETE', $url . rawurlencode($uid) . '.vcf', $actAs);
        return $r['ok'] || $r['status'] === 404; // déjà absent = résultat voulu
    }

    /** Diagnostic admin générique (app Contacts bien activée côté serveur) — compte admin
     *  technique : ne crée/n'écrit rien, simple vérification de connectivité DAV sur son propre
     *  espace (jamais sur un carnet de famille réel). */
    public static function testConnection(): array
    {
        $settings = StorageSettings::get();
        $admin = $settings['nextcloud_admin_user'] ?: null;
        if (!$settings['nextcloud_url'] || !$admin) {
            return ['ok' => false, 'error' => 'URL et utilisateur administrateur Nextcloud requis.'];
        }
        $r = self::request(
            'PROPFIND',
            rtrim($settings['nextcloud_url'], '/') . '/remote.php/dav/addressbooks/users/' . rawurlencode($admin) . '/',
            ['username' => $admin, 'password' => $settings['nextcloud_admin_password']],
            '<?xml version="1.0" encoding="utf-8" ?><d:propfind xmlns:d="DAV:"><d:prop><d:displayname/></d:prop></d:propfind>',
            ['Depth: 1']
        );
        if (!$r['ok']) {
            return ['ok' => false, 'error' => "Connexion DAV refusée (" . ($r['error'] ?: 'HTTP ' . $r['status']) . ") — vérifiez que l'app Contacts Nextcloud est activée."];
        }
        return ['ok' => true, 'error' => ''];
    }
}
