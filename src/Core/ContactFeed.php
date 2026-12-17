<?php
namespace App\Core;

use App\Models\Contact;

/** Construit les vCards (format 3.0) du carnet d'adresses d'une famille, pour la synchronisation
 *  à sens unique vers Nextcloud (voir NextcloudContactSync) — même principe que CalendarFeed pour
 *  le calendrier : FamilyBoard reste la seule source de vérité. */
class ContactFeed
{
    /** @return array<string, string> uid => contenu vCard complet (BEGIN:VCARD...END:VCARD) */
    public static function buildItems(int $familyId): array
    {
        $items = [];
        foreach (Contact::getByFamily($familyId) as $contact) {
            $uid = 'familyboard-contact-' . $contact['id'];
            $items[$uid] = self::buildVcard($uid, $contact);
        }
        return $items;
    }

    private static function buildVcard(string $uid, array $contact): string
    {
        $first = trim($contact['first_name'] ?? '');
        $last  = trim($contact['last_name'] ?? '');
        $fullName = trim($first . ' ' . $last) ?: 'Contact';

        $lines = [
            'BEGIN:VCARD',
            'VERSION:3.0',
            'UID:' . $uid,
            'N:' . self::escape($last) . ';' . self::escape($first) . ';;;',
            'FN:' . self::escape($fullName),
        ];
        if (!empty($contact['phone']))  $lines[] = 'TEL;TYPE=CELL:' . self::escape($contact['phone']);
        if (!empty($contact['phone2'])) $lines[] = 'TEL;TYPE=HOME:' . self::escape($contact['phone2']);
        if (!empty($contact['email']))  $lines[] = 'EMAIL;TYPE=INTERNET:' . self::escape($contact['email']);
        if (!empty($contact['address'])) $lines[] = 'ADR;TYPE=HOME:;;' . self::escape(str_replace("\n", ', ', $contact['address'])) . ';;;;';
        if (!empty($contact['birthday'])) {
            $bday = str_replace('-', '', substr($contact['birthday'], 0, 10));
            if (preg_match('/^\d{8}$/', $bday)) $lines[] = 'BDAY:' . $bday;
        }
        if (!empty($contact['notes'])) $lines[] = 'NOTE:' . self::escape($contact['notes']);
        $lines[] = 'END:VCARD';

        return implode("\r\n", $lines) . "\r\n";
    }

    /** Échappement vCard (RFC 6350) : antislash, virgule, point-virgule, retours à la ligne. */
    private static function escape(string $value): string
    {
        $value = str_replace(['\\', ',', ';'], ['\\\\', '\\,', '\\;'], $value);
        return str_replace(["\r\n", "\n"], '\\n', $value);
    }
}
