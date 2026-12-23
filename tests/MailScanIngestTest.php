<?php
/**
 * Test d'intégration de la réception des scans (nécessite une base MariaDB/MySQL jetable avec le schéma
 * appliqué : DB_HOST/DB_PORT/DB_NAME/DB_USER/DB_PASS en variables d'environnement). Ne jamais le lancer
 * contre une base réelle : il crée et supprime une famille de test.
 *
 * Usage : php tests/MailScanIngestTest.php
 */
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});

use App\Core\Database;
use App\Core\MailScanIngest;
use App\Core\MailScanSignature as Sig;
use App\Models\AppSetting;

if (getenv('DB_NAME') === false || getenv('MAILSCAN_TEST_OK') !== '1') {
    fwrite(STDERR, "Refusé : définir DB_NAME vers une base JETABLE et MAILSCAN_TEST_OK=1.\n");
    exit(2);
}

$fail = 0;
function check(string $label, $actual, $expected): void {
    global $fail;
    if ($actual !== $expected) { $fail++; echo "FAIL  $label — attendu " . var_export($expected, true) . ", obtenu " . var_export($actual, true) . "\n"; }
}

$secret = 'test-secret-' . bin2hex(random_bytes(8));
$tmp = sys_get_temp_dir() . '/mailscan_it_' . bin2hex(random_bytes(4));
mkdir($tmp);

// Famille + membre + étranger
$familyId = Database::insert('INSERT INTO families (name, invite_code) VALUES (?,?)', ['Famille Éssai', 'T' . bin2hex(random_bytes(4))]);
$slugA = App\Models\Family::ensureMailSlug($familyId);
check('slug figé généré', $slugA, 'essai');
check('ensureMailSlug idempotent', App\Models\Family::ensureMailSlug($familyId), 'essai');
$familyId2 = Database::insert('INSERT INTO families (name, invite_code) VALUES (?,?)', ['Famille Essai', 'U' . bin2hex(random_bytes(4))]);
check('slug unique entre familles', App\Models\Family::ensureMailSlug($familyId2), 'essai-2');
Database::execute('UPDATE families SET name = ? WHERE id = ?', ['Autre nom', $familyId]);
check('slug inchangé après renommage', App\Models\Family::ensureMailSlug($familyId), 'essai');

$uid  = App\Models\User::create($familyId,  'Maman', 'maman-' . bin2hex(random_bytes(3)) . '@example.org', 'x');
$user = App\Models\User::findById($uid);
$otherUid = App\Models\User::create($familyId2, 'Autre', 'autre-' . bin2hex(random_bytes(3)) . '@example.org', 'x');
$other = App\Models\User::findById($otherUid);

AppSetting::set('abmail_webhook_secret', $secret);
$slug = $slugA;

/** Fabrique un appel signé ; $files = [[nom, mime, contenu]]. */
function call(array $files, array $over = []): array {
    global $secret, $tmp, $slug;
    $paths = [];
    foreach ($files as $i => [$n, $m, $c]) { $p = "$tmp/f" . bin2hex(random_bytes(3)); file_put_contents($p, $c); $paths[] = ['name' => $n, 'type' => $m, 'tmp_name' => $p, 'error' => 0, 'size' => strlen($c)]; }
    $ts = $over['ts'] ?? time();
    $mid = $over['mid'] ?? ('<' . bin2hex(random_bytes(6)) . '@t>');
    $sender = $over['sender'];
    $verified = $over['verified'] ?? true;
    $sigFiles = array_map(fn($f) => ['sha256' => hash_file('sha256', $f['tmp_name']), 'mime' => $f['type'], 'name' => $f['name']], $paths);
    $sig = $over['sig'] ?? Sig::sign($over['secret'] ?? $secret, $ts, $mid, $over['slug'] ?? $slug, $sender, $verified, $sigFiles);
    $headers = ['x-ab-timestamp' => (string)$ts, 'x-ab-message-id' => $mid, 'x-ab-family' => $over['slug'] ?? $slug, 'x-ab-sender' => $sender, 'x-ab-sender-verified' => $verified ? '1' : '0', 'x-ab-signature' => $sig];
    return [MailScanIngest::handle($headers, $paths), $mid, $headers, $paths];
}

$png = (function () { $im = imagecreatetruecolor(8, 8); ob_start(); imagepng($im); return ob_get_clean(); })();
$macroDocx = (function () use ($tmp) { $p = "$tmp/m.docx"; $z = new ZipArchive(); $z->open($p, ZipArchive::CREATE); $z->addFromString('[Content_Types].xml', '<x/>'); $z->addFromString('word/document.xml', '<w/>'); $z->addFromString('word/vbaProject.bin', 'x'); $z->close(); return file_get_contents($p); })();

// 1. Désactivé par défaut
AppSetting::set('abmail_enabled', '0');
[[$st]] = call([['a.png', 'image/png', $png]], ['sender' => $user['email']]);
check('désactivé → 404', $st, 404);
AppSetting::set('abmail_enabled', '1');

// 2. Signature
[[$st, $body]] = call([['a.png', 'image/png', $png]], ['sender' => $user['email'], 'sig' => str_repeat('0', 64)]);
check('mauvaise signature → 401', $st, 401);
[[$st]] = call([['a.png', 'image/png', $png]], ['sender' => $user['email'], 'secret' => 'autre']);
check('mauvais secret → 401', $st, 401);
[[$st]] = call([['a.png', 'image/png', $png]], ['sender' => $user['email'], 'ts' => time() - 400]);
check('horodatage périmé → 401', $st, 401);
[[$st]] = call([['a.png', 'image/png', $png]], ['sender' => $user['email'], 'slug' => 'inconnue']);
check('famille inconnue → 404', $st, 404);

// 3. Fichier modifié après signature
[$res, $mid, $headers, $paths] = call([['a.png', 'image/png', $png]], ['sender' => $user['email']]);
check('appel valide → 200', $res[0], 200);
$docs = Database::fetchAll('SELECT * FROM documents WHERE family_id = ?', [$familyId]);
check('image rangée ou à traiter (pas de perte)', count($docs) + count(App\Models\MailScanMessage::toReview($familyId)), 1);
$status = $res[1]['files'][0]['status'];
check('statut connu', in_array($status, ['processed', 'to_review'], true), true);
// Une image vide n'a pas de texte → à traiter ; le fichier est conservé et la famille notifiée.
check('image sans texte → à traiter', $status, 'to_review');
$rev = App\Models\MailScanMessage::toReview($familyId);
check('fichier conservé sur disque', $rev && is_file(BASE_PATH . $rev[0]['file_path']), true);

// 4. Rejeu : même message-id → doublon, aucun effet
$before = (int)Database::fetch('SELECT COUNT(*) c FROM mail_scan_files WHERE family_id = ?', [$familyId])['c'];
$res2 = MailScanIngest::handle($headers, $paths);
check('rejeu → 200 doublon', [$res2[0], $res2[1]['duplicate']], [200, true]);
check('rejeu sans effet', (int)Database::fetch('SELECT COUNT(*) c FROM mail_scan_files WHERE family_id = ?', [$familyId])['c'], $before);

// 5. Falsification d'un fichier après signature
$tampered = $paths; file_put_contents($tampered[0]['tmp_name'], $png . 'x');
$h2 = $headers; $h2['x-ab-message-id'] = '<autre@t>';
check('fichier modifié → 401', MailScanIngest::handle($h2, $tampered)[0], 401);

// 6. Expéditeurs
[[$st, $body]] = call([['a.png', 'image/png', $png]], ['sender' => 'inconnu@example.org']);
check('expéditeur inconnu → rejeté', [$st, $body['files'][0]['status'], $body['files'][0]['reason']], [200, 'rejected', 'sender_not_member']);
[[$st, $body]] = call([['a.png', 'image/png', $png]], ['sender' => $other['email']]);
check('membre d\'une AUTRE famille → rejeté', $body['files'][0]['reason'], 'sender_not_member');
[[$st, $body]] = call([['a.png', 'image/png', $png]], ['sender' => $user['email'], 'verified' => false]);
check('expéditeur non vérifié → rejeté', $body['files'][0]['reason'], 'sender_not_verified');

// 7. Types
[[$st, $body]] = call([['m.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', $macroDocx]], ['sender' => $user['email']]);
check('docx avec macros → rejeté', $body['files'][0]['reason'], 'macros');
[[$st, $body]] = call([['x.exe', 'application/octet-stream', 'MZ....']], ['sender' => $user['email']]);
check('exe → rejeté', $body['files'][0]['reason'], 'type_not_allowed');

// 8. Message mixte : un fichier refusé n'empêche pas les autres
[[$st, $body]] = call([['x.exe', 'application/octet-stream', 'MZ....'], ['b.png', 'image/png', $png]], ['sender' => $user['email']]);
check('message mixte', [$st, count($body['files']), $body['files'][0]['status']], [200, 2, 'rejected']);

// 8b. Chemin nominal : documents lisibles rangés dans Documents (PDF avec texte, ODT converti par LibreOffice)
if (App\Core\OcrHelper::findBinary('soffice') !== '' && App\Core\OcrHelper::findBinary('pdftotext') !== '') {
    $odtPath = "$tmp/lettre.odt"; $z = new ZipArchive(); $z->open($odtPath, ZipArchive::CREATE);
    $z->addFromString('mimetype', 'application/vnd.oasis.opendocument.text');
    $z->addFromString('content.xml', '<?xml version="1.0"?><office:document-content xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0" xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0" office:version="1.2"><office:body><office:text><text:p>Facture electricite numero 12345</text:p></office:text></office:body></office:document-content>');
    $z->addFromString('META-INF/manifest.xml', '<?xml version="1.0"?><manifest:manifest xmlns:manifest="urn:oasis:names:tc:opendocument:xmlns:manifest:1.0" manifest:version="1.2"><manifest:file-entry manifest:full-path="/" manifest:media-type="application/vnd.oasis.opendocument.text"/><manifest:file-entry manifest:full-path="content.xml" manifest:media-type="text/xml"/></manifest:manifest>');
    $z->close();
    $odt = file_get_contents($odtPath);
    $work = "$tmp/w"; mkdir($work);
    $pdfBytes = file_get_contents(App\Core\MailScanFiles::convertToPdf($odtPath, 'odt', $work));

    [[$st, $body]] = call([['Facture EDF.pdf', 'application/pdf', $pdfBytes]], ['sender' => $user['email']]);
    check('PDF lisible → rangé', [$st, $body['files'][0]['status']], [200, 'processed']);
    $doc = Database::fetch('SELECT * FROM documents WHERE id = ?', [$body['files'][0]['document_id'] ?? 0]);
    check('document créé pour la bonne famille', (int)($doc['family_id'] ?? 0), $familyId);
    check('texte OCR conservé', str_contains((string)($doc['ocr_text'] ?? ''), 'Facture electricite'), true);
    check('fichier du document présent', !empty($doc['file_path']) && is_file(BASE_PATH . $doc['file_path']), true);
    check('titre tiré du nom de fichier', $doc['title'] ?? null, 'Facture EDF');
    check('membre expéditeur propriétaire', (int)($doc['user_id'] ?? 0), $uid);
    @unlink(BASE_PATH . ($doc['file_path'] ?? ''));

    [[$st, $body]] = call([['lettre.odt', 'application/vnd.oasis.opendocument.text', $odt]], ['sender' => $user['email']]);
    check('ODT converti puis rangé', [$st, $body['files'][0]['status']], [200, 'processed']);
    $doc = Database::fetch('SELECT * FROM documents WHERE id = ?', [$body['files'][0]['document_id'] ?? 0]);
    check('ODT stocké en PDF', $doc['file_mime'] ?? null, 'application/pdf');
    check('note de conversion', str_contains((string)($doc['notes'] ?? ''), 'converti depuis lettre.odt'), true);
    @unlink(BASE_PATH . ($doc['file_path'] ?? ''));
} else {
    echo "(soffice/pdftotext absents : chemin nominal non testé)\n";
}

// 9. Un traitement qui plante libère l'identifiant (réessai possible)
[$res, $mid] = call([['a.png', 'image/png', $png]], ['sender' => $user['email'], 'mid' => '<crash@t>']);
check('premier envoi ok', $res[0], 200);
App\Models\MailScanMessage::release('<crash@t>');
check('identifiant libéré → traitable à nouveau', App\Models\MailScanMessage::claim('<crash@t>', $familyId, 'x'), true);

// Nettoyage
foreach (Database::fetchAll('SELECT file_path FROM mail_scan_files WHERE family_id = ? AND file_path IS NOT NULL', [$familyId]) as $r) @unlink(BASE_PATH . $r['file_path']);
Database::execute('DELETE FROM families WHERE id IN (?, ?)', [$familyId, $familyId2]);
exec('rm -rf ' . escapeshellarg($tmp));
check('suppression en cascade', (int)Database::fetch('SELECT COUNT(*) c FROM mail_scan_files WHERE family_id = ?', [$familyId])['c'], 0);

echo $fail ? "$fail échec(s)\n" : "OK\n";
exit($fail ? 1 : 0);
