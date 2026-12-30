<?php
/**
 * BackupStatus::evaluate() : une sauvegarde absente, ancienne, non chiffrée, sans clé, sans copie hors site ou sans exercice de
 * restauration doit se voir dans /admin. Fonction pure, sans base ni disque.
 *
 * Usage : php tests/BackupStatusTest.php
 */
define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/src/Core/BackupStatus.php';

use App\Core\BackupStatus as B;

$fail = 0; $pass = 0;
$check = function (bool $ok, string $msg) use (&$fail, &$pass) { if ($ok) { $pass++; } else { echo "✗ $msg\n"; $fail++; } };
$by = fn (array $rows, string $label) => array_values(array_filter($rows, fn ($r) => $r['label'] === $label))[0] ?? null;

$now = strtotime('2026-12-30T12:00:00Z');
$iso = fn (int $secondsAgo) => gmdate('Y-m-d\TH:i:s\Z', $now - $secondsAgo);
$good = fn (array $over = []) => array_replace([
    'last_success_at' => $iso(3 * 3600), 'last_attempt_at' => $iso(3 * 3600), 'last_ok' => true, 'encrypted' => true,
    'offsite' => 'ok', 'key_source' => 'constant', 'key_fingerprint' => 'abc123',
    'last_drill_at' => $iso(5 * 86400), 'last_drill_ok' => true, 'components' => [],
], $over);

// Aucun fichier d'état : jamais sauvegardé
$r = B::evaluate(null, $now);
$check(count($r) === 1 && $r[0]['status'] === B::FAIL, 'aucun fichier d\'état => échec « jamais sauvegardé »');

// État sain
$r = B::evaluate($good(), $now);
$check(array_unique(array_column($r, 'status')) === [B::OK], 'état sain => tous les contrôles OK');

// Ancienneté
foreach ([[29, B::OK], [31, B::WARN], [71, B::WARN], [73, B::FAIL], [24 * 20, B::FAIL]] as [$h, $expected]) {
    $row = $by(B::evaluate($good(['last_success_at' => $iso($h * 3600)]), $now), 'Dernière sauvegarde réussie');
    $check($row['status'] === $expected, "dernière réussite il y a $h h => $expected (obtenu {$row['status']})");
}

// Tentative récente en échec, avec le détail du composant fautif
$r = B::evaluate($good([
    'last_success_at' => $iso(30 * 3600), 'last_attempt_at' => $iso(1800), 'last_ok' => false,
    'components' => [['name' => 'base_familyboard', 'status' => 'echec', 'detail' => 'mysqldump a échoué'], ['name' => 'ldap', 'status' => 'ok', 'detail' => '']],
]), $now);
$t = $by($r, 'Dernière tentative');
$check($t !== null && $t['status'] === B::FAIL && str_contains($t['detail'], 'base_familyboard') && !str_contains($t['detail'], 'ldap :'), 'tentative en échec => détail du composant fautif seulement');

// Jamais réussi mais une tentative en échec
$r = B::evaluate(['last_attempt_at' => $iso(100), 'last_ok' => false, 'error' => 'création de l\'archive impossible'], $now);
$check($r[0]['status'] === B::FAIL && str_contains($r[0]['detail'], 'création de l\'archive impossible'), 'jamais réussi => échec avec la cause');

// Clé de chiffrement, chiffrement, hors site, exercice
$check($by(B::evaluate($good(['key_source' => 'none']), $now), 'Clé de chiffrement sauvegardée')['status'] === B::FAIL, 'clé absente de la sauvegarde => échec');
$check($by(B::evaluate($good(['encrypted' => false]), $now), 'Chiffrement des sauvegardes')['status'] === B::FAIL, 'sauvegarde non chiffrée => échec');
$check($by(B::evaluate($good(['offsite' => 'ignore']), $now), 'Copie hors site')['status'] === B::WARN, 'pas de copie hors site => avertissement');
$check($by(B::evaluate($good(['offsite' => 'echec']), $now), 'Copie hors site')['status'] === B::FAIL, 'copie hors site en échec => échec');
$drill = fn (array $over) => $by(B::evaluate($good($over), $now), 'Exercice de restauration');
$check($drill(['last_drill_at' => null])['status'] === B::WARN, 'jamais de restauration testée => avertissement');
$check($drill(['last_drill_ok' => false, 'last_drill_detail' => 'table users absente'])['status'] === B::FAIL, 'exercice échoué => échec');
$check(str_contains($drill(['last_drill_ok' => false, 'last_drill_detail' => 'table users absente'])['detail'], 'table users absente'), 'exercice échoué => la cause est affichée');
$check($drill(['last_drill_at' => $iso(60 * 86400)])['status'] === B::WARN, 'exercice vieux de 60 j => avertissement');

// Lecture : fichier absent ou illisible
$check(B::read('/nonexistent/backup_status.json') === null, 'fichier absent => null');
$tmp = tempnam(sys_get_temp_dir(), 'bst'); file_put_contents($tmp, '{pas du json');
$check(B::read($tmp) === null, 'fichier illisible => null');
file_put_contents($tmp, json_encode(['last_ok' => true]));
$check(B::read($tmp) === ['last_ok' => true], 'fichier valide relu');
unlink($tmp);

echo "État des sauvegardes : $pass vérification(s) réussie(s), $fail échec(s)\n";
exit($fail ? 1 : 0);
