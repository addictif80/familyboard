        </main>
    </div>
</div>

<div class="admin-toasts" id="admin-toasts" role="status" aria-live="polite"></div>

<div class="admin-palette" id="admin-palette" role="dialog" aria-modal="true" aria-label="Recherche" hidden>
    <div class="admin-palette-box">
        <div class="admin-palette-input">
            <?= \App\Core\AdminUi::icon('search', 18) ?>
            <input type="text" id="admin-palette-q" placeholder="Page, famille, utilisateur, ticket…" autocomplete="off" aria-label="Rechercher">
            <kbd>Échap</kbd>
        </div>
        <ul class="admin-palette-list" id="admin-palette-list" role="listbox"></ul>
        <div class="admin-palette-foot"><span><kbd>↑</kbd><kbd>↓</kbd> naviguer</span><span><kbd>↵</kbd> ouvrir</span></div>
    </div>
</div>

<script type="application/json" id="admin-search-index"><?= json_encode(\App\Core\AdminPages::searchIndex(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script nonce="<?= \App\Core\Csp::nonce() ?>">const BASE_URL = <?= json_encode(BASE_URL) ?>;</script>
<script src="<?= ASSETS_URL ?>/js/quill.min.js?v=<?= APP_VERSION ?>"></script>
<script src="<?= ASSETS_URL ?>/js/actions-allowed.js?v=<?= APP_VERSION ?>"></script>
<script src="<?= ASSETS_URL ?>/js/actions.js?v=<?= APP_VERSION ?>"></script>
<script src="<?= ASSETS_URL ?>/js/admin.js?v=<?= APP_VERSION ?>"></script>
<script src="<?= ASSETS_URL ?>/js/admin-shell.js?v=<?= APP_VERSION ?>"></script>
<script src="<?= ASSETS_URL ?>/js/admin-charts.js?v=<?= APP_VERSION ?>"></script>
</body>
</html>
