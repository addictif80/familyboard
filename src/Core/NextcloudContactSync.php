<?php
namespace App\Core;

use App\Models\AppSetting;
use App\Models\NextcloudContactItem;
use App\Models\User;

/**
 * Synchronisation à sens unique FamilyBoard → Nextcloud (contacts), à l'échelle de la FAMILLE —
 * voir App\Core\NextcloudCardDavClient. Un seul carnet "familyboard" PARTAGÉ par famille (pas un
 * par membre, contrairement au calendrier), possédé par le fondateur de la famille
 * (users.is_founder) une fois son espace connecté (voir
 * Settings\StorageController::connectNextcloudStorage) — jamais par le compte admin partagé.
 *
 * Une famille dont le fondateur n'a pas encore connecté son espace est simplement ignorée
 * (skipped), pas en erreur — rattrapée automatiquement dès qu'il se connecte.
 *
 * Fonctionne par RÉCONCILIATION comme NextcloudCalendarSync (voir son docblock) : pas de hook sur
 * chaque écriture de contact, juste une comparaison de l'état désiré (ContactFeed::buildItems())
 * contre ce qui a déjà été poussé (nextcloud_contact_items).
 */
class NextcloudContactSync
{
    public static function isEnabled(): bool
    {
        return AppSetting::get('nextcloud_contacts_sync_enabled', '0') === '1';
    }

    /** @return array{pushed:int, updated:int, deleted:int, skipped:bool, error:?string} */
    public static function syncFamily(int $familyId): array
    {
        $result = ['pushed' => 0, 'updated' => 0, 'deleted' => 0, 'skipped' => false, 'error' => null];
        if (!self::isEnabled()) {
            $result['skipped'] = true;
            return $result;
        }

        $founder = \App\Core\Database::fetch(
            'SELECT * FROM users WHERE family_id = ? AND is_founder = 1 LIMIT 1',
            [$familyId]
        );
        if (!$founder || empty($founder['ldap_username'])) {
            $result['skipped'] = true;
            return $result;
        }
        $appPassword = User::getNextcloudAppPassword((int)$founder['id']);
        if (!$appPassword) {
            // Pas encore connecté (voir Settings\StorageController::connectNextcloudStorage) — pas une
            // erreur, rattrapé dès qu'il se connecte.
            $result['skipped'] = true;
            return $result;
        }
        $actAs = ['username' => $founder['ldap_username'], 'password' => $appPassword];
        $davUsername = User::nextcloudUsername($founder); // espace DAV réel — distinct en cas de collision d'uid (voir User::nextcloudUsername())

        $addressBookError = null;
        if (!NextcloudCardDavClient::ensureAddressBook($davUsername, $actAs, $addressBookError)) {
            $result['error'] = 'Impossible de créer/joindre le carnet d\'adresses Nextcloud : ' . ($addressBookError ?: 'erreur inconnue') . '.';
            return $result;
        }

        $desired = ContactFeed::buildItems($familyId); // uid => contenu vCard
        $tracked = NextcloudContactItem::getForFamily($familyId); // uid => hash

        foreach ($desired as $uid => $vcard) {
            $hash = hash('sha256', $vcard);
            if (!isset($tracked[$uid])) {
                if (NextcloudCardDavClient::putContact($davUsername, $actAs, $uid, $vcard)) {
                    NextcloudContactItem::upsert($familyId, $uid, $hash);
                    $result['pushed']++;
                }
            } elseif ($tracked[$uid] !== $hash) {
                if (NextcloudCardDavClient::putContact($davUsername, $actAs, $uid, $vcard)) {
                    NextcloudContactItem::upsert($familyId, $uid, $hash);
                    $result['updated']++;
                }
            }
        }

        foreach ($tracked as $uid => $hash) {
            if (!isset($desired[$uid])) {
                if (NextcloudCardDavClient::deleteContact($davUsername, $actAs, $uid)) {
                    NextcloudContactItem::delete($familyId, $uid);
                    $result['deleted']++;
                }
            }
        }

        return $result;
    }

    /** Synchronise toutes les familles éligibles — utilisé par le cron (throttlé) et par le
     *  déclenchement manuel admin, même pattern que NextcloudCalendarSync::syncAllMembers(). */
    public static function syncAllFamilies(): array
    {
        $totals = ['families' => 0, 'pushed' => 0, 'updated' => 0, 'deleted' => 0, 'errors' => []];
        if (!self::isEnabled()) return $totals;

        foreach (\App\Core\Database::fetchAll('SELECT id, name FROM families') as $family) {
            $r = self::syncFamily((int)$family['id']);
            if ($r['skipped']) continue;
            $totals['families']++;
            $totals['pushed'] += $r['pushed'];
            $totals['updated'] += $r['updated'];
            $totals['deleted'] += $r['deleted'];
            if ($r['error']) $totals['errors'][] = $family['name'] . ' : ' . $r['error'];
        }
        return $totals;
    }
}
