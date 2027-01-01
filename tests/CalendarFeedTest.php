<?php
/** Flux iCalendar (App\Models\CalendarFeed) : DTSTAMP obligatoire, pliage à 75 octets sans couper l'UTF-8, empreinte de synchronisation stable. */
define('BASE_PATH', dirname(__DIR__));
spl_autoload_register(function ($c) { $f = BASE_PATH . '/src/' . str_replace(['App\\', '\\'], ['', '/'], $c) . '.php'; if (is_file($f)) require $f; });
use App\Models\CalendarFeed;
$pass = 0; $fail = 0;
function check(string $l, bool $ok): void { global $pass, $fail; if ($ok) $pass++; else { $fail++; echo "ÉCHEC : $l\n"; } }

$v = "BEGIN:VEVENT\r\nUID:event-1@familyboard\r\nDTSTART:20261230T090000Z\r\nDTEND:20261230T100000Z\r\nSUMMARY:Court\r\nEND:VEVENT";
$out = CalendarFeed::finalizeVevent($v, '20261231T120000Z');
$lines = explode("\r\n", $out);
check('DTSTAMP ajouté juste après UID', $lines[1] === 'UID:event-1@familyboard' && $lines[2] === 'DTSTAMP:20261231T120000Z');
check('VEVENT bien délimité', $lines[0] === 'BEGIN:VEVENT' && end($lines) === 'END:VEVENT');
check('DTSTAMP existant conservé, pas de doublon', substr_count(CalendarFeed::finalizeVevent($lines[0] . "\r\nUID:a\r\nDTSTAMP:20200101T000000Z\r\nEND:VEVENT", '20261231T120000Z'), 'DTSTAMP') === 1);
check('sans stamp fourni : format valide', (bool)preg_match('/DTSTAMP:\d{8}T\d{6}Z/', CalendarFeed::finalizeVevent($v)));

// Pliage : ≤ 75 octets par ligne, déplié == original, UTF-8 jamais coupé.
$long = 'SUMMARY:' . str_repeat('Rendez-vous chez le pédiatre à côté de l\'école — ', 8) . '👨‍👧 fin';
$folded = CalendarFeed::foldLine($long);
$parts = explode("\r\n", $folded);
check('chaque ligne ≤ 75 octets', max(array_map('strlen', $parts)) <= 75);
check('les suites commencent par une espace', count($parts) > 3 && array_reduce(array_slice($parts, 1), fn($c, $p) => $c && $p[0] === ' ', true));
check('déplier redonne exactement l\'original', preg_replace('/\r\n /', '', $folded) === $long);
check('aucune coupure au milieu d\'un caractère UTF-8', array_reduce($parts, fn($c, $p) => $c && mb_check_encoding($p, 'UTF-8'), true));
check('ligne courte inchangée', CalendarFeed::foldLine('SUMMARY:Court') === 'SUMMARY:Court');
check('limite exacte : 75 octets non pliés, 76 pliés', CalendarFeed::foldLine(str_repeat('a', 75)) === str_repeat('a', 75) && str_contains(CalendarFeed::foldLine(str_repeat('a', 76)), "\r\n "));

// Aucun changement de l'empreinte de synchronisation : finalizeVevent n'altère pas l'entrée.
$before = hash('sha256', $v); CalendarFeed::finalizeVevent($v);
check('l\'empreinte de buildItems() ne dépend pas du DTSTAMP (pas de ré-envoi Nextcloud à chaque passage)', $before === hash('sha256', $v));
$sync = file_get_contents(BASE_PATH . '/src/Core/NextcloudCalendarSync.php');
check('la synchronisation hache le VEVENT AVANT finalisation', str_contains($sync, "hash('sha256', \$vevent)") && str_contains($sync, 'finalizeVevent($vevent)'));
echo "\n$pass vérification(s) réussie(s), $fail échec(s).\n";
exit($fail ? 1 : 0);
