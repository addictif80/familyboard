<div class="admin-grid-2">
    <?php foreach ($integrationsOverview as [$iName, $iPage, $iState, $iDesc]): ?>
    <a class="card admin-int" href="<?= \App\Core\AdminPages::url($iPage) ?>">
        <div class="admin-int-head">
            <span><?= htmlspecialchars($iName) ?></span>
            <span class="admin-badge <?= $iState === 'ok' ? 'admin-badge-ok' : '' ?>"><?= $iState === 'ok' ? 'Configurée' : 'Non configurée' ?></span>
        </div>
        <p><?= htmlspecialchars($iDesc) ?></p>
    </a>
    <?php endforeach; ?>
</div>
<p class="admin-page-sub" style="margin-top:1rem">« Configurée » signifie que les réglages sont renseignés ; utilisez le bouton « Tester » de chaque page pour vérifier la connexion réelle.</p>
