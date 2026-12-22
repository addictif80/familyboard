<?php
namespace App\Core;

/**
 * Préférences de menu d'un utilisateur : favoris (ordonnés), sections repliées, modules récents.
 * Les slugs sont ceux de App\Core\ModuleRegistry. Toute lecture est tolérante : une base sans la migration,
 * ou une valeur corrompue, donne un menu sans favoris plutôt qu'une page cassée.
 */
final class NavPreferences
{
    public const MAX_FAVORITES = 12;
    public const MAX_RECENTS_SHOWN = 3;
    private const RECENTS_KEPT = 10;
    /** Blocs spéciaux du menu, repliables comme les sections. */
    public const EXTRA_SECTIONS = ['favoris', 'recents'];

    /**
     * Lu en base à chaque page (et non dans l'utilisateur mis en cache dans la session, qui ne se rafraîchit pas :
     * un favori ajouté depuis un autre appareil doit apparaître au chargement suivant).
     *
     * @return array{favorites: string[], collapsed: ?string[]} collapsed = null : rien d'enregistré encore.
     */
    public static function load(int $userId): array
    {
        try {
            $user = Database::fetch('SELECT nav_favorites, nav_collapsed FROM users WHERE id = ?', [$userId]) ?: [];
        } catch (\Throwable) {
            $user = [];
        }
        return self::fromRow($user);
    }

    /** @return array{favorites: string[], collapsed: ?string[]} */
    public static function fromRow(array $user): array
    {
        return [
            'favorites' => self::cleanFavorites(explode(',', (string)($user['nav_favorites'] ?? ''))),
            'collapsed' => ($user['nav_collapsed'] ?? null) === null
                ? null
                : self::cleanCollapsed(explode(',', (string)$user['nav_collapsed'])),
        ];
    }

    /** Slugs valides (entrée du registre ayant une page), sans doublon, dans l'ordre, au plus MAX_FAVORITES. */
    public static function cleanFavorites(array $slugs): array
    {
        $out = [];
        foreach ($slugs as $slug) {
            $slug = trim((string)$slug);
            $item = $slug !== '' ? ModuleRegistry::find($slug) : null;
            if ($item === null || !isset($item['route']) || in_array($slug, $out, true)) continue;
            $out[] = $slug;
            if (count($out) >= self::MAX_FAVORITES) break;
        }
        return $out;
    }

    public static function cleanCollapsed(array $keys): array
    {
        $valid = array_merge(array_keys(ModuleRegistry::SECTIONS), self::EXTRA_SECTIONS);
        return array_values(array_intersect($valid, array_map('trim', array_map('strval', $keys))));
    }

    public static function saveFavorites(int $userId, array $slugs): array
    {
        $clean = self::cleanFavorites($slugs);
        Database::execute('UPDATE users SET nav_favorites = ? WHERE id = ?', [$clean ? implode(',', $clean) : '', $userId]);
        return $clean;
    }

    public static function saveCollapsed(int $userId, array $keys): array
    {
        $clean = self::cleanCollapsed($keys);
        Database::execute('UPDATE users SET nav_collapsed = ? WHERE id = ?', [implode(',', $clean), $userId]);
        return $clean;
    }

    /** Note l'ouverture d'un module (dernier en date en premier dans recents()). */
    public static function touchRecent(int $userId, string $slug): void
    {
        $item = ModuleRegistry::find($slug);
        if ($item === null || !isset($item['route']) || $slug === 'dashboard') return;
        try {
            Database::execute(
                'INSERT INTO user_recent_modules (user_id, slug, last_opened_at) VALUES (?, ?, UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE last_opened_at = UTC_TIMESTAMP()',
                [$userId, $slug]
            );
            Database::execute(
                'DELETE FROM user_recent_modules WHERE user_id = ? AND slug NOT IN (
                     SELECT slug FROM (SELECT slug FROM user_recent_modules WHERE user_id = ? ORDER BY last_opened_at DESC LIMIT ' . self::RECENTS_KEPT . ') keep_rows
                 )',
                [$userId, $userId]
            );
        } catch (\Throwable) {
            // Fonction de confort : ne jamais empêcher l'affichage d'une page.
        }
    }

    /** @return string[] slugs, du plus récent au plus ancien */
    public static function recents(int $userId, int $limit = 8): array
    {
        try {
            $rows = Database::fetchAll(
                'SELECT slug FROM user_recent_modules WHERE user_id = ? ORDER BY last_opened_at DESC LIMIT ' . max(1, $limit),
                [$userId]
            );
        } catch (\Throwable) {
            return [];
        }
        return array_column($rows, 'slug');
    }
}
