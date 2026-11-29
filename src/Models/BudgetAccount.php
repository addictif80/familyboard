<?php
namespace App\Models;

use App\Core\Database;

/** Compte (bancaire ou autre) auquel une transaction/charge récurrente du module Budget peut
 *  être rattachée — voir App\Models\Budget. Un compte joint n'est pas un cas particulier : c'est
 *  simplement un compte avec plusieurs propriétaires dans budget_account_owners. */
class BudgetAccount
{
    /** Chaque compte avec la liste de ses propriétaires (noms concaténés pour l'affichage, ids
     *  pour pré-cocher le formulaire d'édition). */
    public static function getByFamily(int $familyId): array
    {
        $accounts = Database::fetchAll(
            'SELECT * FROM budget_accounts WHERE family_id=? ORDER BY is_closed ASC, name ASC',
            [$familyId]
        );
        if (!$accounts) return [];

        $ids = array_column($accounts, 'id');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $owners = Database::fetchAll(
            "SELECT bao.account_id, u.id as user_id, u.name as user_name
             FROM budget_account_owners bao JOIN users u ON u.id = bao.user_id
             WHERE bao.account_id IN ($placeholders) ORDER BY u.name ASC",
            $ids
        );
        $ownersByAccount = [];
        foreach ($owners as $o) {
            $ownersByAccount[(int)$o['account_id']][] = ['id' => (int)$o['user_id'], 'name' => $o['user_name']];
        }
        foreach ($accounts as &$a) {
            $a['owners'] = $ownersByAccount[(int)$a['id']] ?? [];
        }
        return $accounts;
    }

    public static function accountBelongsToFamily(int $accountId, int $familyId): bool
    {
        return (bool)Database::fetch('SELECT 1 FROM budget_accounts WHERE id=? AND family_id=?', [$accountId, $familyId]);
    }

    public static function getById(int $id): ?array
    {
        return Database::fetch('SELECT * FROM budget_accounts WHERE id=?', [$id]);
    }

    public static function create(int $familyId, string $name, string $color, string $icon, array $ownerIds): int
    {
        $id = Database::insert(
            'INSERT INTO budget_accounts (family_id, name, color, icon) VALUES (?,?,?,?)',
            [$familyId, $name, $color ?: '#4A90D9', $icon ?: '🏦']
        );
        self::setOwners($id, $ownerIds);
        return $id;
    }

    public static function update(int $id, int $familyId, string $name, string $color, string $icon, bool $isClosed, array $ownerIds): void
    {
        Database::execute(
            'UPDATE budget_accounts SET name=?, color=?, icon=?, is_closed=? WHERE id=? AND family_id=?',
            [$name, $color ?: '#4A90D9', $icon ?: '🏦', $isClosed ? 1 : 0, $id, $familyId]
        );
        self::setOwners($id, $ownerIds);
    }

    /** Remplace entièrement la liste des propriétaires (pas de diff fin — un compte a rarement
     *  plus de 2-3 propriétaires, autant tout réécrire à chaque sauvegarde). */
    private static function setOwners(int $accountId, array $ownerIds): void
    {
        Database::execute('DELETE FROM budget_account_owners WHERE account_id=?', [$accountId]);
        foreach (array_unique(array_map('intval', $ownerIds)) as $userId) {
            if ($userId <= 0) continue;
            Database::execute('INSERT IGNORE INTO budget_account_owners (account_id, user_id) VALUES (?,?)', [$accountId, $userId]);
        }
    }

    /** Les transactions/charges déjà rattachées à ce compte restent en base avec account_id=NULL
     *  (ON DELETE SET NULL) — supprimer un compte ne supprime jamais l'historique financier. */
    public static function delete(int $id, int $familyId): void
    {
        Database::execute('DELETE FROM budget_accounts WHERE id=? AND family_id=?', [$id, $familyId]);
    }
}
