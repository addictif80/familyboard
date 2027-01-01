<?php
/**
 * Canaux ntfy / Gotify (App\Core\PushChannels) : liste blanche des types, validation, jeton chiffré, mise en file par Notification::create / Push::sendToUser
 * (réglages Push respectés, isolation entre utilisateurs), requêtes construites, envoi avec nouvelles tentatives et désactivation.
 * Base de test requise (FB_TEST_DB_OK=1, nom contenant « test »).
 */
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});
use App\Core\Crypto;
use App\Core\Database;
use App\Core\PushChannels;
use App\Core\ValidationException;
use App\Models\Family;
use App\Models\Notification;
use App\Models\NotificationPreference;

if (getenv('FB_TEST_DB_OK') !== '1' || stripos(DB_NAME, 'test') === false) { fwrite(STDERR, "Refus : base « " . DB_NAME . " » non déclarée jetable (FB_TEST_DB_OK=1 et nom contenant « test » requis).\n"); exit(2); }
$pass = 0; $fail = 0;
function check(string $l, bool $ok): void { global $pass, $fail; if ($ok) $pass++; else { $fail++; echo "ÉCHEC : $l\n"; } }
$err = function (callable $f): ?string { try { $f(); return null; } catch (ValidationException $e) { return $e->getMessage(); } };

// Liste blanche
foreach (['calendar', 'task', 'documents', 'warranties', 'budget', 'projects'] as $t) check("type autorisé : $t", PushChannels::allowed($t, null));
foreach (['chat', 'wall', 'post', 'comm_log', 'custody', 'location', 'medication', 'mail', 'nextcloud_inbox', 'security', 'x'] as $t) check("type refusé : $t", !PushChannels::allowed($t, null));
foreach (['events', 'tasks', 'official_alerts', 'timers'] as $c) check("catégorie autorisée : $c", PushChannels::allowed(null, $c));
foreach (['social', 'medication', 'mail', 'coparent_digest', 'security_new_device'] as $c) check("catégorie refusée : $c", !PushChannels::allowed(null, $c));
check('ni type ni catégorie : refusé', !PushChannels::allowed(null, null));

$tag = bin2hex(random_bytes(4));
$fid = Family::create("PC-$tag");
$mk = fn(string $n) => Database::insert("INSERT INTO users (family_id, name, email, password, role, color) VALUES (?,?,?,?, 'admin', '#123456')", [$fid, $n, "pc-$n-$tag@example.test", 'x']);
$u1 = $mk('a'); $u2 = $mk('b');
$count = fn(int $u) => (int)Database::fetch('SELECT COUNT(*) c FROM push_channel_outbox WHERE user_id = ?', [$u])['c'];
try {
    // Validation
    check('service inconnu refusé', $err(fn() => PushChannels::save($u1, 'slack', 'https://93.184.216.34', 'x', '')) !== null);
    check('serveur http refusé', $err(fn() => PushChannels::save($u1, 'ntfy', 'http://93.184.216.34', 'sujet', '')) !== null);
    check('serveur privé refusé', $err(fn() => PushChannels::save($u1, 'ntfy', 'https://192.168.0.10', 'sujet', '')) !== null);
    check('métadonnées cloud refusées', $err(fn() => PushChannels::save($u1, 'gotify', 'https://169.254.169.254', '', 'tok')) !== null);
    check('sujet ntfy invalide (espaces, /, ..)', $err(fn() => PushChannels::save($u1, 'ntfy', 'https://93.184.216.34', 'a b', '')) !== null && $err(fn() => PushChannels::save($u1, 'ntfy', 'https://93.184.216.34', '../x', '')) !== null);
    check('Gotify sans jeton refusé', $err(fn() => PushChannels::save($u1, 'gotify', 'https://93.184.216.34', '', '')) !== null);
    check('rien n\'a été enregistré par les refus', PushChannels::get($u1) === null);

    // File d'attente sans canal
    Notification::create($u1, 'calendar', 'Titre', 'Message', '/calendar');
    check('sans canal : rien en file', $count($u1) === 0);

    // Enregistrement
    PushChannels::save($u1, 'ntfy', 'https://93.184.216.34/', 'familyboard-x7k2q9m4', 'tk_secret_value');
    $row = Database::fetch('SELECT * FROM user_push_channels WHERE user_id = ?', [$u1]);
    check('adresse normalisée (sans / final), sujet enregistré', $row['server_url'] === 'https://93.184.216.34' && $row['topic'] === 'familyboard-x7k2q9m4');
    check('jeton chiffré en base', $row['token_enc'] !== 'tk_secret_value' && !str_contains($row['token_enc'], 'tk_secret_value') && Crypto::decrypt($row['token_enc']) === 'tk_secret_value');
    check('get() ne renvoie jamais le jeton', !array_key_exists('token_enc', PushChannels::get($u1)) && (int)PushChannels::get($u1)['has_token'] === 1);
    PushChannels::save($u1, 'ntfy', 'https://93.184.216.34', 'familyboard-x7k2q9m4', '', true);
    check('jeton vide + conservation : l\'ancien jeton est gardé', Crypto::decrypt(Database::fetch('SELECT token_enc FROM user_push_channels WHERE user_id = ?', [$u1])['token_enc']) === 'tk_secret_value');
    check('un seul canal par utilisateur', (int)Database::fetch('SELECT COUNT(*) c FROM user_push_channels WHERE user_id = ?', [$u1])['c'] === 1);

    // Mise en file par les notifications de l'application
    Notification::create($u1, 'calendar', 'Nouvel événement', 'Dentiste demain', '/calendar');
    check('notification « calendar » → en file', $count($u1) === 1);
    Notification::create($u1, 'task', 'Tâche', 'Ménage', '/tasks');
    check('notification « task » → en file', $count($u1) === 2);
    foreach (['chat', 'wall', 'comm_log', 'custody', 'location', 'medication', 'mail'] as $type) Notification::create($u1, $type, 'Privé', 'Contenu privé', '/x');
    check('types sensibles (chat, mur, journal parental, garde, position, médicaments, courrier) : jamais en file', $count($u1) === 2);
    Notification::create($u2, 'calendar', 'Autre', 'Autre utilisateur', '/calendar');
    check('isolation : l\'autre utilisateur (sans canal) ne reçoit rien et ne déclenche rien chez le premier', $count($u2) === 0 && $count($u1) === 2);
    \App\Core\Push::sendToUser($u1, '⛈ Vigilance', 'Orages', '/x', 'official_alerts');
    check('alerte officielle (envoi direct, catégorie autorisée) → en file', $count($u1) === 3);
    \App\Core\Push::sendToUser($u1, 'Privé', 'x', '/x', 'social');
    check('envoi direct d\'une catégorie non autorisée → rien', $count($u1) === 3);
    // Réglages Push de l'utilisateur
    NotificationPreference::save($u1, [], 'admin');   // tout décoché
    NotificationPreference::reset();
    Notification::create($u1, 'task', 'Tâche', 'Désactivée dans les préférences', '/tasks');
    check('catégorie « Tâches » désactivée dans les réglages Push → rien en file', $count($u1) === 3);
    NotificationPreference::save($u1, ['tasks' => ['push' => 1]], 'admin'); NotificationPreference::reset();
    Notification::create($u1, 'task', 'Tâche', 'Réactivée', '/tasks');
    check('catégorie réactivée → en file', $count($u1) === 4);

    // Construction des requêtes
    $ntfy = PushChannels::buildRequest(['kind' => 'ntfy', 'server_url' => 'https://ntfy.example', 'topic' => 'abc'], 'tok', 'Événement ⏰', 'Dentiste à 10 h — 5 €', 'https://board.example/calendar');
    $j = json_decode($ntfy['body'], true);
    check('ntfy : POST sur la racine du serveur, JSON (sujet, titre, message, clic), accents conservés', $ntfy['url'] === 'https://ntfy.example' && $j['topic'] === 'abc' && $j['title'] === 'Événement ⏰' && $j['message'] === 'Dentiste à 10 h — 5 €' && $j['click'] === 'https://board.example/calendar');
    check('ntfy : jeton en Authorization: Bearer (jamais dans l\'URL ni le corps)', in_array('Authorization: Bearer tok', $ntfy['headers'], true) && !str_contains($ntfy['url'] . $ntfy['body'], 'tok'));
    $ntfyNoTok = PushChannels::buildRequest(['kind' => 'ntfy', 'server_url' => 'https://ntfy.example', 'topic' => 'abc'], null, 'T', 'M', null);
    check('ntfy sans jeton ni lien : pas d\'en-tête Authorization ni de clic', count(array_filter($ntfyNoTok['headers'], fn($h) => str_starts_with($h, 'Authorization'))) === 0 && !isset(json_decode($ntfyNoTok['body'], true)['click']));
    $go = PushChannels::buildRequest(['kind' => 'gotify', 'server_url' => 'https://gotify.example', 'topic' => null], 'apptok', 'T', 'M', 'https://board.example/tasks');
    $g = json_decode($go['body'], true);
    check('Gotify : POST /message, jeton en X-Gotify-Key, lien dans extras', $go['url'] === 'https://gotify.example/message' && in_array('X-Gotify-Key: apptok', $go['headers'], true) && $g['extras']['client::notification']['click']['url'] === 'https://board.example/tasks' && !str_contains($go['url'] . $go['body'], 'apptok'));

    // Envoi (transport simulé)
    Database::execute('DELETE FROM push_channel_outbox WHERE user_id = ?', [$u1]);
    $calls = []; $respond = fn() => ['code' => 200, 'error' => null];
    PushChannels::$transport = function (string $url, string $ip, array $headers, string $body) use (&$calls, &$respond) { $calls[] = compact('url', 'ip', 'headers', 'body'); return $respond(); };
    Notification::create($u1, 'calendar', 'Nouvel événement', 'Dentiste', '/calendar');
    check('processDue envoie le message', PushChannels::processDue() === 1 && count($calls) === 1 && $calls[0]['ip'] === '93.184.216.34');
    $sent = json_decode($calls[0]['body'], true);
    check('lien relatif transformé en adresse absolue', preg_match('#^https?://[^/]+/calendar$#', $sent['click'] ?? '') === 1);
    check('jeton déchiffré pour l\'envoi', in_array('Authorization: Bearer tk_secret_value', $calls[0]['headers'], true));
    check('marqué envoyé, une seule fois', Database::fetch('SELECT status FROM push_channel_outbox WHERE user_id = ?', [$u1])['status'] === 'sent' && PushChannels::processDue() === 0);
    $respond = fn() => ['code' => 500, 'error' => null];
    Notification::create($u1, 'calendar', 'Échec', 'Serveur en panne', '/calendar');
    PushChannels::processDue();
    $r = Database::fetch("SELECT *, TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), next_attempt_at) w FROM push_channel_outbox WHERE user_id = ? AND title = 'Échec'", [$u1]);
    check('échec : reste en attente, prochaine tentative dans ≈ 60 s', $r['status'] === 'pending' && (int)$r['attempts'] === 1 && (int)$r['w'] > 30 && (int)$r['w'] <= 60);
    $n = count($calls); check('pas de renvoi immédiat', PushChannels::processDue() === 0 && count($calls) === $n);
    for ($i = 2; $i <= PushChannels::MAX_ATTEMPTS; $i++) { Database::execute("UPDATE push_channel_outbox SET next_attempt_at = UTC_TIMESTAMP() - INTERVAL 1 SECOND WHERE id = ?", [$r['id']]); PushChannels::processDue(); }
    check('après ' . PushChannels::MAX_ATTEMPTS . ' tentatives : abandonné', Database::fetch('SELECT status FROM push_channel_outbox WHERE id = ?', [$r['id']])['status'] === 'failed');
    for ($k = 1; $k < PushChannels::DISABLE_AFTER_FAILURES; $k++) {
        Notification::create($u1, 'calendar', "Échec $k", 'x', '/calendar'); $id = (int)Database::fetch('SELECT MAX(id) m FROM push_channel_outbox WHERE user_id = ?', [$u1])['m'];
        for ($i = 1; $i <= PushChannels::MAX_ATTEMPTS; $i++) { Database::execute('UPDATE push_channel_outbox SET next_attempt_at = UTC_TIMESTAMP() - INTERVAL 1 SECOND WHERE id = ?', [$id]); PushChannels::processDue(); }
    }
    check('canal désactivé après ' . PushChannels::DISABLE_AFTER_FAILURES . ' abandons d\'affilée', (int)PushChannels::get($u1)['is_active'] === 0);
    $c0 = $count($u1); Notification::create($u1, 'calendar', 'Après', 'x', '/calendar');
    check('canal désactivé : plus rien en file', $count($u1) === $c0);
    PushChannels::save($u1, 'ntfy', 'https://93.184.216.34', 'familyboard-x7k2q9m4', '', true);
    check('enregistrer à nouveau réactive le canal', (int)PushChannels::get($u1)['is_active'] === 1 && (int)PushChannels::get($u1)['consecutive_failures'] === 0);
    // Adresse devenue privée en base : aucune requête
    Database::execute("UPDATE user_push_channels SET server_url = 'https://127.0.0.1' WHERE user_id = ?", [$u1]);
    Notification::create($u1, 'calendar', 'Privé', 'x', '/calendar');
    $n = count($calls); PushChannels::processDue();
    check('serveur devenu privé : aucune requête émise', count($calls) === $n);
    // Suppression
    check('test sans canal refusé', !PushChannels::enqueueTest($u2));
    PushChannels::delete($u1);
    check('suppression du canal : file vidée (cascade)', PushChannels::get($u1) === null && $count($u1) === 0);
    PushChannels::$transport = null;
} finally {
    PushChannels::$transport = null;
    Database::execute('DELETE FROM families WHERE id = ?', [$fid]);
}
echo "\n$pass vérification(s) réussie(s), $fail échec(s).\n";
exit($fail ? 1 : 0);
