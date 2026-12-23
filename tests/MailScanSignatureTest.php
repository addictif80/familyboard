<?php
/** Usage : php tests/MailScanSignatureTest.php */
require __DIR__ . '/../src/Core/MailScanSignature.php';

use App\Core\MailScanSignature as S;

$fail = 0;
function check(string $label, $actual, $expected): void {
    global $fail;
    if ($actual !== $expected) { $fail++; echo "FAIL  $label — attendu " . var_export($expected, true) . ", obtenu " . var_export($actual, true) . "\n"; }
}

$now = 1_800_000_000;
$files = [
    ['sha256' => str_repeat('a', 64), 'mime' => 'application/pdf', 'name' => 'facture.pdf'],
    ['sha256' => str_repeat('b', 64), 'mime' => 'image/png',       'name' => "scan\n1.png"],
];
$sig = S::sign('secret', $now, '<m1@x>', 'dupont', 'Maman@Example.org', true, $files);

check('signature valide', S::verify('secret', $sig, $now, '<m1@x>', 'dupont', 'maman@example.org', true, $files, $now), true);
check('mauvais secret', S::verify('autre', $sig, $now, '<m1@x>', 'dupont', 'maman@example.org', true, $files, $now), false);
check('message-id modifié', S::verify('secret', $sig, $now, '<m2@x>', 'dupont', 'maman@example.org', true, $files, $now), false);
check('famille modifiée', S::verify('secret', $sig, $now, '<m1@x>', 'martin', 'maman@example.org', true, $files, $now), false);
check('expéditeur modifié', S::verify('secret', $sig, $now, '<m1@x>', 'dupont', 'pirate@example.org', true, $files, $now), false);
check('vérification expéditeur modifiée', S::verify('secret', $sig, $now, '<m1@x>', 'dupont', 'maman@example.org', false, $files, $now), false);
$tamperedName = $files; $tamperedName[0]['name'] = 'virus.pdf';
check('nom de fichier modifié', S::verify('secret', $sig, $now, '<m1@x>', 'dupont', 'maman@example.org', true, $tamperedName, $now), false);
$tamperedHash = $files; $tamperedHash[1]['sha256'] = str_repeat('c', 64);
check('empreinte modifiée', S::verify('secret', $sig, $now, '<m1@x>', 'dupont', 'maman@example.org', true, $tamperedHash, $now), false);
check('fichier retiré', S::verify('secret', $sig, $now, '<m1@x>', 'dupont', 'maman@example.org', true, [$files[0]], $now), false);
check('ordre inversé', S::verify('secret', $sig, $now, '<m1@x>', 'dupont', 'maman@example.org', true, array_reverse($files), $now), false);
check('horodatage trop ancien', S::verify('secret', $sig, $now, '<m1@x>', 'dupont', 'maman@example.org', true, $files, $now + 301), false);
check('horodatage au bord', S::verify('secret', $sig, $now, '<m1@x>', 'dupont', 'maman@example.org', true, $files, $now + 300), true);
check('signature vide', S::verify('secret', '', $now, '<m1@x>', 'dupont', 'maman@example.org', true, $files, $now), false);
check('secret vide refusé', S::verify('', $sig, $now, '<m1@x>', 'dupont', 'maman@example.org', true, $files, $now), false);
check('majuscules de signature acceptées', S::verify('secret', strtoupper($sig), $now, '<m1@x>', 'dupont', 'maman@example.org', true, $files, $now), true);

// Vecteur de référence (à rejouer côté abmailserver) : mêmes entrées → même signature.
$ref = [
    ['sha256' => hash('sha256', 'contenu-pdf'), 'mime' => 'application/pdf', 'name' => 'Facture EDF é.pdf'],
    ['sha256' => hash('sha256', 'contenu-png'), 'mime' => 'image/png', 'name' => 'scan 1.png'],
];
check('vecteur : chaîne canonique', S::canonical(1766500000, '<abc123@mail.exemple.fr>', 'dupont', 'Maman@Exemple.fr', true, $ref),
    "1766500000\n<abc123@mail.exemple.fr>\ndupont\nmaman@exemple.fr\n1\n"
    . "3bd49d4bd68546019d49e2e7a007c94320d4759c8dc959a46992b07105541f0d:application/pdf:RmFjdHVyZSBFREYgw6kucGRm\n"
    . "9dad03edc247204691a0815822d08fd200ec5a653a91fa770bc47e97a37c3e4d:image/png:c2NhbiAxLnBuZw==");
check('vecteur : signature', S::sign('secret-de-test', 1766500000, '<abc123@mail.exemple.fr>', 'dupont', 'Maman@Exemple.fr', true, $ref),
    '660410441e1f877f224a55cb41b8060a75910d41970e89443325965c1d38ea8d');

echo $fail ? "$fail échec(s)\n" : "OK\n";
exit($fail ? 1 : 0);
