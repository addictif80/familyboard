<!DOCTYPE html>
<html lang="fr"<?= \App\Core\SeasonTheme::htmlAttr() ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Écran mural — FamilyBoard</title>
    <script>
    (function () {
        try {
            var stored = localStorage.getItem('fb-theme');
            var theme = stored || (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
            document.documentElement.setAttribute('data-theme', theme);
        } catch (e) {}
    })();
    </script>
    <link rel="icon" href="<?= BASE_URL ?>/public/icons/icon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="<?= ASSETS_URL ?>/css/app.css?v=<?= APP_VERSION ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Baloo+2:wght@500;600;700;800&display=swap">
    <?= \App\Core\SeasonTheme::headTags() ?>
</head>
<body>
<div class="auth-wrapper">
    <div class="auth-card kiosk-entry-card">
        <div class="auth-logo">
            <span class="kiosk-entry-icon" aria-hidden="true">🖥️</span>
            <h2>Écran mural</h2>
            <p class="u-muted-sm">
                Saisissez le code à 6 chiffres affiché dans les paramètres famille
                (Écran mural → mode kiosque).
            </p>
        </div>
        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <form method="POST" action="<?= BASE_URL ?>/tv" class="auth-form">
            <div class="form-group">
                <label>Code</label>
                <input type="text" name="code" inputmode="numeric" pattern="[0-9]*" maxlength="6"
                       autofocus required autocomplete="one-time-code" class="kiosk-code-input">
            </div>
            <button type="submit" class="btn btn-primary btn-lg kiosk-entry-btn">Afficher l'écran mural</button>
        </form>
    </div>
</div>
</body>
</html>
