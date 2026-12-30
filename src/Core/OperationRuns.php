<?php
namespace App\Core;

/**
 * Historique persistant des opérations de maintenance lancées depuis /admin (Plateforme › Maintenance).
 * Avant : le rapport vivait dans un flash de session, effacé dès qu'on quittait la page. Désormais chaque
 * exécution — simulation ou application — est conservée avec son auteur, son résumé et son rapport complet.
 */
class OperationRuns
{
    /** Clé de flash de session → [libellé, clé d'opération]. */
    public const OPERATIONS = [
        'admin_nextcloud_calendar_sync_report'   => ['Synchronisation calendrier → Nextcloud', 'nextcloud_calendar_sync'],
        'admin_nextcloud_contacts_sync_report'   => ['Synchronisation contacts → Nextcloud', 'nextcloud_contacts_sync'],
        'admin_storage_ldap_migration_report'    => ['Analyse de la migration LDAP', 'storage_ldap_migration'],
        'admin_storage_provisioning_report'      => ['File de provisioning', 'storage_provisioning'],
        'admin_storage_backfill_report'          => ['Rattrapage des fichiers', 'storage_backfill'],
        'admin_nextcloud_file_migration_report'  => ['Migration des fichiers vers Nextcloud', 'nextcloud_file_migration'],
        'admin_nextcloud_file_rename_report'     => ['Renommage des fichiers Nextcloud', 'nextcloud_file_rename'],
        'admin_nextcloud_group_resync_report'    => ['Resynchronisation des groupes Nextcloud', 'nextcloud_group_resync'],
        'admin_ldap_migration_report'            => ['Migration des comptes vers LDAP', 'ldap_migration'],
        'admin_ldap_role_resync_report'          => ['Resynchronisation des rôles LDAP', 'ldap_role_resync'],
        'admin_nextcloud_visibility_resync_report' => ['Resynchronisation de la visibilité Nextcloud', 'nextcloud_visibility_resync'],
        'admin_ldap_audit_report'                => ['Vérification de cohérence LDAP', 'ldap_audit'],
        'admin_ldap_move_report'                 => ['Déplacement d\'un compte LDAP', 'ldap_move'],
        'platform_update'                        => ['Mise à jour de la plateforme', 'platform_update'],
    ];

    /** Résumé court et compte d'erreurs déduits de la forme (variable selon l'opération) du rapport. */
    public static function summarize(array $r): array
    {
        $parts = []; $errors = 0;
        $stats = isset($r['stats']) && is_array($r['stats']) ? $r['stats'] : $r;
        foreach ($stats as $k => $v) {
            if (is_int($v) || is_float($v)) {
                $parts[] = str_replace('_', ' ', (string)$k) . ' : ' . $v;
                if (preg_match('/fail|error|échec|erreur/i', (string)$k)) $errors += (int)$v;
            } elseif (is_array($v) && preg_match('/errors|failed|failures|issues|over_quota/i', (string)$k)) {
                $parts[] = str_replace('_', ' ', (string)$k) . ' : ' . count($v);
                $errors += count($v);
            } elseif (is_array($v) && array_is_list($v) && $k !== 'per_module') {
                $parts[] = str_replace('_', ' ', (string)$k) . ' : ' . count($v);
            } elseif (is_bool($v)) {
                $parts[] = str_replace('_', ' ', (string)$k) . ' : ' . ($v ? 'oui' : 'non');
            }
        }
        return [mb_substr(implode(' · ', array_slice($parts, 0, 8)) ?: 'Terminé', 0, 500), $errors > 0];
    }

    /** Enregistre un rapport (en plus du flash de session que la page lit pour l'afficher tout de suite). */
    public static function record(string $sessionKey, array $report): void
    {
        [$label, $op] = self::OPERATIONS[$sessionKey] ?? [$sessionKey, $sessionKey];
        [$summary, $hasErrors] = self::summarize($report);
        $mode = array_key_exists('apply', $report) ? (!empty($report['apply']) ? 'apply' : 'simulation') : 'run';
        try {
            Database::execute(
                'INSERT INTO admin_operation_runs (operation, label, mode, admin_id, admin_username, summary, has_errors, report) VALUES (?,?,?,?,?,?,?,?)',
                [$op, $label, $mode, AdminAuth::id(), AdminAuth::username(), $summary, $hasErrors ? 1 : 0,
                 mb_substr((string)json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), 0, 2_000_000)]
            );
            Database::execute('DELETE FROM admin_operation_runs WHERE created_at < UTC_TIMESTAMP() - INTERVAL 12 MONTH');
        } catch (\Throwable $e) {
            error_log('OperationRuns::record failed: ' . $e->getMessage());
        }
    }

    public static function recent(int $limit = 40): array
    {
        return Database::fetchAll('SELECT id, operation, label, mode, admin_username, summary, has_errors, created_at FROM admin_operation_runs ORDER BY id DESC LIMIT ' . (int)$limit);
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM admin_operation_runs WHERE id = ?', [$id]);
    }
}
