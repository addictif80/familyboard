<?php
namespace App\Core;

/**
 * Signature des appels abmailserver → FamilyBoard (messages de scan). Le secret est partagé par
 * installation ; on signe un résumé canonique du message (jamais le corps entier) pour ne pas
 * relire des fichiers de plusieurs mégaoctets : toute modification d'un fichier, de son nom, de son
 * type, de l'expéditeur ou de la famille casse la signature.
 *
 * Chaîne signée (séparateur "\n") :
 *   timestamp, message-id, slug de famille, expéditeur (minuscules), expéditeur vérifié (0|1),
 *   puis pour chaque fichier, dans l'ordre : sha256 ":" mime ":" base64(nom)
 * Signature = HMAC-SHA256 hexadécimal de cette chaîne.
 */
class MailScanSignature
{
    public const MAX_SKEW_SECONDS = 300;

    /** @param array<int,array{sha256:string,mime:string,name:string}> $files */
    public static function canonical(int $timestamp, string $messageId, string $slug, string $sender, bool $senderVerified, array $files): string
    {
        $lines = [(string)$timestamp, $messageId, $slug, strtolower(trim($sender)), $senderVerified ? '1' : '0'];
        foreach ($files as $f) {
            $lines[] = strtolower($f['sha256']) . ':' . strtolower(trim($f['mime'])) . ':' . base64_encode($f['name']);
        }
        return implode("\n", $lines);
    }

    public static function sign(string $secret, int $timestamp, string $messageId, string $slug, string $sender, bool $senderVerified, array $files): string
    {
        return hash_hmac('sha256', self::canonical($timestamp, $messageId, $slug, $sender, $senderVerified, $files), $secret);
    }

    /** Horodatage dans la fenêtre autorisée (anti-rejeu, avec la déduplication par message-id). */
    public static function timestampIsFresh(int $timestamp, ?int $now = null): bool
    {
        return abs(($now ?? time()) - $timestamp) <= self::MAX_SKEW_SECONDS;
    }

    public static function verify(string $secret, string $signature, int $timestamp, string $messageId, string $slug, string $sender, bool $senderVerified, array $files, ?int $now = null): bool
    {
        if ($secret === '' || $signature === '' || !self::timestampIsFresh($timestamp, $now)) return false;
        return hash_equals(self::sign($secret, $timestamp, $messageId, $slug, $sender, $senderVerified, $files), strtolower($signature));
    }
}
