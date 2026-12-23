<!DOCTYPE html>
<html lang="fr"<?= \App\Core\SeasonTheme::htmlAttr() ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Maintenance — <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Baloo+2:wght@600;700;800&family=JetBrains+Mono:wght@500;600&display=swap">
    <style>
        /*
          Layout : scène plein écran — halo d'aurore + 4 cercles d'écho en orbite derrière une carte
          vitrée centrale ; dans la carte, le mark "Cercles" flotte en 3D (perspective + rotateY lente),
          au-dessus du titre, du message et d'un badge "retour prévu" ; liseré de progression en pied de
          carte. Reprend la vraie identité FamilyBoard (public/icons/icon.svg, tokens violet/corail).
        */
        :root {
            --violet: #8F72FF;
            --coral: #FF6B5B;
            --bg: #EEF2F9;
            --card-bg: #ffffffd9;
            --card-border: #ffffff;
            --fg: #1B2844;
            --muted: #5A6B8C;
            --mono-chip: #ffffffb3;
            color-scheme: light;
        }
        @media (prefers-color-scheme: dark) {
            :root:not([data-theme="light"]) {
                --bg: #0C0F1A;
                --card-bg: #161B2ADE;
                --card-border: #2A3150;
                --fg: #E7EAF5;
                --muted: #97A2C2;
                --mono-chip: #11152099;
                color-scheme: dark;
            }
        }
        :root[data-theme="dark"] {
            --bg: #0C0F1A;
            --card-bg: #161B2ADE;
            --card-border: #2A3150;
            --fg: #E7EAF5;
            --muted: #97A2C2;
            --mono-chip: #11152099;
            color-scheme: dark;
        }

        * { box-sizing: border-box; }
        body {
            margin: 0; min-height: 100vh; display: grid; place-items: center;
            background: var(--bg); color: var(--fg);
            font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', sans-serif;
            padding: 2.5rem 1.5rem;
            position: relative;
            overflow-x: hidden;
        }

        /* ---------- Scène de fond : aurore + cercles d'écho en orbite ---------- */
        .scene { position: fixed; inset: 0; z-index: 0; overflow: hidden; }
        .aurora {
            position: absolute; inset: -25%;
            background:
                radial-gradient(38% 38% at 20% 22%, color-mix(in srgb, var(--violet) 38%, transparent) 0%, transparent 70%),
                radial-gradient(42% 42% at 82% 68%, color-mix(in srgb, var(--coral) 34%, transparent) 0%, transparent 70%),
                radial-gradient(30% 30% at 70% 15%, color-mix(in srgb, var(--violet) 22%, transparent) 0%, transparent 70%);
            filter: blur(6px) saturate(115%);
            animation: aurora-drift 22s ease-in-out infinite alternate;
        }
        @keyframes aurora-drift {
            from { transform: translate3d(-3%, -2%, 0) rotate(0deg) scale(1); }
            to   { transform: translate3d(3%, 3%, 0) rotate(6deg) scale(1.1); }
        }
        .echo-orbit { position: absolute; inset: 0; perspective: 1400px; }
        .echo { position: absolute; border-radius: 999px; opacity: .5; filter: blur(.5px); }
        .echo-1 { width: 15vmin; height: 15vmin; top: 14%; left: 10%; background: radial-gradient(circle at 35% 30%, var(--violet), transparent 72%); animation: orbit-a 26s ease-in-out infinite; }
        .echo-2 { width: 10vmin; height: 10vmin; top: 65%; left: 78%; background: radial-gradient(circle at 35% 30%, var(--coral), transparent 72%); animation: orbit-b 19s ease-in-out infinite; }
        .echo-3 { width: 7vmin;  height: 7vmin;  top: 78%; left: 16%; background: radial-gradient(circle at 35% 30%, var(--coral), transparent 72%); animation: orbit-c 23s ease-in-out infinite; }
        .echo-4 { width: 6vmin;  height: 6vmin;  top: 10%; left: 82%; background: radial-gradient(circle at 35% 30%, var(--violet), transparent 72%); animation: orbit-d 17s ease-in-out infinite; }
        @keyframes orbit-a { 0%,100% { transform: translate3d(0,0,0) rotateX(0deg); } 50% { transform: translate3d(2vmin,3vmin,40px) rotateX(10deg); } }
        @keyframes orbit-b { 0%,100% { transform: translate3d(0,0,0) rotateY(0deg); } 50% { transform: translate3d(-3vmin,-2vmin,30px) rotateY(-8deg); } }
        @keyframes orbit-c { 0%,100% { transform: translate3d(0,0,0); } 50% { transform: translate3d(2.5vmin,-3vmin,0); } }
        @keyframes orbit-d { 0%,100% { transform: translate3d(0,0,0); } 50% { transform: translate3d(-2vmin,2.5vmin,0); } }

        /* ---------- Carte vitrée ---------- */
        main {
            position: relative; z-index: 1; width: min(460px, 100%);
            background: var(--card-bg); border: 1px solid var(--card-border);
            border-radius: 28px; padding: 2.6rem 2.1rem 2.1rem;
            backdrop-filter: blur(18px) saturate(140%);
            box-shadow: 0 24px 70px -28px color-mix(in srgb, var(--violet) 55%, #000 0%), 0 2px 0 color-mix(in srgb, #fff 40%, transparent);
            text-align: center;
            animation: card-rise .7s cubic-bezier(.2,.8,.2,1) both;
        }
        @keyframes card-rise { from { opacity: 0; transform: translateY(14px) scale(.98); } to { opacity: 1; transform: none; } }

        .eyebrow {
            font-family: 'JetBrains Mono', monospace; font-size: .68rem; letter-spacing: .14em;
            text-transform: uppercase; color: var(--muted); display: inline-flex; align-items: center; gap: .45rem;
            margin-bottom: 1.35rem;
        }
        .eyebrow .dot { width: 6px; height: 6px; border-radius: 50%; background: var(--coral); animation: pulse 1.6s ease-in-out infinite; }
        @keyframes pulse { 0%,100% { opacity: .35; transform: scale(.85); } 50% { opacity: 1; transform: scale(1.15); } }

        /* ---------- Mark "Cercles" en scène 3D ---------- */
        .mark-stage { perspective: 900px; width: 108px; height: 108px; margin: 0 auto 1.6rem; }
        .mark {
            width: 100%; height: 100%; transform-style: preserve-3d;
            animation: mark-float 6s ease-in-out infinite;
            filter: drop-shadow(0 18px 26px color-mix(in srgb, var(--violet) 45%, transparent));
        }
        .mark svg { width: 100%; height: 100%; display: block; }
        @keyframes mark-float {
            0%, 100% { transform: rotateY(-16deg) rotateX(6deg) translateY(0); }
            50%      { transform: rotateY(16deg) rotateX(-4deg) translateY(-8px); }
        }

        h1 {
            font-family: 'Baloo 2', 'Inter', sans-serif; font-weight: 700; font-size: 1.58rem;
            margin: 0 0 .7rem; text-wrap: balance;
        }
        p.message {
            color: var(--fg); font-size: 1.02rem; line-height: 1.55; margin: 0 0 1.4rem;
            white-space: pre-wrap;
        }

        .chip {
            display: inline-flex; align-items: center; gap: .5rem;
            font-family: 'JetBrains Mono', monospace; font-size: .78rem; font-weight: 500;
            background: var(--mono-chip); border: 1px solid var(--card-border); color: var(--muted);
            padding: .5rem .85rem; border-radius: 999px; margin-bottom: 1.5rem;
        }
        .chip strong { color: var(--fg); font-variant-numeric: tabular-nums; }

        .progress { height: 4px; border-radius: 999px; background: color-mix(in srgb, var(--violet) 14%, transparent); overflow: hidden; margin-bottom: 1.1rem; }
        .progress-bar { height: 100%; width: 40%; border-radius: inherit; background: linear-gradient(90deg, var(--violet), var(--coral)); animation: progress-slide 2.4s ease-in-out infinite; }
        @keyframes progress-slide { 0% { transform: translateX(-100%); } 100% { transform: translateX(250%); } }

        .footnote { font-size: .82rem; color: var(--muted); margin: 0; }

        @media (prefers-reduced-motion: reduce) {
            .aurora, .echo, .mark, main, .eyebrow .dot, .progress-bar { animation: none !important; }
            .mark { transform: rotateY(-16deg) rotateX(6deg); }
        }

        @media (max-width: 420px) {
            main { padding: 2.1rem 1.4rem 1.7rem; border-radius: 22px; }
            h1 { font-size: 1.36rem; }
        }
    </style>
    <?= \App\Core\SeasonTheme::headTags() ?>
</head>
<body>

<div class="scene" aria-hidden="true">
    <div class="aurora"></div>
    <div class="echo-orbit">
        <div class="echo echo-1"></div>
        <div class="echo echo-2"></div>
        <div class="echo echo-3"></div>
        <div class="echo echo-4"></div>
    </div>
</div>

<main>
    <div class="eyebrow"><span class="dot" aria-hidden="true"></span> <?= htmlspecialchars(APP_NAME) ?> · hors ligne</div>

    <div class="mark-stage" aria-hidden="true">
        <div class="mark">
            <svg viewBox="0 0 100 100">
                <defs>
                    <linearGradient id="fbMarkGradient" x1="0" y1="0" x2="1" y2="1">
                        <stop offset="0%" stop-color="#8F72FF"/>
                        <stop offset="100%" stop-color="#FF6B5B"/>
                    </linearGradient>
                </defs>
                <rect width="100" height="100" rx="22" fill="url(#fbMarkGradient)"/>
                <g fill="#fff" fill-opacity=".95">
                    <circle cx="40" cy="58" r="17"/>
                    <circle cx="62" cy="62" r="13"/>
                    <circle cx="66" cy="40" r="9"/>
                    <circle cx="48" cy="34" r="7"/>
                </g>
            </svg>
        </div>
    </div>

    <h1>Maintenance en cours</h1>
    <p class="message"><?= htmlspecialchars($maintenance['message'] ?? '') ?></p>

    <?php if (!empty($maintenance['until'])): ?>
        <div class="chip">↻ Retour prévu <strong><?= htmlspecialchars(date('H:i', strtotime($maintenance['until'] . ' UTC'))) ?></strong> le <?= htmlspecialchars(date('d/m/Y', strtotime($maintenance['until'] . ' UTC'))) ?></div>
    <?php endif; ?>

    <div class="progress" aria-hidden="true"><div class="progress-bar"></div></div>

    <p class="footnote">Vos données sont en sécurité. Merci de votre patience 💜</p>
</main>
</body>
</html>
