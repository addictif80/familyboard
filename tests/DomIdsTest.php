<?php
/**
 * Identifiants du DOM : chaque « document.getElementById('x').… » (déréférencé sans contrôle) d'un script de module doit avoir son élément dans les gabarits du module.
 *
 * Contexte : l'assistant de saisie (23/12) a supprimé des boutons (#event-delete-btn du calendrier, #custody-event-delete-btn de la garde) ou renommé des titres
 * (#treatment-modal-title des traitements) que le JavaScript référençait encore : « Cannot read properties of null » à l'ouverture du formulaire, donc création
 * impossible, et aucun test ne le voyait. Ce test relit les sources : un élément disparu du gabarit alors que le script l'utilise fait échouer la suite.
 * Limites : ne voit que les identifiants littéraux ; les identifiants construits (préfixes PHP) sont listés dans $dynamic.
 */
$root = dirname(__DIR__);
$pass = 0; $fail = 0;
function check(string $l, bool $ok): void { global $pass, $fail; if ($ok) $pass++; else { $fail++; echo "ÉCHEC : $l\n"; } }
function rd(string $f): string { return (string)@file_get_contents($f); }
function tpl(string $dir): string {
    $out = '';
    if (!is_dir($dir)) return $out;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) if ($f->getExtension() === 'php') $out .= rd($f->getPathname()) . "\n";
    return $out;
}
function defs(string $t): array {
    $d = [];
    foreach ([
        '/\bid=\\\\?["\']([\w-]+)\\\\?["\']/', '/\bid:\s*[\'"]([\w-]+)[\'"]/', '/\.id\s*=\s*[\'"]([\w-]+)[\'"]/',
        '/setAttribute\(\s*[\'"]id[\'"]\s*,\s*[\'"]([\w-]+)[\'"]/', '/titleId\'\s*=>\s*\'([\w-]+)\'/',
    ] as $re) if (preg_match_all($re, $t, $m)) foreach ($m[1] as $i) $d[$i] = true;
    if (preg_match_all('/wizardStart\(\s*\'([\w-]+)\'/', $t, $m)) foreach ($m[1] as $i) { $d[$i] = true; $d[$i . '-title'] = true; }
    if (preg_match_all('/modalHeader\(\s*\'([\w-]+)\'/', $t, $m)) foreach ($m[1] as $i) $d[$i] = true;
    return $d;
}
/** Préfixes d'identifiants construits côté serveur ou en JS (préfixe PHP ou gabarit JS). */
function dynPrefixes(string $t): array {
    $p = [];
    foreach (['/\bid=\\\\?["\']([\w-]+)<\?/', '/\bid=\\\\?["\']([\w-]+)\$\{/', '/\bid=\\\\?["\']([\w-]+)[\'"]\s*[.+]/'] as $re) if (preg_match_all($re, $t, $m)) foreach ($m[1] as $i) $p[] = $i;
    return $p;
}
$dynamic = ['entry-custody', 'doctor-custody'];            // health : identifiants construits avec un préfixe PHP (-custody-toggle)
$common = '';
foreach (glob("$root/templates/partials/*.php") ?: [] as $f) $common .= rd($f) . "\n";
$common .= rd("$root/templates/layout.php") . rd("$root/src/Core/Ui.php");
$tdirs = array_map('basename', glob("$root/templates/*", GLOB_ONLYDIR) ?: []);
$explicit = ['vaultwarden-vault' => ['vault_passwords'], 'document' => ['documents'], 'warranty' => ['warranties'], 'twodoc' => ['documents', 'warranties', 'health', 'medication']];

$chained = '/document\.getElementById\(\s*[\'"]([\w-]+)[\'"]\s*\)\.(?:style|value|textContent|innerHTML|checked|disabled|classList|focus|click|open|hidden|options|files|dataset|src|href)\b/';
$missing = []; $modules = 0; $ids = 0;

// 1. scripts de module ↔ gabarits du même nom
foreach (glob("$root/public/js/*.js") ?: [] as $js) {
    $n = basename($js, '.js');
    if (preg_match('/^(actions|app|quill|admin|kiosk|wizard|seasons|quick-actions|tone-check|bw-crypto|ai_assistant|family-wall|onboarding|album-public|additions-guest|dashboard)/', $n)) continue;
    $dirs = $explicit[$n] ?? array_values(array_filter($tdirs, fn($d) => $d === $n || $d === str_replace('-', '_', $n) || $d === $n . 's' || rtrim($d, 's') === $n));
    if (!$dirs) continue;
    $modules++;
    $text = $common . rd($js);
    foreach ($dirs as $d) $text .= tpl("$root/templates/$d");
    $text .= rd("$root/templates/$n.php");
    $defined = defs($text); $dyn = array_merge($dynamic, dynPrefixes($text));
    $src = rd($js);
    if (!preg_match_all($chained, $src, $mm, PREG_SET_ORDER)) continue;
    foreach ($mm as $m) {
        $id = $m[1]; $ids++;
        if (isset($defined[$id])) continue;
        foreach ($dyn as $p) if (str_starts_with($id, $p)) continue 2;
        $missing["$n.js"][$id] = true;
    }
}
// 2. scripts en ligne des gabarits d'un module (ids définis dans le même dossier ou dans les scripts du module)
foreach ($tdirs as $d) {
    if ($d === 'admin') continue;
    $text = $common . tpl("$root/templates/$d");
    foreach (glob("$root/public/js/{$d}*.js") ?: [] as $js) $text .= rd($js);
    $defined = defs($text); $dyn = array_merge($dynamic, dynPrefixes($text));
    foreach (glob("$root/templates/$d/*.php") ?: [] as $f) {
        if (!preg_match_all($chained, rd($f), $mm, PREG_SET_ORDER)) continue;
        foreach ($mm as $m) {
            $id = $m[1]; $ids++;
            if (isset($defined[$id])) continue;
            foreach ($dyn as $p) if (str_starts_with($id, $p)) continue 2;
            $missing["templates/$d/" . basename($f)][$id] = true;
        }
    }
}
$report = [];
foreach ($missing as $f => $set) $report[] = $f . ' : ' . implode(', ', array_keys($set));
check("$modules scripts de module et $ids références d'identifiants vérifiés" . ($report ? ' — éléments absents du gabarit : ' . implode(' | ', $report) : ''), !$report);
check('la vérification lit bien des références (garde-fou contre une regex devenue aveugle)', $ids > 200 && $modules > 25);

// Les deux boutons de suppression restaurés existent (et pas seulement un id quelconque)
check('calendrier : #event-delete-btn présent dans le gabarit', str_contains(rd("$root/templates/calendar/index.php"), 'id="event-delete-btn"'));
check('garde : #custody-event-delete-btn présent dans le gabarit', str_contains(rd("$root/templates/custody/index.php"), 'id="custody-event-delete-btn"'));
check('traitements : le titre référencé est celui de l\'assistant (modal-treatment-title)', str_contains(rd("$root/templates/medication/index.php"), "getElementById('modal-treatment-title')") && !str_contains(rd("$root/templates/medication/index.php"), "getElementById('treatment-modal-title')"));
// Les enregistrements dont le bouton d'envoi n'a plus d'identifiant ne doivent pas le déréférencer directement.
$noBtn = [];
foreach (['album.js' => 'album-create-save-btn', 'coparent.js' => 'cp-link-modal-submit', 'document.js' => 'doc-save-btn', 'links.js' => 'link-modal-submit', 'warranty.js' => 'wm-save-btn'] as $f => $id) {
    $s = rd("$root/public/js/$f");
    if (!preg_match('/getElementById\(\'' . preg_quote($id, '/') . '\'\)\s*\|\|\s*document\.createElement/', $s)) $noBtn[] = $f;
}
check('scripts d\'enregistrement : repli sur un bouton détaché quand le bouton d\'envoi n\'existe plus' . ($noBtn ? ' — ' . implode(', ', $noBtn) : ''), !$noBtn);

echo "\nIdentifiants du DOM : $pass vérification(s) réussie(s), $fail échec(s)\n";
exit($fail ? 1 : 0);
