<?php
namespace App\Core;

/** Libellé lisible d'un User-Agent (« Chrome sur Windows ») : assez pour reconnaître son appareil, sans dépendance. */
class UserAgent
{
    public static function describe(string $ua): string
    {
        if ($ua === '') return 'Appareil inconnu';
        $os = match (true) {
            (bool)preg_match('/iPhone|iPod/i', $ua)  => 'iPhone',
            (bool)preg_match('/iPad/i', $ua)         => 'iPad',
            (bool)preg_match('/Android/i', $ua)      => 'Android',
            (bool)preg_match('/Windows/i', $ua)      => 'Windows',
            (bool)preg_match('/Mac OS X|Macintosh/i', $ua) => 'macOS',
            (bool)preg_match('/CrOS/i', $ua)         => 'ChromeOS',
            (bool)preg_match('/Linux|X11/i', $ua)    => 'Linux',
            default                                  => null,
        };
        // Ordre important : Edge/Opera/Samsung/Firefox iOS contiennent aussi « Chrome » ou « Safari ».
        $browser = match (true) {
            (bool)preg_match('/Edg(e|A|iOS)?\//i', $ua) => 'Edge',
            (bool)preg_match('/OPR\/|Opera/i', $ua)     => 'Opera',
            (bool)preg_match('/SamsungBrowser/i', $ua)  => 'Samsung Internet',
            (bool)preg_match('/FxiOS|Firefox/i', $ua)   => 'Firefox',
            (bool)preg_match('/CriOS|Chrome\//i', $ua)  => 'Chrome',
            (bool)preg_match('/Safari\//i', $ua)        => 'Safari',
            default                                     => null,
        };
        $pwa = (bool)preg_match('/FamilyBoard/i', $ua) ? ' (application)' : '';
        if ($browser && $os) return "$browser sur $os$pwa";
        return ($browser ?? $os ?? 'Appareil inconnu') . $pwa;
    }
}
