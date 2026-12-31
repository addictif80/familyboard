<?php
namespace App\Models;

use App\Core\Database;

/**
 * Pack thématique (liste de modules, prix mensuel, produit Stripe). Géré par l'admin système ; un pack inactif n'est jamais proposé.
 * Un pack ne peut contenir que des modules existants (Family::MODULES) : une valeur inconnue est écartée à l'enregistrement.
 */
class Pack
{
    public static function getAll(bool $activeOnly = false): array
    {
        return Database::fetchAll('SELECT * FROM packs' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY sort_order, id');
    }

    public static function findById(int $id): ?array
    {
        return Database::fetch('SELECT * FROM packs WHERE id = ?', [$id]);
    }

    /** @return list<string> modules du pack (clés connues uniquement, sans doublon) */
    public static function modulesOf(array $pack): array
    {
        $known = array_keys(Family::MODULES);
        $list = array_filter(array_map('trim', explode(',', (string)($pack['modules'] ?? ''))));
        return array_values(array_unique(array_intersect($list, $known)));
    }

    /** Ne garde que des modules connus, dans l'ordre reçu. @param list<string> $slugs */
    public static function sanitizeModules(array $slugs): string
    {
        return implode(',', array_values(array_unique(array_intersect(array_map('strval', $slugs), array_keys(Family::MODULES)))));
    }

    public static function save(array $d): int
    {
        $fields = [$d['code'], $d['name'], $d['description'] ?? null, $d['modules'], (int)$d['price_monthly_cents'], (int)($d['sort_order'] ?? 0), (int)($d['active'] ?? 0)];
        if (!empty($d['id'])) {
            Database::execute('UPDATE packs SET code=?, name=?, description=?, modules=?, price_monthly_cents=?, sort_order=?, active=? WHERE id=?', [...$fields, (int)$d['id']]);
            return (int)$d['id'];
        }
        return Database::insert('INSERT INTO packs (code, name, description, modules, price_monthly_cents, sort_order, active) VALUES (?,?,?,?,?,?,?)', $fields);
    }

    public static function setStripeIds(int $id, ?string $productId, ?string $priceId): void
    {
        Database::execute('UPDATE packs SET stripe_product_id=?, stripe_price_id_monthly=? WHERE id=?', [$productId, $priceId, $id]);
    }

    public static function deactivate(int $id): void
    {
        Database::execute('UPDATE packs SET active = 0 WHERE id = ?', [$id]);
    }

    /** Un pack n'est vendable que s'il est actif, a au moins un module, un prix et un prix Stripe. */
    public static function isSellable(array $pack): bool
    {
        return (int)$pack['active'] === 1 && self::modulesOf($pack) !== [] && (int)$pack['price_monthly_cents'] > 0 && !empty($pack['stripe_price_id_monthly']);
    }
}
