<?php
namespace App\Core;

/** Slug de la messagerie d'une famille et suffixe aléatoire de son adresse de scan. */
class MailSlug
{
    /** "Famille Dupont-Léger" → "famille-dupont-leger" (ASCII, 3 à 30 caractères). */
    public static function fromName(string $name): string
    {
        $s = trim($name);
        if (function_exists('iconv')) {
            $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
            if ($t !== false && $t !== '') $s = $t;
        }
        $s = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $s));
        $s = trim(substr(trim($s, '-'), 0, 30), '-');
        return strlen($s) >= 3 ? $s : 'famille';
    }

    /** Suffixe de 4 caractères sans ambiguïté visuelle (ni 0/o ni 1/l/i). */
    public static function randomSuffix(int $length = 4): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $out = '';
        for ($i = 0; $i < $length; $i++) $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        return $out;
    }

    /** Partie locale de l'adresse de scan : scan-<slug>-<suffixe>. */
    public static function scanLocalPart(string $slug, string $suffix): string
    {
        return 'scan-' . $slug . '-' . $suffix;
    }
}
