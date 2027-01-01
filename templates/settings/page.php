<?php
/**
 * Coquille d'une page de paramètres : menu des sections (bureau), lien de retour (mobile), titre, puis le
 * template de la page (templates/settings/pages/<template>.php), le tout dans la mise en page de l'application.
 * Variables attendues : $settingsPage, $settingsGroups, $user + celles des fournisseurs de la page.
 */
$pageTitle = $settingsPage['title'];
$extraJs = ['vendor/qrcode.min.js', 'settings.js'];
$extraCss = ['settings-pages.css'];
ob_start();
?>
<div class="settings-container settings-layout">
    <nav class="settings-nav" aria-label="Paramètres">
        <a href="<?= BASE_URL ?>/settings" class="settings-nav-home">⚙️ Tous les paramètres</a>
        <?php foreach ($settingsGroups as $gKey => $g): ?>
        <div class="settings-nav-group">
            <div class="settings-nav-title"><?= htmlspecialchars($g['label']) ?></div>
            <?php foreach ($g['pages'] as $id => $p): ?>
            <a href="<?= \App\Core\SettingsPages::url($id) ?>" class="settings-nav-link<?= $id === $settingsPage['id'] ? ' active' : '' ?>"<?= $id === $settingsPage['id'] ? ' aria-current="page"' : '' ?>>
                <span class="settings-nav-icon" aria-hidden="true"><?= $p['icon'] ?></span><?= htmlspecialchars($p['title']) ?>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endforeach; ?>
    </nav>

    <div class="settings-body">
        <a href="<?= BASE_URL ?>/settings" class="settings-back">← Paramètres</a>
        <header class="settings-head">
            <h2><span aria-hidden="true"><?= $settingsPage['icon'] ?></span> <?= htmlspecialchars($settingsPage['title']) ?></h2>
            <p><?= htmlspecialchars($settingsPage['desc']) ?></p>
        </header>
        <?php require BASE_PATH . '/templates/settings/pages/' . $settingsPage['template'] . '.php'; ?>
    </div>
</div>
<script nonce="<?= \App\Core\Csp::nonce() ?>">
// Évite le double envoi des formulaires de paramètres.
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.settings-container form').forEach(form => {
        form.addEventListener('submit', e => {
            const btn = form.querySelector('button[type="submit"]');
            if (!btn) return;
            if (btn.disabled) { e.preventDefault(); return; }
            btn.disabled = true;
            btn.textContent = 'Enregistrement…';
        });
    });
});
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
