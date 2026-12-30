<?php
/**
 * Chiffre au repos les secrets enregistrés en clair dans app_settings (App\Models\AppSetting::SECRET_KEYS) : clés Stripe, jeton
 * Vaultwarden, clés d'API, mot de passe SMTP, secret et jeton abmailserver, clé privée VAPID.
 *
 *   php tools/encrypt-secrets.php            état : quels secrets sont encore en clair (jamais leurs valeurs)
 *   php tools/encrypt-secrets.php --run      les chiffre
 *
 * Ils sont de toute façon chiffrés à leur prochaine lecture ou écriture ; cet outil sert à ne pas attendre.
 * AVANT : définir APP_ENCRYPTION_KEY (config.local.php) et sauvegarder la clé (docs/SAUVEGARDE.md) — perdue, les secrets chiffrés sont
 * illisibles et doivent être ressaisis dans /admin. Pas de rotation de clé : changer la clé rend les secrets existants illisibles.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Accès refusé : ce script ne peut être exécuté qu\'en ligne de commande.');
}
require dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});
use App\Core\Crypto;
use App\Models\AppSetting;

$run = ($argv[1] ?? '') === '--run';
if (!Crypto::keyIsPersistent()) {
    fwrite(STDERR, "Clé de chiffrement non persistante (ni APP_ENCRYPTION_KEY, ni storage/app_key.bin lisible) : rien n'est modifié.\n");
    exit(2);
}
echo 'Clé de chiffrement : ' . ((defined('APP_ENCRYPTION_KEY') && APP_ENCRYPTION_KEY !== '') ? 'définie explicitement (APP_ENCRYPTION_KEY)' : 'fichier storage/app_key.bin (à sauvegarder ; mieux : définir APP_ENCRYPTION_KEY)') . "\n";
$plain = AppSetting::plaintextSecrets();
if (!$plain) { echo "Aucun secret en clair.\n"; exit(0); }
echo count($plain) . " secret(s) en clair : " . implode(', ', $plain) . "\n";
if (!$run) { echo "Relancer avec --run pour les chiffrer.\n"; exit(1); }
$done = AppSetting::encryptPlaintextSecrets();
echo count($done) . " secret(s) chiffré(s) : " . implode(', ', $done) . "\n";
$left = AppSetting::plaintextSecrets();
if ($left) { echo "ENCORE EN CLAIR : " . implode(', ', $left) . "\n"; exit(1); }
echo "Terminé.\n";
