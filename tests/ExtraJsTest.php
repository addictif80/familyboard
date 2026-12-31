<?php
/**
 * Scripts de page ($extraJs) : un gabarit ne doit pas REMPLACER la liste posée par son contrôleur, et chaque script listé doit exister.
 * Régression constatée sur l'instance : templates/baby/index.php faisait `$extraJs = ['wizard.js']` alors que BabyController posait ['baby.js'] ;
 * baby.js n'était donc jamais chargé, BabyApp n'existait pas et tout le module Bébé était inerte (aucune erreur côté serveur, aucun test pour le voir).
 */
$root = dirname(__DIR__);
$pass = 0; $fail = 0;
function check(string $l, bool $ok): void { global $pass, $fail; if ($ok) $pass++; else { $fail++; echo "ÉCHEC : $l\n"; } }

$exists = fn(string $js): bool => is_file($root . '/public/js/' . $js);
$controllers = array_merge(glob($root . '/src/Controllers/*.php'), glob($root . '/src/Controllers/*/*.php'));
$withList = 0; $templatesChecked = 0;
foreach ($controllers as $c) {
    $src = (string)file_get_contents($c);
    if (!preg_match_all('/\$extraJs\s*=\s*\[([^\]]*)\]/', $src, $m)) continue;
    $withList++;
    $names = [];
    foreach ($m[1] as $list) { preg_match_all("/['\"]([^'\"]+\.js)['\"]/", $list, $n); $names = array_merge($names, $n[1]); }
    foreach ($names as $js) check(basename($c) . " : le script « $js » existe dans public/js", $exists($js));
    preg_match_all("#templates/([a-z0-9_\-/]+\.php)#i", $src, $t);
    foreach (array_unique($t[1]) as $tpl) {
        $f = "$root/templates/$tpl";
        if (!is_file($f)) continue;
        $templatesChecked++;
        foreach (preg_split('/\R/', (string)file_get_contents($f)) as $line) {
            if (preg_match('/^\s*\$extraJs\s*=(.*)$/', $line, $mm)) {
                check("$tpl : n'écrase pas la liste du contrôleur (" . basename($c) . ") — doit se référer à \$extraJs", str_contains($mm[1], '$extraJs'));
            }
        }
    }
}
check('au moins un contrôleur pose une liste de scripts (le test regarde bien quelque chose)', $withList >= 1 && $templatesChecked >= 1);
// Tous les scripts cités dans les gabarits existent aussi
foreach (glob($root . '/templates/*/*.php') as $f) {
    foreach (preg_split('/\R/', (string)file_get_contents($f)) as $line) {
        if (preg_match('/^\s*\$extraJs\s*=\s*\[([^\]]*)\]/', $line, $mm)) {
            preg_match_all("/['\"]([^'\"]+\.js)['\"]/", $mm[1], $n);
            foreach ($n[1] as $js) check(str_replace($root . '/templates/', '', $f) . " : le script « $js » existe dans public/js", $exists($js));
        }
    }
}
echo "\n$pass vérification(s) réussie(s), $fail échec(s).\n";
exit($fail ? 1 : 0);
