<?php
namespace App\Core;

/**
 * Content-Security-Policy de l'application.
 *
 * - script-src : 'self' + un nonce aléatoire par requête. Un <script> injecté (XSS) n'a pas le nonce et ne s'exécute pas ; les scripts en ligne légitimes des gabarits portent
 *   `nonce="<?= \App\Core\Csp::nonce() ?>"`. Plus de 'unsafe-inline' pour les blocs <script>.
 * - script-src-attr : 'unsafe-inline' reste autorisé pour les gestionnaires en ligne (onclick="…", ~870 dans les gabarits et le JS). C'est le reliquat connu : une balise
 *   injectée avec un attribut onerror/onclick s'exécuterait encore. Le retirer demande de réécrire chaque gestionnaire en écouteur (voir docs/CSP.md).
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
            . "script-src-attr 'unsafe-inline'; "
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
