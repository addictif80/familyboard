<?php
/**
 * Étapes de développement du bébé (App\Models\BabyMilestone) : validation (date, futur, avant naissance, code inconnu, libellé), remplacement d'une étape du catalogue,
 * étapes personnelles, calcul de l'âge, catalogue cohérent (fourchettes, domaines), isolation par famille, suppression en cascade.
 * La partie base de données exige FB_TEST_DB_OK=1 et un nom de base contenant « test ». L'isolation HTTP entre familles est couverte par IsolationTest (routes lues dans index.php).
 */
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});
use App\Core\Database;
use App\Core\ValidationException;
use App\Models\BabyMilestone as M;
use App\Models\Family;

$pass = 0; $fail = 0;
function check(string $l, bool $ok): void { global $pass, $fail; if ($ok) $pass++; else { $fail++; echo "ÉCHEC : $l\n"; } }
$refuses = function (callable $f): ?string { try { $f(); return null; } catch (ValidationException $e) { return $e->getMessage(); } };

// ── Catalogue ──
check('catalogue : au moins 15 étapes', count(M::CATALOG) >= 15);
$okRanges = true; $okDomains = true;
foreach (M::CATALOG as $c => [$label, $dom, $from, $to]) { if ($from < 0 || $to <= $from || $to > 60 || trim($label) === '') $okRanges = false; if (!isset(M::DOMAINS[$dom])) $okDomains = false; }
check('chaque étape a une fourchette cohérente (début < fin, ≤ 5 ans) et un libellé', $okRanges);
check('chaque étape appartient à un domaine connu', $okDomains);
check('les codes sont courts et sans espace (clé en base : 40 caractères)', !array_filter(array_keys(M::CATALOG), fn($k) => strlen($k) > 40 || preg_match('/\s/', $k)));

// ── Âge ──
check('âge : 2 mois et 3 jours → 2', M::ageMonths('2026-01-10', '2026-03-13') === 2);
check('âge : même jour → 0', M::ageMonths('2026-01-10', '2026-01-10') === 0);
check('âge : 1 an et demi → 18', M::ageMonths('2025-01-01', '2026-07-05') === 18);
check('âge : date avant la naissance → null', M::ageMonths('2026-01-10', '2025-12-31') === null);
check('âge : naissance inconnue → null', M::ageMonths(null, '2026-01-10') === null);

if (getenv('FB_TEST_DB_OK') === '1' && stripos(DB_NAME, 'test') !== false) {
    $tag = bin2hex(random_bytes(4));
    $fid = Family::create("BM-$tag"); $fid2 = Family::create("BM2-$tag");
    $uid = Database::insert("INSERT INTO users (family_id, name, email, password, role, color) VALUES (?,?,?,?, 'admin', '#123456')", [$fid, 'U', "bm-$tag@example.test", 'x']);
    $birth = '2025-01-10';
    $b1 = Database::insert('INSERT INTO babies (family_id, name, birth_date) VALUES (?,?,?)', [$fid, 'Léa', $birth]);
    $b2 = Database::insert('INSERT INTO babies (family_id, name, birth_date) VALUES (?,?,?)', [$fid2, 'Tom', $birth]);
    $b3 = Database::insert('INSERT INTO babies (family_id, name) VALUES (?,?)', [$fid, 'Sans date']);
    $baby = fn(int $id) => Database::fetch('SELECT * FROM babies WHERE id = ?', [$id]);
    $d = fn(int $daysAgo) => date('Y-m-d', strtotime("-$daysAgo days"));
    try {
        // validation
        check('code inconnu refusé', $refuses(fn() => M::record($baby($b1), $uid, 'vole', '', $d(5), null)) !== null);
        check('étape personnelle sans nom refusée', $refuses(fn() => M::record($baby($b1), $uid, null, '   ', $d(5), null)) !== null);
        check('nom trop long refusé', $refuses(fn() => M::record($baby($b1), $uid, null, str_repeat('a', 151), $d(5), null)) !== null);
        check('date invalide refusée', $refuses(fn() => M::record($baby($b1), $uid, 'babble', '', '2026-02-30', null)) !== null);
        check('date non ISO refusée', $refuses(fn() => M::record($baby($b1), $uid, 'babble', '', '12/03/2026', null)) !== null);
        check('date dans le futur refusée', $refuses(fn() => M::record($baby($b1), $uid, 'babble', '', date('Y-m-d', strtotime('+1 day')), null)) !== null);
        check('date avant la naissance refusée', $refuses(fn() => M::record($baby($b1), $uid, 'babble', '', '2025-01-09', null)) !== null);
        check('remarque trop longue refusée', $refuses(fn() => M::record($baby($b1), $uid, 'babble', '', $d(5), str_repeat('n', 501))) !== null);
        check('rien n\'a été écrit par les refus', (int)Database::fetch('SELECT COUNT(*) c FROM baby_milestones WHERE baby_id = ?', [$b1])['c'] === 0);

        // écriture
        $id = M::record($baby($b1), $uid, 'social_smile', 'ignoré', '2025-04-01', 'Au réveil');
        $row = M::find($id);
        check('étape du catalogue : libellé pris dans le catalogue, pas du client', $row['label'] === 'Premier sourire en réponse' && $row['code'] === 'social_smile');
        check('rattachée à la famille du bébé', (int)$row['family_id'] === $fid && (int)$row['baby_id'] === $b1 && $row['note'] === 'Au réveil');
        M::record($baby($b1), $uid, 'social_smile', '', '2025-04-12', null);
        check('noter deux fois la même étape la remplace', (int)Database::fetch("SELECT COUNT(*) c FROM baby_milestones WHERE baby_id = ? AND code = 'social_smile'", [$b1])['c'] === 1
            && Database::fetch("SELECT achieved_on FROM baby_milestones WHERE baby_id = ? AND code = 'social_smile'", [$b1])['achieved_on'] === '2025-04-12');
        M::record($baby($b1), $uid, null, "Premier\x07 bain\n à la mer", $d(30), '');
        M::record($baby($b1), $uid, null, 'Premier bain à la mer', $d(30), null);
        $custom = Database::fetchAll('SELECT * FROM baby_milestones WHERE baby_id = ? AND code IS NULL', [$b1]);
        check('étapes personnelles : plusieurs autorisées, caractères de contrôle retirés, note vide → NULL', count($custom) === 2 && $custom[0]['label'] === 'Premier bain à la mer' && $custom[0]['note'] === null);
        M::record($baby($b3), $uid, 'babble', '', $d(10), null);
        check('bébé sans date de naissance : accepté, âge inconnu', M::overview($baby($b3))['catalog'][5]['recorded']['age_months'] === null);

        // vue d'ensemble
        $ov = M::overview($baby($b1));
        $sm = array_values(array_filter($ov['catalog'], fn($i) => $i['code'] === 'social_smile'))[0];
        check('aperçu : catalogue complet, étape notée jointe avec l\'âge (3 mois)', count($ov['catalog']) === count(M::CATALOG) && $sm['recorded'] && $sm['recorded']['age_months'] === 3);
        check('aperçu : étapes personnelles séparées', count($ov['custom']) === 2 && is_int($ov['age_months']) && $ov['age_months'] >= 23);
        check('aperçu : étapes non notées sans « recorded »', count(array_filter($ov['catalog'], fn($i) => $i['recorded'] === null)) === count(M::CATALOG) - 1);

        // isolation
        M::record($baby($b2), $uid, 'social_smile', '', $d(100), null);
        check('forBaby ne renvoie que la famille demandée', count(M::forBaby($b1, $fid)) === 3 && M::forBaby($b1, $fid2) === [] && count(M::forBaby($b2, $fid2)) === 1);

        // suppression
        M::delete($id);
        check('suppression d\'une étape', M::find($id) === null);
        Database::execute('DELETE FROM babies WHERE id = ?', [$b1]);
        check('supprimer le bébé supprime ses étapes (cascade)', (int)Database::fetch('SELECT COUNT(*) c FROM baby_milestones WHERE baby_id = ?', [$b1])['c'] === 0);
    } finally {
        Database::execute('DELETE FROM families WHERE id IN (?, ?)', [$fid, $fid2]);
    }
} else { echo "(partie base de données ignorée : FB_TEST_DB_OK non défini)\n"; }
echo "\n$pass vérification(s) réussie(s), $fail échec(s).\n";
exit($fail ? 1 : 0);
