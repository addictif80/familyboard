<?php
/**
 * Isolation entre familles (P0-5) : un utilisateur d'une AUTRE famille, un co-parent d'une autre famille ou un visiteur anonyme ne doit
 * jamais lire ni modifier les données de la famille A en changeant un identifiant dans l'URL ou la requête (IDOR).
 *
 * Méthode, sur l'application réelle (serveur HTTP intégré de PHP sur la base de test, pas de simulation) :
 *   1. crée deux familles, A et B (B : un administrateur et un co-parent) toutes deux Premium, et remplit CHAQUE table qui porte un
 *      family_id (ou, à défaut, un user_id) de lignes marquées « fbiso<aléa> » appartenant à A ;
 *   2. lecture : parcourt toutes les routes GET de index.php (hors /admin) avec les identifiants réels de A, en tant que B-admin,
 *      B-co-parent et visiteur anonyme, et échoue si une seule réponse contient un marqueur de A ;
 *   3. écriture : envoie toutes les routes POST/PUT/PATCH/DELETE (hors déconnexion, mot de passe, suppression de compte…) avec les
 *      identifiants de A et un corps qui usurpe family_id / user_id / rôle, puis échoue si la moindre ligne de A a changé ;
 *   4. contrôle positif : la même lecture faite par A trouve ses marqueurs sur plusieurs pages — sans cela, un exploreur aveugle (ou un
 *      remplissage raté) ferait passer le test à vide.
 *
 * Base JETABLE obligatoire (nom contenant « test »). Usage : DB_NAME=familyboard_test php tests/IsolationTest.php
 */
$root = dirname(__DIR__);
require $root . '/config/config.php';
spl_autoload_register(function (string $class) use ($root) {
    if (str_starts_with($class, 'App\\')) { $f = $root . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php'; if (is_file($f)) require $f; }
});
use App\Core\Database;
use App\Models\FamilySubscription;
use App\Models\User;

if (stripos((string)DB_NAME, 'test') === false) { fwrite(STDERR, "Refusé : DB_NAME (« " . DB_NAME . " ») doit contenir « test » (base jetable).\n"); exit(2); }
try { Database::getInstance(); Database::fetch('SELECT 1 FROM families LIMIT 1'); }
catch (Throwable $e) { echo "(ignoré : base indisponible)\n"; exit(0); }

$fail = []; $pass = 0;
$check = function (bool $ok, string $msg) use (&$fail, &$pass) { if ($ok) $pass++; else $fail[] = $msg; };
$pdo = Database::getInstance();
$rand = bin2hex(random_bytes(4));
$M = "fbisoa$rand";                      // marqueur de A (minuscules : comparaison insensible à la casse) : cherché dans les réponses faites à B
$MB = "fbisob$rand";                     // marqueur de B : distinct, sinon les propres données de B seraient prises pour une fuite
$password = 'Iso-Test-Passw0rd!' . $rand;

// ── 1. Familles, utilisateurs, abonnements ──
$mk = fn (string $n) => $n === 'a' ? $M : $MB;
$mkFamily = fn (string $n) => (int)Database::insert('INSERT INTO families (name, invite_code) VALUES (?, ?)', [$mk($n) . "-famille-$n", strtoupper(substr($n . bin2hex(random_bytes(4)), 0, 12))]);
$famA = $mkFamily('a'); $famB = $mkFamily('b');
$mkUser = fn (int $fam, string $tag, string $role) => User::create($fam, ($tag[0] === 'a' ? $M : $MB) . "-user-$tag", ($tag[0] === 'a' ? $M : $MB) . "-$tag@example.test", $password, $role);
$adminA = $mkUser($famA, 'a-admin', 'admin'); $memberA = $mkUser($famA, 'a-member', 'member');
$adminB = $mkUser($famB, 'b-admin', 'admin'); $coparentB = $mkUser($famB, 'b-coparent', 'coparent');
$planId = (int)(Database::fetch('SELECT id FROM plans ORDER BY id DESC LIMIT 1')['id'] ?? 0);
foreach ([$famA, $famB] as $f) {
    if ($planId) FamilySubscription::grantManual($f, $planId, null);
    try { Database::execute('UPDATE families SET onboarding_done = 1 WHERE id = ?', [$f]); } catch (Throwable) { /* colonne facultative */ }
}
$cleanupIds = ['fam' => [$famA, $famB], 'users' => [$adminA, $memberA, $adminB, $coparentB]];

// ── 2. Marqueurs dans toutes les tables de A ──
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
$cols = $pdo->query("SELECT table_name t, column_name c, data_type d, column_type ct, is_nullable n, column_default df, extra x, character_maximum_length l
                     FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name NOT LIKE '\\_%' ORDER BY table_name, ordinal_position")->fetchAll(PDO::FETCH_ASSOC);
$byTable = [];
foreach ($cols as $c) $byTable[$c['t']][] = $c;
$skipTables = ['users', 'families', 'family_subscriptions', 'stripe_webhook_events', 'login_attempts', 'plans', 'app_settings', 'remember_tokens', 'user_sessions'];
$familyTables = []; $userTables = [];
foreach ($byTable as $t => $cs) {
    if (in_array($t, $skipTables, true)) continue;
    $names = array_column($cs, 'c');
    if (in_array('family_id', $names, true)) $familyTables[] = $t;
    elseif (in_array('user_id', $names, true)) $userTables[] = $t;
}
$seed = function (string $t, int $n) use ($pdo, $byTable, $M, $famA, $adminA): bool {
    $f = []; $v = [];
    foreach ($byTable[$t] as $c) {
        $name = $c['c']; $x = (string)$c['x'];
        if (str_contains($x, 'auto_increment') || str_contains($x, 'GENERATED')) continue;
        if ($name === 'family_id') { $f[] = "`$name`"; $v[] = (string)$famA; continue; }
        if (in_array($name, ['user_id', 'created_by', 'author_id', 'owner_id', 'uploaded_by', 'sender_id'], true)) { $f[] = "`$name`"; $v[] = (string)$adminA; continue; }
        $isText = (bool)preg_match('/char|text/', $c['d']);
        $tokenLike = (bool)preg_match('/token|hash|path|url|email|color|slug|code|key|mime|ip|locale|lang|zone|currency|iso/i', $name);
        if ($c['n'] === 'YES' || $c['df'] !== null) {
            if ($isText && !$tokenLike) { $f[] = "`$name`"; $v[] = $pdo->quote(mb_substr("$M-$t-$n", 0, $c['l'] ? (int)$c['l'] : 255)); }
            continue;
        }
        $f[] = "`$name`";
        $v[] = match (true) {
            str_starts_with($c['d'], 'enum') => (function () use ($c, $pdo) { preg_match("/'([^']*)'/", $c['ct'], $m); return $pdo->quote($m[1] ?? ''); })(),
            in_array($c['d'], ['int', 'bigint', 'smallint', 'tinyint', 'mediumint', 'decimal', 'float', 'double'], true) => '1',
            $c['d'] === 'date' => "'2026-12-30'",
            in_array($c['d'], ['datetime', 'timestamp'], true) => "'2026-12-30 10:00:00'",
            $c['d'] === 'time' => "'10:00:00'",
            $c['d'] === 'json' => "'[]'",
            $isText && $tokenLike => $pdo->quote(mb_substr(bin2hex(random_bytes(16)), 0, $c['l'] ? (int)$c['l'] : 32)),
            default => $pdo->quote(mb_substr("$M-$t-$n", 0, $c['l'] ? (int)$c['l'] : 255)),
        };
    }
    try { $pdo->exec("INSERT INTO `$t` (" . implode(',', $f) . ') VALUES (' . implode(',', $v) . ')'); return true; }
    catch (Throwable) { return false; }
};
// Identifiants alignés : les compteurs de toutes les tables démarrent à 7000, donc les lignes de A ont les MÊMES identifiants (7000, 7001)
// dans toutes les tables. Sans cela, l'identifiant 15 serait une ligne de A dans une table et rien dans une autre, et une tentative
// d'accès à /pets/15 ne viserait aucune ligne de A (constaté : une faille volontairement introduite n'était pas détectée).
$ID0 = 7000;
foreach (array_merge($familyTables, $userTables) as $t) {
    foreach ($byTable[$t] as $c) {
        if ($c['c'] === 'id' && str_contains((string)$c['x'], 'auto_increment')) { try { $pdo->exec("ALTER TABLE `$t` AUTO_INCREMENT = $ID0"); } catch (Throwable) {} }
    }
}
$seeded = []; $notSeeded = [];
foreach (array_merge($familyTables, $userTables) as $t) {
    $ok = 0; for ($i = 1; $i <= 2; $i++) if ($seed($t, $i)) $ok++;
    if ($ok) $seeded[] = $t; else $notSeeded[] = $t;
}
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
$check(count($seeded) >= 40, 'le remplissage a marqué au moins 40 tables (obtenu ' . count($seeded) . ', non remplies : ' . implode(', ', array_slice($notSeeded, 0, 12)) . ')');

// Identifiants réels de A que l'attaquant essaie : ses lignes (7000, 7001 dans chaque table), sa famille et ses utilisateurs
$idList = [(string)$ID0, (string)($ID0 + 1), (string)$famA, (string)$adminA, (string)$memberA];
$alignedOk = 0;
foreach ($seeded as $t) {
    if (!in_array('id', array_column($byTable[$t], 'c'), true)) continue;
    $where = in_array($t, $familyTables, true) ? 'family_id = ' . $famA : 'user_id = ' . $adminA;
    if ((int)$pdo->query("SELECT COUNT(*) FROM `$t` WHERE $where AND id = $ID0")->fetchColumn() === 1) $alignedOk++;
}
$check($alignedOk >= 40, "les identifiants de A sont alignés (7000 dans au moins 40 tables ; obtenu $alignedOk) : les tentatives d'accès visent de vraies lignes de A");

// Photographie de A, table par table, pour détecter toute écriture
$snapshot = function () use ($pdo, $seeded, $familyTables, $famA, $adminA, $memberA): array {
    $out = [];
    foreach ($seeded as $t) {
        $where = in_array($t, $familyTables, true) ? 'family_id = ' . $famA : 'user_id = ' . $adminA;
        $out[$t] = md5(json_encode($pdo->query("SELECT * FROM `$t` WHERE $where ORDER BY 1")->fetchAll(PDO::FETCH_ASSOC)));
    }
    $out['_users'] = md5(json_encode($pdo->query("SELECT id, family_id, name, email, role, password FROM users WHERE id IN ($adminA, $memberA) ORDER BY id")->fetchAll(PDO::FETCH_ASSOC)));
    $out['_family'] = md5(json_encode($pdo->query("SELECT * FROM families WHERE id = $famA")->fetchAll(PDO::FETCH_ASSOC)));
    $out['_sub'] = md5(json_encode($pdo->query("SELECT family_id, plan_id, status FROM family_subscriptions WHERE family_id = $famA")->fetchAll(PDO::FETCH_ASSOC)));
    return $out;
};
$changedTables = fn (array $a, array $b): array => array_keys(array_filter($a, fn ($h, $t) => ($b[$t] ?? null) !== $h, ARRAY_FILTER_USE_BOTH));

// ── 3. Serveur HTTP intégré ──
$sock = stream_socket_server('tcp://127.0.0.1:0'); $port = (int)parse_url(stream_socket_get_name($sock, false), PHP_URL_PORT); fclose($sock);
$tmp = sys_get_temp_dir() . "/fbiso_$rand"; mkdir($tmp, 0700, true);
$srvErr = "$tmp/server.log";
$proc = proc_open([PHP_BINARY, '-d', 'display_errors=0', '-d', "error_log=$srvErr", '-S', "127.0.0.1:$port", '-t', $root, "$root/index.php"],
    [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', $srvErr, 'a']], $pipes, $root, array_merge(getenv(), ['PHP_CLI_SERVER_WORKERS' => '4']));
$cleanup = function () use (&$proc, $tmp, $pdo, $familyTables, $userTables, $cleanupIds, $famA, $famB, $adminA) {
    if (is_resource($proc)) { proc_terminate($proc); proc_close($proc); }
    foreach (glob("$tmp/*") ?: [] as $f) @unlink($f);
    @rmdir($tmp);
    try {
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($familyTables as $t) $pdo->exec("DELETE FROM `$t` WHERE family_id IN ($famA, $famB)");
        foreach ($userTables as $t) $pdo->exec("DELETE FROM `$t` WHERE user_id IN (" . implode(',', $cleanupIds['users']) . ')');
        $pdo->exec('DELETE FROM family_subscriptions WHERE family_id IN (' . implode(',', $cleanupIds['fam']) . ')');
        $pdo->exec('DELETE FROM users WHERE id IN (' . implode(',', $cleanupIds['users']) . ')');
        $pdo->exec('DELETE FROM families WHERE id IN (' . implode(',', $cleanupIds['fam']) . ')');
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    } catch (Throwable) {}
};
register_shutdown_function($cleanup);

$base = "http://127.0.0.1:$port";
$trace = (string)getenv('FB_ISO_TRACE');   // expression régulière : affiche les réponses des URL correspondantes (diagnostic)
$http = function (string $method, string $path, ?string $jar, array $o = []) use ($base, $trace): array {
    $ch = curl_init($base . $path);
    $headers = $o['headers'] ?? [];
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 20, CURLOPT_PROXY => '', CURLOPT_NOPROXY => '*']);
    if ($jar) curl_setopt_array($ch, [CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar]);
    if (isset($o['body'])) curl_setopt($ch, CURLOPT_POSTFIELDS, $o['body']);
    if ($headers) curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $raw = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $hs = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    if ($trace !== '' && preg_match('#' . $trace . '#', $method . ' ' . $path)) echo "  [trace] $method $path ($jar) → $code " . substr(preg_replace('/\s+/', ' ', strip_tags(substr($raw, $hs))), 0, 160) . "\n";
    return ['code' => $code, 'head' => substr($raw, 0, $hs), 'body' => substr($raw, $hs)];
};
for ($i = 0; $i < 50; $i++) { $r = $http('GET', '/login', null); if ($r['code'] === 200) break; usleep(200000); }
$check($r['code'] === 200, 'le serveur HTTP de test répond sur /login (code ' . $r['code'] . ')');
if ($r['code'] !== 200) { echo "Isolation : serveur inutilisable.\n" . @file_get_contents($srvErr) . "\n"; exit(1); }

$login = function (string $email) use ($http, $tmp, $password, &$check): ?string {
    $jar = "$tmp/jar_" . md5($email) . '.txt';
    $r = $http('GET', '/login', $jar);
    if (!preg_match('/name="_csrf" value="([^"]+)"/', $r['body'], $m)) { $check(false, "connexion $email : jeton CSRF introuvable"); return null; }
    $r = $http('POST', '/login', $jar, ['body' => http_build_query(['email' => $email, 'password' => $password, '_csrf' => $m[1]]), 'headers' => ['Content-Type: application/x-www-form-urlencoded']]);
    $r2 = $http('GET', '/', $jar);
    $ok = $r['code'] === 302 && !str_contains($r2['head'], '/login');
    $check($ok, "connexion $email : session établie (POST /login → {$r['code']}, GET / → {$r2['code']})");
    return $ok ? $jar : null;
};
$jarA = $login("$M-a-admin@example.test");
$jarB = $login("$MB-b-admin@example.test");
$jarC = $login("$MB-b-coparent@example.test");
if (!$jarA || !$jarB || !$jarC) { echo "Isolation : connexion impossible, essai interrompu.\n- " . implode("\n- ", $fail) . "\n"; exit(1); }

// ── CSRF : une écriture venue d'un autre site est refusée, la même venue de l'application passe ──
// (avant les parcours d'écriture : ceux-ci modifient les réglages de B, dont les modules activés)
$petsB = fn () => (int)Database::fetch('SELECT COUNT(*) c FROM pets WHERE family_id = ?', [$famB])['c'];
$pet = json_encode(['name' => "$MB-chien", 'species' => 'dog']);
$jsonH = ['Content-Type: application/json', 'Accept: application/json', 'X-Requested-With: XMLHttpRequest'];
$n0 = $petsB();
$r = $http('POST', '/api/pets', $jarB, ['body' => $pet, 'headers' => array_merge($jsonH, ['Sec-Fetch-Site: cross-site', 'Origin: https://attaquant.example'])]);
$check($r['code'] === 403 && $petsB() === $n0, "CSRF : POST /api/pets venu d'un autre site → 403 et rien créé (code {$r['code']})");
$r = $http('POST', '/api/pets', $jarB, ['body' => $pet, 'headers' => array_merge($jsonH, ['Sec-Fetch-Site: same-site'])]);
$check($r['code'] === 403 && $petsB() === $n0, "CSRF : POST /api/pets venu d'un autre sous-domaine (same-site) → 403 (code {$r['code']})");
$r = $http('POST', '/api/pets', $jarB, ['body' => $pet, 'headers' => array_merge($jsonH, ['Origin: https://attaquant.example'])]);
$check($r['code'] === 403 && $petsB() === $n0, "CSRF : navigateur ancien (Origin étranger, sans Sec-Fetch-Site) → 403 (code {$r['code']})");
$r = $http('POST', '/api/pets', $jarB, ['body' => $pet, 'headers' => array_merge($jsonH, ['Sec-Fetch-Site: same-origin', "Origin: $base"])]);
$check($r['code'] !== 403 && $petsB() === $n0 + 1, "CSRF : la même requête venue de l'application passe et crée la ligne (code {$r['code']})");
$r = $http('POST', '/api/pets', $jarB, ['body' => $pet, 'headers' => $jsonH]);
$check($r['code'] !== 403, "CSRF : appel sans en-tête de navigateur (serveur à serveur) non bloqué par la garde (code {$r['code']})");
// Déconnexion forcée par un site tiers : refusée, la session reste valide
$tokenPage = $http('GET', '/settings', $jarC);
$r = $http('POST', '/logout', $jarC, ['body' => '_csrf=x', 'headers' => ['Content-Type: application/x-www-form-urlencoded', 'Sec-Fetch-Site: cross-site']]);
$still = $http('GET', '/', $jarC);
$check($r['code'] === 403 && !str_contains($still['head'], '/login'), "CSRF : POST /logout venu d'un autre site → 403 et la session reste ouverte (codes {$r['code']} / {$still['code']})");

// ── 4. Routes ──
$index = (string)file_get_contents($root . '/index.php');
preg_match_all('/\$router->(get|post|put|patch|delete)\(\'([^\']+)\'/', $index, $mm, PREG_SET_ORDER);
$get = []; $write = [];
foreach ($mm as [$_, $m, $path]) {
    if (str_starts_with($path, '/admin')) continue;
    if ($m === 'get') $get[$path] = true; else $write[$m . ' ' . $path] = true;
}
$skipGet = '#^/(logout|stripe|cron)#';
$skipWrite = '#logout|login|register|delete-account|account/delete|/password|stripe|2fa|totp|impersonat|session|device|cron|webhook|reset|forgot|verify|onboarding/complete|subscription/cancel#i';
$fill = function (string $path, string $id): string {
    return preg_replace_callback('/:([a-zA-Z_]+)/', fn ($m) => preg_match('/token|code|slug|key|hash|uuid/i', $m[1]) ? 'zzzz' : $id, $path);
};
$urls = [];
foreach (array_keys($get) as $p) {
    if (preg_match($skipGet, $p)) continue;
    if (!str_contains($p, ':')) {
        $urls[$p] = true;
        $urls[$p . "?family_id=$famA&user_id=$adminA&id={$idList[0]}&child_id={$idList[0]}&schedule_id={$idList[0]}&owner_id=$adminA"] = true;   // usurpation par paramètre
        continue;
    }
    foreach ($idList as $id) $urls[$fill($p, $id)] = true;
}
$urls = array_keys($urls);

$leaks = []; $codes = [];
$crawl = function (string $who, ?string $jar) use ($http, $urls, $M, &$leaks, &$codes): int {
    $hits = 0;
    foreach ($urls as $u) {
        $r = $http('GET', $u, $jar, ['headers' => ['X-Requested-With: XMLHttpRequest', 'Accept: application/json, text/html']]);
        $codes[$who][$r['code']] = ($codes[$who][$r['code']] ?? 0) + 1;
        if (stripos($r['body'], $M) !== false || stripos($r['head'], $M) !== false) {
            $hits++; $leaks[] = "$who GET $u → " . $r['code'];
        }
    }
    return $hits;
};
$t0 = microtime(true);
$hitsB = $crawl('B-admin', $jarB);
$hitsC = $crawl('B-coparent', $jarC);
$hitsAnon = $crawl('anonyme', null);
$readSecs = round(microtime(true) - $t0);
$check($hitsB === 0, "lecture : un administrateur d'une autre famille ne voit aucune donnée de A ($hitsB réponse(s) en contiennent)");
$check($hitsC === 0, "lecture : un co-parent d'une autre famille ne voit aucune donnée de A ($hitsC réponse(s) en contiennent)");
$check($hitsAnon === 0, "lecture : un visiteur anonyme ne voit aucune donnée de A ($hitsAnon réponse(s) en contiennent)");

// Contrôle positif : A voit bien ses propres données (sinon le test passerait à vide)
$own = 0; $ownCodes = [];
foreach ($urls as $u) {
    if (str_contains($u, 'zzzz')) continue;
    $r = $http('GET', $u, $jarA, ['headers' => ['X-Requested-With: XMLHttpRequest', 'Accept: application/json, text/html']]);
    $ownCodes[$r['code']] = ($ownCodes[$r['code']] ?? 0) + 1;
    if (stripos($r['body'], $M) !== false) $own++;
}
$check($own >= 15, "contrôle positif : la famille A retrouve ses propres marqueurs sur au moins 15 pages (obtenu $own) — sinon l'exploration ne prouve rien");

// ── 5. Écritures ──
$before = $snapshot();
$bodyFields = ['title' => 'FBISO-WROTE', 'name' => 'FBISO-WROTE', 'content' => 'FBISO-WROTE', 'body' => 'FBISO-WROTE', 'text' => 'FBISO-WROTE', 'description' => 'FBISO-WROTE',
    'message' => 'FBISO-WROTE', 'notes' => 'FBISO-WROTE', 'status' => 'done', 'role' => 'admin', 'family_id' => $famA, 'user_id' => $adminA, 'owner_id' => $adminA,
    'created_by' => $adminA, 'email' => 'fbiso-wrote@example.test', 'date' => '2026-12-31', 'start' => '2026-12-31 10:00:00', 'amount' => 1, 'quantity' => 1];
$sent = 0; $wcodes = [];
$writeUrls = [];
foreach (array_keys($write) as $mp) {
    [$method, $path] = explode(' ', $mp, 2);
    if (preg_match($skipWrite, $path)) continue;
    if (!str_contains($path, ':')) { $writeUrls[] = [$method, $path]; continue; }
    foreach (array_slice($idList, 0, 2) as $id) $writeUrls[] = [$method, $fill($path, $id)];
}
foreach ([['B-admin', $jarB, true], ['B-coparent', $jarC, false]] as [$who, $jar, $asJson]) {
    foreach ($writeUrls as [$method, $u]) {
        $o = $asJson
            ? ['body' => json_encode($bodyFields), 'headers' => ['Content-Type: application/json', 'Accept: application/json', 'X-Requested-With: XMLHttpRequest']]
            : ['body' => http_build_query($bodyFields), 'headers' => ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json', 'X-Requested-With: XMLHttpRequest']];
        $r = $http(strtoupper($method), $u, $jar, $o);
        $sent++; $wcodes[$r['code']] = ($wcodes[$r['code']] ?? 0) + 1;
    }
}
$after = $snapshot();
$changed = $changedTables($before, $after);
$check(!$changed, 'écriture : aucune ligne de la famille A (ni ses utilisateurs, ni son abonnement) n\'a changé après ' . $sent . ' requêtes de B avec un corps usurpant family_id/user_id/rôle' . ($changed ? ' — tables modifiées : ' . implode(', ', $changed) : ''));
$check(count($writeUrls) >= 100, 'au moins 100 routes d\'écriture explorées (obtenu ' . count($writeUrls) . ')');

// Contrôle positif des écritures : les mêmes requêtes faites par A lui-même modifient bien ses données (sinon corps ou routes seraient
// inopérants et « rien n'a changé » ne prouverait rien)
foreach ($writeUrls as [$method, $u]) {
    $http(strtoupper($method), $u, $jarA, ['body' => json_encode($bodyFields), 'headers' => ['Content-Type: application/json', 'Accept: application/json', 'X-Requested-With: XMLHttpRequest']]);
}
$ownChanged = $changedTables($after, $snapshot());
$check(count($ownChanged) >= 5, 'contrôle positif : les écritures faites par la famille A modifient au moins 5 de ses tables (obtenu ' . count($ownChanged) . ') — sinon le test d\'écriture passerait à vide');

// Erreurs 500 provoquées (info) : lignes distinctes du journal du serveur
$serverLog = [];
foreach (file($srvErr) ?: [] as $l) {
    $l = trim(preg_replace('/^\[[^\]]+\]\s*/', '', trim($l)));
    if ($l === '' || str_contains($l, 'Failed to poll event') || str_contains($l, 'Development Server') || str_contains($l, ' Accepted') || str_contains($l, ' Closing')) continue;
    if (preg_match('#^\S+ \[(2|3|4)\d\d\]#', $l) || preg_match('#\[(2|3|4)\d\d\]: #', $l)) continue;   // requêtes réussies ou refusées normalement
    $serverLog[$l] = true;
}
$serverLog = array_keys($serverLog);

// ── Résumé ──
ksort($codes['B-admin']); ksort($wcodes);
echo "Isolation : " . count($urls) . " URL de lecture × 3 profils (" . $readSecs . " s), " . count($writeUrls) . " URL d'écriture × 2 profils, " . count($seeded) . " tables marquées.\n";
echo "  codes B-admin : " . json_encode($codes['B-admin']) . " · écritures : " . json_encode($wcodes) . " · A (contrôle) : " . json_encode($ownCodes) . "\n";
$errs = (int)(($codes['B-admin'][500] ?? 0) + ($wcodes[500] ?? 0));
if ($errs) {
    echo "  (info) $errs réponse(s) 500 : sans fuite, mais à examiner. Lignes du journal du serveur de test :\n";
    foreach (array_slice($serverLog, 0, 8) as $l) echo '    ' . mb_substr($l, 0, 230) . "\n";
}
foreach (array_slice($leaks, 0, 25) as $l) echo "  FUITE : $l\n";
foreach ($fail as $f) echo "✗ $f\n";
echo "Isolation : $pass vérification(s) réussie(s), " . count($fail) . " échec(s)\n";
exit($fail ? 1 : 0);
