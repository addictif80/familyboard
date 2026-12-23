<?php
namespace App\Core;

/**
 * Mode maintenance de la plateforme : les visiteurs voient une page 503 avec un message, les
 * administrateurs connectés à /admin continuent d'accéder à tout.
 *
 * L'état est un fichier (storage/maintenance.json) plutôt qu'un réglage en base : il est testé avant
 * toute requête SQL, donc fonctionne aussi pendant une migration ou une panne de base de données, et
 * peut être levé à la main (rm storage/maintenance.json) si l'accès admin lui-même est cassé.
 * Restent toujours accessibles : /admin, les assets, le webhook Stripe (sinon des paiements seraient
 * perdus), le service worker, et la landing page (vitrine publique) pour un visiteur non connecté —
 * seule l'application elle-même (connexion, tableau de bord...) est fermée.
 */
class MaintenanceMode
{
    private static function file(): string
    {
        return BASE_PATH . '/storage/maintenance.json';
    }

    /** État courant (message, fin prévue, auteur, date) ou null si inactif / expiré. */
    public static function state(): ?array
    {
        $f = self::file();
        if (!is_file($f)) return null;
        $s = json_decode((string)@file_get_contents($f), true);
        if (!is_array($s)) return null;
        // Fin prévue dépassée : levée automatique (évite d'oublier un mode maintenance actif).
        if (!empty($s['until']) && strtotime($s['until'] . ' UTC') < time()) {
            @unlink($f);
            return null;
        }
        return $s;
    }

    public static function enable(string $message, ?string $untilUtc, string $by): void
    {
        $state = [
            'message' => mb_substr(trim($message), 0, 500) ?: 'Maintenance en cours, nous revenons très vite.',
            'until'   => $untilUtc,
            'by'      => $by,
            'since'   => gmdate('Y-m-d H:i:s'),
        ];
        if (@file_put_contents(self::file(), json_encode($state, JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            throw new \RuntimeException("Impossible d'écrire storage/maintenance.json (droits du dossier storage/).");
        }
    }

    public static function disable(): void
    {
        @unlink(self::file());
    }

    /** Cette requête doit-elle recevoir la page de maintenance ? */
    public static function blocksCurrentRequest(): bool
    {
        if (self::state() === null) return false;
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        if (BASE_URL !== '' && str_starts_with($path, BASE_URL)) $path = substr($path, strlen(BASE_URL));
        $path = '/' . ltrim($path, '/');
        foreach (['/admin', '/public/', '/stripe/webhook', '/sw.js'] as $open) {
            if ($path === $open || str_starts_with($path, rtrim($open, '/') . '/') || ($open === '/public/' && str_starts_with($path, $open))) return false;
        }
        // Landing page publique ("/" pour un visiteur non connecté — DashboardController::index()
        // y affiche templates/landing.php) : reste visible même en maintenance. Un utilisateur déjà
        // connecté qui visite "/" obtient son tableau de bord, pas la landing page — lui reste bloqué.
        if ($path === '/' && !Session::isLoggedIn()) return false;
        try {
            return !AdminAuth::check();   // un administrateur connecté peut tester le site pendant la maintenance
        } catch (\Throwable) {
            return true;                  // base indisponible : on ne peut rien vérifier, donc page de maintenance
        }
    }

    /** Envoie la réponse 503 et termine. */
    public static function respond(): never
    {
        $s = self::state() ?? ['message' => 'Maintenance en cours.', 'until' => null];
        http_response_code(503);
        header('Retry-After: ' . (!empty($s['until']) ? max(60, strtotime($s['until'] . ' UTC') - time()) : 600));
        $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'));
        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode(['error' => $s['message'], 'maintenance' => true]);
        } else {
            $maintenance = $s;
            require BASE_PATH . '/templates/maintenance.php';
        }
        exit;
    }
}
