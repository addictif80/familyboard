<!DOCTYPE html>
<html lang="fr"<?= \App\Core\SeasonTheme::htmlAttr() ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Désinscription — FamilyBoard</title>
    <link rel="stylesheet" href="<?= ASSETS_URL ?>/css/app.css?v=<?= APP_VERSION ?>">
    <?= \App\Core\SeasonTheme::headTags() ?>
</head>
<body>
<div class="auth-wrapper">
    <div class="auth-card" style="text-align:center">
        <?php if ($ok): ?>
            <div style="font-size:3rem;margin-bottom:1rem">✅</div>
            <h2>Désinscription confirmée</h2>
            <p style="color:var(--text-muted);margin:1rem 0">Vous ne recevrez plus la newsletter FamilyBoard.</p>
        <?php else: ?>
            <div style="font-size:3rem;margin-bottom:1rem">🤷</div>
            <h2>Lien invalide</h2>
            <p style="color:var(--text-muted);margin:1rem 0">Ce lien de désinscription n'est plus valide ou a déjà été utilisé.</p>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/" class="btn btn-secondary">← Retour à l'accueil</a>
    </div>
</div>
</body>
</html>
