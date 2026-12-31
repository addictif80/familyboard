<?php
/** En-tête de la page d'accueil : menu ☰ accessible sur petit écran (vérifications statiques ; le rendu est dans tests/e2e/landing_mobile.js). */
define('BASE_PATH', dirname(__DIR__));
$pass = 0; $fail = 0;
function check(string $l, bool $ok): void { global $pass, $fail; if ($ok) $pass++; else { $fail++; echo "ÉCHEC : $l\n"; } }
$tpl = file_get_contents(BASE_PATH . '/templates/landing.php'); $css = file_get_contents(BASE_PATH . '/public/css/landing.css');
check('bouton de menu avec libellé et aria-expanded', str_contains($tpl, 'id="landing-burger"') && str_contains($tpl, 'aria-expanded="false"') && str_contains($tpl, 'aria-controls="landing-menu"'));
check('le panneau cible existe', str_contains($tpl, 'id="landing-menu"'));
check('Échap et clic extérieur referment le menu', str_contains($tpl, "e.key === 'Escape'") && str_contains($tpl, '!nav.contains(e.target)'));
check('le bouton est masqué sur grand écran', (bool)preg_match('/\.landing-burger\s*\{[^}]*display:\s*none/s', $css));
check('liens masqués puis ouverts sur petit écran', str_contains($css, '.landing-nav.menu-open .landing-nav-actions .landing-nav-link'));
check('inscription toujours visible, libellé court sous 400 px', str_contains($css, '.landing-nav-cta-more { display: none; }') && str_contains($tpl, 'landing-nav-cta-more'));
foreach (['Garde partagée', 'Fonctionnalités', 'FAQ', 'Connexion'] as $l) check("lien « $l » conservé", str_contains($tpl, '>' . $l . '</a>'));
echo "\n$pass vérification(s) réussie(s), $fail échec(s).\n";
exit($fail ? 1 : 0);
