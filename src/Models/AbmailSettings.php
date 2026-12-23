<?php
namespace App\Models;

/**
 * Intégration abmailserver (messagerie par famille), réglée une seule fois par l'administrateur
 * système (panneau /admin). Désactivée par défaut : tant que 'abmail_enabled' ≠ '1', l'endpoint de
 * réception des scans répond 404, aucune boîte n'est créée et le menu « Messagerie » est caché.
 */
class AbmailSettings
{
    public static function enabled(): bool
    {
        return AppSetting::get('abmail_enabled', '0') === '1';
    }

    /** URL publique d'abmailserver, sans « / » final (ex. https://mail.exemple.fr). */
    public static function baseUrl(): string
    {
        return rtrim(trim((string)AppSetting::get('abmail_url', '')), '/');
    }

    /** Jeton d'API « abm_… » (droits familyboard:read et familyboard:write). */
    public static function apiToken(): string
    {
        return trim((string)AppSetting::get('abmail_api_token', ''));
    }

    /** Secret partagé : signature des scans reçus ET jetons de connexion unique (généré dans la console abmailserver). */
    public static function webhookSecret(): string
    {
        return (string)AppSetting::get('abmail_webhook_secret', '');
    }

    /** Prêt à servir : activé, URL en HTTPS, jeton et secret renseignés. */
    public static function configured(): bool
    {
        return self::enabled() && str_starts_with(self::baseUrl(), 'https://') && self::apiToken() !== '' && self::webhookSecret() !== '';
    }

    public static function save(bool $enabled, string $url, ?string $apiToken, ?string $secret): void
    {
        AppSetting::set('abmail_enabled', $enabled ? '1' : '0');
        AppSetting::set('abmail_url', rtrim(trim($url), '/'));
        // null = « champ non rouvert » : on conserve la valeur existante.
        if ($apiToken !== null) AppSetting::set('abmail_api_token', trim($apiToken));
        if ($secret !== null) AppSetting::set('abmail_webhook_secret', trim($secret));
    }
}
