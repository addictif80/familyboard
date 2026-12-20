<?php
/**
 * Réinitialise l'accès à /admin (en cas de perte de mot de passe, de 2FA ou de verrouillage).
 * À lancer en ligne de commande : php tools/reset-admin-credentials.php [identifiant]
 *
 *  - Si des comptes administrateurs existent : le compte « super » indiqué (ou, par défaut, le
 *    premier super actif ou, à défaut, le premier compte) est réactivé, passé en super, son mot de passe
 *    remplacé par un mot de passe temporaire affiché ici (changement obligatoire à la connexion), sa 2FA
 *    retirée et toutes ses sessions coupées. L'opération est inscrite dans le journal d'audit.
 *  - Sinon : les anciens identifiants de app_settings sont effacés (retour à ADMIN_USER / ADMIN_PASS).
 * SUPPRIMEZ CE FICHIER après usage.
 */

// Garde de défense en profondeur : ce script ne doit jamais être exécutable via le web (un
// .htaccess bloque déjà l'accès direct au dossier tools/, mais toutes les configurations
// serveur ne respectent pas .htaccess — ex. Nginx sans traduction équivalente).
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Accès refusé : ce script ne peut être exécuté qu\'en ligne de commande.');
}

if (!defined('BASE_PATH')) define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/config/config.php';

$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
$pdo = new PDO($dsn, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

$hasAccounts = false;
try {
    $hasAccounts = (int)$pdo->query('SELECT COUNT(*) FROM admin_accounts')->fetchColumn() > 0;
} catch (PDOException $e) {
    // Table absente : installation pas encore migrée, on retombe sur les anciens identifiants.
}

if (!$hasAccounts) {
    $pdo->exec("DELETE FROM app_settings WHERE `key` IN ('admin_username','admin_password_hash')");
    echo "✅ Identifiants historiques réinitialisés.\n";
    echo "Connectez-vous avec :\n  Utilisateur : " . ADMIN_USER . "\n  Mot de passe : " . ADMIN_PASS . "\n";
    echo "\n⚠️  Supprimez ce fichier après utilisation : rm tools/reset-admin-credentials.php\n";
    exit(0);
}

$wanted = $argv[1] ?? null;
if ($wanted !== null) {
    $st = $pdo->prepare('SELECT * FROM admin_accounts WHERE username = ?');
    $st->execute([$wanted]);
    $account = $st->fetch();
} else {
    $account = $pdo->query("SELECT * FROM admin_accounts ORDER BY (role = 'super' AND active = 1) DESC, id LIMIT 1")->fetch();
}
if (!$account) {
    fwrite(STDERR, "Compte introuvable.\n");
    exit(1);
}

$chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
$password = '';
for ($i = 0; $i < 16; $i++) $password .= $chars[random_int(0, strlen($chars) - 1)];
$password .= '7a'; // garantit au moins une lettre et un chiffre

$pdo->prepare("UPDATE admin_accounts SET role = 'super', active = 1, password_hash = ?, must_change_password = 1, totp_secret = NULL, totp_enabled = 0, last_totp_counter = NULL, recovery_codes = NULL, password_changed_at = UTC_TIMESTAMP() WHERE id = ?")
    ->execute([password_hash($password, PASSWORD_BCRYPT), $account['id']]);
$pdo->prepare('UPDATE admin_sessions SET revoked_at = UTC_TIMESTAMP() WHERE admin_id = ? AND revoked_at IS NULL')->execute([$account['id']]);
$pdo->prepare("DELETE FROM login_attempts WHERE scope IN ('admin','admin2fa')")->execute();
try {
    $pdo->prepare("INSERT INTO admin_audit_log (admin_id, admin_username, role, action, summary, method, path, target_type, target_id, result) VALUES (?,?,?,?,?,'CLI','tools/reset-admin-credentials.php','admin_account',?, 'ok')")
        ->execute([$account['id'], $account['username'], 'super', 'account.cli_reset', "Accès réinitialisé en ligne de commande (compte « {$account['username']} »)", (string)$account['id']]);
} catch (PDOException $e) {
    // Journal indisponible : la réinitialisation reste faite.
}

echo "✅ Accès réinitialisé pour le compte « {$account['username']} » (super-administrateur, 2FA retirée, sessions coupées).\n";
echo "  Mot de passe temporaire : $password\n";
echo "  Il devra être changé à la première connexion.\n";
echo "\n⚠️  Supprimez ce fichier après utilisation : rm tools/reset-admin-credentials.php\n";
