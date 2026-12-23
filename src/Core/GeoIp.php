<?php
namespace App\Core;

/**
 * Lieu approximatif d'une connexion, déduit de l'adresse IP — pour l'historique « appareils connectés »
 * des paramètres. Aucun appel à un service tiers (une IP est une donnée personnelle : on ne l'envoie
 * pas à une API de géolocalisation). Deux sources, dans cet ordre :
 *  1. les en-têtes posés par un proxy de confiance, s'il en pose (Cloudflare : CF-IPCountry / CF-IPCity ;
 *     ou, dans nginx proxy manager, des en-têtes X-Geo-* alimentés par son module GeoIP) ;
 *  2. une base locale MaxMind GeoLite2 (storage/geoip/GeoLite2-City.mmdb ou GeoLite2-Country.mmdb, ou le
 *     chemin donné par GEOIP_DB), lue sans extension PHP via maxmind-db/reader. Compte MaxMind gratuit
 *     requis pour la télécharger ; non fournie avec l'application.
 * Sans l'une ni l'autre : « Lieu inconnu » (l'IP et l'appareil restent affichés). Résultat toujours
 * approximatif — la ville d'une IP est souvent celle du fournisseur d'accès, pas du visiteur.
 */
class GeoIp
{
    private static ?object $reader = null;
    private static bool $readerTried = false;

    public static function dbPath(): ?string
    {
        $configured = defined('GEOIP_DB') ? (string)GEOIP_DB : (string)(getenv('GEOIP_DB') ?: '');
        $candidates = array_filter([
            $configured !== '' ? $configured : null,
            BASE_PATH . '/storage/geoip/GeoLite2-City.mmdb',
            BASE_PATH . '/storage/geoip/GeoLite2-Country.mmdb',
        ]);
        foreach ($candidates as $c) if (is_file($c)) return $c;
        return null;
    }

    private static function reader(): ?object
    {
        if (self::$readerTried) return self::$reader;
        self::$readerTried = true;
        $path = self::dbPath();
        if ($path === null || !class_exists('MaxMind\\Db\\Reader')) return null;
        try {
            return self::$reader = new \MaxMind\Db\Reader($path);
        } catch (\Throwable $e) {
            error_log('GeoIp : base illisible (' . $e->getMessage() . ')');
            return null;
        }
    }

    /** Pour les tests : oublie la base ouverte. */
    public static function reset(): void
    {
        self::$reader = null;
        self::$readerTried = false;
    }

    public static function isPublic(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
            && !ClientIp::inRange($ip, '100.64.0.0/10') && !ClientIp::inRange($ip, 'fd7a:115c:a1e0::/48');
    }

    /** @return array{country_code:?string,region:?string,city:?string,label:string,source:string} */
    public static function lookup(string $ip): array
    {
        $none = ['country_code' => null, 'region' => null, 'city' => null, 'label' => 'Lieu inconnu', 'source' => 'none'];
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) return $none;
        if (!self::isPublic($ip)) return ['country_code' => null, 'region' => null, 'city' => null, 'label' => 'Réseau local', 'source' => 'private'];

        // 1. En-têtes d'un proxy de confiance (seulement ceux de la requête en cours, pour l'IP en cours).
        $remote = $_SERVER['REMOTE_ADDR'] ?? '';
        if ($remote !== '' && ClientIp::isTrusted($remote) && ClientIp::resolve() === $ip) {
            $cc = strtoupper(trim((string)($_SERVER['HTTP_CF_IPCOUNTRY'] ?? $_SERVER['HTTP_X_GEO_COUNTRY'] ?? $_SERVER['HTTP_X_COUNTRY_CODE'] ?? '')));
            $city = trim((string)($_SERVER['HTTP_CF_IPCITY'] ?? $_SERVER['HTTP_X_GEO_CITY'] ?? ''));
            if (preg_match('/^[A-Z]{2}$/', $cc) && !in_array($cc, ['XX', 'T1'], true)) {
                return self::build($cc, null, $city !== '' ? mb_substr($city, 0, 80) : null, 'headers');
            }
        }

        // 2. Base locale GeoLite2.
        $reader = self::reader();
        if ($reader !== null) {
            try {
                $r = $reader->get($ip);
            } catch (\Throwable) {
                $r = null;
            }
            if (is_array($r) && !empty($r['country']['iso_code'])) {
                $city = $r['city']['names']['fr'] ?? $r['city']['names']['en'] ?? null;
                $region = $r['subdivisions'][0]['names']['fr'] ?? $r['subdivisions'][0]['names']['en'] ?? null;
                return self::build((string)$r['country']['iso_code'], $region, $city, 'mmdb');
            }
        }
        return $none;
    }

    public static function countryName(string $code): string
    {
        if (class_exists('Locale')) {
            $n = \Locale::getDisplayRegion('-' . $code, 'fr');
            if ($n && $n !== '-' . $code && $n !== $code) return $n;
        }
        return $code;
    }

    private static function build(string $cc, ?string $region, ?string $city, string $source): array
    {
        $country = self::countryName($cc);
        $label = $city ? ($city . ', ' . $country) : ($region ? ($region . ', ' . $country) : $country);
        return ['country_code' => $cc, 'region' => $region ? mb_substr($region, 0, 80) : null, 'city' => $city ? mb_substr($city, 0, 80) : null, 'label' => $label, 'source' => $source];
    }
}
