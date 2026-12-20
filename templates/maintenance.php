<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Maintenance — FamilyBoard</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f6f7f9; color: #1b2230; font: 16px/1.5 system-ui, -apple-system, 'Segoe UI', sans-serif; padding: 1.5rem; }
        main { max-width: 460px; text-align: center; }
        h1 { font-size: 1.5rem; margin: 0 0 .5rem; }
        p { color: #5e6878; margin: .4rem 0; }
        .mark { width: 48px; height: 48px; border-radius: 12px; background: #4f46e5; color: #fff; font-weight: 700; display: grid; place-items: center; margin: 0 auto 1rem; }
        @media (prefers-color-scheme: dark) { body { background: #0f131c; color: #e6e9f0; } p { color: #9aa4b6; } }
    </style>
</head>
<body>
<main>
    <div class="mark" aria-hidden="true">FB</div>
    <h1>Maintenance en cours</h1>
    <p><?= htmlspecialchars($maintenance['message'] ?? '') ?></p>
    <?php if (!empty($maintenance['until'])): ?>
        <p>Retour prévu vers <?= htmlspecialchars(date('H:i', strtotime($maintenance['until'] . ' UTC'))) ?> (le <?= htmlspecialchars(date('d/m/Y', strtotime($maintenance['until'] . ' UTC'))) ?>).</p>
    <?php endif; ?>
    <p>Vos données sont en sécurité. Merci de votre patience.</p>
</main>
</body>
</html>
