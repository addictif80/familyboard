<?php
/**
 * BaseController::json() : une exception NON voulue (PDOException — qui hérite pourtant de RuntimeException —, TypeError,
 * Error…) ne doit jamais renvoyer son message (SQL, chemins, classes) au navigateur : message générique + référence, détail
 * seulement dans le journal d'erreurs. Une exception VOULUE (RuntimeException, InvalidArgumentException : message écrit pour
 * l'utilisateur) reste affichée telle quelle. Vérifie aussi la liste blanche des types de récurrence du planning de garde.
 * Sans base de données.
 *
 * Usage : php tests/JsonErrorTest.php
 */
define('BASE_PATH', dirname(__DIR__));
define('BASE_URL', '');
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});

use App\Controllers\BaseController;
use App\Controllers\CustodyController;

$fail = 0; $pass = 0;
$check = function (bool $ok, string $msg) use (&$fail, &$pass) { if ($ok) { $pass++; } else { echo "✗ $msg\n"; $fail++; } };

// Accès à la méthode protégée json() sans connexion ni base
$probe = new class extends BaseController {
    public function __construct() {}
    public function run(callable $fn): string { ob_start(); $this->json($fn); return ob_get_clean(); }
};

// Le journal d'erreurs est détourné vers un fichier pour ne pas polluer la sortie.
$log = tempnam(sys_get_temp_dir(), 'jsonerr');
ini_set('error_log', $log);

$cases = [
    'PDOException (SQL)'     => [fn () => throw new PDOException("SQLSTATE[22001]: Data too long for column 'first_name'"), false, 'Data too long'],
    'TypeError'              => [fn () => throw new TypeError('Argument #1 must be of type array, null given in /srv/app/Secret.php'), false, '/srv/app'],
    'Exception générique'    => [fn () => throw new Exception('détail interne : /etc/passwd'), false, '/etc/passwd'],
    'RuntimeException voulue' => [fn () => throw new RuntimeException('Ce nom d\'utilisateur est déjà pris.'), true, null],
    'InvalidArgumentException voulue' => [fn () => throw new InvalidArgumentException('Montant invalide.'), true, null],
];
foreach ($cases as $label => [$fn, $shown, $secret]) {
    $out = $probe->run($fn);
    $j = json_decode($out, true) ?: [];
    if ($shown) {
        $check(isset($j['error']) && !isset($j['ref']), "$label : le message voulu est conservé (reçu : $out)");
    } else {
        $check(isset($j['error'], $j['ref']) && preg_match('/^[0-9a-f]{8}$/', $j['ref']), "$label : message générique + référence (reçu : $out)");
        $check($secret !== null && !str_contains($out, $secret), "$label : aucun détail interne dans la réponse");
        $check(str_contains((string)file_get_contents($log), $j['ref'] ?? '#'), "$label : la référence est retrouvée dans le journal d'erreurs");
    }
}
$check(json_decode($probe->run(fn () => ['success' => true]), true) === ['success' => true], 'chemin normal inchangé');

// Liste blanche des types de récurrence (méthode privée)
$custody = (new ReflectionClass(CustodyController::class))->newInstanceWithoutConstructor();
$valid = new ReflectionMethod($custody, 'validRecurrenceType');
$valid->setAccessible(true);
foreach (['none', 'every_other_week', 'weekends_every_2_plus_weekday'] as $v) $check($valid->invoke($custody, $v) === $v, "type de récurrence « $v » accepté");
$check($valid->invoke($custody, null) === 'none', 'type absent => none');
foreach (['weekly', '', 'NONE', ['x'], 12] as $v) $check($valid->invoke($custody, $v) === null, 'type de récurrence invalide refusé : ' . json_encode($v));

@unlink($log);
echo "Erreurs JSON : $pass vérification(s) réussie(s), $fail échec(s)\n";
exit($fail ? 1 : 0);
