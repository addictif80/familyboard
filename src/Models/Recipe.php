<?php
namespace App\Models;

use App\Core\Database;

class Recipe
{
    /** Unités reconnues par parseIngredientLine() — triées des plus longues aux plus courtes
     *  pour qu'une forme longue ("cuillère à soupe") ne soit jamais coupée par une forme courte
     *  ("c") qui la précéderait dans le texte. */
    private const UNITS = [
        'cuillères à soupe', 'cuillère à soupe', 'cuillères à café', 'cuillère à café',
        'c.à.s', 'c.à.c', 'c. à s.', 'c. à c.',
        'boîtes', 'boite', 'boites', 'boîte', 'sachets', 'sachet', 'bottes', 'botte',
        'gousses', 'gousse', 'tranches', 'tranche', 'pincées', 'pincée', 'pots', 'pot',
        'tasses', 'tasse', 'verres', 'verre', 'unités', 'unité', 'pièces', 'pièce',
        'kg', 'mg', 'g', 'l', 'cl', 'ml',
    ];

    public static function getByFamily(int $familyId): array
    {
        return Database::fetchAll('SELECT * FROM recipes WHERE family_id=? ORDER BY title', [$familyId]);
    }

    public static function getById(int $id): ?array
    {
        return Database::fetch('SELECT * FROM recipes WHERE id=?', [$id]);
    }

    public static function create(int $familyId, int $userId, array $data): int
    {
        $id = Database::insert(
            'INSERT INTO recipes (family_id, title, ingredients, instructions, servings, created_by, source_url, tags) VALUES (?,?,?,?,?,?,?,?)',
            [
                $familyId, $data['title'], $data['ingredients'], $data['instructions'] ?? null, (int)($data['servings'] ?? 4), $userId,
                $data['source_url'] ?? null, $data['tags'] ?? null,
            ]
        );
        self::saveStructuredIngredients($id, $data['ingredients']);
        return $id;
    }

    public static function update(int $id, array $data): void
    {
        Database::execute(
            'UPDATE recipes SET title=?, ingredients=?, instructions=?, servings=? WHERE id=?',
            [$data['title'], $data['ingredients'], $data['instructions'] ?? null, (int)($data['servings'] ?? 4), $id]
        );
        self::saveStructuredIngredients($id, $data['ingredients']);
    }

    public static function delete(int $id): void
    {
        Database::execute('DELETE FROM recipes WHERE id=?', [$id]);
    }

    /** One ingredient per line (texte brut, tel que saisi/affiché dans le formulaire). */
    public static function ingredientLines(array $recipe): array
    {
        $lines = preg_split('/\r\n|\r|\n/', (string)$recipe['ingredients']);
        return array_values(array_filter(array_map('trim', $lines)));
    }

    /** Ingrédients structurés {name, quantity, unit} de cette recette — depuis
     *  recipe_ingredients si déjà renseignée (recette créée/modifiée depuis cette fonctionnalité),
     *  sinon parsés à la volée depuis le texte libre existant (recette plus ancienne, jamais
     *  rouverte depuis) : aucune migration de données nécessaire, l'upgrade se fait silencieusement
     *  à la prochaine sauvegarde (voir save/update ci-dessus) ou dès cette première lecture. */
    public static function getIngredients(array $recipe): array
    {
        $rows = Database::fetchAll(
            'SELECT name, quantity, unit FROM recipe_ingredients WHERE recipe_id=? ORDER BY position',
            [$recipe['id']]
        );
        if ($rows) {
            foreach ($rows as &$r) { $r['quantity'] = $r['quantity'] !== null ? (float)$r['quantity'] : null; }
            unset($r);
            return $rows;
        }
        return array_map([self::class, 'parseIngredientLine'], self::ingredientLines($recipe));
    }

    /** Remplace les lignes structurées d'une recette à partir de son texte libre — appelé à
     *  chaque création/modification (voir create()/update()). Jamais exposé/édité directement :
     *  le formulaire reste une simple zone de texte, le parsing est entièrement silencieux. */
    public static function saveStructuredIngredients(int $recipeId, string $rawText): void
    {
        Database::execute('DELETE FROM recipe_ingredients WHERE recipe_id=?', [$recipeId]);
        $lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $rawText))));
        $position = 0;
        foreach ($lines as $line) {
            $parsed = self::parseIngredientLine($line);
            if ($parsed['name'] === '') continue;
            Database::execute(
                'INSERT INTO recipe_ingredients (recipe_id, name, quantity, unit, position) VALUES (?,?,?,?,?)',
                [$recipeId, $parsed['name'], $parsed['quantity'], $parsed['unit'], $position++]
            );
        }
    }

    /** Parse une ligne d'ingrédient en texte libre ("200g de farine", "2 oignons", "1/2 citron")
     *  en {name, quantity, unit} — heuristique volontairement tolérante : si rien n'est reconnu,
     *  quantity/unit restent null et name porte la ligne entière, ce qui retombe exactement sur
     *  le comportement historique (dédoublonnage par texte exact, pas d'agrégation). */
    public static function parseIngredientLine(string $line): array
    {
        $line = trim($line);
        if ($line === '') return ['name' => '', 'quantity' => null, 'unit' => null];

        $quantity = null;
        $rest = $line;
        if (preg_match('/^([0-9]+\s*\/\s*[0-9]+|[0-9]+(?:[.,][0-9]+)?)\s*(.*)$/u', $line, $m)) {
            $qtyRaw = str_replace(',', '.', $m[1]);
            if (str_contains($qtyRaw, '/')) {
                [$num, $den] = array_map('trim', explode('/', $qtyRaw));
                $quantity = ((float)$den !== 0.0) ? (float)$num / (float)$den : null;
            } else {
                $quantity = (float)$qtyRaw;
            }
            $rest = trim($m[2]);
        }

        $unit = null;
        foreach (self::UNITS as $u) {
            $pattern = '/^' . preg_quote($u, '/') . 's?\.?(?=\s|$)/ui';
            if (preg_match($pattern, $rest, $um)) {
                $unit = $u;
                $rest = trim(mb_substr($rest, mb_strlen($um[0])));
                break;
            }
        }
        // Mot de liaison après l'unité ("de farine", "d'oignons").
        $rest = preg_replace('/^(?:de |d\')/ui', '', trim($rest));
        $rest = trim($rest);

        return ['name' => $rest !== '' ? $rest : $line, 'quantity' => $quantity, 'unit' => $unit];
    }

    /** Reconstruit une ligne de texte lisible depuis une quantité/unité/nom — utilisé pour
     *  écrire des lignes "ingredients" cohérentes quand elles viennent de données déjà
     *  structurées (import IA, génération de recette) plutôt que d'une saisie manuelle. */
    public static function formatIngredientLine(string $name, ?float $quantity, ?string $unit): string
    {
        if ($quantity === null) return $name;
        $qtyStr = (abs($quantity - round($quantity)) < 0.01)
            ? (string)(int)round($quantity)
            : rtrim(rtrim(sprintf('%.2f', $quantity), '0'), '.');
        return trim(implode(' ', array_filter([$qtyStr, $unit, $name], fn($p) => $p !== null && $p !== '')));
    }
}
