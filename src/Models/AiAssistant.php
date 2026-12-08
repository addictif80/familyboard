<?php
namespace App\Models;

use App\Core\AiProvider;
use App\Core\Database;
use App\Core\TavilySearch;

/**
 * Orchestration de l'assistant IA : définit le jeu d'outils whitelistés (jamais un accès libre
 * à la base — voir la discussion produit : un modèle local peut halluciner, donc pas d'actions
 * destructrices en v1, uniquement de la création sur tâches/calendrier/courses) et exécute les
 * appels d'outils renvoyés par Ollama après validation stricte des arguments.
 */
class AiAssistant
{
    public const TOOLS = [
        [
            'type' => 'function',
            'function' => [
                'name' => 'add_task',
                'description' => "Ajoute une tâche à la liste de tâches de la famille.",
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'title' => ['type' => 'string', 'description' => 'Intitulé court de la tâche.'],
                        'due_date' => ['type' => 'string', 'description' => "Date d'échéance au format AAAA-MM-JJ, si mentionnée. Sinon, ne pas inclure ce champ."],
                        'priority' => ['type' => 'string', 'enum' => ['low', 'medium', 'high'], 'description' => 'Priorité, si mentionnée.'],
                    ],
                    'required' => ['title'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'add_shopping_item',
                'description' => "Ajoute un article à la liste de courses de la famille. Si un article du même nom y figure déjà avec une quantité compatible, les quantités sont additionnées plutôt que de créer un doublon.",
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'title' => ['type' => 'string', 'description' => "Article à acheter, avec quantité et unité si connues (ex. \"6 œufs\", \"500 g de farine\")."],
                    ],
                    'required' => ['title'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'remove_shopping_item',
                'description' => "Retire un article de la liste de courses de la famille.",
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => 'string', 'description' => "Nom (ou partie du nom) de l'article à retirer."],
                    ],
                    'required' => ['name'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'check_shopping_item',
                'description' => "Marque un article de la liste de courses comme acheté (coché).",
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => 'string', 'description' => "Nom (ou partie du nom) de l'article déjà acheté."],
                    ],
                    'required' => ['name'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'add_calendar_event',
                'description' => "Ajoute un événement au calendrier familial.",
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'title' => ['type' => 'string', 'description' => "Titre de l'événement."],
                        'start_datetime' => ['type' => 'string', 'description' => "Date et heure de début au format AAAA-MM-JJ HH:MM."],
                        'end_datetime' => ['type' => 'string', 'description' => "Date et heure de fin au format AAAA-MM-JJ HH:MM, si mentionnée. Sinon, une heure après le début."],
                        'description' => ['type' => 'string', 'description' => "Détails supplémentaires, si mentionnés."],
                    ],
                    'required' => ['title', 'start_datetime'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'generate_weekly_menu',
                'description' => "Planifie plusieurs repas de la semaine en une seule fois, en choisissant parmi les recettes déjà enregistrées de la famille (fournies dans le contexte) ou en texte libre si rien ne convient. Ne répète jamais une même recette plus d'une fois sur la période planifiée, sauf si l'utilisateur le demande explicitement — s'il n'y a pas assez de recettes enregistrées variées, complète en texte libre plutôt que de répéter. N'écrase un créneau déjà prévu que si on te le demande explicitement.",
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'assignments' => [
                            'type' => 'array',
                            'description' => 'Un élément par créneau à planifier.',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'date' => ['type' => 'string', 'description' => 'AAAA-MM-JJ'],
                                    'meal_type' => ['type' => 'string', 'enum' => ['breakfast', 'lunch', 'dinner', 'snack']],
                                    'recipe_id' => ['type' => 'integer', 'description' => "Id d'une recette existante (voir contexte). Omettre si custom_title est utilisé."],
                                    'custom_title' => ['type' => 'string', 'description' => "Texte libre si aucune recette existante ne convient."],
                                    'servings' => ['type' => 'integer', 'description' => 'Nombre de convives pour ce repas, si différent des portions de base de la recette.'],
                                ],
                                'required' => ['date', 'meal_type'],
                            ],
                        ],
                    ],
                    'required' => ['assignments'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'create_recipe',
                'description' => "Enregistre une nouvelle recette dans le carnet de la famille (par exemple une recette que tu viens d'inventer ou de décrire à la demande de l'utilisateur).",
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'title' => ['type' => 'string'],
                        'servings' => ['type' => 'integer', 'description' => 'Nombre de portions de base. Par défaut 4.'],
                        'ingredients' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'name' => ['type' => 'string'],
                                    'quantity' => ['type' => 'number', 'description' => 'Omettre si non quantifiable (ex. "sel").'],
                                    'unit' => ['type' => 'string', 'description' => 'g, kg, ml, cl, l, cuillère à soupe, pièce... Omettre si non pertinent.'],
                                ],
                                'required' => ['name'],
                            ],
                        ],
                        'instructions' => ['type' => 'string'],
                    ],
                    'required' => ['title', 'ingredients'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'search_web_recipes',
                'description' => "Cherche des recettes sur le web et renvoie une liste de pages candidates (titre + lien). N'importe rien automatiquement — utilise import_recipe_from_url ensuite avec le lien choisi par l'utilisateur.",
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => ['type' => 'string', 'description' => 'Ce que cherche la famille, ex. "recette tarte aux poireaux rapide".'],
                    ],
                    'required' => ['query'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'import_recipe_from_url',
                'description' => "Importe une recette depuis une page web précise (typiquement un lien renvoyé par search_web_recipes) : lit la page et enregistre une nouvelle recette structurée dans le carnet de la famille.",
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'url' => ['type' => 'string', 'description' => 'Adresse de la page de recette.'],
                    ],
                    'required' => ['url'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'add_to_stock',
                'description' => "Ajoute un produit au stock du frigo ou du congélateur de la famille (ex. après des courses). Fusionne avec un produit déjà en stock du même nom.",
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => 'string'],
                        'quantity' => ['type' => 'integer', 'description' => 'Par défaut 1.'],
                        'unit' => ['type' => 'string', 'description' => 'Optionnel (kg, L, boîte...).'],
                        'location' => ['type' => 'string', 'enum' => ['fridge', 'freezer'], 'description' => 'Par défaut "fridge".'],
                        'expiry_date' => ['type' => 'string', 'description' => "Date de péremption AAAA-MM-JJ, si connue."],
                    ],
                    'required' => ['name'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'consume_stock_item',
                'description' => "Retire ou diminue un produit du stock du frigo/congélateur (ex. \"j'ai utilisé les tomates\", \"il reste 2 yaourts\").",
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => 'string', 'description' => 'Nom (ou partie du nom) du produit.'],
                        'quantity' => ['type' => 'integer', 'description' => "Quantité consommée. Omettre si tout est utilisé/terminé."],
                    ],
                    'required' => ['name'],
                ],
            ],
        ],
    ];

    /** Résumé en lecture seule du contexte familial, injecté dans le prompt système pour que
     *  l'assistant puisse répondre à des questions ("qu'est-ce qu'on a prévu ce soir ?") sans
     *  jamais recevoir un accès direct à la base — uniquement ce texte, volontairement compact
     *  (un modèle local a un contexte réduit, pas la peine de le noyer sous du détail). */
    public static function buildContextSummary(int $familyId): string
    {
        $tz = new \DateTimeZone(Family::getTimezone($familyId));
        $now = new \DateTime('now', $tz);
        $in14days = (clone $now)->modify('+14 days');

        $lines = ['Date et heure actuelles : ' . $now->format('l d/m/Y H:i')];

        $events = Database::fetchAll(
            'SELECT title, start_datetime FROM events WHERE family_id=? AND start_datetime BETWEEN ? AND ? ORDER BY start_datetime LIMIT 15',
            [$familyId, $now->format('Y-m-d H:i:s'), $in14days->format('Y-m-d H:i:s')]
        );
        if ($events) {
            $lines[] = "Événements des 14 prochains jours :";
            foreach ($events as $e) {
                $lines[] = '- ' . (new \DateTime($e['start_datetime']))->format('d/m H:i') . ' : ' . $e['title'];
            }
        }

        $tasks = Database::fetchAll(
            "SELECT t.title, t.due_date FROM tasks t JOIN task_lists tl ON tl.id=t.list_id
             WHERE tl.family_id=? AND tl.type='tasks' AND t.is_completed=0 ORDER BY t.due_date IS NULL, t.due_date LIMIT 15",
            [$familyId]
        );
        if ($tasks) {
            $lines[] = "Tâches en cours :";
            foreach ($tasks as $t) {
                $lines[] = '- ' . $t['title'] . ($t['due_date'] ? ' (pour le ' . (new \DateTime($t['due_date']))->format('d/m') . ')' : '');
            }
        }

        $shopping = Database::fetchAll(
            "SELECT t.title FROM tasks t JOIN task_lists tl ON tl.id=t.list_id
             WHERE tl.family_id=? AND tl.type='shopping' AND t.is_completed=0 ORDER BY t.created_at LIMIT 25",
            [$familyId]
        );
        if ($shopping) {
            $lines[] = "Liste de courses actuelle : " . implode(', ', array_column($shopping, 'title'));
        }

        $recipes = Recipe::getByFamily($familyId);
        if ($recipes) {
            $lines[] = "Recettes déjà enregistrées (id : titre, portions de base) :";
            foreach (array_slice($recipes, 0, 30) as $r) {
                $lines[] = '- ' . $r['id'] . ' : ' . $r['title'] . ' (' . (int)$r['servings'] . ' portions)';
            }
        }

        $weekStart = date('Y-m-d', strtotime('monday this week'));
        $week = MealPlan::getWeek($familyId, $weekStart);
        $planned = array_filter($week, fn($m) => !empty($m['recipe_title']) || !empty($m['custom_title']));
        if ($planned) {
            $lines[] = "Repas déjà planifiés cette semaine :";
            foreach ($planned as $key => $m) {
                [$date, $type] = explode('_', $key, 2);
                $lines[] = '- ' . $date . ' (' . $type . ') : ' . ($m['recipe_title'] ?? $m['custom_title']);
            }
        }

        $stock = StockItem::getByFamily($familyId);
        if ($stock) {
            $lines[] = "Stock frigo/congélo actuel : " . implode(', ', array_map(
                fn($s) => $s['quantity'] . ' ' . ($s['unit'] ?? '') . ' ' . $s['name'], array_slice($stock, 0, 30)
            ));
        }

        return implode("\n", $lines);
    }

    /**
     * Exécute un appel d'outil après validation stricte des arguments — retourne
     * ['ok'=>bool, 'summary'=>string] où summary est le texte de confirmation déterministe
     * renvoyé à l'utilisateur (jamais généré par le modèle lui-même, pour ne jamais afficher une
     * confirmation qui ne correspond pas à ce qui a réellement été créé en base).
     */
    public static function executeTool(string $name, array $args, int $familyId, int $userId): array
    {
        return match ($name) {
            'add_task' => self::doAddTask($args, $familyId, $userId),
            'add_shopping_item' => self::doAddShoppingItem($args, $familyId, $userId),
            'remove_shopping_item' => self::doRemoveShoppingItem($args, $familyId, $userId),
            'check_shopping_item' => self::doCheckShoppingItem($args, $familyId, $userId),
            'add_calendar_event' => self::doAddCalendarEvent($args, $familyId, $userId),
            'generate_weekly_menu' => self::doGenerateWeeklyMenu($args, $familyId, $userId),
            'create_recipe' => self::doCreateRecipe($args, $familyId, $userId),
            'search_web_recipes' => self::doSearchWebRecipes($args, $familyId, $userId),
            'import_recipe_from_url' => self::doImportRecipeFromUrl($args, $familyId, $userId),
            'add_to_stock' => self::doAddToStock($args, $familyId, $userId),
            'consume_stock_item' => self::doConsumeStockItem($args, $familyId, $userId),
            default => ['ok' => false, 'summary' => "Action inconnue : $name."],
        };
    }

    private static function doAddTask(array $args, int $familyId, int $userId): array
    {
        $title = trim((string)($args['title'] ?? ''));
        if ($title === '') return ['ok' => false, 'summary' => "Titre de tâche manquant."];
        $dueDate = $args['due_date'] ?? null;
        $dueDate = (is_string($dueDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)) ? $dueDate : null;
        $priority = in_array($args['priority'] ?? '', ['low', 'medium', 'high'], true) ? $args['priority'] : 'medium';

        $listId = TaskList::findOrCreateDefaultList($familyId, $userId, 'tasks');
        $taskId = TaskList::createTask($listId, $userId, ['title' => $title, 'due_date' => $dueDate, 'priority' => $priority]);
        AiAssistantAction::log($familyId, $userId, 'add_task', "Tâche ajoutée : « $title »" . ($dueDate ? ' (pour le ' . (new \DateTime($dueDate))->format('d/m/Y') . ')' : ''), 'tasks', $taskId);
        return ['ok' => true, 'summary' => "✅ Tâche ajoutée : « $title »" . ($dueDate ? ' pour le ' . (new \DateTime($dueDate))->format('d/m/Y') : '') . '.'];
    }

    private static function doAddShoppingItem(array $args, int $familyId, int $userId): array
    {
        $title = trim((string)($args['title'] ?? ''));
        if ($title === '') return ['ok' => false, 'summary' => "Nom d'article manquant."];

        $result = TaskList::addOrMergeShoppingItem($familyId, $userId, $title);
        AiAssistantAction::log($familyId, $userId, 'add_shopping_item', "Article ajouté à la liste de courses : « {$result['title']} »", 'tasks', $result['task_id']);
        return ['ok' => true, 'summary' => $result['merged']
            ? "🛒 Quantité mise à jour sur la liste de courses : « {$result['title']} »."
            : "🛒 « {$result['title']} » ajouté à la liste de courses."];
    }

    private static function doRemoveShoppingItem(array $args, int $familyId, int $userId): array
    {
        $name = trim((string)($args['name'] ?? ''));
        if ($name === '') return ['ok' => false, 'summary' => "Nom d'article manquant."];
        $task = self::findShoppingTask($familyId, $name);
        if (!$task) return ['ok' => false, 'summary' => "Aucun article « $name » trouvé sur la liste de courses."];
        TaskList::deleteTask((int)$task['id']);
        AiAssistantAction::log($familyId, $userId, 'remove_shopping_item', "Article retiré de la liste de courses : « {$task['title']} »", 'tasks', (int)$task['id']);
        return ['ok' => true, 'summary' => "🗑️ « {$task['title']} » retiré de la liste de courses."];
    }

    private static function doCheckShoppingItem(array $args, int $familyId, int $userId): array
    {
        $name = trim((string)($args['name'] ?? ''));
        if ($name === '') return ['ok' => false, 'summary' => "Nom d'article manquant."];
        $task = self::findShoppingTask($familyId, $name);
        if (!$task) return ['ok' => false, 'summary' => "Aucun article « $name » trouvé sur la liste de courses."];
        if (!$task['is_completed']) TaskList::toggleTask((int)$task['id']);
        AiAssistantAction::log($familyId, $userId, 'check_shopping_item', "Article coché comme acheté : « {$task['title']} »", 'tasks', (int)$task['id']);
        return ['ok' => true, 'summary' => "✅ « {$task['title']} » marqué comme acheté."];
    }

    /** Cherche un article non coché de la liste de courses familiale par correspondance
     *  approximative de nom (insensible à la casse, sous-chaîne) — utilisé par
     *  remove_shopping_item/check_shopping_item. */
    private static function findShoppingTask(int $familyId, string $name): ?array
    {
        $listId = TaskList::getDefaultListId($familyId, 'shopping');
        if (!$listId) return null;
        $needle = mb_strtolower($name);
        foreach (TaskList::getTasks($listId) as $t) {
            if ($t['is_completed']) continue;
            if (mb_stripos($t['title'], $name) !== false || str_contains(mb_strtolower($t['title']), $needle)) {
                return $t;
            }
        }
        return null;
    }

    private static function doAddCalendarEvent(array $args, int $familyId, int $userId): array
    {
        $title = trim((string)($args['title'] ?? ''));
        $start = $args['start_datetime'] ?? '';
        if ($title === '' || !is_string($start) || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $start)) {
            return ['ok' => false, 'summary' => "Titre ou date/heure de début manquants ou invalides."];
        }
        $startDt = \DateTime::createFromFormat('Y-m-d H:i', $start);
        if (!$startDt) return ['ok' => false, 'summary' => "Date de début invalide."];

        $end = $args['end_datetime'] ?? null;
        $endDt = (is_string($end) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $end))
            ? \DateTime::createFromFormat('Y-m-d H:i', $end)
            : (clone $startDt)->modify('+1 hour');

        $eventId = Event::create([
            'family_id' => $familyId,
            'user_id' => $userId,
            'title' => $title,
            'description' => trim((string)($args['description'] ?? '')) ?: null,
            'start_datetime' => $startDt->format('Y-m-d H:i:00'),
            'end_datetime' => $endDt->format('Y-m-d H:i:00'),
        ]);
        AiAssistantAction::log($familyId, $userId, 'add_calendar_event', "Événement ajouté : « $title » le " . $startDt->format('d/m/Y à H:i'), 'events', $eventId);
        return ['ok' => true, 'summary' => "📅 Événement ajouté : « $title » le " . $startDt->format('d/m/Y à H:i') . '.'];
    }

    private static function doGenerateWeeklyMenu(array $args, int $familyId, int $userId): array
    {
        $assignments = is_array($args['assignments'] ?? null) ? $args['assignments'] : [];
        if (!$assignments) return ['ok' => false, 'summary' => "Aucun repas à planifier."];

        $done = 0;
        $labels = [];
        foreach ($assignments as $a) {
            if (!is_array($a)) continue;
            $date = (string)($a['date'] ?? '');
            $type = (string)($a['meal_type'] ?? '');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !isset(MealPlan::TYPES[$type])) continue;

            $recipeId = !empty($a['recipe_id']) ? (int)$a['recipe_id'] : null;
            $label = null;
            if ($recipeId) {
                $recipe = Recipe::getById($recipeId);
                if (!$recipe || (int)$recipe['family_id'] !== $familyId) $recipeId = null;
                else $label = $recipe['title'];
            }
            $customTitle = $recipeId ? null : trim((string)($a['custom_title'] ?? ''));
            if (!$recipeId && $customTitle === '') continue;
            $servings = !empty($a['servings']) ? max(1, (int)$a['servings']) : null;

            MealPlan::set($familyId, $userId, $date, $type, $recipeId, $customTitle ?: null, $servings);
            $labels[] = (new \DateTime($date))->format('d/m') . ' (' . MealPlan::TYPES[$type] . ') : ' . ($label ?? $customTitle);
            $done++;
        }

        if (!$done) return ['ok' => false, 'summary' => "Aucun des repas proposés n'a pu être planifié (créneaux ou recettes invalides)."];
        AiAssistantAction::log($familyId, $userId, 'generate_weekly_menu', "Menu généré pour $done repas", 'meal_plans', 0);
        return ['ok' => true, 'summary' => "🍽️ $done repas planifié(s) :\n" . implode("\n", array_map(fn($l) => '- ' . $l, $labels))];
    }

    private static function doCreateRecipe(array $args, int $familyId, int $userId): array
    {
        $title = trim((string)($args['title'] ?? ''));
        $ingredients = is_array($args['ingredients'] ?? null) ? $args['ingredients'] : [];
        if ($title === '' || !$ingredients) return ['ok' => false, 'summary' => "Titre ou ingrédients manquants."];

        $lines = [];
        foreach ($ingredients as $ing) {
            if (!is_array($ing) || empty($ing['name'])) continue;
            $qty = isset($ing['quantity']) && is_numeric($ing['quantity']) ? (float)$ing['quantity'] : null;
            $lines[] = Recipe::formatIngredientLine(trim((string)$ing['name']), $qty, !empty($ing['unit']) ? (string)$ing['unit'] : null);
        }
        if (!$lines) return ['ok' => false, 'summary' => "Aucun ingrédient exploitable."];

        $id = Recipe::create($familyId, $userId, [
            'title' => $title,
            'servings' => max(1, (int)($args['servings'] ?? 4)),
            'ingredients' => implode("\n", $lines),
            'instructions' => trim((string)($args['instructions'] ?? '')) ?: null,
        ]);
        AiAssistantAction::log($familyId, $userId, 'create_recipe', "Recette créée : « $title »", 'recipes', $id);
        return ['ok' => true, 'summary' => "📖 Recette enregistrée : « $title » (" . count($lines) . ' ingrédient(s)) — visible dans le module Repas.'];
    }

    private static function doSearchWebRecipes(array $args, int $familyId, int $userId): array
    {
        $query = trim((string)($args['query'] ?? ''));
        if ($query === '') return ['ok' => false, 'summary' => "Recherche vide."];
        if (!TavilySearch::isConfigured()) {
            return ['ok' => false, 'summary' => "La recherche web n'est pas configurée par l'administrateur système."];
        }

        $result = TavilySearch::search('recette ' . $query, 5);
        if (!$result['ok']) return ['ok' => false, 'summary' => '🔎 ' . $result['error']];
        if (!$result['results']) return ['ok' => false, 'summary' => "Aucun résultat trouvé pour « $query »."];

        AiAssistantAction::log($familyId, $userId, 'search_web_recipes', "Recherche web : « $query »", 'recipes', 0);
        $lines = ["🔎 Résultats pour « $query » — dis-moi lequel importer (ou colle son lien) :"];
        foreach ($result['results'] as $i => $r) {
            $excerpt = mb_strimwidth(trim($r['content']), 0, 140, '…');
            $lines[] = ($i + 1) . '. ' . $r['title'] . "\n   " . $r['url'] . ($excerpt ? "\n   " . $excerpt : '');
        }
        return ['ok' => true, 'summary' => implode("\n", $lines)];
    }

    private static function doImportRecipeFromUrl(array $args, int $familyId, int $userId): array
    {
        $url = trim((string)($args['url'] ?? ''));
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return ['ok' => false, 'summary' => "Lien manquant ou invalide."];
        }
        if (!TavilySearch::isConfigured()) {
            return ['ok' => false, 'summary' => "La recherche web n'est pas configurée par l'administrateur système."];
        }

        $extracted = TavilySearch::extractUrl($url);
        if (!$extracted['ok']) return ['ok' => false, 'summary' => '📥 ' . $extracted['error']];

        $pageText = mb_substr($extracted['content'], 0, 8000);
        $prompt = <<<'TXT'
Tu extrais une recette de cuisine à partir du texte d'une page web fourni ci-dessous. Réponds
UNIQUEMENT avec un objet JSON valide, sans aucun texte autour, de cette forme exacte :
{"title": "...", "servings": 4, "ingredients": [{"name": "...", "quantity": 2, "unit": "g"}], "instructions": "..."}
- "quantity" et "unit" sont omis (absents du JSON) quand ils ne sont pas connus pour une ligne.
- "servings" est un entier (nombre de personnes), 4 si non précisé sur la page.
- "instructions" résume les étapes de préparation en texte, avec des retours à la ligne entre
  les étapes.
Si le texte fourni ne décrit pas une recette de cuisine exploitable, réponds exactement : {"error": "not_a_recipe"}
TXT;

        $result = AiProvider::chat([
            ['role' => 'system', 'content' => $prompt],
            ['role' => 'user', 'content' => $pageText],
        ]);
        if (!$result['ok']) return ['ok' => false, 'summary' => "Échec de l'analyse de la page : " . ($result['error'] ?? '')];

        $json = self::extractJson($result['content'] ?? '');
        if (!$json || !empty($json['error']) || empty($json['title']) || empty($json['ingredients'])) {
            return ['ok' => false, 'summary' => "Cette page ne semble pas contenir de recette exploitable."];
        }

        $lines = [];
        foreach ($json['ingredients'] as $ing) {
            if (!is_array($ing) || empty($ing['name'])) continue;
            $qty = isset($ing['quantity']) && is_numeric($ing['quantity']) ? (float)$ing['quantity'] : null;
            $lines[] = Recipe::formatIngredientLine(trim((string)$ing['name']), $qty, !empty($ing['unit']) ? (string)$ing['unit'] : null);
        }
        if (!$lines) return ['ok' => false, 'summary' => "Aucun ingrédient exploitable trouvé sur cette page."];

        $title = trim((string)$json['title']);
        $id = Recipe::create($familyId, $userId, [
            'title' => $title,
            'servings' => max(1, (int)($json['servings'] ?? 4)),
            'ingredients' => implode("\n", $lines),
            'instructions' => trim((string)($json['instructions'] ?? '')) ?: null,
            'source_url' => $url,
        ]);
        AiAssistantAction::log($familyId, $userId, 'import_recipe_from_url', "Recette importée depuis le web : « $title »", 'recipes', $id);
        return ['ok' => true, 'summary' => "📖 Recette importée : « $title » (" . count($lines) . " ingrédient(s)) — à vérifier et ajuster si besoin dans le module Repas."];
    }

    /** Extrait un objet JSON de la réponse d'un modèle, qui l'entoure parfois d'un bloc markdown
     *  (```json ... ```) ou de texte malgré l'instruction stricte — tolérance nécessaire, les
     *  modèles locaux la respectent moins fidèlement qu'un gros modèle hébergé. */
    private static function extractJson(string $text): ?array
    {
        $text = trim($text);
        if (preg_match('/\{.*\}/s', $text, $m)) $text = $m[0];
        $data = json_decode($text, true);
        return is_array($data) ? $data : null;
    }

    private static function doAddToStock(array $args, int $familyId, int $userId): array
    {
        $name = trim((string)($args['name'] ?? ''));
        if ($name === '') return ['ok' => false, 'summary' => "Nom de produit manquant."];
        $quantity = max(1, (int)($args['quantity'] ?? 1));
        $unit = trim((string)($args['unit'] ?? '')) ?: null;
        $location = in_array($args['location'] ?? '', ['fridge', 'freezer'], true) ? $args['location'] : 'fridge';
        $expiry = $args['expiry_date'] ?? null;
        $expiry = (is_string($expiry) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiry)) ? $expiry : null;

        $id = StockItem::addOrIncrement($familyId, $userId, $name, $quantity, $unit, $location, $expiry);
        $locationLabel = StockItem::LOCATIONS[$location]['label'];
        AiAssistantAction::log($familyId, $userId, 'add_to_stock', "Ajouté au stock ($locationLabel) : $quantity $name", 'stock_items', $id);
        return ['ok' => true, 'summary' => "🧊 Ajouté au stock ($locationLabel) : $quantity " . ($unit ? "$unit " : '') . "$name."];
    }

    private static function doConsumeStockItem(array $args, int $familyId, int $userId): array
    {
        $name = trim((string)($args['name'] ?? ''));
        if ($name === '') return ['ok' => false, 'summary' => "Nom de produit manquant."];
        $quantity = isset($args['quantity']) ? max(1, (int)$args['quantity']) : null;

        $result = StockItem::consumeByName($familyId, $name, $quantity);
        if (!$result) return ['ok' => false, 'summary' => "Aucun produit « $name » trouvé dans le stock."];

        AiAssistantAction::log($familyId, $userId, 'consume_stock_item', "Retiré du stock : {$result['name']}", 'stock_items', 0);
        return ['ok' => true, 'summary' => $result['removed']
            ? "🧊 « {$result['name']} » retiré du stock (épuisé)."
            : "🧊 « {$result['name']} » diminué dans le stock (reste {$result['remaining']})."];
    }
}
