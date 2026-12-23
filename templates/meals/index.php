<?php
$pageTitle = 'Repas';
$extraJs   = ['meals.js'];
ob_start();
?>
<div class="page-head">
    <div class="page-head-main">
        <span class="page-head-eyebrow">Semaine du <?= \App\Core\DateHelper::format($days[0], 'd/m') ?> au <?= \App\Core\DateHelper::format($days[6], 'd/m') ?></span>
        <h1 class="page-head-title">🍽️ Repas de la semaine</h1>
    </div>
    <div class="page-head-actions">
        <a href="<?= BASE_URL ?>/meals?start=<?= $prevWeek ?>" class="btn btn-ghost btn-sm" title="Semaine précédente">←</a>
        <a href="<?= BASE_URL ?>/meals?start=<?= $nextWeek ?>" class="btn btn-ghost btn-sm" title="Semaine suivante">→</a>
        <button class="btn btn-secondary btn-sm" onclick="addWeekIngredientsToShoppingList('<?= $start ?>')">🛒 Ajouter à la liste de courses</button>
        <button class="btn btn-primary btn-sm" data-quick-add onclick="openRecipeModal()">+ Recette</button>
    </div>
</div>

<div class="card meal-planner">
    <div class="meal-grid-scroll">
    <div class="meal-grid" style="--meal-cols: <?= count($days) ?>">
        <div class="meal-grid-corner"></div>
        <?php $todayStr = date('Y-m-d'); ?>
        <?php foreach ($days as $d): ?>
            <div class="meal-day-head <?= $d === $todayStr ? 'is-today' : '' ?>">
                <span class="dow"><?= ucfirst(\App\Core\DateHelper::format($d, 'D')) ?></span>
                <span class="dom"><?= \App\Core\DateHelper::format($d, 'j') ?></span>
            </div>
        <?php endforeach; ?>

        <?php foreach (\App\Models\MealPlan::TYPES as $type => $label): ?>
            <div class="meal-row-label"><?= $label ?></div>
            <?php foreach ($days as $d): ?>
                <?php $meal = $week[$d . '_' . $type] ?? null; ?>
                <div class="meal-cell <?= $meal ? 'is-filled' : 'is-empty' ?> <?= $d === $todayStr ? 'is-today' : '' ?>"
                     onclick='openMealModal(<?= json_encode($d) ?>, <?= json_encode($type) ?>, <?= json_encode($label) ?>, <?= json_encode($meal) ?>)'>
                    <?php if ($meal): ?>
                        <span class="meal-cell-title"><?= htmlspecialchars($meal['recipe_title'] ?? $meal['custom_title'] ?? '') ?></span>
                    <?php else: ?>
                        <span class="meal-cell-plus">+</span>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </div>
    </div>
</div>

<div class="page-head" style="margin-top:2rem">
    <div class="page-head-main">
        <h2 class="page-head-title" style="font-size:1.2rem">📖 Recettes</h2>
    </div>
</div>

<?php if (empty($recipes)): ?>
<div class="empty-page">
    <div class="empty-icon">📖</div>
    <h3>Aucune recette enregistrée</h3>
    <p>Ajoutez vos recettes pour les planifier facilement dans la semaine.</p>
</div>
<?php else: ?>
<div class="recipe-grid">
    <?php foreach ($recipes as $r): ?>
    <?php $lineCount = count(array_filter(preg_split('/\r\n|\r|\n/', trim((string)$r['ingredients'])))); ?>
    <div class="card recipe-card" data-recipe-id="<?= $r['id'] ?>">
        <div class="recipe-card-head">
            <h3><?= htmlspecialchars($r['title']) ?></h3>
            <div class="recipe-card-tags">
                <span class="tag">🍽️ <?= (int)$r['servings'] ?> portions</span>
                <span class="tag">🧾 <?= $lineCount ?> ingrédient<?= $lineCount > 1 ? 's' : '' ?></span>
            </div>
        </div>
        <ul class="recipe-ingredients">
            <?php foreach (array_slice(array_filter(preg_split('/\r\n|\r|\n/', (string)$r['ingredients'])), 0, 4) as $line): ?>
                <li><?= htmlspecialchars($line) ?></li>
            <?php endforeach; ?>
            <?php if ($lineCount > 4): ?><li class="more">+ <?= $lineCount - 4 ?> autre(s)</li><?php endif; ?>
        </ul>
        <div class="recipe-card-actions">
            <button class="btn btn-secondary btn-sm" onclick='openRecipeModal(<?= json_encode($r) ?>)'>✏️ Modifier</button>
            <button class="btn btn-secondary btn-sm" onclick="addIngredientsToShoppingList(<?= $r['id'] ?>)">🛒 Courses</button>
            <button class="btn btn-icon-sm" onclick="deleteRecipe(<?= $r['id'] ?>)" title="Supprimer">🗑</button>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Recipe modal -->
<div class="modal-overlay" id="recipe-modal" style="display:none">
    <div class="modal">
        <div class="modal-header">
            <h3 id="recipe-modal-title">Nouvelle recette</h3>
            <button onclick="closeModal('recipe-modal')">✕</button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="recipe-id">
            <div class="form-row">
                <div class="form-group flex-2">
                    <label>Titre *</label>
                    <input type="text" id="recipe-title">
                </div>
                <div class="form-group">
                    <label>Portions</label>
                    <input type="number" id="recipe-servings" value="4" min="1">
                </div>
            </div>
            <div class="form-group">
                <label>Ingrédients * (un par ligne)</label>
                <textarea id="recipe-ingredients" rows="6" placeholder="200g de pâtes&#10;2 œufs&#10;100g de lardons"></textarea>
            </div>
            <div class="form-group">
                <label>Préparation (optionnel)</label>
                <textarea id="recipe-instructions" rows="4"></textarea>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('recipe-modal')">Annuler</button>
            <button class="btn btn-primary" onclick="saveRecipe()">Enregistrer</button>
        </div>
    </div>
</div>

<!-- Meal assignment modal -->
<div class="modal-overlay" id="meal-modal" style="display:none">
    <div class="modal">
        <div class="modal-header">
            <h3 id="meal-modal-title">Repas</h3>
            <button onclick="closeModal('meal-modal')">✕</button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="meal-date">
            <input type="hidden" id="meal-type">
            <div class="form-group">
                <label>Recette</label>
                <select id="meal-recipe-select" onchange="document.getElementById('meal-custom-title').disabled = !!this.value">
                    <option value="">— Aucune (texte libre) —</option>
                    <?php foreach ($recipes as $r): ?>
                        <option value="<?= $r['id'] ?>"><?= htmlspecialchars($r['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Ou texte libre</label>
                <input type="text" id="meal-custom-title" placeholder="Ex : Restes d'hier">
            </div>
            <div class="form-group">
                <label>Convives <small style="color:var(--text-muted)">(vide = portions de base de la recette)</small></label>
                <input type="number" id="meal-servings" min="1" placeholder="Ex : 4">
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-danger" onclick="clearMeal()">Effacer</button>
            <button class="btn btn-secondary" onclick="closeModal('meal-modal')">Annuler</button>
            <button class="btn btn-primary" onclick="saveMeal()">Enregistrer</button>
        </div>
    </div>
</div>

<style>
.meal-planner { padding: 1.1rem; }
.meal-grid-scroll { overflow-x: auto; }
.meal-grid {
    display: grid;
    grid-template-columns: 90px repeat(var(--meal-cols), minmax(118px, 1fr));
    gap: 8px;
    min-width: 760px;
}
.meal-grid-corner { }
.meal-day-head {
    display: flex; flex-direction: column; align-items: center; gap: 2px;
    padding-bottom: 6px; color: var(--text-muted);
}
.meal-day-head .dow { font-size: .72rem; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; }
.meal-day-head .dom { font-family: var(--font-display); font-size: 1.1rem; color: var(--text); }
.meal-day-head.is-today .dom {
    display: flex; align-items: center; justify-content: center; width: 28px; height: 28px; border-radius: 50%;
    background: linear-gradient(135deg, var(--primary), var(--accent)); color: #fff; margin: 0 auto;
}
.meal-row-label {
    display: flex; align-items: center; font-weight: 700; font-size: .85rem; color: var(--text-muted);
    padding: 4px 2px;
}
.meal-cell {
    min-height: 64px; padding: .5rem .6rem; cursor: pointer; border-radius: var(--radius-sm);
    font-size: .82rem; transition: transform .15s cubic-bezier(.3,1.5,.5,1), border-color .15s, box-shadow .15s;
    border: 1px solid var(--border); display: flex; align-items: center; justify-content: center; text-align: center;
}
.meal-cell:hover { transform: translateY(-2px); box-shadow: var(--shadow-sm); border-color: var(--primary-light); }
.meal-cell.is-empty { border-style: dashed; color: var(--text-muted); }
.meal-cell.is-empty .meal-cell-plus { font-size: 1.1rem; }
.meal-cell.is-filled { background: var(--primary-soft); border-color: transparent; font-weight: 600; color: var(--primary-dark); line-height: 1.25; }
.meal-cell.is-today { outline: 1.5px solid color-mix(in srgb, var(--primary) 35%, transparent); outline-offset: -1px; }

.recipe-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 14px; }
.recipe-card { padding: 1.1rem 1.2rem; display: flex; flex-direction: column; gap: .7rem; }
.recipe-card-head h3 { font-size: 1rem; margin: 0 0 .4rem; }
.recipe-card-tags { display: flex; gap: .4rem; flex-wrap: wrap; }
.recipe-ingredients { list-style: none; padding: 0; margin: 0; font-size: .82rem; color: var(--text-muted); display: flex; flex-direction: column; gap: 3px; }
.recipe-ingredients .more { font-style: italic; }
.recipe-card-actions { display: flex; gap: .4rem; flex-wrap: wrap; margin-top: auto; padding-top: .3rem; }
</style>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
