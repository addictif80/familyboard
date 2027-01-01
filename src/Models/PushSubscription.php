<?php
namespace App\Models;

use App\Core\Database;

class PushSubscription
{
    /** Formats Web Push acceptés ; « aes128gcm » (RFC 8291) est le standard, « aesgcm » l'ancien brouillon. */
    public const ENCODINGS = ['aes128gcm', 'aesgcm'];

    public static function save(int $userId, string $endpoint, string $p256dh, string $authKey, ?string $userAgent = null, ?string $contentEncoding = null): void
    {
        $contentEncoding = in_array($contentEncoding, self::ENCODINGS, true) ? $contentEncoding : null;
        Database::execute(
            'INSERT INTO push_subscriptions (user_id, endpoint, p256dh, auth_key, user_agent, content_encoding) VALUES (?,?,?,?,?,?)
             ON DUPLICATE KEY UPDATE p256dh=VALUES(p256dh), auth_key=VALUES(auth_key), user_agent=VALUES(user_agent), content_encoding=VALUES(content_encoding)',
            [$userId, $endpoint, $p256dh, $authKey, $userAgent !== null ? mb_substr($userAgent, 0, 255) : null, $contentEncoding]
        );
    }

    public static function getByUser(int $userId): array
    {
        return Database::fetchAll('SELECT * FROM push_subscriptions WHERE user_id=?', [$userId]);
    }

    public static function deleteByEndpoint(string $endpoint): void
    {
        Database::execute('DELETE FROM push_subscriptions WHERE endpoint=?', [$endpoint]);
    }

    public static function deleteForUser(int $userId, string $endpoint): void
    {
        Database::execute('DELETE FROM push_subscriptions WHERE user_id=? AND endpoint=?', [$userId, $endpoint]);
    }
}
