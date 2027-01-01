<?php
/**
 * Chiffrement au repos des secrets de app_settings (AppSetting::SECRET_KEYS).
 *
 * Constat avant correction : clés Stripe, jeton Vaultwarden, clés d'API, mot de passe SMTP, secret et jeton abmailserver, clé privée
 * VAPID stockés EN CLAIR — une sauvegarde ou un dump de la base les exposait. Seul le mot de passe LDAP était chiffré.
 *
 * Utilise la base configurée avec des clés de test aléatoires (supprimées à la fin). Usage : php tests/AppSettingSecretsTest.php
 */
$root = dirname(__DIR__);
putenv('APP_KEY=' . bin2hex(random_bytes(32)));   // clé explicite : le test ne touche pas storage/app_key.bin
require $root . '/config/config.php';
spl_autoload_register(function (string $class) use ($root) {
    if (str_starts_with($class, 'App\\')) { $f = $root . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php'; if (is_file($f)) require $f; }
});
use App\Core\Crypto;
use App\Core\Database;
use App\Models\AppSetting;

$fail = 0; $pass = 0;
$check = function (bool $ok, string $msg) use (&$fail, &$pass) { if ($ok) { $pass++; } else { echo "✗ $msg\n"; $fail++; } };

// ── Statique ──
$expected = ['stripe_secret_key', 'stripe_webhook_secret', 'vaultwarden_admin_token', 'tavily_api_key', 'meteofrance_api_key', 'onemin_api_key', 'vapid_private_key', 'smtp_password', 'abmail_webhook_secret', 'abmail_api_token'];
$check(!array_diff($expected, AppSetting::SECRET_KEYS), 'les 10 réglages sensibles sont déclarés secrets : manque ' . implode(', ', array_diff($expected, AppSetting::SECRET_KEYS)));
foreach (['stripe_publishable_key', 'vapid_public_key', 'storage_ldap_bind_password'] as $k) $check(!AppSetting::isSecret($k), "$k n'est pas dans la liste (clé publique, ou déjà chiffré par StorageSettings)");
$src = '';
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/src', FilesystemIterator::SKIP_DOTS)) as $f) {
    if ($f->getExtension() === 'php' && !str_ends_with($f->getPathname(), 'Models/AppSetting.php')) $src .= file_get_contents($f->getPathname());
}
$raw = [];
foreach (AppSetting::SECRET_KEYS as $k) if (preg_match('/(FROM|INTO|UPDATE)\s+app_settings[^;]{0,120}' . preg_quote($k, '/') . '/s', $src)) $raw[] = $k;
$check(!$raw, 'aucun accès SQL direct à un secret en contournant AppSetting : ' . implode(', ', $raw));

// ── Avec la base ──
try { Database::getInstance(); Database::fetch('SELECT 1 FROM app_settings LIMIT 1'); }
catch (Throwable $e) { echo "(ignoré : base ou table app_settings indisponible)\n"; echo "Secrets : $pass vérification(s) réussie(s), $fail échec(s)\n"; exit($fail ? 1 : 0); }

$rand = bin2hex(random_bytes(3));
$k1 = "test_secret_{$rand}_a"; $k2 = "test_secret_{$rand}_b"; $k3 = "test_secret_{$rand}_c"; $plainKey = "test_plain_{$rand}";
foreach ([$k1, $k2, $k3] as $k) AppSetting::registerSecretKey($k);
$rawValue = fn (string $k) => Database::fetch('SELECT `value` FROM app_settings WHERE `key`=?', [$k])['value'] ?? null;
$cleanup = function () use ($k1, $k2, $k3, $plainKey) { foreach ([$k1, $k2, $k3, $plainKey] as $k) Database::execute('DELETE FROM app_settings WHERE `key`=?', [$k]); };
register_shutdown_function($cleanup);

$check(Crypto::keyIsPersistent(), 'clé explicite : persistante');

// 1. Écriture : chiffrée en base, relue en clair
AppSetting::set($k1, 'sk_live_SECRET-123');
$stored = $rawValue($k1);
$check(is_string($stored) && str_starts_with($stored, 'v1:') && !str_contains($stored, 'SECRET-123'), 'écriture : la base ne contient que la valeur chiffrée (« v1:… »), jamais le secret');
$check(AppSetting::get($k1) === 'sk_live_SECRET-123', 'lecture : le secret est restitué en clair, sans changement pour les appelants');
$check(Crypto::decrypt($stored) === 'sk_live_SECRET-123', 'la valeur stockée se déchiffre avec la clé applicative');
AppSetting::set($k1, 'sk_live_SECRET-123');
$check($rawValue($k1) !== $stored, 'chaque écriture est chiffrée avec un nouvel aléa (même secret, valeurs stockées différentes)');

// 2. Clé non secrète : inchangée
AppSetting::set($plainKey, 'valeur-publique');
$check($rawValue($plainKey) === 'valeur-publique' && AppSetting::get($plainKey) === 'valeur-publique', 'réglage non secret : stocké tel quel');

// 3. Valeur déjà chiffrée : pas de double chiffrement
$enc = Crypto::encrypt('déjà-chiffré');
AppSetting::set($k2, $enc);
$check($rawValue($k2) === $enc && AppSetting::get($k2) === 'déjà-chiffré', 'valeur déjà chiffrée (« v1:… ») : pas de double chiffrement');

// 4. Valeur en clair héritée : lue telle quelle puis chiffrée au passage
Database::execute('INSERT INTO app_settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)', [$k3, 'ancien-secret-en-clair']);
$check(in_array($k3, AppSetting::plaintextSecrets(), true), 'plaintextSecrets() signale le secret en clair (nom seulement)');
$check(AppSetting::get($k3) === 'ancien-secret-en-clair', 'secret hérité en clair : lu correctement');
$check(str_starts_with((string)$rawValue($k3), 'v1:') && !in_array($k3, AppSetting::plaintextSecrets(), true), '…et chiffré au passage en base');
$check(AppSetting::get($k3) === 'ancien-secret-en-clair', 'relu après chiffrement : identique');

// 5. Outil de migration en bloc
Database::execute('UPDATE app_settings SET `value`=? WHERE `key`=?', ['redevenu-clair', $k3]);
$done = AppSetting::encryptPlaintextSecrets();
$check(in_array($k3, $done, true) && str_starts_with((string)$rawValue($k3), 'v1:') && AppSetting::get($k3) === 'redevenu-clair', 'encryptPlaintextSecrets() chiffre en bloc sans perdre la valeur');

// 6. Vide, absent, illisible
AppSetting::set($k1, '');
$check($rawValue($k1) === '' && AppSetting::get($k1) === '', 'valeur vide : stockée vide (rien à chiffrer)');
$check(AppSetting::get("absent_$rand", 'défaut') === 'défaut', 'réglage absent : valeur par défaut');
Database::execute('UPDATE app_settings SET `value`=? WHERE `key`=?', ['v1:' . base64_encode(str_repeat('x', 40)), $k2]);
$errLog = tempnam(sys_get_temp_dir(), 'aslog'); $prev = ini_set('error_log', $errLog);
$got = AppSetting::get($k2, 'DEFAUT');
$check($got === 'DEFAUT' && !str_starts_with((string)$got, 'v1:'), 'secret illisible (mauvaise clé) : valeur par défaut, JAMAIS la valeur chiffrée renvoyée comme si c\'était le secret');
$check(str_contains((string)file_get_contents($errLog), "« $k2 » est illisible"), 'secret illisible : signalé dans le journal d\'erreurs');
ini_set('error_log', (string)$prev); @unlink($errLog);

$cleanup();
echo "Secrets : $pass vérification(s) réussie(s), $fail échec(s)\n";
exit($fail ? 1 : 0);
