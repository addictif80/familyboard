<?php
namespace App\Core;

/**
 * Adresse publique de l'application : schéma, hôte et URL absolues (e-mails, liens de partage, flux ICS, retours Stripe…).
 *
 * Pourquoi cette classe : l'adresse était recalculée à une quinzaine d'endroits à partir de $_SERVER['HTTP_HOST'] et de
 * $_SERVER['HTTPS']. Deux défauts en découlaient :
 *   1. derrière un reverse proxy qui termine le TLS (nginx proxy manager), $_SERVER['HTTPS'] est vide : tous les liens
 *      commençaient par « http:// » (réinitialisation de mot de passe, invitations, flux ICS secret, partages…) ;
 *   2. l'en-tête Host, choisi par le client, servait à construire le lien d'un e-mail de réinitialisation : en envoyant
 *      « Host: attaquant.example » on obtenait un message légitime dont le lien menait chez l'attaquant, avec le jeton valide
 *      (détournement de compte, constaté).
 *
 * Résolution de l'origine (schéma + hôte, sans BASE_URL), par ordre de priorité :
 *   1. APP_URL configurée (constante dans config.local.php, ou variable d'environnement) : AUTORITAIRE, jamais le client ;
 *   2. sinon la requête : schéma « https » si la connexion l'est, ou si X-Forwarded-Proto: https vient d'un proxy de confiance
 *      (TRUSTED_PROXIES, voir ClientIp) ; hôte pris dans X-Forwarded-Host (proxy de confiance) puis Host, jamais sans validation
 *      de forme (nom d'hôte, port) ;
 *   3. sinon (cron, sans requête) : repli historique, à retirer dès que APP_URL est définie.
 * Sans APP_URL, l'hôte reste choisi par le client : définir APP_URL est la seule protection complète (signalé dans /admin).
 */
final class Url
{
    /** Repli historique pour les tâches planifiées (aucune requête) : l'ancien code l'écrivait en dur à deux endroits. */
    public const CLI_FALLBACK = 'https://board.abhd.fr';

    private const HOST_PATTERN = '/^(?:(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*|\[[0-9a-f:.]+\])(?::\d{1,5})?$/i';

    /** Origine configurée (« https://board.example »), ou null. Un chemin éventuel est ignoré : BASE_URL le porte. */
    public static function configured(): ?string
    {
        $raw = defined('APP_URL') ? (string)APP_URL : (string)(getenv('APP_URL') ?: '');
        $raw = trim($raw);
        // Aucun espace ni caractère de contrôle (injection d'en-têtes dans un e-mail, valeur copiée avec un saut de ligne…)
        if ($raw === '' || preg_match('/[\x00-\x20\x7f]/', $raw)) return null;
        $p = parse_url($raw);
        if (!$p || empty($p['host']) || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true)) return null;
        $hostPort = strtolower($p['host']) . (isset($p['port']) ? ':' . (int)$p['port'] : '');
        if (!self::validHost($hostPort)) return null;
        return strtolower($p['scheme']) . '://' . $hostPort;
    }

    public static function isPinned(): bool
    {
        return self::configured() !== null;
    }

    public static function validHost(string $hostPort): bool
    {
        return strlen($hostPort) <= 255 && preg_match(self::HOST_PATTERN, $hostPort) === 1;
    }

    /** La connexion TCP vient-elle d'un proxy de confiance ? */
    private static function fromTrustedProxy(): bool
    {
        $remote = $_SERVER['REMOTE_ADDR'] ?? '';
        return $remote !== '' && ClientIp::isTrusted($remote);
    }

    /** La requête d'origine était-elle en HTTPS (connexion directe, ou en-tête d'un proxy de confiance) ? */
    public static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
        return strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' && self::fromTrustedProxy();
    }

    /** Hôte (et port) demandé par le visiteur, validé ; « localhost » si absent ou de forme invalide. */
    public static function requestHost(): string
    {
        $candidates = [];
        if (self::fromTrustedProxy() && !empty($_SERVER['HTTP_X_FORWARDED_HOST'])) {
            $candidates[] = trim(explode(',', (string)$_SERVER['HTTP_X_FORWARDED_HOST'])[0]);   // premier = client d'origine
        }
        if (!empty($_SERVER['HTTP_HOST'])) $candidates[] = trim((string)$_SERVER['HTTP_HOST']);
        foreach ($candidates as $h) {
            if (self::validHost($h)) return strtolower($h);
        }
        return 'localhost';
    }

    /** Origine publique : « https://board.example » (sans BASE_URL, sans barre finale). */
    public static function origin(): string
    {
        $configured = self::configured();
        if ($configured !== null) return $configured;
        if (!empty($_SERVER['HTTP_HOST']) || PHP_SAPI !== 'cli') {
            return (self::isHttps() ? 'https' : 'http') . '://' . self::requestHost();
        }
        return self::CLI_FALLBACK;
    }

    /** Origine + sous-dossier d'installation (BASE_URL), ex. « https://board.example/familyboard ». */
    public static function base(): string
    {
        $prefix = defined('BASE_URL') ? (string)BASE_URL : '';
        // Une installation ancienne a pu définir BASE_URL avec le domaine complet : on ne le duplique pas.
        if (preg_match('#^https?://#i', $prefix)) return rtrim($prefix, '/');
        return self::origin() . rtrim($prefix, '/');
    }

    /** URL absolue d'un chemin de l'application : absolute('/invite/abc') => « https://board.example/invite/abc ». */
    public static function absolute(string $path = ''): string
    {
        return self::base() . ($path === '' ? '' : '/' . ltrim($path, '/'));
    }
}
