<?php
/** Album public par lien : les photos passent par une route à jeton (câblage statique ; le rendu réel est vérifié sur l'instance d'essai). */
define('BASE_PATH', dirname(__DIR__));
$pass = 0; $fail = 0;
function check(string $l, bool $ok): void { global $pass, $fail; if ($ok) $pass++; else { $fail++; echo "ÉCHEC : $l\n"; } }
$r = fn(string $f) => file_get_contents(BASE_PATH . '/' . $f);
$idx = $r('index.php'); $ctl = $r('src/Controllers/AlbumController.php'); $tpl = $r('templates/album/public.php'); $js = $r('public/js/album-public.js');
check('route GET /album/:token/photo/:photoId', str_contains($idx, "get('/album/:token/photo/:photoId', [AlbumController::class, 'publicPhoto']"));
check('jeton non révoqué exigé', (bool)preg_match('/function publicPhoto.*?findValidByToken/s', $ctl));
check('la photo doit appartenir à l\'album du lien', (bool)preg_match("/function publicPhoto.*?\\\$photo\['album_id'\] === \(int\)\\\$link\['album_id'\]/s", $ctl));
check('seules des images (hors SVG) sont servies', str_contains($ctl, "str_starts_with(\$mime, 'image/')") && str_contains($ctl, "image/svg+xml"));
check('nosniff', (bool)preg_match("/function publicPhoto.*?X-Content-Type-Options: nosniff/s", $ctl));
check('la page publique n\'utilise plus le chemin brut', !str_contains($tpl, "\$photo['image_path']") && str_contains($tpl, '/photo/<?= (int)$photo[\'id\'] ?>'));
check('l\'envoi par invité affiche l\'URL à jeton', str_contains($js, 'result.public_url') && !str_contains($js, '${result.image_path}'));
check('migration : chemin restreint à /public/uploads/<nom>', str_contains($r('src/Core/StorageBackfill.php'), '#^/public/uploads/[A-Za-z0-9._-]+$#'));
check('migration : retour arrière automatique et manifeste', str_contains($r('src/Core/StorageBackfill.php'), 'ÉCHEC DU RETOUR ARRIÈRE') && str_contains($r('src/Core/StorageBackfill.php'), 'manifestAppend'));
check('script de retour arrière présent', is_file(BASE_PATH . '/scripts/rollback_uploads_migration.php'));
check('procédure documentée', is_file(BASE_PATH . '/docs/MIGRATION_UPLOADS.md'));
echo "\n$pass vérification(s) réussie(s), $fail échec(s).\n";
exit($fail ? 1 : 0);
