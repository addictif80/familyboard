<?php
/**
 * Comptes administrateurs (App\Core\AdminAuth / AdminAudit) : matrice de permissions des rôles,
 * politique de mot de passe, 2FA (rejeu d'un code refusé, code de secours à usage unique), garde-fou
 * « dernier super-administrateur », masquage des secrets dans le journal d'audit.
 * Base de données requise (même convention que StorageBillingTest) ; les comptes de test sont supprimés.
 *
 * Usage : php tests/AdminAuthTest.php
 */

require __DIR__ . '/../config/config.php';
require __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});

use App\Core\AdminAudit;
use App\Core\AdminAuth;
use App\Core\AdminPages;
use App\Core\Database;
use App\Core\Totp;

Database::autoMigrate(__DIR__ . '/../database');
$fail = 0;
$check = function (bool $ok, string $msg) use (&$fail) { if (!$ok) { echo "✗ $msg\n"; $fail++; } };

// ── Matrice de permissions ──
$check(AdminAuth::roleCan('super', 'accounts') && AdminAuth::roleCan('super', 'platform'), 'super : tout');
$check(!AdminAuth::roleCan('support', 'billing') && !AdminAuth::roleCan('support', 'platform') && !AdminAuth::roleCan('support', 'accounts') && !AdminAuth::roleCan('support', 'audit'), 'support : pas de facturation/plateforme/comptes/audit');
$check(AdminAuth::roleCan('support', 'support') && AdminAuth::roleCan('support', 'impersonate') && AdminAuth::roleCan('support', 'clients.write'), 'support : tickets, impersonation, blocage');
$check(!AdminAuth::roleCan('support', 'clients.delete'), 'support : pas de suppression de compte');
$check(AdminAuth::roleCan('billing', 'billing') && !AdminAuth::roleCan('billing', 'clients.write') && !AdminAuth::roleCan('billing', 'impersonate') && !AdminAuth::roleCan('billing', 'support'), 'facturation : facturation seulement');
$check(!AdminAuth::roleCan('inconnu', 'view'), 'rôle inconnu : aucun droit');
foreach (AdminAuth::ROLES as $rk => $r) foreach ($r['perms'] as $perm) $check($perm === '*' || in_array($perm, AdminAuth::PERMISSIONS, true), "rôle $rk : permission inconnue « $perm »");
// Toute page de l'admin est accessible à au moins un rôle, et le super y accède toujours.
foreach (AdminPages::sections() as $sKey => $sec) foreach ($sec['pages'] as $slug => $page) {
    $perm = AdminPages::permFor($page + ['section' => $sKey]);
    $check(AdminAuth::roleCan('super', $perm), "$sKey/$slug : le super n'y accède pas");
}

// ── Mot de passe ──
$check(AdminAuth::passwordProblem('court1') !== null, 'mot de passe trop court accepté');
$check(AdminAuth::passwordProblem('uniquementdeslettres') !== null, 'mot de passe sans chiffre accepté');
$check(AdminAuth::passwordProblem('Correct-Horse-42') === null, 'bon mot de passe refusé');

// ── 2FA et codes de secours (compte de test) ──
$uname = 'test_' . bin2hex(random_bytes(4));
$id = Database::insert("INSERT INTO admin_accounts (username, password_hash, role) VALUES (?,?, 'support')", [$uname, AdminAuth::hashPassword('Correct-Horse-42')]);
try {
    $secret = Totp::generateSecret();
    AdminAuth::enableTotp($id, $secret);
    $acc = Database::fetch('SELECT * FROM admin_accounts WHERE id = ?', [$id]);
    $check(AdminAuth::totpSecret($acc) === $secret, 'secret TOTP : chiffrement aller-retour');
    $check(strpos($acc['totp_secret'], $secret) === false, 'secret TOTP stocké en clair');

    // Génère un code valide pour le pas suivant (le test ne dépend pas de la fenêtre courante).
    $hotp = function (string $secret, int $counter): string {
        $A = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = '';
        foreach (str_split($secret) as $c) $bits .= str_pad(decbin(strpos($A, $c)), 5, '0', STR_PAD_LEFT);
        $key = ''; foreach (str_split($bits, 8) as $b) if (strlen($b) === 8) $key .= chr(bindec($b));
        $h = hash_hmac('sha1', pack('N*', 0, $counter), $key, true); $o = ord($h[19]) & 15;
        $n = ((ord($h[$o]) & 0x7F) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
        return str_pad((string)($n % 1000000), 6, '0', STR_PAD_LEFT);
    };
    $now = intdiv(time(), 30);
    $code = $hotp($secret, $now);
    $check(AdminAuth::verifySecondFactor($acc, $code) === true, '2FA : code valide refusé');
    $check(AdminAuth::verifySecondFactor($acc, $code) === false, '2FA : rejeu du même code accepté');
    $check(AdminAuth::verifySecondFactor($acc, $hotp($secret, $now - 1)) === false, '2FA : code plus ancien que le dernier accepté');
    $check(AdminAuth::verifySecondFactor($acc, '123456') === false || $code === '123456', '2FA : code arbitraire accepté');

    $codes = AdminAuth::generateRecoveryCodes($id, 3);
    $acc = Database::fetch('SELECT * FROM admin_accounts WHERE id = ?', [$id]);
    $check(count($codes) === 3 && AdminAuth::recoveryCodesLeft($acc) === 3, 'codes de secours : 3 générés');
    $check(strpos((string)$acc['recovery_codes'], $codes[0]) === false, 'codes de secours stockés en clair');
    $check(AdminAuth::verifySecondFactor($acc, strtolower($codes[0])) === true, 'code de secours valide refusé');
    $acc = Database::fetch('SELECT * FROM admin_accounts WHERE id = ?', [$id]);
    $check(AdminAuth::verifySecondFactor($acc, $codes[0]) === false, 'code de secours réutilisable');
    $check(AdminAuth::recoveryCodesLeft($acc) === 2, 'codes de secours restants');

    // ── Dernier super ──
    $supers = AdminAuth::activeSuperCount();
    $sid = Database::insert("INSERT INTO admin_accounts (username, password_hash, role) VALUES (?,?, 'super')", ['sup_' . bin2hex(random_bytes(3)), 'x']);
    $check(AdminAuth::activeSuperCount() === $supers + 1, 'comptage des super actifs');
    $check(AdminAuth::isLastSuper($sid) === ($supers === 0), 'isLastSuper incohérent');
    $check(AdminAuth::isLastSuper($id) === false, 'un compte support n\'est jamais « dernier super »');
    Database::execute('DELETE FROM admin_accounts WHERE id = ?', [$sid]);
} finally {
    Database::execute('DELETE FROM admin_accounts WHERE id = ?', [$id]);
}

// ── Journal d'audit : masquage des secrets ──
$r = AdminAudit::redact(['username' => 'bob', 'current_password' => 'Secret1', 'api_key' => 'abc', 'stripe_secret_key' => 'sk', 'csrf_token' => 't', 'note' => str_repeat('x', 500), 'nested' => ['smtp_pass' => 'p', 'host' => 'h']]);
$check($r['username'] === 'bob' && $r['nested']['host'] === 'h', 'redact : champs ordinaires altérés');
$check(!str_contains(json_encode($r), 'Secret1') && !str_contains(json_encode($r), 'sk"') && $r['nested']['smtp_pass'] !== 'p', 'redact : secret conservé en clair');
$check(mb_strlen($r['note']) <= 201, 'redact : champ long non tronqué');
AdminAudit::record('test.action', 'Test', 'test', '1', ['a' => 1], 'ok', ['id' => null, 'username' => 'tester', 'role' => 'super']);
$c = (int)Database::fetch("SELECT COUNT(*) c FROM admin_audit_log WHERE action = 'test.action' AND admin_username = 'tester'")['c'];
$check($c === 1, "audit : $c entrée(s) de test");
Database::execute("DELETE FROM admin_audit_log WHERE action = 'test.action' AND admin_username = 'tester'");

printf("Comptes admin : %d échec(s)\n", $fail);
exit($fail ? 1 : 0);
