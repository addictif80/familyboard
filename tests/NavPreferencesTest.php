<?php
/**
 * Préférences de menu (App\Core\NavPreferences) : favoris (validation, ordre, plafond), sections repliées,
 * modules récents (ordre, déduplication, purge), reprise de l'ancien réglage « barre rapide » par la migration.
 * Base de données requise ; les données de test sont supprimées.
 *
 * Usage : php tests/NavPreferencesTest.php
 */
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});

use App\Core\Database;
use App\Core\NavPreferences as N;

Database::autoMigrate(__DIR__ . '/../database');
$fail = 0;
$check = function (bool $ok, string $msg) use (&$fail) { if (!$ok) { echo "✗ $msg\n"; $fail++; } };

// ── Validation pure ──
$check(N::cleanFavorites(['calendar', 'tasks', 'calendar', '', 'inconnu', 'ai_assistant', ' notes ']) === ['calendar', 'tasks', 'notes'], 'favoris : doublons, inconnus et entrée sans page (assistant IA) écartés, ordre conservé');
$all = array_column(array_filter(\App\Core\ModuleRegistry::ITEMS, fn ($i) => isset($i['route'])), 'slug');
$check(count(N::cleanFavorites($all)) === N::MAX_FAVORITES, 'favoris : plafonnés à ' . N::MAX_FAVORITES);
$check(N::cleanCollapsed(['finances', 'favoris', 'recents', 'nimporte', 'famille', 'finances']) === ['famille', 'finances', 'favoris', 'recents'], 'sections repliées : clés inconnues et doublons écartés, ordre du menu');
$check(N::fromRow(['nav_favorites' => null, 'nav_collapsed' => null]) === ['favorites' => [], 'collapsed' => null, 'shortcuts' => true], 'rien d\'enregistré : pas de favoris, repli inconnu (null)');
$check(N::fromRow(['nav_favorites' => 'tasks,xx', 'nav_collapsed' => ''])['collapsed'] === [], 'repli enregistré vide : aucune section repliée (≠ rien enregistré)');

// ── Base ──
$fid = Database::insert("INSERT INTO families (name, invite_code) VALUES ('Famille test nav', ?)", ['N' . bin2hex(random_bytes(3))]);
$uid = Database::insert("INSERT INTO users (family_id, name, email, password, role) VALUES (?, 'Test', ?, 'x', 'member')", [$fid, 'nav_' . bin2hex(random_bytes(3)) . '@example.com']);
$uid2 = Database::insert("INSERT INTO users (family_id, name, email, password, role, quick_nav) VALUES (?, 'Ancien', ?, 'x', 'member', 'calendar,chat,budget')", [$fid, 'nav_' . bin2hex(random_bytes(3)) . '@example.com']);
try {
    $check(N::load($uid) === ['favorites' => [], 'collapsed' => null, 'shortcuts' => true], 'nouvel utilisateur : menu sans favoris ni état de repli');
    $check(N::saveFavorites($uid, ['notes', 'bidon', 'calendar']) === ['notes', 'calendar'], 'saveFavorites renvoie la liste nettoyée');
    $check(N::load($uid)['favorites'] === ['notes', 'calendar'], 'favoris relus dans l\'ordre enregistré');
    N::saveFavorites($uid, []);
    $check(N::load($uid)['favorites'] === [], 'favoris vidés');
    N::saveCollapsed($uid, ['finances', 'zzz']);
    $check(N::load($uid)['collapsed'] === ['finances'], 'sections repliées enregistrées et relues');
    N::saveCollapsed($uid, []);
    $check(N::load($uid)['collapsed'] === [], 'tout déplié : enregistré comme liste vide, pas comme « rien enregistré »');

    N::saveShortcuts($uid, false);
    $check(N::load($uid)['shortcuts'] === false, 'raccourcis clavier désactivables');
    N::saveShortcuts($uid, true);
    $check(N::load($uid)['shortcuts'] === true, 'raccourcis clavier réactivables');

    // Récents.
    N::touchRecent($uid, 'tasks'); usleep(1100000);
    N::touchRecent($uid, 'notes'); usleep(1100000);
    N::touchRecent($uid, 'tasks');
    N::touchRecent($uid, 'dashboard');   // jamais enregistré
    N::touchRecent($uid, 'ai_assistant'); // bouton, pas une page
    N::touchRecent($uid, 'nimporte');
    $check(N::recents($uid) === ['tasks', 'notes'], 'récents : plus récent d\'abord, sans doublon, accueil et inconnus ignorés (' . implode(',', N::recents($uid)) . ')');
    foreach (['calendar', 'chat', 'wall', 'albums', 'polls', 'meals', 'stock', 'links', 'contacts', 'budget', 'deals', 'health'] as $slug) N::touchRecent($uid, $slug);
    $check(count(N::recents($uid, 50)) === 10, 'récents : purgés à 10 par utilisateur (' . count(N::recents($uid, 50)) . ')');
    $check(N::recents($uid2) === [], 'récents : propres à chaque utilisateur');

    // Migration : l'ancien réglage « barre rapide » est devenu des favoris (la requête de la migration est rejouable).
    Database::execute("UPDATE users SET nav_favorites = quick_nav WHERE nav_favorites IS NULL AND quick_nav IS NOT NULL AND quick_nav <> ''");
    $check(N::load($uid2)['favorites'] === ['calendar', 'chat', 'budget'], 'ancienne barre rapide reprise comme favoris');
} finally {
    Database::execute('DELETE FROM user_recent_modules WHERE user_id IN (?, ?)', [$uid, $uid2]);
    Database::execute('DELETE FROM users WHERE id IN (?, ?)', [$uid, $uid2]);
    Database::execute('DELETE FROM families WHERE id = ?', [$fid]);
}
printf("Préférences de menu : %d échec(s)\n", $fail);
exit($fail ? 1 : 0);
