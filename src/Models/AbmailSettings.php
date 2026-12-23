<?php
namespace App\Models;

/**
 * Intégration abmailserver (messagerie par famille), réglée une seule fois par l'administrateur
 * système. Désactivée par défaut : tant que 'abmail_enabled' ≠ '1', l'endpoint de réception des
 * scans répond 404 et rien n'est provisionné.
 */
class AbmailSettings
{
    public static function enabled(): bool
    {
        return AppSetting::get('abmail_enabled', '0') === '1';
    }

    /** Secret HMAC partagé avec abmailserver (par installation). */
    public static function webhookSecret(): string
    {
        return (string)AppSetting::get('abmail_webhook_secret', '');
    }

    public static function domain(): string
    {
        return strtolower(trim((string)AppSetting::get('abmail_domain', '')));
    }
}
