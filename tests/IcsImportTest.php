<?php
/**
 * Import d'un fichier .ics (App\Core\IcsImport) : fuseaux (UTC, TZID, noms Windows, inconnu), journées entières (DTEND exclusive), durées, repliement et échappements,
 * récurrence simple / complexe, exceptions ignorées, garde-fous (taille, nombre, encodage, caractères de contrôle) et écriture sans doublon, isolée par famille.
 * La partie base de données exige FB_TEST_DB_OK=1 et un nom de base contenant « test ».
 */
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});
use App\Core\Database;
use App\Core\IcsImport;
use App\Models\Family;

$pass = 0; $fail = 0;
function check(string $l, bool $ok): void { global $pass, $fail; if ($ok) $pass++; else { $fail++; echo "ÉCHEC : $l\n"; } }
$cal = fn(string $body) => "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\n$body\r\nEND:VCALENDAR\r\n";
$ev = fn(string $props) => "BEGIN:VEVENT\r\nUID:x@test\r\n$props\r\nEND:VEVENT";
$one = function (string $props, string $tz = 'Europe/Paris') use ($cal, $ev) { $r = IcsImport::parse($cal($ev($props)), $tz); return [$r['events'][0] ?? null, $r]; };

// ── Heures et fuseaux ──
[$e] = $one("SUMMARY:UTC hiver\r\nDTSTART:20260310T090000Z\r\nDTEND:20260310T100000Z");
check('UTC → fuseau de la famille (hiver, +1 h)', $e && $e['start_datetime'] === '2026-03-10 10:00:00' && $e['end_datetime'] === '2026-03-10 11:00:00');
[$e] = $one("SUMMARY:UTC été\r\nDTSTART:20260710T090000Z\r\nDTEND:20260710T100000Z");
check('UTC → fuseau de la famille (été, +2 h)', $e && $e['start_datetime'] === '2026-07-10 11:00:00');
[$e] = $one("SUMMARY:Paris\r\nDTSTART;TZID=Europe/Paris:20260310T100000\r\nDTEND;TZID=Europe/Paris:20260310T110000");
check('TZID = fuseau de la famille : heure inchangée', $e && $e['start_datetime'] === '2026-03-10 10:00:00');
[$e] = $one("SUMMARY:Autre fuseau\r\nDTSTART;TZID=Europe/Paris:20260310T100000\r\nDTEND;TZID=Europe/Paris:20260310T110000", 'America/New_York');
check('TZID ≠ fuseau de la famille : converti (10 h Paris = 5 h New York : l\'heure d\'été américaine a commencé le 8 mars)', $e && $e['start_datetime'] === '2026-03-10 05:00:00');
[$e] = $one("SUMMARY:Windows\r\nDTSTART;TZID=Romance Standard Time:20260310T100000\r\nDTEND;TZID=Romance Standard Time:20260310T110000", 'UTC');
check('nom de fuseau Windows (Outlook) reconnu : 10 h Paris = 9 h UTC', $e && $e['start_datetime'] === '2026-03-10 09:00:00');
[$e, $r] = $one("SUMMARY:Inconnu\r\nDTSTART;TZID=Fuseau/Imaginaire:20260310T100000\r\nDTEND;TZID=Fuseau/Imaginaire:20260310T110000");
check('fuseau inconnu : heure gardée telle quelle et signalée', $e && $e['start_datetime'] === '2026-03-10 10:00:00' && $r['stats']['unknown_tz'] === 1);
[$e] = $one("SUMMARY:Flottante\r\nDTSTART:20260310T100000\r\nDTEND:20260310T113000");
check('heure flottante gardée', $e && $e['start_datetime'] === '2026-03-10 10:00:00' && $e['end_datetime'] === '2026-03-10 11:30:00');
[$e] = $one("SUMMARY:Durée\r\nDTSTART:20260310T100000\r\nDURATION:PT90M");
check('DURATION PT90M → fin 11 h 30', $e && $e['end_datetime'] === '2026-03-10 11:30:00');
[$e] = $one("SUMMARY:Sans fin\r\nDTSTART:20260310T100000");
check('sans fin : 1 heure', $e && $e['end_datetime'] === '2026-03-10 11:00:00');
[$e] = $one("SUMMARY:Fin avant début\r\nDTSTART:20260310T100000\r\nDTEND:20260310T080000");
check('fin avant le début : ramenée à 1 heure', $e && $e['end_datetime'] === '2026-03-10 11:00:00');

// ── Journées entières (DTEND exclusive → dernier jour inclus) ──
[$e] = $one("SUMMARY:Jour\r\nDTSTART;VALUE=DATE:20260301\r\nDTEND;VALUE=DATE:20260302");
check('journée entière d\'un jour : début et fin le même jour', $e && $e['is_all_day'] === 1 && $e['start_datetime'] === '2026-03-01 00:00:00' && $e['end_datetime'] === '2026-03-01 00:00:00');
[$e] = $one("SUMMARY:Séjour\r\nDTSTART;VALUE=DATE:20260301\r\nDTEND;VALUE=DATE:20260304");
check('journées 1er → 4 exclu : se termine le 3', $e && $e['end_datetime'] === '2026-03-03 00:00:00');
[$e] = $one("SUMMARY:Sans DTEND\r\nDTSTART;VALUE=DATE:20260301");
check('journée entière sans DTEND : ce jour-là', $e && $e['is_all_day'] === 1 && $e['end_datetime'] === '2026-03-01 00:00:00');
[$e] = $one("SUMMARY:Date nue\r\nDTSTART:20260301\r\nDTEND:20260302");
check('date sans VALUE=DATE (8 chiffres) reconnue en journée entière', $e && $e['is_all_day'] === 1);

// ── Texte ──
$folded = "SUMMARY:Réunion\\, école\\; 3 h\r\nDESCRIPTION:Ligne un\\nLigne deux avec un texte tr\r\n ès long replié\r\nLOCATION:Mairie\\, salle 2\r\nDTSTART:20260310T100000\r\nDTEND:20260310T110000";
[$e] = $one($folded);
check('échappements \\, \\; \\n et lignes repliées', $e && $e['title'] === 'Réunion, école; 3 h' && $e['description'] === "Ligne un\nLigne deux avec un texte très long replié" && $e['location'] === 'Mairie, salle 2');
[$e] = $one("SUMMARY:A\x07B\x00C\r\nDTSTART:20260310T100000\r\nDTEND:20260310T110000");
check('caractères de contrôle retirés du titre', $e && $e['title'] === 'A B C' || ($e && !preg_match('/[\x00-\x1F]/', $e['title'])));
[$e] = $one("SUMMARY:" . str_repeat('é', 400) . "\r\nDESCRIPTION:" . str_repeat('x', 6000) . "\r\nDTSTART:20260310T100000\r\nDTEND:20260310T110000");
check('titre tronqué à 255, description à 5000 caractères', $e && mb_strlen($e['title']) === 255 && mb_strlen($e['description']) === 5000);
[$e] = $one("SUMMARY:<script>alert(1)</script>\r\nDTSTART:20260310T100000\r\nDTEND:20260310T110000");
check('le HTML est conservé comme texte (échappé à l\'affichage, jamais interprété ici)', $e && $e['title'] === '<script>alert(1)</script>');
[$e] = $one("DTSTART:20260310T100000\r\nDTEND:20260310T110000");
check('sans titre : « (sans titre) »', $e && $e['title'] === '(sans titre)');
$r = IcsImport::parse($cal($ev("SUMMARY:Alarme\r\nDESCRIPTION:Vraie description\r\nBEGIN:VALARM\r\nACTION:DISPLAY\r\nDESCRIPTION:Rappel\r\nTRIGGER:-PT15M\r\nEND:VALARM\r\nDTSTART:20260310T100000\r\nDTEND:20260310T110000")), 'Europe/Paris');
check('la description d\'une alarme (VALARM) n\'écrase pas celle de l\'événement', ($r['events'][0]['description'] ?? '') === 'Vraie description');
$latin1 = mb_convert_encoding($cal($ev("SUMMARY:Café à l'école\r\nDTSTART:20260310T100000\r\nDTEND:20260310T110000")), 'Windows-1252', 'UTF-8');
$r = IcsImport::parse($latin1, 'Europe/Paris');
check('fichier en Windows-1252 converti en UTF-8', ($r['events'][0]['title'] ?? '') === "Café à l'école");
$bom = "\xEF\xBB\xBF" . $cal($ev("SUMMARY:Avec BOM\r\nDTSTART:20260310T100000\r\nDTEND:20260310T110000"));
check('BOM UTF-8 toléré', count(IcsImport::parse($bom, 'Europe/Paris')['events']) === 1);

// ── Récurrence ──
$rr = function (string $rule, string $start = '20260310T100000') use ($one) { [$e, $r] = $one("SUMMARY:R\r\nDTSTART:$start\r\nDTEND:{$start}\r\nRRULE:$rule"); return [$e, $r['stats']]; };
[$e, $s] = $rr('FREQ=WEEKLY;BYDAY=TU');           // 10 mars 2026 = mardi
check('hebdomadaire le jour de départ : weekly', $e['recurrence'] === 'weekly' && $e['recurrence_end'] === null && $s['recurring_simplified'] === 1);
[$e] = $rr('FREQ=DAILY;COUNT=5');
check('quotidienne COUNT=5 : fin = début + 4 jours', $e['recurrence'] === 'daily' && $e['recurrence_end'] === '2026-03-14');
[$e] = $rr('FREQ=MONTHLY;UNTIL=20261231T000000Z');
check('mensuelle avec UNTIL : date de fin', $e['recurrence'] === 'monthly' && $e['recurrence_end'] === '2026-12-31');
[$e] = $rr('FREQ=YEARLY;BYMONTH=3');
check('annuelle (anniversaire) : yearly', $e['recurrence'] === 'yearly');
[$e, $s] = $rr('FREQ=WEEKLY;INTERVAL=2');
check('toutes les 2 semaines : importé une fois, signalé complexe', $e['recurrence'] === null && $s['recurring_complex'] === 1);
[$e, $s] = $rr('FREQ=WEEKLY;BYDAY=MO,WE');
check('plusieurs jours par semaine : complexe', $e['recurrence'] === null && $s['recurring_complex'] === 1);
[$e, $s] = $rr('FREQ=MONTHLY;BYDAY=2MO');
check('« deuxième lundi du mois » : complexe', $e['recurrence'] === null && $s['recurring_complex'] === 1);
[$e, $s] = $rr('FREQ=HOURLY');
check('fréquence non gérée : complexe', $e['recurrence'] === null && $s['recurring_complex'] === 1);
[$e, $s] = $rr('FREQ=WEEKLY;BYDAY=MO');   // le 10 mars est un mardi, pas un lundi
check('BYDAY différent du jour de départ : complexe', $e['recurrence'] === null && $s['recurring_complex'] === 1);
[$e, $s] = $rr('FREQ=DAILY;COUNT=99999');
check('COUNT démesuré : complexe (pas de fin inventée)', $e['recurrence'] === null && $s['recurring_complex'] === 1);
$r = IcsImport::parse($cal($ev("SUMMARY:Série\r\nDTSTART:20260310T100000\r\nDTEND:20260310T110000\r\nRRULE:FREQ=WEEKLY;BYDAY=TU\r\nEXDATE:20260317T100000") . "\r\n" .
    $ev("SUMMARY:Série\r\nDTSTART:20260324T140000\r\nDTEND:20260324T150000\r\nRECURRENCE-ID:20260324T100000")), 'Europe/Paris');
check('EXDATE signalé, occurrence modifiée (RECURRENCE-ID) ignorée', $r['stats']['exdate_ignored'] === 1 && $r['stats']['overrides_ignored'] === 1 && count($r['events']) === 1);

// ── Statuts et erreurs ──
$r = IcsImport::parse($cal($ev("SUMMARY:Annulé\r\nSTATUS:CANCELLED\r\nDTSTART:20260310T100000\r\nDTEND:20260310T110000") . "\r\n" . $ev("SUMMARY:Sans date")), 'Europe/Paris');
check('annulé ignoré, sans DTSTART invalide', count($r['events']) === 0 && $r['stats']['cancelled'] === 1 && $r['stats']['invalid'] === 1);
check('fichier qui n\'est pas un calendrier : erreur', IcsImport::parse("Bonjour\r\nceci n'est pas un ics", 'UTC')['error'] !== null);
check('fichier vide : erreur', IcsImport::parse('', 'UTC')['error'] !== null);
check('fichier trop gros : erreur', IcsImport::parse("BEGIN:VCALENDAR\r\n" . str_repeat('X', IcsImport::MAX_BYTES), 'UTC')['error'] !== null);
$many = ''; for ($i = 0; $i < IcsImport::MAX_EVENTS + 1; $i++) $many .= $ev("SUMMARY:E$i\r\nDTSTART:20260310T100000\r\nDTEND:20260310T110000") . "\r\n";
$t0 = microtime(true); $r = IcsImport::parse($cal($many), 'UTC'); $dt = microtime(true) - $t0;
check('plus de ' . IcsImport::MAX_EVENTS . ' événements : refusé avec un message', $r['error'] !== null && $r['events'] === []);
$ok2000 = ''; for ($i = 0; $i < IcsImport::MAX_EVENTS; $i++) $ok2000 .= $ev("SUMMARY:E$i\r\nDTSTART:20260310T100000\r\nDTEND:20260310T110000") . "\r\n";
$t0 = microtime(true); $r = IcsImport::parse($cal($ok2000), 'UTC'); $dt2 = microtime(true) - $t0;
check('2000 événements acceptés, analysés en moins de 2 s', $r['error'] === null && count($r['events']) === IcsImport::MAX_EVENTS && $dt2 < 2.0 && $dt < 2.0);
check('VEVENT jamais refermé : ignoré sans erreur', IcsImport::parse("BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nSUMMARY:Ouvert\r\nDTSTART:20260310T100000\r\nEND:VCALENDAR", 'UTC')['events'] === []);

// ── Écriture, doublons, isolation (base de test) ──
if (getenv('FB_TEST_DB_OK') === '1' && stripos(DB_NAME, 'test') !== false) {
    $tag = bin2hex(random_bytes(4));
    $fid = Family::create("ICS-$tag"); $fid2 = Family::create("ICS2-$tag");
    $uid = Database::insert("INSERT INTO users (family_id, name, email, password, role, color) VALUES (?,?,?,?, 'admin', '#123456')", [$fid, 'U', "ics-$tag@example.test", 'x']);
    try {
        $file = $cal(
            $ev("SUMMARY:Dentiste\r\nDTSTART:20260310T090000Z\r\nDTEND:20260310T100000Z\r\nLOCATION:Cabinet") . "\r\n" .
            $ev("SUMMARY:Sport\r\nDTSTART:20260311T170000\r\nDTEND:20260311T180000\r\nRRULE:FREQ=WEEKLY;BYDAY=WE;COUNT=4") . "\r\n" .
            $ev("SUMMARY:Vacances\r\nDTSTART;VALUE=DATE:20260401\r\nDTEND;VALUE=DATE:20260408") . "\r\n" .
            $ev("SUMMARY:Dentiste\r\nDTSTART:20260310T090000Z\r\nDTEND:20260310T100000Z")   // doublon dans le fichier
        );
        $p = IcsImport::parse($file, 'Europe/Paris');
        check('aperçu : 4 événements lus, dont 1 doublon interne', count($p['events']) === 4 && IcsImport::countDuplicates($fid, $p['events']) === 1);
        check('l\'aperçu n\'écrit rien', (int)Database::fetch('SELECT COUNT(*) c FROM events WHERE family_id = ?', [$fid])['c'] === 0);
        // Même événement dans une autre famille : ne compte pas comme doublon
        Database::execute("INSERT INTO events (family_id, user_id, title, start_datetime, end_datetime, color) VALUES (?, ?, 'Dentiste', '2026-03-10 10:00:00', '2026-03-10 11:00:00', '#000000')", [$fid2, $uid]);
        check('un événement identique d\'une AUTRE famille n\'est pas un doublon', IcsImport::countDuplicates($fid, $p['events']) === 1);
        $r = IcsImport::import($fid, $uid, $p['events'], '#112233');
        check('import : 3 créés, 1 doublon ignoré', $r['created'] === 3 && $r['duplicates'] === 1);
        $rows = Database::fetchAll('SELECT * FROM events WHERE family_id = ? ORDER BY start_datetime', [$fid]);
        check('événements rattachés à la famille et à l\'utilisateur, couleur choisie', count($rows) === 3 && $rows[0]['user_id'] == $uid && $rows[0]['color'] === '#112233');
        check('heure UTC convertie en heure de Paris à l\'écriture', $rows[0]['title'] === 'Dentiste' && $rows[0]['start_datetime'] === '2026-03-10 10:00:00' && $rows[0]['location'] === 'Cabinet');
        $sport = array_values(array_filter($rows, fn($x) => $x['title'] === 'Sport'))[0];
        check('récurrence et fin enregistrées', $sport['recurrence'] === 'weekly' && $sport['recurrence_end'] === '2026-04-01');
        $vac = array_values(array_filter($rows, fn($x) => $x['title'] === 'Vacances'))[0];
        check('journées entières : 1er → 7 avril inclus', (int)$vac['is_all_day'] === 1 && $vac['start_datetime'] === '2026-04-01 00:00:00' && $vac['end_datetime'] === '2026-04-07 00:00:00');
        $r2 = IcsImport::import($fid, $uid, IcsImport::parse($file, 'Europe/Paris')['events']);
        check('second import du même fichier : rien de créé', $r2['created'] === 0 && $r2['duplicates'] === 4);
        check('l\'autre famille n\'a pas été touchée', (int)Database::fetch('SELECT COUNT(*) c FROM events WHERE family_id = ?', [$fid2])['c'] === 1);
        check('liste vide : rien', IcsImport::import($fid, $uid, []) === ['created' => 0, 'duplicates' => 0]);
    } finally {
        Database::execute('DELETE FROM families WHERE id IN (?, ?)', [$fid, $fid2]);
    }
} else { echo "(partie base de données ignorée : FB_TEST_DB_OK non défini)\n"; }
echo "\n$pass vérification(s) réussie(s), $fail échec(s).\n";
exit($fail ? 1 : 0);
