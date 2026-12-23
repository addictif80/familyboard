<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Maintenance — FamilyBoard</title>
    <style>
        :root { --bg: #f6f7f9; --fg: #1b2230; --muted: #5e6878; --card-bg: #ffffffcc; --card-border: #e4e6ec; }
        @media (prefers-color-scheme: dark) { :root { --bg: #0b0e16; --fg: #e6e9f0; --muted: #9aa4b6; --card-bg: #161b29cc; --card-border: #262c3e; } }

        * { box-sizing: border-box; }
        body {
            margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 1.5rem;
            background: var(--bg); color: var(--fg); font: 16px/1.5 system-ui, -apple-system, 'Segoe UI', sans-serif;
            overflow: hidden; position: relative;
        }

        /* Halo dégradé animé en fond, derrière la carte */
        .glow {
            position: fixed; inset: -20%; z-index: 0; pointer-events: none;
            background:
                radial-gradient(circle at 25% 25%, #4f46e544 0%, transparent 45%),
                radial-gradient(circle at 75% 70%, #ec489944 0%, transparent 45%);
            animation: drift 16s ease-in-out infinite alternate;
            filter: blur(10px);
        }
        @keyframes drift {
            from { transform: translate3d(-2%, -1%, 0) scale(1); }
            to   { transform: translate3d(2%, 2%, 0) scale(1.08); }
        }

        main { position: relative; z-index: 1; max-width: 460px; text-align: center; }

        /* Cube 3D animé */
        .cube-stage { perspective: 600px; width: 72px; height: 72px; margin: 0 auto 1.75rem; }
        .cube {
            width: 100%; height: 100%; position: relative; transform-style: preserve-3d;
            animation: spin 9s linear infinite;
        }
        .cube-face {
            position: absolute; width: 72px; height: 72px; display: grid; place-items: center;
            background: linear-gradient(135deg, #4f46e5, #7c6cf0); color: #fff; font-weight: 700; font-size: 1.1rem;
            border-radius: 14px; opacity: .92; box-shadow: 0 0 24px #4f46e555 inset;
        }
        .cube-face.front  { transform: translateZ(36px); }
        .cube-face.back   { transform: translateZ(-36px) rotateY(180deg); background: linear-gradient(135deg, #ec4899, #f97316); }
        .cube-face.right  { transform: rotateY(90deg) translateZ(36px); background: linear-gradient(135deg, #06b6d4, #4f46e5); }
        .cube-face.left   { transform: rotateY(-90deg) translateZ(36px); background: linear-gradient(135deg, #06b6d4, #4f46e5); }
        .cube-face.top    { transform: rotateX(90deg) translateZ(36px); background: linear-gradient(135deg, #7c6cf0, #ec4899); }
        .cube-face.bottom { transform: rotateX(-90deg) translateZ(36px); background: linear-gradient(135deg, #7c6cf0, #ec4899); }
        @keyframes spin {
            from { transform: rotateX(-18deg) rotateY(0deg); }
            to   { transform: rotateX(-18deg) rotateY(360deg); }
        }

        .card {
            background: var(--card-bg); border: 1px solid var(--card-border); border-radius: 18px;
            padding: 2rem 1.75rem; backdrop-filter: blur(6px);
            animation: float 4s ease-in-out infinite;
        }
        @keyframes float {
            0%, 100% { transform: translateY(0); }
            50%      { transform: translateY(-6px); }
        }

        h1 { font-size: 1.4rem; margin: 0 0 .6rem; }
        p { color: var(--muted); margin: .4rem 0; }
        p.message { color: var(--fg); font-size: 1.02rem; white-space: pre-wrap; }

        /* Visiteurs/appareils qui préfèrent moins d'animation : cube et halo figés */
        @media (prefers-reduced-motion: reduce) {
            .cube, .glow, .card { animation: none; }
            .cube { transform: rotateX(-18deg) rotateY(28deg); }
        }
    </style>
</head>
<body>
<div class="glow" aria-hidden="true"></div>
<main>
    <div class="cube-stage" aria-hidden="true">
        <div class="cube">
            <div class="cube-face front">FB</div>
            <div class="cube-face back"></div>
            <div class="cube-face right"></div>
            <div class="cube-face left"></div>
            <div class="cube-face top"></div>
            <div class="cube-face bottom"></div>
        </div>
    </div>
    <div class="card">
        <h1>Maintenance en cours</h1>
        <p class="message"><?= htmlspecialchars($maintenance['message'] ?? '') ?></p>
        <?php if (!empty($maintenance['until'])): ?>
            <p>Retour prévu vers <?= htmlspecialchars(date('H:i', strtotime($maintenance['until'] . ' UTC'))) ?> (le <?= htmlspecialchars(date('d/m/Y', strtotime($maintenance['until'] . ' UTC'))) ?>).</p>
        <?php endif; ?>
        <p>Vos données sont en sécurité. Merci de votre patience.</p>
    </div>
</main>
</body>
</html>
