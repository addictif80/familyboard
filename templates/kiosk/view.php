<?php
/* Standalone fullscreen kiosk page — does NOT use templates/layout.php.
   All content is rendered client-side by kiosk.js from /kiosk/:token/data,
   polled periodically so the tablet never needs a page reload. */
$kioskToken = $params['token'] ?? '';
?>
<!DOCTYPE html>
<html lang="fr"<?= \App\Core\SeasonTheme::htmlAttr() ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no, viewport-fit=cover">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <title><?= htmlspecialchars($family['name'] ?? 'FamilyBoard') ?> — Écran mural</title>
    <script nonce="<?= \App\Core\Csp::nonce() ?>">
    (function () {
        // Un kiosque est un écran partagé fixe, pas "un" utilisateur : sa programmation sombre
        // (réglée dans les paramètres famille) prime toujours sur les préférences du navigateur.
        // Sans programmation active, on retombe sur le comportement précédent (préférence système).
        var darkScheduleActive = <?= $darkScheduleActive ? 'true' : 'false' ?>;
        var theme;
        if (darkScheduleActive) {
            theme = <?= $isDark ? "'dark'" : "'light'" ?>;
        } else {
            try {
                theme = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
            } catch (e) { theme = 'light'; }
        }
        document.documentElement.setAttribute('data-theme', theme);
    })();
    </script>
    <link rel="icon" href="<?= BASE_URL ?>/public/icons/icon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="<?= ASSETS_URL ?>/css/fonts.css?v=<?= APP_VERSION ?>">
    <link rel="stylesheet" href="<?= ASSETS_URL ?>/css/app.css?v=<?= APP_VERSION ?>">
    <link rel="stylesheet" href="<?= ASSETS_URL ?>/css/kiosk.css?v=<?= APP_VERSION ?>">
    <?= \App\Core\SeasonTheme::headTags() ?>
</head>
<body class="kiosk-body">

<?php if (!$kiosk): ?>
    <div class="kiosk-error">
        <h1>⛔ Accès invalide</h1>
        <p>Ce lien d'écran mural est invalide ou a été révoqué. Demandez-en un nouveau depuis les paramètres de la famille.</p>
    </div>
<?php else: ?>

    <div id="kiosk-board" class="kiosk-board"></div>

    <div id="kioskAlarmOverlay" class="kiosk-alarm-overlay" style="display:none">
        <div class="kiosk-alarm-icon">⏰</div>
        <div class="kiosk-alarm-label" id="kioskAlarmLabel"></div>
        <div class="kiosk-alarm-hint">Touchez l'écran pour arrêter</div>
    </div>

    <div id="kiosk-privacy" class="kiosk-privacy" style="display:none">
        <div class="kiosk-privacy-card">
            <h1>👶 Mode baby-sitter actif</h1>
            <p>Les informations familiales sont masquées sur cet écran pendant la garde.</p>
            <div id="kiosk-qr"></div>
            <button type="button" class="btn btn-primary btn-lg" data-on-click="showFamilyInfo()">Afficher les infos de la famille</button>
        </div>
    </div>

    <div id="kiosk-iframe-overlay" class="kiosk-iframe-overlay" style="display:none">
        <button type="button" class="kiosk-iframe-close" data-on-click="closeFamilyInfo()">✕ Fermer</button>
        <iframe id="kiosk-iframe" src="about:blank"></iframe>
    </div>

    <script nonce="<?= \App\Core\Csp::nonce() ?>">
        const KIOSK_TOKEN = <?= json_encode($kioskToken) ?>;
        const BASE_URL = <?= json_encode(BASE_URL) ?>;
        const KIOSK_REFRESH_SECONDS = 20;
    </script>
    <script src="<?= ASSETS_URL ?>/js/vendor/qrcode.js?v=<?= APP_VERSION ?>"></script>
    <script src="<?= ASSETS_URL ?>/js/actions-allowed.js?v=<?= APP_VERSION ?>"></script>
    <script src="<?= ASSETS_URL ?>/js/actions.js?v=<?= APP_VERSION ?>"></script>
    <script src="<?= ASSETS_URL ?>/js/kiosk.js?v=<?= APP_VERSION ?>"></script>
<?php endif; ?>

</body>
</html>
