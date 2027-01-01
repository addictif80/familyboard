<?php
/**
 * Garde-fous sur les scripts SQL de database/ (aucune base requise : analyse statique).
 *
 * Contexte : les scripts historiques (nom non daté) s'appliquent par ORDRE ALPHABÉTIQUE, pas chronologique (App\Core\Migrator). Sur une installation
 * neuve, un MODIFY COLUMN ... ENUM(...) ancien mais classé APRÈS un plus récent retire donc des valeurs ajoutées entre-temps
 * (constaté : rôle « ado » et récurrence « 1 week-end sur 2 + un jour fixe » perdus). Ce test échoue si, pour une même colonne
 * ENUM modifiée par plusieurs fichiers, le DERNIER fichier dans l'ordre alphabétique ne contient pas toutes les valeurs.
 *
 * Il vérifie aussi que la colonne du secret TOTP chiffré est assez large (83 caractères chiffrés, colonne de 64 à l'origine).
 *
 * Usage : php tests/MigrationOrderTest.php
 */

$dir = __DIR__ . '/../database';
require_once __DIR__ . '/../src/Core/Migrator.php';
$files = glob($dir . '/*.sql');
sort($files);

$failures = 0;
$pass = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $failures, $pass;
    if ($ok) { $pass++; return; }
    $failures++;
    echo "✗ $label" . ($detail !== '' ? " — $detail" : '') . "\n";
}

// ── 1. Colonnes ENUM modifiées par plusieurs fichiers ──
$byColumn = []; // "table.colonne" => [[fichier, [valeurs]], ...] dans l'ordre alphabétique
foreach ($files as $f) {
    $sql = (string)file_get_contents($f);
    $sql = preg_replace('/--[^\n]*/', '', $sql);   // les commentaires peuvent contenir « ) » ou « ' »
    if (!preg_match_all('/ALTER\s+TABLE\s+`?(\w+)`?\s+[^;]*?(?:MODIFY|CHANGE)\s+(?:COLUMN\s+)?`?(\w+)`?\s+(?:`?\w+`?\s+)?ENUM\s*\(([^)]*)\)/is', $sql, $m, PREG_SET_ORDER)) continue;
    foreach ($m as $hit) {
        $values = array_map(fn ($v) => trim($v, " '\"\n\r\t"), explode(',', $hit[3]));
        $byColumn[$hit[1] . '.' . $hit[2]][] = [basename($f), $values];
    }
}
$multi = 0;
foreach ($byColumn as $col => $mods) {
    if (count($mods) < 2) continue;
    $multi++;
    [$lastFile, $lastValues] = end($mods);
    $union = [];
    foreach ($mods as [, $v]) $union = array_merge($union, $v);
    $missing = array_diff(array_unique($union), $lastValues);
    check("ENUM $col : le dernier fichier ($lastFile) contient toutes les valeurs", !$missing, 'manque : ' . implode(', ', $missing));
}
check('au moins une colonne ENUM multi-migrations analysée (le test voit bien les fichiers)', $multi >= 2, "trouvé $multi");

// ── 2. Colonne du secret TOTP ──
$totp = file_exists($dir . '/add_users_totp_secret_255.sql') ? (string)file_get_contents($dir . '/add_users_totp_secret_255.sql') : '';
check('migration add_users_totp_secret_255.sql présente et en VARCHAR(255)', (bool)preg_match('/MODIFY\s+COLUMN\s+totp_secret\s+VARCHAR\(255\)/i', $totp));
$order = \App\Core\Migrator::order(array_map('basename', $files));
check('add_users_totp_secret_255.sql passe après add_two_factor_auth.sql', array_search('add_users_totp_secret_255.sql', $order, true) > array_search('add_two_factor_auth.sql', $order, true));

// ── 3. Script de réparation présent et classé en dernier ──
$legacyOrder = array_values(array_filter($order, fn ($n) => !preg_match('/^\d{8}_/', $n)));
check('z_repair_enum_values.sql est le dernier script historique appliqué', end($legacyOrder) === 'z_repair_enum_values.sql', 'dernier : ' . end($legacyOrder));
check('schema.sql est appliqué en premier', ($order[0] ?? '') === 'schema.sql');

// ── 4. Tout NOUVEAU script doit être daté « AAAAMMJJ_nom.sql » ──
// L'ordre alphabétique des scripts historiques a déjà fait perdre des valeurs d'ENUM sur installation neuve ; un script daté
// passe toujours après les historiques, dans l'ordre de sa date.
$frozen = array_filter(array_map('trim', file(__DIR__ . '/fixtures/legacy_migrations.txt') ?: []));
$undated = [];
foreach ($order as $n) {
    if (preg_match('/^(\d{4})(\d{2})(\d{2})_[a-z0-9_]+\.sql$/', $n, $m)) {
        check("script daté $n : date valide", checkdate((int)$m[2], (int)$m[3], (int)$m[1]));
        continue;
    }
    if (!in_array($n, $frozen, true)) $undated[] = $n;
}
check('les nouveaux scripts SQL portent une date (AAAAMMJJ_nom.sql) ; non datés et absents de la liste historique : ' . implode(', ', $undated), !$undated);
check('la liste historique ne contient que des scripts existants (ne rien y ajouter : dater le nouveau script)', !array_diff($frozen, $order), 'absents : ' . implode(', ', array_diff($frozen, $order)));

echo "Migrations : $pass vérification(s) réussie(s), $failures échec(s)\n";
exit($failures ? 1 : 0);
