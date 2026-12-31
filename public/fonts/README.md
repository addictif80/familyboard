# Polices hébergées localement

Inter (variable, 300–800), Baloo 2 (500, 600, 700, 800) et JetBrains Mono (variable, 400–700), sous licence SIL OFL 1.1 (fichiers
`LICENSE-*.txt`). Sous-ensemble **latin** uniquement (couvre le français, œ et les symboles usuels) ; les autres caractères retombent
sur la police du système. Source : paquets npm `@fontsource-variable/inter`, `@fontsource/baloo-2`, `@fontsource-variable/jetbrains-mono`
(version 6.0.2). Déclarées dans `public/css/fonts.css`.

Pourquoi : charger les polices depuis Google transmettait l'adresse IP et l'agent de chaque visiteur à un tiers (RGPD) et empêchait
l'affichage correct hors ligne.
