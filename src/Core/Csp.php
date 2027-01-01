<?php
namespace App\Core;

/**
 * Content-Security-Policy de l'application.
 *
 * - script-src : 'self' + un nonce aléatoire par requête. Un <script> injecté (XSS) n'a pas le nonce et ne s'exécute pas ; les scripts en ligne légitimes des gabarits portent
 *   `nonce="<?= \App\Core\Csp::nonce() ?>"`. Plus de 'unsafe-inline' pour les blocs <script>.
 * - script-src-attr : 'none'. Plus aucun gestionnaire en ligne (onclick="…") : les actions passent par des attributs data-on-click, data-on-change… lus par public/js/actions.js, qui
 *   n'exécute aucun code : il analyse un appel de fonction à arguments littéraux et ne l'exécute que si la fonction figure dans public/js/actions-allowed.js (générée depuis les sources).
 *   Une balise injectée avec onerror/onclick ne s'exécute donc plus ; un data-on-click injecté ne peut appeler qu'une fonction déjà utilisée par l'interface, sur un geste de la personne
 *   (voir docs/CSP.md pour ce reliquat). Retour arrière immédiat : remettre 'unsafe-inline' ci-dessous.
 * - style-src garde 'unsafe-inline' (≈1 300 attributs style="…") : risque bien plus faible que le script.
 */
class Csp
{
    private static ?string $nonce = null;

    public static function nonce(): string
    {
        return self::$nonce ??= rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
    }

    public static function policy(): string
    {
        return "default-src 'self'; "
            . "script-src 'self' 'nonce-" . self::nonce() . "'; "
            . "script-src-attr 'none'; "
            . "style-src 'self' 'unsafe-inline'; "
            . "font-src 'self'; "
            . "img-src 'self' data: blob:; "
            . "media-src 'self' blob:; "
            . "connect-src 'self' https://geocoding-api.open-meteo.com https://api.open-meteo.com https://nominatim.openstreetmap.org; "
            . "frame-src 'self' https://www.openstreetmap.org; "
            . "worker-src 'self'; "
            . "object-src 'none'; "
            . "base-uri 'self'; "
            . "form-action 'self'; "
            . "frame-ancestors 'self';";
    }
}
