<!DOCTYPE html>
<html lang="fr"<?= \App\Core\SeasonTheme::htmlAttr() ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Faites votre choix — FamilyBoard</title>
    <script nonce="<?= \App\Core\Csp::nonce() ?>">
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
    <link rel="stylesheet" href="<?= ASSETS_URL ?>/css/fonts.css?v=<?= APP_VERSION ?>">
    <style>
        body { background: var(--bg); }
        .choice-wrap { max-width: 900px; margin: 0 auto; padding: 2.5rem 1rem; }
        .choice-head { text-align: center; margin-bottom: 2rem; }
        .choice-head h1 { font-family: 'Baloo 2', sans-serif; font-weight: 800; font-size: 1.7rem; margin: 0 0 .5rem; }
        .choice-head p { color: var(--text-muted); max-width: 540px; margin: 0 auto; }
        .choices-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1.25rem; }
        @media (max-width: 680px) { .choices-grid { grid-template-columns: 1fr; } }
        .choice-card { background: var(--card-bg); border: 1px solid var(--border); border-radius: var(--radius); padding: 1.75rem 1.5rem; box-shadow: var(--shadow); display: flex; flex-direction: column; position: relative; }
        .choice-card.premium { border: 2px solid var(--primary); }
        .choice-ribbon { position: absolute; top: -12px; left: 1.5rem; background: var(--primary); color: #fff; font-size: .7rem; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; padding: 4px 12px; border-radius: 999px; }
        .choice-card h3 { font-family: 'Baloo 2', sans-serif; margin: .25rem 0 .25rem; }
        .choice-price { font-weight: 700; color: var(--primary); margin-bottom: 1rem; }
        .choice-card.free .choice-price { color: var(--text-muted); }
        .choice-list { list-style: none; margin: 0 0 1.25rem; padding: 0; display: flex; flex-direction: column; gap: .5rem; flex: 1; font-size: .875rem; }
        .choice-list li { display: flex; gap: .5rem; align-items: flex-start; }
        .choice-list .ok { color: var(--success-text); }
        .choice-list .ko { color: var(--danger-text); }
        .choice-reassure { text-align: center; color: var(--text-muted); font-size: .8rem; margin-top: 1.5rem; }
        .confirm-box { background: var(--card-bg); border: 1px solid var(--border); border-radius: var(--radius); box-shadow: var(--shadow-lg); padding: 1.75rem; max-width: 560px; margin: 0 auto; }
        .loss-box { background: var(--danger-bg); border: 1px solid var(--danger); border-radius: 10px; padding: 1rem 1.1rem; margin-bottom: 1rem; }
        .loss-box.warn { background: var(--warning-bg); border-color: var(--warning); }
        .loss-box .loss-title { font-weight: 700; font-size: .75rem; text-transform: uppercase; letter-spacing: .03em; color: var(--danger-text); margin-bottom: .5rem; }
        .loss-box.warn .loss-title { color: var(--warning-text); }
        .loss-box ul { margin: 0; padding: 0; list-style: none; display: flex; flex-direction: column; gap: .4rem; font-size: .875rem; }
        [hidden] { display: none !important; }
    </style>
    <?= \App\Core\SeasonTheme::headTags() ?>
</head>
<body>
<div class="choice-wrap">

    <div class="view" id="view-choice">
        <div class="choice-head">
            <h1>Votre essai Premium se termine</h1>
            <p>Choisissez comment continuer avec FamilyBoard — vous pourrez repasser en Premium à tout moment.</p>
        </div>

        <div class="choices-grid">
            <div class="choice-card premium">
                <span class="choice-ribbon">Recommandé</span>
                <h3>✨ Rester Premium</h3>
                <?php if ($plan): ?>
                <div class="choice-price"><?= number_format($plan['price_monthly_cents'] / 100, 2, ',', ' ') ?> € / mois</div>
                <?php endif; ?>
                <ul class="choice-list">
                    <li><span class="ok">✓</span> Tous les modules débloqués</li>
                    <li><span class="ok">✓</span> <?= $premiumFamilyGb ?> Go de stockage familial partagé</li>
                    <li><span class="ok">✓</span> <?= $premiumPersonalGb ?> Go de stockage personnel par membre</li>
                    <li><span class="ok">✓</span> Membres illimités</li>
                    <li><span class="ok">✓</span> Toutes vos données conservées, rien ne change</li>
                </ul>
                <?php if ($plan): ?>
                <form method="POST" action="<?= BASE_URL ?>/api/subscription/checkout">
                    <?= \App\Core\Csrf::field() ?>
                    <input type="hidden" name="plan_id" value="<?= $plan['id'] ?>">
                    <input type="hidden" name="interval" value="monthly">
                    <button type="submit" class="btn btn-primary" style="width:100%">💳 Payer et rester Premium</button>
                </form>
                <?php endif; ?>
            </div>

            <div class="choice-card free">
                <h3>🪹 Offre gratuite limitée</h3>
                <div class="choice-price">0 € / mois</div>
                <ul class="choice-list">
                    <li><span class="ko">✕</span> Modules réduits à la liste gratuite</li>
                    <li><span class="ko">✕</span> Stockage familial réduit à <?= $freeFamilyGb ?> Go</li>
                    <li><span class="ko">✕</span> Stockage personnel réduit à <?= $freePersonalGb ?> Go</li>
                    <li><span class="ok">✓</span> Membres toujours illimités</li>
                    <li><span class="ko">✕</span> Données premium supprimées après <?= $graceDays ?> jours sans abonnement</li>
                </ul>
                <button type="button" class="btn btn-secondary" style="width:100%" onclick="document.getElementById('view-choice').hidden=true;document.getElementById('view-confirm').hidden=false;window.scrollTo(0,0)">
                    Je préfère l'offre gratuite limitée
                </button>
            </div>
        </div>

        <p class="choice-reassure">Pas prêt à choisir ? Vous gardez un accès en lecture pendant votre réflexion — aucune suppression n'intervient aujourd'hui.</p>
    </div>

    <div class="view" id="view-confirm" hidden>
        <div class="confirm-box">
            <h2 style="font-family:'Baloo 2',sans-serif;margin-top:0">⚠️ Confirmer le passage en offre gratuite ?</h2>
            <p style="color:var(--text-muted);margin-bottom:1.25rem">Voici précisément ce qui change pour votre famille.</p>

            <div class="loss-box">
                <div class="loss-title">Ce que vous perdez immédiatement</div>
                <ul>
                    <li>✕ Accès aux modules premium — seuls les modules de l'offre gratuite restent actifs</li>
                    <li>✕ Stockage familial : <?= $premiumFamilyGb ?> Go → <?= $freeFamilyGb ?> Go</li>
                    <li>✕ Stockage personnel par membre : <?= $premiumPersonalGb ?> Go → <?= $freePersonalGb ?> Go</li>
                </ul>
            </div>

            <div class="loss-box warn">
                <div class="loss-title">Vos données ne sont pas supprimées tout de suite</div>
                <ul>
                    <li>⏳ Les données des modules premium restent conservées <strong><?= $graceDays ?> jours</strong><?= $purgeDate ? ' (jusqu\'au ' . $purgeDate . ')' : '' ?></li>
                    <li>🗑️ Sans réabonnement avant cette échéance, elles seront <strong>définitivement supprimées</strong></li>
                </ul>
            </div>

            <p style="font-size:.8rem;color:var(--text-muted);margin-bottom:1.5rem">
                Vous pouvez repasser en Premium à tout moment pendant ce délai pour retrouver l'accès complet et toutes vos données, sans rien perdre.
            </p>

            <div style="display:flex;flex-direction:column;gap:.6rem">
                <button type="button" class="btn btn-primary" onclick="document.getElementById('view-confirm').hidden=true;document.getElementById('view-choice').hidden=false;window.scrollTo(0,0)">
                    Annuler, je reste Premium
                </button>
                <form method="POST" action="<?= BASE_URL ?>/abonnement/confirm-free">
                    <?= \App\Core\Csrf::field() ?>
                    <button type="submit" class="btn btn-danger" style="width:100%">Confirmer l'offre gratuite limitée</button>
                </form>
            </div>
        </div>
    </div>

</div>
<script src="<?= ASSETS_URL ?>/js/actions-allowed.js?v=<?= APP_VERSION ?>"></script>
<script src="<?= ASSETS_URL ?>/js/actions.js?v=<?= APP_VERSION ?>"></script>
</body>
</html>
