<?php
namespace App\Controllers;

use App\Core\Database;
use App\Core\Session;
use App\Models\MealPlan;
use App\Models\Recipe;
use App\Models\StockItem;
use App\Models\TaskList;

class MealController extends BaseController
{
    public function index(array $params): void
    {
        $this->requireAuth();
        $this->requireModule('meals');
        $user = Session::user();

        $start = $_GET['start'] ?? date('Y-m-d', strtotime('monday this week'));
        $days  = [];
        for ($i = 0; $i < 7; $i++) {
            $days[] = date('Y-m-d', strtotime($start . " +{$i} days"));
        }

        $recipes = Recipe::getByFamily($user['family_id']);
        $week    = MealPlan::getWeek($user['family_id'], $start);
        $prevWeek = date('Y-m-d', strtotime($start . ' -7 days'));
        $nextWeek = date('Y-m-d', strtotime($start . ' +7 days'));

        require BASE_PATH . '/templates/meals/index.php';
    }

    public function createRecipe(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $data = $this->jsonInput();
            if (empty($data['title']) || empty($data['ingredients'])) {
                return ['success' => false, 'error' => 'Titre et ingrédients requis.'];
            }
            $id = Recipe::create($user['family_id'], $user['id'], $data);
            return ['success' => true, 'recipe' => Recipe::getById($id)];
        });
    }

    public function updateRecipe(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user   = Session::user();
            $recipe = Recipe::getById((int)$params['id']);
            if (!$recipe || $recipe['family_id'] !== $user['family_id']) return ['success' => false];
            Recipe::update($recipe['id'], $this->jsonInput());
            return ['success' => true, 'recipe' => Recipe::getById($recipe['id'])];
        });
    }

    public function deleteRecipe(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user   = Session::user();
            $recipe = Recipe::getById((int)$params['id']);
            if (!$recipe || $recipe['family_id'] !== $user['family_id']) return ['success' => false];
            Recipe::delete($recipe['id']);
            return ['success' => true];
        });
    }

    public function setMeal(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $data = $this->jsonInput();
            $date = $data['date'] ?? '';
            $type = $data['meal_type'] ?? '';
            if (!$date || !isset(MealPlan::TYPES[$type])) {
                return ['success' => false, 'error' => 'Paramètres invalides.'];
            }
            $recipeId = !empty($data['recipe_id']) ? (int)$data['recipe_id'] : null;
            if ($recipeId) {
                $recipe = Recipe::getById($recipeId);
                if (!$recipe || $recipe['family_id'] !== $user['family_id']) return ['success' => false];
            }
            $customTitle = $recipeId ? null : trim($data['custom_title'] ?? '');
            $servings = !empty($data['servings']) ? max(1, (int)$data['servings']) : null;
            MealPlan::set($user['family_id'], $user['id'], $date, $type, $recipeId, $customTitle ?: null, $servings);
            return ['success' => true];
        });
    }

    public function clearMeal(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $data = $this->jsonInput();
            $date = $data['date'] ?? '';
            $type = $data['meal_type'] ?? '';
            if (!$date || !isset(MealPlan::TYPES[$type])) return ['success' => false];
            MealPlan::clear($user['family_id'], $date, $type);
            return ['success' => true];
        });
    }

    public function addIngredientsToShoppingList(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user   = Session::user();
            $recipe = Recipe::getById((int)$params['id']);
            if (!$recipe || $recipe['family_id'] !== $user['family_id']) return ['success' => false];

            $agg = [];
            self::accumulateRecipeIngredients($agg, $recipe, 1.0);
            self::subtractStock($agg, (int)$user['family_id']);
            $added = self::mergeIntoShoppingList($agg, (int)$user['family_id'], (int)$user['id']);
            return ['success' => true, 'added' => $added, 'list_id' => self::getOrCreateShoppingList($user['family_id'], $user['id'])];
        });
    }

    /** Ajoute les ingrédients de toutes les recettes planifiées sur une semaine : quantités
     *  mises à l'échelle selon les convives de chaque créneau (voir MealPlan::servings),
     *  additionnées entre recettes quand le nom+l'unité correspondent, diminuées de ce qui est
     *  déjà au frigo/congélateur (voir StockItem), puis fusionnées avec les articles déjà
     *  présents dans la liste de courses plutôt que de créer des doublons. */
    public function addWeekIngredientsToShoppingList(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $start = trim($this->jsonInput()['start'] ?? '');
            if (!$start || !\DateTime::createFromFormat('Y-m-d', $start)) {
                return ['success' => false, 'error' => 'Semaine invalide.'];
            }

            $agg = self::buildWeekIngredientAggregate((int)$user['family_id'], $start);
            if (!$agg) {
                return ['success' => false, 'error' => 'Aucune recette planifiée cette semaine.'];
            }
            self::subtractStock($agg, (int)$user['family_id']);
            if (!$agg) {
                return ['success' => false, 'error' => 'Tout est déjà dans le stock — rien à ajouter.'];
            }
            $added = self::mergeIntoShoppingList($agg, (int)$user['family_id'], (int)$user['id']);
            return ['success' => true, 'added' => $added, 'list_id' => self::getOrCreateShoppingList($user['family_id'], $user['id'])];
        });
    }

    /** Agrège les ingrédients de toutes les recettes planifiées sur [start, start+6j], mis à
     *  l'échelle selon les convives de chaque créneau — clé publique réutilisée par l'outil IA
     *  generate_weekly_menu/les tools (voir AiAssistant) pour prévisualiser sans toucher à la
     *  liste de courses. */
    public static function buildWeekIngredientAggregate(int $familyId, string $start): array
    {
        $week = MealPlan::getWeek($familyId, $start);
        $agg = [];
        foreach ($week as $meal) {
            if (empty($meal['recipe_id'])) continue;
            $recipe = Recipe::getById((int)$meal['recipe_id']);
            if (!$recipe || (int)$recipe['family_id'] !== $familyId) continue;
            $baseServings = max(1, (int)$recipe['servings']);
            $wantedServings = !empty($meal['servings']) ? max(1, (int)$meal['servings']) : $baseServings;
            self::accumulateRecipeIngredients($agg, $recipe, $wantedServings / $baseServings);
        }
        return $agg;
    }

    /** Ajoute les ingrédients d'UNE recette (mis à l'échelle par $scale) dans l'agrégat $agg
     *  passé par référence — regroupe par nom+unité normalisés quand une quantité est connue
     *  (additionne), sinon par ligne exacte (comportement historique, pas d'agrégation possible
     *  sans quantité/unité reconnue par Recipe::parseIngredientLine()). */
    private static function accumulateRecipeIngredients(array &$agg, array $recipe, float $scale): void
    {
        foreach (Recipe::getIngredients($recipe) as $ing) {
            $name = trim((string)$ing['name']);
            if ($name === '') continue;
            $nameKey = mb_strtolower($name);
            if ($ing['quantity'] !== null) {
                $unitKey = mb_strtolower((string)($ing['unit'] ?? ''));
                $key = 'q|' . $nameKey . '|' . $unitKey;
                if (!isset($agg[$key])) {
                    $agg[$key] = ['name' => $name, 'unit' => $ing['unit'], 'quantity' => 0.0, 'has_qty' => true];
                }
                $agg[$key]['quantity'] += $ing['quantity'] * $scale;
            } else {
                $key = 'r|' . $nameKey;
                $agg[$key] = $agg[$key] ?? ['name' => $name, 'unit' => null, 'quantity' => null, 'has_qty' => false];
            }
        }
    }

    /** Déduit du stock frigo/congélo (StockItem) ce qui est déjà disponible — correspondance
     *  par nom+unité normalisés uniquement (une correspondance de nom avec une unité différente
     *  n'est jamais soustraite : impossible de comparer sans risquer une quantité fausse).
     *  Retire de $agg (passé par référence) les ingrédients entièrement couverts par le stock. */
    private static function subtractStock(array &$agg, int $familyId): void
    {
        $stockByKey = [];
        foreach (StockItem::getByFamily($familyId) as $s) {
            $key = mb_strtolower(trim($s['name'])) . '|' . mb_strtolower((string)($s['unit'] ?? ''));
            $stockByKey[$key] = ($stockByKey[$key] ?? 0) + (float)$s['quantity'];
        }
        foreach ($agg as $key => $item) {
            if (!$item['has_qty']) continue;
            $stockKey = mb_strtolower(trim($item['name'])) . '|' . mb_strtolower((string)($item['unit'] ?? ''));
            if (!isset($stockByKey[$stockKey])) continue;
            $remaining = $item['quantity'] - $stockByKey[$stockKey];
            if ($remaining <= 0.01) {
                unset($agg[$key]);
            } else {
                $agg[$key]['quantity'] = $remaining;
            }
        }
    }

    /** Écrit l'agrégat dans la liste de courses familiale — voir
     *  TaskList::addOrMergeShoppingItem() pour la règle de fusion (additionne si même nom+unité,
     *  ne duplique jamais un nom déjà présent). Retourne le nombre d'ingrédients traités. */
    private static function mergeIntoShoppingList(array $agg, int $familyId, int $userId): int
    {
        $added = 0;
        foreach ($agg as $item) {
            $line = Recipe::formatIngredientLine($item['name'], $item['quantity'] ?? null, $item['unit'] ?? null);
            TaskList::addOrMergeShoppingItem($familyId, $userId, $line);
            $added++;
        }
        return $added;
    }

    private static function getOrCreateShoppingList(int $familyId, int $userId): int
    {
        $existing = Database::fetch(
            "SELECT id FROM task_lists WHERE family_id=? AND type='shopping' ORDER BY id LIMIT 1",
            [$familyId]
        );
        if ($existing) return (int)$existing['id'];
        return TaskList::create($familyId, $userId, 'Courses', 'shopping');
    }
}
