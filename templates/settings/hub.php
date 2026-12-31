<?php
/** Accueil des paramètres : sections par groupe, recherche, et redirection des anciennes ancres (/settings#tab-…). */
$pageTitle = 'Paramètres';
$extraJs = ['settings.js'];
$extraCss = ['settings-pages.css'];
ob_start();
?>
<div class="settings-container settings-hub">
    <div class="settings-search">
        <input type="search" id="settings-search" placeholder="Rechercher un réglage (mot de passe, rappels, stockage…)" aria-label="Rechercher dans les paramètres" autocomplete="off">
    </div>
    <p id="settings-search-empty" class="settings-search-empty" hidden>Aucun réglage ne correspond à votre recherche.</p>
    <?php foreach ($groups as $gKey => $g): ?>
    <section class="settings-hub-group" data-group>
        <h3><span aria-hidden="true"><?= $g['icon'] ?></span> <?= htmlspecialchars($g['label']) ?></h3>
        <div class="settings-hub-list">
            <?php foreach ($g['pages'] as $id => $p): ?>
            <a class="settings-hub-item" href="<?= \App\Core\SettingsPages::url($id) ?>" data-kw="<?= htmlspecialchars(mb_strtolower($p['title'] . ' ' . $p['desc'] . ' ' . $p['keywords'])) ?>">
                <span class="settings-hub-icon" aria-hidden="true"><?= $p['icon'] ?></span>
                <span class="settings-hub-text"><strong><?= htmlspecialchars($p['title']) ?></strong><small><?= htmlspecialchars($p['desc']) ?></small></span>
                <span class="settings-hub-chevron" aria-hidden="true">›</span>
            </a>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endforeach; ?>
</div>
<script nonce="<?= \App\Core\Csp::nonce() ?>">
(function () {
    // Anciens liens (/settings#tab-abonnement, #pwa-install-section…) : redirigés vers la bonne page.
    var legacy = <?= json_encode(\App\Core\SettingsPages::LEGACY_ANCHORS) ?>;
    function redirectLegacy() {
        var hash = location.hash.replace('#', '');
        if (hash && legacy[hash]) { location.replace(<?= json_encode(BASE_URL) ?> + '/settings/' + legacy[hash]); return true; }
        return false;
    }
    window.addEventListener('hashchange', redirectLegacy);
    if (redirectLegacy()) return;

    var input = document.getElementById('settings-search');
    var items = document.querySelectorAll('.settings-hub-item');
    var groups = document.querySelectorAll('[data-group]');
    var empty = document.getElementById('settings-search-empty');
    function norm(s) { return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
    input.addEventListener('input', function () {
        var q = norm(input.value.trim());
        var shown = 0;
        items.forEach(function (a) {
            var ok = q === '' || norm(a.dataset.kw).indexOf(q) !== -1;
            a.hidden = !ok; if (ok) shown++;
        });
        groups.forEach(function (g) { g.hidden = !g.querySelector('.settings-hub-item:not([hidden])'); });
        empty.hidden = shown !== 0;
    });
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { var first = document.querySelector('.settings-hub-item:not([hidden])'); if (first) location.href = first.href; }
    });
})();
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
