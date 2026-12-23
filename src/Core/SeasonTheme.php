<?php
namespace App\Core;

/**
 * Thèmes de saison (grands événements) : l'administrateur système en active un pour TOUS les
 * visiteurs — application, pages d'authentification, landing, maintenance, kiosque, etc. (hors /admin,
 * qui garde son design sobre). Un thème = une palette (public/css/seasons.css, clair + sombre), une
 * décoration animée globale (public/js/seasons.js) et un emoji de logo.
 *
 * L'état est un fichier (storage/season-theme.json), comme MaintenanceMode : lisible avant toute
 * requête SQL, donc aussi sur la page de maintenance ou pendant une migration, et rétablissable à la
 * main (rm storage/season-theme.json). Aucun choix côté utilisateur : le thème est imposé.
 */
class SeasonTheme
{
    /**
     * clé => [libellé, emoji de logo, description, couleurs d'aperçu [fond, principal, accent]].
     * Les clés sont reprises telles quelles dans seasons.css / seasons.js.
     */
    public const THEMES = [
        'newyear'   => ['Nouvel an',     '🎆', 'Feux d\'artifice, confettis et or sur nuit profonde.',    ['#16142B', '#C9A227', '#E8E3FF']],
        'valentine' => ['Saint-Valentin', '💝', 'Cœurs flottants et tons rose et rouge.',                  ['#FFF1F4', '#D6336C', '#FF8FA8']],
        'easter'    => ['Pâques',        '🐣', 'Œufs, fleurs et pastels de printemps.',                    ['#F6FBEF', '#6BAA4E', '#F5C84C']],
        'halloween' => ['Halloween',     '🎃', 'Citrouilles, chauves-souris et orange sur nuit violette.', ['#1E1530', '#F77F00', '#8E5BD6']],
        'christmas' => ['Noël',          '🎄', 'Neige qui tombe, sapin, rouge et vert profonds.',          ['#F4F8F5', '#B3202A', '#2E7D4F']],
    ];

    private static function file(): string
    {
        return BASE_PATH . '/storage/season-theme.json';
    }

    private static ?array $cache = null;

    /** État courant (theme, by, since) ou null si aucun thème de saison n'est actif. */
    public static function state(): ?array
    {
        if (self::$cache !== null) return self::$cache ?: null;
        $f = self::file();
        $s = is_file($f) ? json_decode((string)@file_get_contents($f), true) : null;
        if (!is_array($s) || !isset(self::THEMES[$s['theme'] ?? ''])) {
            self::$cache = [];
            return null;
        }
        self::$cache = $s;
        return $s;
    }

    /** Clé du thème actif, ou null. */
    public static function current(): ?string
    {
        return self::state()['theme'] ?? null;
    }

    /** Active un thème (clé de THEMES) ou, avec null, revient au design habituel. */
    public static function set(?string $theme, string $by): void
    {
        self::$cache = null;
        if ($theme === null) {
            @unlink(self::file());
            return;
        }
        if (!isset(self::THEMES[$theme])) throw new \InvalidArgumentException('Thème inconnu : ' . $theme);
        $state = ['theme' => $theme, 'by' => $by, 'since' => gmdate('Y-m-d H:i:s')];
        if (@file_put_contents(self::file(), json_encode($state), LOCK_EX) === false) {
            throw new \RuntimeException("Impossible d'écrire storage/season-theme.json (droits du dossier storage/).");
        }
    }

    /** Attribut à poser sur <html> : ` data-season="halloween"` (ou chaîne vide). */
    public static function htmlAttr(): string
    {
        $t = self::current();
        return $t ? ' data-season="' . $t . '"' : '';
    }

    /**
     * Balises <head> : feuille de style des thèmes (chargée seulement si un thème est actif) et
     * script de décoration (differé). $prefix permet d'ajuster le chemin des assets si besoin.
     */
    public static function headTags(): string
    {
        if (self::current() === null) return '';
        $v = defined('APP_VERSION') ? APP_VERSION : '1';
        return '<link rel="stylesheet" href="' . ASSETS_URL . '/css/seasons.css?v=' . $v . '">' . "\n"
             . '    <script src="' . ASSETS_URL . '/js/seasons.js?v=' . $v . '" defer></script>';
    }

    /** Emoji du logo : celui du thème actif, sinon celui par défaut passé par la page. */
    public static function logo(string $default = '🏠'): string
    {
        $t = self::current();
        return $t ? self::THEMES[$t][1] : $default;
    }
}
