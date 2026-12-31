<?php
/** Choix des modules (voir App\Core\ModuleChoice et OnboardingController::modules). Attendu : $catalog, $billing, $isPremium, $afterFree, $next. */
$pageTitle = 'Choisir vos modules';
ob_start();
$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$lockedCount = count($catalog['locked']);
?>
<div class="mod-page onboarding-page">
    <div class="card settings-section u-mb-md">
        <h2 class="u-mt-0">🧭 Quels modules voulez-vous utiliser ?</h2>
        <p class="u-muted">
            <?php if ($afterFree): ?>
                Votre essai est terminé : voici les modules inclus dans l'offre gratuite. Les autres sont mis de côté, vos données sont conservées.
            <?php elseif ($billing && !$isPremium): ?>
                Voici les modules inclus dans votre offre gratuite. Gardez seulement ceux dont vous avez besoin : un menu plus léger est plus simple à utiliser.
            <?php else: ?>
                FamilyBoard propose beaucoup de modules. Choisissez ceux qui vous servent, ou partez d'une sélection toute prête. Vous pourrez tout changer plus tard dans Réglages &gt; Modules.
            <?php endif; ?>
        </p>
        <div class="ob-profiles" role="group" aria-label="Sélections types">
            <?php foreach ($catalog['profiles'] as $key => $p): if (!$p['modules']) continue; ?>
            <button type="button" class="btn btn-secondary btn-sm" data-profile="<?= $e($key) ?>"><?= $e($p['icon']) ?> <?= $e($p['label']) ?></button>
            <?php endforeach; ?>
        </div>
    </div>

    <form method="post" action="<?= BASE_URL ?>/onboarding/modules" id="ob-modules-form">
        <?= \App\Core\Csrf::field() ?>
        <?php foreach ($catalog['groups'] as $g): ?>
        <div class="card settings-section u-mb-md">
            <h3 class="u-mt-0"><?= $e($g['label']) ?></h3>
            <div class="ob-mod-grid">
                <?php foreach ($g['items'] as $m): ?>
                <label class="ob-mod">
                    <input type="checkbox" name="modules[]" value="<?= $e($m['slug']) ?>" <?= $m['checked'] ? 'checked' : '' ?>>
                    <span class="ob-mod-icon" aria-hidden="true"><?= $e($m['icon']) ?></span>
                    <span class="ob-mod-text"><strong><?= $e($m['label']) ?></strong>
                        <small><?= $e($m['description']) ?></small></span>
                </label>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>

        <?php if ($lockedCount): ?>
        <p class="u-muted-sm">🔒 <?= $lockedCount ?> autre<?= $lockedCount > 1 ? 's' : '' ?> module<?= $lockedCount > 1 ? 's sont inclus' : ' est inclus' ?> avec Premium.
            <a href="<?= BASE_URL ?>/settings/offre">Voir l'offre</a></p>
        <?php endif; ?>

        <div class="ob-bar">
            <a class="btn btn-link btn-sm" href="<?= BASE_URL ?>/onboarding">Passer cette étape</a>
            <button type="submit" class="btn btn-primary">Enregistrer et continuer →</button>
        </div>
    </form>
</div>

<style>
.ob-profiles { display:flex; flex-wrap:wrap; gap:.5rem; }
.ob-mod-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(260px,1fr)); gap:.6rem; }
.ob-mod { display:flex; gap:.6rem; align-items:flex-start; padding:.7rem .8rem; border:1px solid var(--border); border-radius:10px; cursor:pointer; }
.ob-mod:has(input:checked) { border-color:var(--primary); background:var(--bg); }
.ob-mod input { width:18px; height:18px; margin-top:.15rem; flex:none; }
.ob-mod-icon { font-size:1.4rem; flex:none; }
.ob-mod-text small { display:block; color:var(--text-muted); margin-top:.15rem; }
.ob-bar { position:sticky; bottom:0; display:flex; justify-content:flex-end; align-items:center; gap:.75rem; padding:.75rem 0; background:var(--surface, #fff); border-top:1px solid var(--border); }
</style>
<script nonce="<?= \App\Core\Csp::nonce() ?>">
(function () {
    const profiles = <?= json_encode(array_map(fn($p) => $p['modules'], $catalog['profiles']), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
    document.querySelectorAll('[data-profile]').forEach(function (b) {
        b.addEventListener('click', function () {
            const on = new Set(profiles[b.dataset.profile] || []);
            document.querySelectorAll('#ob-modules-form input[name="modules[]"]').forEach(function (c) { c.checked = on.has(c.value); });
        });
    });
})();
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
