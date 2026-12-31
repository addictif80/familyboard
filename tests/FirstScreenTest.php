<?php
/** Premier écran allégé : bandeau d'installation discret et visite guidée sans doublon (vérifications statiques du câblage). */
define('BASE_PATH', dirname(__DIR__));
$pass = 0; $fail = 0;
function check(string $l, bool $ok): void { global $pass, $fail; if ($ok) $pass++; else { $fail++; echo "ÉCHEC : $l\n"; } }
$r = fn(string $f) => file_get_contents(BASE_PATH . '/' . $f);

$layout = $r('templates/layout.php'); $app = $r('public/js/app.js'); $tour = $r('templates/partials/tour_modal.php'); $ctl = $r('src/Controllers/TourController.php');
check('bandeau : bouton de fermeture', str_contains($layout, 'id="pwa-onboarding-close"'));
check('bandeau : pas avant la 3e page', str_contains($app, 'PWA_BANNER_MIN_PAGES = 3'));
check('bandeau : masqué 14 jours après ✕', str_contains($app, 'PWA_BANNER_HIDE_DAYS = 14') && str_contains($app, 'fb-pwa-banner-hidden-until'));
check('bandeau : jamais avec la visite guidée automatique', str_contains($app, 'window.__fbTourAuto === true') && str_contains($tour, 'window.__fbTourAuto = !!autoKey'));
check('visite : le drapeau est posé avant app.js', strpos($layout, 'partials/tour_modal.php') < strpos($layout, '/js/app.js?v='));
check('visite du tableau de bord : marque aussi « global »', (bool)preg_match("/=== 'dashboard'\)\s*User::markTourSeen\(\(int\)\\\$user\['id'\], 'global'\)/", $ctl));
check('visite : la session est rafraîchie après marquage', str_contains($ctl, "\$_SESSION['user']['tours_seen']"));

echo "\n$pass vérification(s) réussie(s), $fail échec(s).\n";
exit($fail ? 1 : 0);
