<?php
/**
 * Sonde de restauration : les valeurs chiffrées lues dans la base restaurée (une par ligne sur l'entrée standard)
 * se déchiffrent-elles avec la clé SAUVEGARDÉE (app_key.json) ? Sans cela, une « bonne » restauration laisserait le mot de
 * passe LDAP, les secrets 2FA… illisibles.
 * Usage : php restore-probe.php APP_KEY_JSON < valeurs.txt   — sortie : « OK n/n » ou « ECHEC k/n », code de sortie 0/1.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$app = dirname(__DIR__);
$key = json_decode((string)@file_get_contents($argv[1] ?? ''), true);
if (!is_array($key)) { echo "ECHEC clé sauvegardée illisible\n"; exit(1); }

$base = sys_get_temp_dir() . '/fbprobe_' . bin2hex(random_bytes(4));
mkdir($base . '/storage', 0700, true);
define('BASE_PATH', $base);   // Crypto cherche storage/app_key.bin sous BASE_PATH quand la constante n'est pas définie
if (($key['source'] ?? '') === 'constant') define('APP_ENCRYPTION_KEY', (string)$key['value']);
elseif (($key['source'] ?? '') === 'file') file_put_contents($base . '/storage/app_key.bin', base64_decode((string)$key['value']));
else { echo "ECHEC aucune clé dans la sauvegarde\n"; exit(1); }
require $app . '/src/Core/Crypto.php';

$total = 0; $bad = 0;
while (($line = fgets(STDIN)) !== false) {
    $v = rtrim($line, "\r\n");
    if (!str_starts_with($v, 'v1:')) continue;
    $total++;
    if (\App\Core\Crypto::decrypt($v) === null) $bad++;
}
// nettoyage du dossier temporaire
@unlink($base . '/storage/app_key.bin'); @rmdir($base . '/storage'); @rmdir($base);
echo $bad === 0 ? "OK $total/$total\n" : "ECHEC $bad/$total illisible(s)\n";
exit($bad === 0 ? 0 : 1);
