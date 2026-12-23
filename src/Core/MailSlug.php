<?php
namespace App\Core;

/**
 * Slug de la messagerie d'une famille. Contraintes d'abmailserver : 3 à 32 caractères, a-z 0-9 et
 * tirets, ni début ni fin par un tiret. Les adresses sont famille-<slug>@domaine (courrier) et
 * scan-<slug>-<suffixe aléatoire>@domaine (scan) : le suffixe est choisi par abmailserver.
 */
class MailSlug
{
    public const MAX_LENGTH = 32;

    /** "Famille Dupont-Léger" → "dupont-leger" (le mot « famille » initial est déjà dans l'adresse). */
    public static function fromName(string $name): string
    {
        $s = trim($name);
        if (function_exists('iconv')) {
            $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
            if ($t !== false && $t !== '') $s = $t;
        }
        $s = trim(strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $s)), '-');
        $stripped = trim(preg_replace('/^(la-|les-)?familles?(-|$)/', '', $s), '-');
        if (strlen($stripped) >= 3) $s = $stripped;
        $s = trim(substr($s, 0, 30), '-');
        return strlen($s) >= 3 ? $s : 'famille';
    }

    /** Variante numérotée en cas de conflit : dupont, dupont-2, dupont-3… (reste ≤ 32 caractères). */
    public static function withNumber(string $base, int $n): string
    {
        if ($n <= 1) return $base;
        $tail = '-' . $n;
        return rtrim(substr($base, 0, self::MAX_LENGTH - strlen($tail)), '-') . $tail;
    }

    public static function isValid(string $slug): bool
    {
        return (bool)preg_match('/^[a-z0-9](?:[a-z0-9-]{1,30})[a-z0-9]$/', $slug);
    }
}
