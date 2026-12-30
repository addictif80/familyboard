<?php
namespace App\Models;

use App\Core\Crypto;
use App\Core\Database;

class AppSetting
{
    /**
     * Réglages dont la valeur est un SECRET (jeton, mot de passe, clé d'API, clé privée) : stockés chiffrés (App\Core\Crypto,
     * « v1:… ») et déchiffrés de façon transparente par get() / set(), donc sans changement pour les appelants. Une copie de la base
     * (sauvegarde, dump, export) ne suffit plus à les lire : il faut aussi la clé applicative, qui n'est jamais dans la base.
     *
     * Absents de cette liste, volontairement : les clés publiques (stripe_publishable_key, vapid_public_key), et les mots de passe
     * LDAP / Synology / Nextcloud, que StorageSettings chiffre déjà lui-même.
     */
    public const SECRET_KEYS = [
        'stripe_secret_key', 'stripe_webhook_secret', 'vaultwarden_admin_token', 'tavily_api_key', 'meteofrance_api_key',
        'onemin_api_key', 'vapid_private_key', 'smtp_password', 'abmail_webhook_secret', 'abmail_api_token',
    ];

    /** @var list<string> clés supplémentaires déclarées à l'exécution (tests) */
    private static array $extraSecretKeys = [];

    public static function registerSecretKey(string $key): void
    {
        self::$extraSecretKeys[] = $key;
    }

    public static function isSecret(string $key): bool
    {
        return in_array($key, self::SECRET_KEYS, true) || in_array($key, self::$extraSecretKeys, true);
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $row = Database::fetch('SELECT `value` FROM app_settings WHERE `key`=?', [$key]);
        if (!$row) return $default;
        $value = $row['value'];
        if ($value === null || $value === '' || !self::isSecret($key)) return $value;

        if (str_starts_with($value, 'v1:')) {
            $plain = Crypto::decrypt($value);
            if ($plain === null) {
                // Mauvaise clé (clé perdue, serveur restauré sans elle) ou valeur corrompue : jamais renvoyer la valeur chiffrée comme si
                // c'était le secret (elle partirait telle quelle vers un service externe).
                error_log("[AppSetting] le secret « $key » est illisible avec la clé de chiffrement actuelle : la ressaisir dans /admin");
                return $default;
            }
            return $plain;
        }

        // Valeur en clair héritée d'avant le chiffrement : renvoyée telle quelle et chiffrée au passage.
        try { self::set($key, $value); } catch (\Throwable $e) { error_log('[AppSetting] chiffrement de « ' . $key . ' » impossible : ' . $e->getMessage()); }
        return $value;
    }

    public static function set(string $key, string $value): void
    {
        if ($value !== '' && self::isSecret($key) && !str_starts_with($value, 'v1:')) {
            if (Crypto::keyIsPersistent()) {
                $value = Crypto::encrypt($value);
            } else {
                error_log("[AppSetting] clé de chiffrement non persistante : le secret « $key » est enregistré EN CLAIR. Définir APP_ENCRYPTION_KEY ou rendre storage/ accessible en écriture.");
            }
        }
        Database::execute(
            'INSERT INTO app_settings (`key`, `value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)',
            [$key, $value]
        );
    }

    /**
     * Réglages secrets encore en clair en base (nombre et noms, jamais les valeurs).
     * @return list<string>
     */
    public static function plaintextSecrets(): array
    {
        $keys = array_merge(self::SECRET_KEYS, self::$extraSecretKeys);
        $in = implode(',', array_fill(0, count($keys), '?'));
        $rows = Database::fetchAll("SELECT `key` FROM app_settings WHERE `key` IN ($in) AND `value` IS NOT NULL AND `value` <> '' AND `value` NOT LIKE 'v1:%'", $keys);
        return array_column($rows, 'key');
    }

    /** Chiffre tous les secrets encore en clair ; renvoie les clés traitées. */
    public static function encryptPlaintextSecrets(): array
    {
        $done = [];
        foreach (self::plaintextSecrets() as $key) {
            $row = Database::fetch('SELECT `value` FROM app_settings WHERE `key`=?', [$key]);
            if (!$row || $row['value'] === '' || str_starts_with((string)$row['value'], 'v1:')) continue;
            self::set($key, (string)$row['value']);
            $done[] = $key;
        }
        return $done;
    }
}
