<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Double authentification — Administration FamilyBoard</title>
    <meta name="robots" content="noindex, nofollow">
    <script>
    (function () { try { var s = localStorage.getItem('fb-theme'); var t = s || (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'); document.documentElement.setAttribute('data-theme', t); } catch (e) {} })();
    </script>
    <link rel="icon" href="<?= BASE_URL ?>/public/icons/icon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="<?= ASSETS_URL ?>/css/app.css?v=<?= APP_VERSION ?>">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap">
    <link rel="stylesheet" href="<?= ASSETS_URL ?>/css/admin.css?v=<?= APP_VERSION ?>">
</head>
<body class="admin-body admin-login-body">
<main class="admin-login-card">
    <span class="admin-brand-mark" aria-hidden="true">FB</span>
    <h1>Vérification</h1>
    <p class="admin-page-sub">Saisissez le code à 6 chiffres de votre application d'authentification, ou un code de secours.</p>
    <?php if ($err = ($_SESSION['admin_error'] ?? null)): unset($_SESSION['admin_error']); ?>
        <div class="alert alert-error" role="alert" style="margin-top:1rem"><?= htmlspecialchars($err) ?></div>
    <?php endif; ?>
    <form method="POST" action="<?= BASE_URL ?>/admin/login/2fa" style="margin-top:1.25rem">
        <div class="form-group">
            <label for="adm-code">Code</label>
            <input type="text" id="adm-code" name="code" required autofocus autocomplete="one-time-code" inputmode="text" maxlength="14">
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center">Valider</button>
    </form>
    <p style="text-align:center;margin:1rem 0 0"><a href="<?= BASE_URL ?>/admin/login" style="font-size:.82rem;color:var(--adm-text-muted)">← Recommencer</a></p>
</main>
</body>
</html>
