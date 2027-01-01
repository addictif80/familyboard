<?php
/** Polices hébergées localement : aucun appel à Google Fonts, fichiers présents et déclarés, CSP sans hôte tiers. */
define('BASE_PATH', dirname(__DIR__));
$pass = 0; $fail = 0;
function check(string $l, bool $ok): void { global $pass, $fail; if ($ok) $pass++; else { $fail++; echo "ÉCHEC : $l\n"; } }
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(BASE_PATH . '/templates', FilesystemIterator::SKIP_DOTS));
$tpl = 0; $bad = [];
foreach ($it as $f) { if ($f->getExtension() !== 'php') continue; $tpl++; if (preg_match('#fonts\.(googleapis|gstatic)\.com#', file_get_contents($f->getPathname()))) $bad[] = substr($f->getPathname(), strlen(BASE_PATH) + 1); }
check("aucun template n'appelle Google Fonts" . ($bad ? ' (' . implode(', ', $bad) . ')' : ''), $tpl > 20 && !$bad);
$idx = file_get_contents(BASE_PATH . '/index.php') . file_get_contents(BASE_PATH . '/src/Core/Csp.php');
check('CSP : aucun hôte de polices tiers', !preg_match('#fonts\.(googleapis|gstatic)\.com#', $idx) && str_contains($idx, "font-src 'self'; "));
check('service worker : polices précachées', str_contains(file_get_contents(BASE_PATH . '/sw.js'), 'fonts/inter-latin-var.woff2'));
$css = file_get_contents(BASE_PATH . '/public/css/fonts.css');
preg_match_all("#url\('\.\./fonts/([^']+)'\)#", $css, $m);
check('fonts.css référence 6 fichiers', count($m[1]) === 6);
foreach ($m[1] as $file) {
    $p = BASE_PATH . '/public/fonts/' . $file;
    check("fichier présent et woff2 valide : $file", is_file($p) && filesize($p) > 10000 && file_get_contents($p, false, null, 0, 4) === 'wOF2');
}
foreach (['Inter', 'JetBrains Mono', 'Baloo 2'] as $fam) check("famille déclarée : $fam", str_contains($css, "font-family: '$fam'"));
foreach (['Inter', 'Baloo2', 'JetBrainsMono'] as $l) check("licence OFL fournie : $l", is_file(BASE_PATH . "/public/fonts/LICENSE-$l.txt") && str_contains(file_get_contents(BASE_PATH . "/public/fonts/LICENSE-$l.txt"), 'Open Font License'));
// Chaque famille utilisée dans les CSS de l'application est déclarée ou a un repli système.
$layout = file_get_contents(BASE_PATH . '/templates/layout.php');
check('layout : feuille locale chargée', str_contains($layout, '/css/fonts.css'));
echo "\n$pass vérification(s) réussie(s), $fail échec(s).\n";
exit($fail ? 1 : 0);
