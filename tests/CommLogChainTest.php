<?php
/**
 * Chaîne d'empreintes du journal parental (App\Core\CommLogChain) : scellement à l'envoi, vérification, détection d'une modification, d'une
 * suppression au milieu, d'un ajout direct en base, d'un audio altéré ; un compte supprimé ne casse pas la chaîne ; rattrapage des messages
 * antérieurs ; limite documentée (suppression des derniers messages non détectée). Base de test requise (FB_TEST_DB_OK=1, nom contenant « test »).
 */
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});
use App\Core\Database;
use App\Core\CommLogChain;
use App\Models\CommLogMessage;

if (getenv('FB_TEST_DB_OK') !== '1' || stripos(DB_NAME, 'test') === false) { fwrite(STDERR, "Refus : base « " . DB_NAME . " » non déclarée jetable (FB_TEST_DB_OK=1 et nom contenant « test » requis).\n"); exit(2); }
$pass = 0; $fail = 0;
function check(string $l, bool $ok): void { global $pass, $fail; if ($ok) $pass++; else { $fail++; echo "ÉCHEC : $l\n"; } }
$tag = bin2hex(random_bytes(4));
$fam = \App\Models\Family::create("CHAIN-$tag");
$mkUser = fn($n) => Database::insert("INSERT INTO users (family_id, name, email, password, role, color) VALUES (?,?,?,?, 'admin', '#123456')", [$fam, $n, "$n-$tag@example.test", 'x']);
$u1 = $mkUser('Parent1'); $u2 = $mkUser('Parent2');
$types = fn(array $v) => array_map(fn($p) => $p['type'], $v['problems']);

try {
    check('famille vide : chaîne intacte, sans tête', ($v = CommLogChain::verify($fam))['ok'] && $v['count'] === 0 && $v['head'] === null);

    // Messages antérieurs à la fonction : insérés sans empreinte, rattrapés ensuite (kind « backfill »).
    $old1 = Database::insert('INSERT INTO comm_log_messages (family_id, user_id, content) VALUES (?,?,?)', [$fam, $u1, 'ancien 1']);
    $old2 = Database::insert('INSERT INTO comm_log_messages (family_id, user_id, content) VALUES (?,?,?)', [$fam, $u2, 'ancien 2']);
    $v = CommLogChain::verify($fam);
    check('messages non scellés avant rattrapage : pas d\'anomalie, signalés', $v['ok'] && $v['unsealed'] === 2 && $v['sealed'] === 0);

    $m1 = CommLogMessage::create($fam, $u1, 'Bonjour, je dépose Léo à 18 h.');
    $v = CommLogChain::verify($fam);
    check('envoi : les anciens sont scellés après coup, le nouveau « live »', $v['ok'] && $v['sealed'] === 3 && $v['backfilled'] === 2 && $v['unsealed'] === 0);
    $kinds = array_column(Database::fetchAll('SELECT id, chain_kind FROM comm_log_messages WHERE family_id=? ORDER BY id', [$fam]), 'chain_kind', 'id');
    check('types de scellement', $kinds[$old1] === 'backfill' && $kinds[$old2] === 'backfill' && $kinds[$m1] === 'live');
    $m2 = CommLogMessage::create($fam, $u2, 'Merci, à demain.');
    $m3 = CommLogMessage::create($fam, $u1, 'Il a un rendez-vous chez le dentiste jeudi.', null);
    $v = CommLogChain::verify($fam);
    check('5 messages, chaîne intacte, tête présente', $v['ok'] && $v['sealed'] === 5 && strlen((string)$v['head']) === 64);
    $head = $v['head'];
    $rows = Database::fetchAll('SELECT id, chain_prev, chain_hash FROM comm_log_messages WHERE family_id=? ORDER BY id', [$fam]);
    $linked = true; for ($i = 1; $i < count($rows); $i++) if ($rows[$i]['chain_prev'] !== $rows[$i - 1]['chain_hash']) $linked = false;
    check('chaque message est lié au précédent', $linked && $rows[0]['chain_prev'] === '');

    // Un compte supprimé (user_id → NULL, former_user_id conservé) ne casse pas la chaîne.
    Database::execute('UPDATE comm_log_messages SET user_id=NULL, former_user_id=?, former_user_name=? WHERE user_id=?', [$u2, 'Parent2', $u2]);
    check('compte supprimé et détaché : chaîne toujours intacte', CommLogChain::verify($fam)['ok']);

    // Modification du contenu directement en base.
    Database::execute('UPDATE comm_log_messages SET content=? WHERE id=?', ['Texte falsifié', $m2]);
    $v = CommLogChain::verify($fam);
    check('contenu modifié : détecté sur ce message', !$v['ok'] && $types($v) === ['modifie'] && $v['problems'][0]['id'] === $m2);
    Database::execute('UPDATE comm_log_messages SET content=? WHERE id=?', ['Merci, à demain.', $m2]);
    check('contenu rétabli : chaîne de nouveau intacte', CommLogChain::verify($fam)['ok']);

    // Date modifiée.
    Database::execute("UPDATE comm_log_messages SET created_at = created_at - INTERVAL 1 DAY WHERE id=?", [$m3]);
    check('date modifiée : détectée', in_array('modifie', $types(CommLogChain::verify($fam)), true));
    Database::execute("UPDATE comm_log_messages SET created_at = created_at + INTERVAL 1 DAY WHERE id=?", [$m3]);

    // Suppression d'un message au milieu : le suivant signale un lien rompu.
    $copy = Database::fetch('SELECT * FROM comm_log_messages WHERE id=?', [$m2]);
    Database::execute('DELETE FROM comm_log_messages WHERE id=?', [$m2]);
    $v = CommLogChain::verify($fam);
    check('suppression au milieu : lien rompu sur le message suivant', !$v['ok'] && $types($v) === ['lien_rompu'] && $v['problems'][0]['id'] === $m3);

    // Ajout direct en base d'un message sans empreinte, après des messages scellés.
    $fake = Database::insert('INSERT INTO comm_log_messages (family_id, user_id, content) VALUES (?,?,?)', [$fam, $u1, 'ajouté en base']);
    check('ajout direct en base : signalé', in_array('sans_empreinte', $types(CommLogChain::verify($fam)), true));
    Database::execute('DELETE FROM comm_log_messages WHERE id=?', [$fake]);

    // Limite documentée : retirer les DERNIERS messages n'est pas détectable (d'où l'empreinte de tête à conserver ailleurs).
    $m4 = CommLogMessage::create($fam, $u1, 'Dernier message.');
    $v4 = CommLogChain::verify($fam); $headBefore = $v4['head'];
    Database::execute('DELETE FROM comm_log_messages WHERE id=?', [$m4]);
    $vt = CommLogChain::verify($fam);
    check('limite : retrait du dernier message non détecté par la chaîne seule', $vt['head'] !== $headBefore && !in_array('modifie', $types($vt), true));
    check('mais l\'empreinte de tête conservée ailleurs ne correspond plus', $vt['head'] !== $headBefore);

    // Famille isolée : la chaîne d'une famille n'est pas affectée par une autre.
    $fam2 = \App\Models\Family::create("CHAIN2-$tag");
    $uB = Database::insert("INSERT INTO users (family_id, name, email, password, role, color) VALUES (?,?,?,?, 'admin', '#123456')", [$fam2, 'B', "b-$tag@example.test", 'x']);
    CommLogMessage::create($fam2, $uB, 'autre famille');
    check('autre famille : chaîne indépendante et intacte', CommLogChain::verify($fam2)['ok'] && CommLogChain::verify($fam2)['sealed'] === 1);

    // Audio : l'empreinte du fichier est scellée ; une altération est détectée (famille neuve : la chaîne de $fam est volontairement rompue plus haut).
    $fam3 = \App\Models\Family::create("CHAIN3-$tag");
    $u3 = Database::insert("INSERT INTO users (family_id, name, email, password, role, color) VALUES (?,?,?,?, 'admin', '#123456')", [$fam3, 'C', "c-$tag@example.test", 'x']);
    $dir = BASE_PATH . '/storage/voice-test-' . $tag; @mkdir($dir, 0775, true);
    $audio = "$dir/a.webm"; file_put_contents($audio, 'AUDIO-ORIGINAL');
    // Chemin de test résolu par FileStore comme un chemin legacy sous public/ : on passe par un chemin relatif au projet.
    $rel = '/public/uploads/zz-chain-' . $tag . '.webm'; $abs = BASE_PATH . $rel; @mkdir(dirname($abs), 0755, true); copy($audio, $abs);
    $ma = CommLogMessage::create($fam3, $u3, '', null, $rel, 'a.webm', 'audio/webm', 3);
    $row = Database::fetch('SELECT audio_sha256 FROM comm_log_messages WHERE id=?', [$ma]);
    check('audio : empreinte du fichier enregistrée', $row['audio_sha256'] === hash('sha256', 'AUDIO-ORIGINAL'));
    check('audio intact : chaîne intacte', CommLogChain::verify($fam3)['ok']);
    file_put_contents($abs, 'AUDIO-TRUQUE');
    check('audio altéré : détecté', in_array('audio_modifie', $types(CommLogChain::verify($fam3)), true));
    @unlink($abs);
    check('audio absent : signalé', in_array('audio_absent', $types(CommLogChain::verify($fam3)), true));
    @unlink($audio); @rmdir($dir);

    // Rattrapage par la tâche planifiée.
    $late = Database::insert('INSERT INTO comm_log_messages (family_id, user_id, content) VALUES (?,?,?)', [$fam2, $uB, 'non scellé']);
    $n = CommLogChain::sealFamily($fam2);
    check('tâche planifiée : message en attente scellé', $n === 1 && CommLogChain::verify($fam2)['sealed'] === 2);
} finally {
    Database::execute('DELETE FROM families WHERE id IN (?,?,?)', [$fam, $fam2 ?? 0, $fam3 ?? 0]);
}
echo "\n$pass vérification(s) réussie(s), $fail échec(s).\n";
exit($fail ? 1 : 0);
