<?php
namespace App\Core;

use App\Models\DataExport;

/**
 * Reconstitue, approximativement, dans user_activity_log les actions des membres antérieures à
 * la mise en place de ce journal (voir UserActivityLog) — à partir des colonnes created_at/
 * updated_at des tables déjà attribuables à un membre (App\Models\DataExport::userOwnedTables()).
 *
 * Volontairement très partiel, annoncé comme tel dans le rapport et dans le gabarit admin :
 *  - pas d'IP, pas de user-agent, pas de contenu de formulaire (le détail n'existait pas à l'époque) ;
 *  - une seule entrée de création par ligne (+ une de modification si updated_at diffère et existe),
 *    jamais les suppressions (la ligne n'existe plus) ni les actions de simple consultation ;
 *  - un membre depuis supprimé (colonne d'appartenance passée à NULL, voir AccountDeletion) n'est pas
 *    couvert : sans compte, impossible de reconstituer qui a agi.
 *
 * Idempotent comme StorageBackfill : chaque ligne reconstituée porte method='BACKFILL' et
 * target_id=<id de la ligne source>, revérifié avant chaque insertion — relancer l'outil ne
 * duplique jamais une entrée déjà reconstituée. Simulation puis application, même convention que
 * StorageBackfill (voir AdminController::runStorageBackfill).
 */
class UserActivityBackfill
{
    private bool $apply;
    private array $stats = ['inserted' => 0, 'skipped_existing' => 0, 'skipped_no_user' => 0, 'tables_skipped' => 0];
    private array $perTable = [];
    private array $log = [];

    public function __construct(bool $apply)
    {
        $this->apply = $apply;
    }

    /** @return array{apply: bool, log: string[], stats: array, per_table: array} */
    public function run(): array
    {
        $this->log[] = $this->apply
            ? '=== MODE APPLICATION (les entrées reconstituées seront enregistrées) ==='
            : "=== MODE SIMULATION (rien n'est enregistré) ===";
        $this->log[] = '';

        $existingColumns = $this->tableColumns();

        foreach (DataExport::userOwnedTables() as $jsonKey => [$table, $userCol]) {
            if ($table === 'user_activity_log') continue; // jamais depuis lui-même
            $cols = $existingColumns[$table] ?? null;
            if ($cols === null || !in_array('created_at', $cols, true)) {
                $this->stats['tables_skipped']++;
                $this->log[] = "- $table : ignorée (pas de colonne created_at)";
                continue;
            }
            $hasUpdated = in_array('updated_at', $cols, true);
            $this->processTable($table, $userCol, $hasUpdated);
        }
        return ['apply' => $this->apply, 'log' => $this->log, 'stats' => $this->stats, 'per_table' => $this->perTable];
    }

    private function tableColumns(): array
    {
        $rows = Database::fetchAll(
            'SELECT table_name, column_name FROM information_schema.columns WHERE table_schema = DATABASE()'
        );
        $out = [];
        foreach ($rows as $r) $out[$r['table_name']][] = $r['column_name'];
        return $out;
    }

    private function processTable(string $table, string $userCol, bool $hasUpdated): void
    {
        $select = "id, `$userCol` AS owner_id, created_at" . ($hasUpdated ? ', updated_at' : '');
        $rows = Database::fetchAll("SELECT $select FROM `$table` WHERE `$userCol` IS NOT NULL");
        $inserted = 0; $skippedExisting = 0; $skippedNoUser = 0;
        $userCache = [];

        foreach ($rows as $row) {
            $ownerId = (int)$row['owner_id'];
            if (!array_key_exists($ownerId, $userCache)) {
                $userCache[$ownerId] = Database::fetch('SELECT id, name, role, family_id FROM users WHERE id=?', [$ownerId]);
            }
            $user = $userCache[$ownerId];
            if (!$user) { $skippedNoUser++; continue; }

            if ($this->insertIfMissing($table, (string)$row['id'], 'create', $row['created_at'], $user)) $inserted++; else $skippedExisting++;

            if ($hasUpdated && !empty($row['updated_at']) && $row['updated_at'] !== $row['created_at']) {
                if ($this->insertIfMissing($table, (string)$row['id'], 'update', $row['updated_at'], $user)) $inserted++; else $skippedExisting++;
            }
        }

        $this->stats['inserted'] += $inserted;
        $this->stats['skipped_existing'] += $skippedExisting;
        $this->stats['skipped_no_user'] += $skippedNoUser;
        $this->perTable[$table] = ['inserted' => $inserted, 'skipped_existing' => $skippedExisting, 'skipped_no_user' => $skippedNoUser];
        if ($inserted || $skippedNoUser) {
            $this->log[] = "- $table : $inserted reconstituée(s), $skippedNoUser ignorée(s) (membre supprimé)";
        }
    }

    /** @param array $user ['id','name','role','family_id'] */
    private function insertIfMissing(string $table, string $sourceId, string $kind, string $when, array $user): bool
    {
        $targetId = $sourceId . ':' . $kind;
        $already = Database::fetch(
            "SELECT id FROM user_activity_log WHERE method='BACKFILL' AND target_type=? AND target_id=? LIMIT 1",
            [$table, $targetId]
        );
        if ($already) return false;
        if (!$this->apply) return true; // simulation : compté comme "serait inséré", rien d'écrit

        $label = $kind === 'create' ? 'Création (reconstituée)' : 'Modification (reconstituée)';
        Database::execute(
            'INSERT INTO user_activity_log (user_id, family_id, user_name, role, action, summary, method, path, target_type, target_id, details, result, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [
                $user['id'], $user['family_id'], mb_substr((string)$user['name'], 0, 100), (string)$user['role'],
                "$table::backfill_$kind", "$label — $table", 'BACKFILL', '', $table, $targetId, null, 'ok', $when,
            ]
        );
        return true;
    }
}
