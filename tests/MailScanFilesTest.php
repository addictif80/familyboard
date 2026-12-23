<?php
/** Usage : php tests/MailScanFilesTest.php  (la conversion LibreOffice n'est testée que si soffice est installé) */
define('BASE_PATH', dirname(__DIR__));
require __DIR__ . '/../src/Core/OcrHelper.php';
require __DIR__ . '/../src/Core/MailScanFiles.php';
require __DIR__ . '/../src/Core/MailSlug.php';

use App\Core\MailScanFiles as F;
use App\Core\MailSlug;

$fail = 0;
function check(string $label, $actual, $expected): void {
    global $fail;
    if ($actual !== $expected) { $fail++; echo "FAIL  $label — attendu " . var_export($expected, true) . ", obtenu " . var_export($actual, true) . "\n"; }
}
$tmp = sys_get_temp_dir() . '/mailscan_test_' . bin2hex(random_bytes(4));
mkdir($tmp);
function zip(string $path, array $entries): string {
    $z = new ZipArchive(); $z->open($path, ZipArchive::CREATE);
    foreach ($entries as $n => $c) $z->addFromString($n, $c);
    $z->close(); return $path;
}
function cls(string $name, string $path): string { $c = F::classify($name, $path, filesize($path)); return $c['kind'] . ($c['reason'] ? ':' . $c['reason'] : ''); }

// PDF minimal valide
$pdf = "$tmp/a.pdf"; file_put_contents($pdf, "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");
check('pdf accepté', cls('Facture.PDF', $pdf), 'direct');
check('pdf sous faux nom png', cls('x.png', $pdf), 'rejected:content_mismatch');

$png = "$tmp/a.png"; $im = imagecreatetruecolor(8, 8); imagepng($im, $png);
check('png accepté', cls('scan.png', $png), 'direct');
check('png sous faux nom pdf', cls('scan.pdf', $png), 'rejected:content_mismatch');

$docx = zip("$tmp/a.docx", ['[Content_Types].xml' => '<x/>', 'word/document.xml' => '<w/>']);
check('docx accepté', cls('lettre.docx', $docx), 'office');
$docxMacro = zip("$tmp/b.docx", ['[Content_Types].xml' => '<x/>', 'word/document.xml' => '<w/>', 'word/vbaProject.bin' => 'x']);
check('docx avec projet VBA refusé', cls('lettre.docx', $docxMacro), 'rejected:macros');
check('extension .docm refusée', cls('lettre.docm', $docx), 'rejected:macros');
check('extension .xlsm refusée', cls('a.xlsm', $docx), 'rejected:macros');
check('zip quelconque sous nom docx', cls('a.docx', zip("$tmp/c.zip", ['a.txt' => 'x'])), 'rejected:content_mismatch');
$xlsx = zip("$tmp/a.xlsx", ['xl/workbook.xml' => '<w/>']);
check('xlsx accepté', cls('compta.xlsx', $xlsx), 'office');
$ods = zip("$tmp/a.ods", ['mimetype' => 'application/vnd.oasis.opendocument.spreadsheet', 'content.xml' => '<c/>']);
check('ods accepté', cls('t.ods', $ods), 'office');
$odsMacro = zip("$tmp/b.ods", ['mimetype' => 'x', 'content.xml' => '<c/>', 'Basic/Standard/m.xml' => 'x']);
check('ods avec Basic refusé', cls('t.ods', $odsMacro), 'rejected:macros');

$ole = "$tmp/a.doc"; file_put_contents($ole, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1" . str_repeat("\0", 100));
check('doc OLE accepté', cls('vieux.doc', $ole), 'office');
$oleVba = "$tmp/b.doc"; file_put_contents($oleVba, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1" . mb_convert_encoding('_VBA_PROJECT', 'UTF-16LE', 'UTF-8'));
check('doc avec flux VBA refusé', cls('vieux.doc', $oleVba), 'rejected:macros');
$oleText = "$tmp/c.doc"; file_put_contents($oleText, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1" . mb_convert_encoding('Cours de VBA et Macros', 'UTF-16LE', 'UTF-8'));
check('doc qui parle de VBA accepté', cls('cours.doc', $oleText), 'office');
check('faux doc (texte)', cls('x.doc', $pdf), 'rejected:content_mismatch');

$exe = "$tmp/a.exe"; file_put_contents($exe, 'MZ');
check('exe refusé', cls('setup.exe', $exe), 'rejected:type_not_allowed');
check('double extension refusée', cls('facture.pdf.exe', $exe), 'rejected:type_not_allowed');
check('html refusé', cls('a.html', $exe), 'rejected:type_not_allowed');
$empty = "$tmp/e.pdf"; file_put_contents($empty, '');
check('fichier vide', cls('e.pdf', $empty), 'rejected:empty');
check('trop gros', F::classify('a.pdf', $pdf, F::MAX_SIZE + 1)['reason'], 'too_large');

// Conversion réelle (LibreOffice)
if (App\Core\OcrHelper::findBinary('soffice') !== '') {
    $odt = zip("$tmp/real.odt", [
        'mimetype' => 'application/vnd.oasis.opendocument.text',
        'content.xml' => '<?xml version="1.0"?><office:document-content xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0" xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0" office:version="1.2"><office:body><office:text><text:p>Facture electricite numero 12345</text:p></office:text></office:body></office:document-content>',
        'META-INF/manifest.xml' => '<?xml version="1.0"?><manifest:manifest xmlns:manifest="urn:oasis:names:tc:opendocument:xmlns:manifest:1.0" manifest:version="1.2"><manifest:file-entry manifest:full-path="/" manifest:media-type="application/vnd.oasis.opendocument.text"/><manifest:file-entry manifest:full-path="content.xml" manifest:media-type="text/xml"/></manifest:manifest>',
    ]);
    check('odt réel classé office', cls('facture.odt', $odt), 'office');
    $work = "$tmp/work"; mkdir($work);
    $out = F::convertToPdf($odt, 'odt', $work);
    check('conversion produit un PDF', $out !== null && str_starts_with((string)file_get_contents($out, false, null, 0, 5), '%PDF'), true);
    if ($out && App\Core\OcrHelper::findBinary('pdftotext') !== '') {
        check('texte extrait du PDF converti', str_contains(App\Core\OcrHelper::run($out, 'application/pdf'), 'Facture electricite'), true);
    }
} else { echo "(soffice absent : conversion non testée)\n"; }

// Slugs
check('slug accents + « famille » retiré', MailSlug::fromName('Famille Dupont-Léger'), 'dupont-leger');
check('slug sans préfixe famille', MailSlug::fromName('Martin'), 'martin');
check('slug « La famille X »', MailSlug::fromName('La famille Durand'), 'durand');
check('slug « Famille » seul', MailSlug::fromName('Famille'), 'famille');
check('slug trop court', MailSlug::fromName('Al'), 'famille');
check('slug symboles', MailSlug::fromName('  !!! '), 'famille');
check('slug longueur', strlen(MailSlug::fromName(str_repeat('abc ', 30))) <= 32, true);
check('slug valide', MailSlug::isValid(MailSlug::fromName("L'équipe d'été 2026")), true);
check('numérotation', [MailSlug::withNumber('dupont', 1), MailSlug::withNumber('dupont', 2)], ['dupont', 'dupont-2']);
check('numérotation reste ≤ 32', strlen(MailSlug::withNumber(str_repeat('a', 30), 12)) <= 32, true);
check('slug invalide : tiret au bord', [MailSlug::isValid('-ab'), MailSlug::isValid('ab-'), MailSlug::isValid('ab'), MailSlug::isValid('Ab1'), MailSlug::isValid('a-b')], [false, false, false, false, true]);

exec('rm -rf ' . escapeshellarg($tmp));
echo $fail ? "$fail échec(s)\n" : "OK\n";
exit($fail ? 1 : 0);
