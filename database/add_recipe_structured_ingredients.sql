-- Ingrédients structurés (quantité/unité/nom séparés) pour permettre l'agrégation entre
-- recettes, la mise à l'échelle par portions et le croisement avec le stock frigo/congélo —
-- voir Recipe::parseIngredientLine()/getIngredients(). Les recettes existantes ne sont PAS
-- migrées rétroactivement ici (nécessiterait du PHP, pas du SQL) : getIngredients() retombe sur
-- un parsing à la volée du texte libre existant tant qu'aucune ligne structurée n'existe pour
-- une recette donnée (réécrite dès la prochaine sauvegarde de la recette).
CREATE TABLE IF NOT EXISTS recipe_ingredients (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    recipe_id  INT NOT NULL,
    name       VARCHAR(150) NOT NULL,
    quantity   DECIMAL(10,2) NULL DEFAULT NULL,
    unit       VARCHAR(30) NULL DEFAULT NULL,
    position   INT NOT NULL DEFAULT 0,
    FOREIGN KEY (recipe_id) REFERENCES recipes(id) ON DELETE CASCADE,
    INDEX idx_recipe (recipe_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- source_url/tags : alimentés par l'import IA (voir AiAssistant::doImportRecipeFromUrl()) ;
-- jamais affichés/éditables depuis le formulaire recette en v1, juste conservés pour plus tard
-- (Phase 2 : filtres par tag, lien "voir la source").
ALTER TABLE recipes ADD COLUMN IF NOT EXISTS source_url VARCHAR(500) NULL DEFAULT NULL;
ALTER TABLE recipes ADD COLUMN IF NOT EXISTS tags VARCHAR(255) NULL DEFAULT NULL;

-- Nombre de convives pour CE créneau précis — NULL = portions de base de la recette (voir
-- MealController::buildWeekIngredientAggregate(), mise à l'échelle des quantités).
ALTER TABLE meal_plans ADD COLUMN IF NOT EXISTS servings INT NULL DEFAULT NULL;

INSERT INTO app_settings (`key`, `value`) VALUES ('tavily_api_key', '') ON DUPLICATE KEY UPDATE `key` = `key`;
