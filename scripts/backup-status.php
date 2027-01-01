<?php
/**
 * Fusionne un morceau d'état (JSON) dans le fichier d'état des sauvegardes lu par /admin (Santé).
 * Usage : php backup-status.php FICHIER_ETAT 'JSON_A_FUSIONNER'
 * Écriture atomique ; les clés absentes du morceau sont conservées (ex. dernier exercice de restauration réussi).
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
[$_, $file, $patch] = $argv + [null, null, null];
if (!$file || !$patch) { fwrite(STDERR, "usage : backup-status.php FICHIER JSON\n"); exit(2); }
$new = json_decode($patch, true);
if (!is_array($new)) { fwrite(STDERR, "JSON invalide\n"); exit(2); }
$old = is_file($file) ? (json_decode((string)file_get_contents($file), true) ?: []) : [];
$merged = array_replace($old, $new);
$dir = dirname($file);
if (!is_dir($dir)) mkdir($dir, 0750, true);
$tmp = $file . '.tmp';
file_put_contents($tmp, json_encode($merged, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
chmod($tmp, 0640);
rename($tmp, $file);
