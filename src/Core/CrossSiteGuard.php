<?php
namespace App\Core;

/**
 * Refuse les requêtes d'écriture (POST, PUT, PATCH, DELETE) émises par une AUTRE origine que l'application : défense contre le CSRF
 * (un site tiers qui fait écrire le navigateur d'un utilisateur connecté).
 *
 * Avant : hors formulaires classiques du panneau admin, seul le cookie « SameSite=Lax » protégeait ces routes (aucun jeton). Cela tient
 * dans les navigateurs récents, mais pas pour un site « même site » (un sous-domaine compromis ou hébergeant du contenu tiers : le
 * serveur a des sous-domaines Nextcloud, Vaultwarden, messagerie) ni sur un navigateur ancien.
 *
 * Règle, sans modifier le moindre formulaire ni appel JavaScript (les navigateurs ajoutent ces en-têtes eux-mêmes et un site tiers ne peut
 * pas les falsifier) :
 *   1. « Sec-Fetch-Site » présent : seuls « same-origin » et « none » (action directe de l'utilisateur) passent ; « same-site »
 *      (autre sous-domaine) et « cross-site » sont refusés ;
 *   2. sinon « Origin » présent (anciens navigateurs) : son hôte doit être celui de l'application ; « null » est refusé ;
 *   3. sinon « Referer » présent : même règle ;
 *   4. sinon (client sans navigateur : appel serveur à serveur, webhook Stripe, scan de courrier, outil en ligne de commande) : accepté ;
 *      ce n'est pas un scénario de CSRF, le cookie de session ne part pas tout seul d'un autre site hors navigateur.
 * Les webhooks et appels serveur à serveur (Stripe, scan de courrier…) ne portent jamais ces en-têtes : aucune exception à maintenir.
 */
final class CrossSiteGuard
{
    private const WRITE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /** @param array<string,mixed> $server  $_SERVER (ou un tableau d'essai)  @param list<string> $allowedHosts noms d'hôte autorisés (sans port) */
    public static function isCrossSiteWrite(array $server, array $allowedHosts): bool
    {
        if (!in_array(strtoupper((string)($server['REQUEST_METHOD'] ?? 'GET')), self::WRITE_METHODS, true)) return false;

        $site = isset($server['HTTP_SEC_FETCH_SITE']) ? strtolower(trim((string)$server['HTTP_SEC_FETCH_SITE'])) : null;
        if ($site !== null && $site !== '') {
            return !in_array($site, ['same-origin', 'none'], true);
        }
        foreach (['HTTP_ORIGIN', 'HTTP_REFERER'] as $h) {
            if (!isset($server[$h]) || trim((string)$server[$h]) === '') continue;
            $host = parse_url((string)$server[$h], PHP_URL_HOST);
            if (!is_string($host) || $host === '') return true;                    // « null », valeur illisible
            return !in_array(strtolower($host), array_map('strtolower', $allowedHosts), true);
        }
        return false;
    }

    /** Hôtes de l'application : APP_URL (autoritaire si définie) et l'hôte de la requête validé par Url. */
    public static function allowedHosts(): array
    {
        $hosts = [];
        foreach ([Url::configured(), Url::origin()] as $origin) {
            $h = $origin ? parse_url($origin, PHP_URL_HOST) : null;
            if (is_string($h) && $h !== '') $hosts[] = strtolower($h);
        }
        return array_values(array_unique($hosts));
    }

    /** À appeler avant le routage : répond 403 et arrête si la requête est une écriture inter-sites. */
    public static function enforce(): void
    {
        if (!self::isCrossSiteWrite($_SERVER, self::allowedHosts())) return;
        error_log('[CrossSiteGuard] écriture refusée : ' . ($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH)
            . ' site=' . ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '-') . ' origin=' . substr((string)($_SERVER['HTTP_ORIGIN'] ?? '-'), 0, 80));
        http_response_code(403);
        $wantsJson = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) || str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'json')
            || str_contains((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'json');
        if ($wantsJson) {
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Requête inter-sites refusée.']);
        } else {
            header('Content-Type: text/plain; charset=utf-8');
            echo "Requête inter-sites refusée. Rechargez la page depuis l'application et recommencez.";
        }
        exit;
    }
}
