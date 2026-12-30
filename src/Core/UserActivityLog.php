<?php
namespace App\Core;

/**
 * Journal d'audit des actions des MEMBRES dans l'appli (pendant à AdminAudit, qui ne couvre que
 * les administrateurs de la plateforme côté /admin) : qui a fait quoi, quand, depuis quelle IP,
 * avec le contenu du formulaire envoyé (masqué pour les mots de passe/jetons/codes — voir
 * AdminAudit::redact(), réutilisé tel quel). Sert au diagnostic support (voir
 * AdminPageData::userActivityLog() et le bloc dans la fiche famille) et est inclus dans l'export
 * RGPD d'un membre (voir DataExport, table user_activity_log dans USER_TABLES/FAMILY_TABLES).
 *
 * Contrairement à AdminAudit (une cinquantaine d'actions admin stables, à libellés français
 * curés à la main), l'appli compte 40+ modules et plusieurs centaines de méthodes de contrôleur :
 * pas de table de libellés ici, le résumé est dérivé du contrôleur/méthode appelant.
 *
 * Écriture seule, aucune route ne modifie ni ne supprime une entrée ; purge automatique (cron,
 * voir purgeOld()). Si le membre est supprimé, la ligne est conservée (user_id => NULL par la
 * contrainte de clé étrangère) mais le nom capturé au moment de l'action reste lisible.
 */
class UserActivityLog
{
    public const RETENTION_MONTHS = 24;

    /** @param array|null $actor remplace l'utilisateur courant (déjà résolu par l'appelant) */
    public static function record(string $action, string $summary, ?string $targetType = null, ?string $targetId = null, array $details = [], string $result = 'ok', ?array $actor = null): void
    {
        try {
            $user = $actor ?? Session::user();
            $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
            Database::execute(
                'INSERT INTO user_activity_log (user_id, family_id, user_name, role, action, summary, method, path, target_type, target_id, details, result, ip, user_agent)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [
                    $user['id'] ?? null, $user['family_id'] ?? null, mb_substr((string)($user['name'] ?? ''), 0, 100), (string)($user['role'] ?? ''),
                    mb_substr($action, 0, 100), mb_substr($summary, 0, 500), mb_substr((string)($_SERVER['REQUEST_METHOD'] ?? ''), 0, 8),
                    mb_substr($path, 0, 300), $targetType, $targetId !== null ? mb_substr($targetId, 0, 40) : null,
                    $details ? mb_substr(json_encode($details, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), 0, 4000) : null,
                    $result, ClientIp::resolve(), AdminAuth::userAgent(),
                ]
            );
        } catch (\Throwable $e) {
            // Un journal en panne ne doit pas bloquer l'utilisation de l'appli, mais ça se voit dans les logs serveur.
            error_log('UserActivityLog::record failed: ' . $e->getMessage());
        }
    }

    /** Entrée automatique d'une requête POST côté appli (voir BaseController::requireAuth()). */
    public static function recordRequest(string $controllerClass, string $method, string $result = 'ok'): void
    {
        $short = preg_replace('/Controller$/', '', substr(strrchr($controllerClass, '\\') ?: $controllerClass, 1));
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
        $targetId = null;
        if (preg_match('#/(\d+)(?:/|$)#', $path, $m)) $targetId = $m[1];
        $action = $short . '::' . $method;
        $summary = $short . ' — ' . $method . ($result === 'denied' ? ' — REFUSÉ' : '');
        self::record($action, $summary, strtolower($short), $targetId, AdminAudit::redact($_POST), $result);
    }

    /** @return array{0:string,1:array} clause WHERE et paramètres pour les filtres de la page. */
    private static function where(array $f): array
    {
        $w = ['1=1']; $a = [];
        if (!empty($f['family_id'])) { $w[] = 'family_id = ?'; $a[] = (int)$f['family_id']; }
        if (!empty($f['user_id'])) { $w[] = 'user_id = ?'; $a[] = (int)$f['user_id']; }
        if (!empty($f['result']) && in_array($f['result'], ['ok', 'denied', 'failed'], true)) { $w[] = 'result = ?'; $a[] = $f['result']; }
        if (!empty($f['q'])) {
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $w[] = '(action LIKE ? OR summary LIKE ? OR details LIKE ? OR target_id = ? OR path LIKE ? OR user_name LIKE ?)';
            array_push($a, $like, $like, $like, $f['q'], $like, $like);
        }
        if (!empty($f['from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['from'])) { $w[] = 'created_at >= ?'; $a[] = $f['from'] . ' 00:00:00'; }
        if (!empty($f['to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['to'])) { $w[] = 'created_at < ? + INTERVAL 1 DAY'; $a[] = $f['to']; }
        return [implode(' AND ', $w), $a];
    }

    public static function search(array $filters, int $limit, int $offset): array
    {
        [$w, $a] = self::where($filters);
        return Database::fetchAll("SELECT * FROM user_activity_log WHERE $w ORDER BY id DESC LIMIT " . (int)$limit . ' OFFSET ' . (int)$offset, $a);
    }

    public static function count(array $filters): int
    {
        [$w, $a] = self::where($filters);
        return (int)(Database::fetch("SELECT COUNT(*) c FROM user_activity_log WHERE $w", $a)['c'] ?? 0);
    }

    public static function purgeOld(): int
    {
        return Database::execute('DELETE FROM user_activity_log WHERE created_at < UTC_TIMESTAMP() - INTERVAL ? MONTH', [self::RETENTION_MONTHS]);
    }
}
