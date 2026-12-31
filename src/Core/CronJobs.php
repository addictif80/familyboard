<?php
namespace App\Core;

/**
 * Suivi des tâches planifiées de cron.php : chaque tâche est exécutée via CronJobs::run(), qui
 * isole ses erreurs (une tâche en échec n'arrête plus les suivantes) et enregistre durée, statut et
 * message dans cron_job_runs — affiché dans Plateforme › Tâches planifiées.
 *
 * Le heartbeat global (PlatformHealth::recordCronHeartbeat) reste indépendant : il dit que cron.php
 * tourne ; ceci dit ce que chaque tâche a fait la dernière fois.
 */
class CronJobs
{
    /**
     * clé → libellé, cadence attendue, délai au-delà duquel la tâche est considérée en retard (secondes).
     * Les tâches « throttlées » (qui s'exécutent seulement toutes les N minutes) ne sont enregistrées que
     * lorsqu'elles tournent réellement : leur closure retourne false quand elles sont ignorées.
     */
    public const JOBS = [
        'stats_snapshot'        => ['Instantané des statistiques', 'toutes les 30 min', 5400, 'Photographie quotidienne du MRR, des familles payantes et des essais.'],
        'audit_purge'           => ['Purge du journal d\'audit', 'chaque jour', 129600, 'Supprime les entrées d\'audit de plus de 24 mois et les anciennes sessions admin.'],
        'integration_checks'    => ['Tests des intégrations', 'chaque jour', 129600, 'Teste chaque intégration configurée et alerte en cas d\'échec.'],
        'official_alerts'       => ['Veille informationnelle', 'toutes les 15 min', 3000, 'Alertes officielles (Vigilance Météo-France, enlèvement…).'],
        'caldav_sync'           => ['Synchronisation CalDAV', 'chaque minute', 600, 'Sources de calendrier externes dont l\'intervalle est écoulé.'],
        'family_reminders'      => ['Rappels des familles', 'chaque minute', 600, 'Événements, anniversaires, tâches, courses, échéances, traitements, minuteurs, résumés.'],
        'coparent_digest'       => ['Résumé co-parent', 'chaque minute', 600, 'Résumé hebdomadaire des accès de garde partagée.'],
        'gdpr_purge'            => ['Purges de minimisation RGPD', 'chaque minute', 600, 'Positions expirées et anciens tickets clos.'],
        'trial_reminders'       => ['Fin d\'essai imminente', 'chaque minute', 600, 'E-mail et notification avant la fin d\'un essai gratuit.'],
        'subscription_lapses'   => ['Impayés et purge Premium', 'chaque minute', 600, 'Relances et suppression des données Premium après un impayé.'],
        'urssaf_report'         => ['Rapport URSSAF', 'chaque minute (mensuel)', 600, 'Envoi du rapport mensuel de chiffre d\'affaires.'],
        'storage_provisioning'  => ['Provisioning du stockage', 'chaque minute', 600, 'File des comptes LDAP / quotas Synology / Nextcloud.'],
        'nextcloud_calendar'    => ['Synchro calendrier → Nextcloud', 'toutes les 15 min', 3000, 'Réconciliation des calendriers des membres.'],
        'nextcloud_contacts'    => ['Synchro contacts → Nextcloud', 'toutes les 15 min', 3000, 'Réconciliation du carnet d\'adresses des familles.'],
        'webhooks'              => ['Webhooks sortants', 'chaque minute', 600, 'Envoie les webhooks en file (signés), relance les échecs et purge le journal de plus de 30 jours.'],
        'push_channels'         => ['Notifications ntfy / Gotify', 'chaque minute', 600, 'Envoie les notifications en file vers les serveurs ntfy / Gotify des utilisateurs, relance les échecs.'],
        'mail_notify'           => ['Notifications de la messagerie', 'chaque minute', 600, 'Prévient les familles quand un mail arrive dans leur boîte (abmailserver).'],
        'nextcloud_inbox'       => ['Fichiers déposés dans Nextcloud', 'toutes les 3 min', 600, 'Détection des fichiers ajoutés hors FamilyBoard.'],
    ];

    /**
     * Exécute une tâche en isolant ses erreurs. La closure peut retourner :
     *  - false  → tâche ignorée (throttle) : rien n'est enregistré ;
     *  - string → message de résumé enregistré ;
     *  - autre  → succès sans résumé.
     */
    public static function run(string $key, callable $fn): void
    {
        $t0 = microtime(true);
        $started = gmdate('Y-m-d H:i:s');
        $status = 'ok'; $summary = null; $error = null;
        try {
            $r = $fn();
            if ($r === false) return;
            if (is_string($r)) $summary = mb_substr($r, 0, 255);
        } catch (\Throwable $e) {
            error_log("Cron job $key: " . $e->getMessage());
            $status = 'error';
            $error = mb_substr(get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')', 0, 1000);
        }
        try {
            Database::execute(
                'INSERT INTO cron_job_runs (job_key, started_at, duration_ms, status, summary, error) VALUES (?,?,?,?,?,?)',
                [$key, $started, (int)round((microtime(true) - $t0) * 1000), $status, $summary, $error]
            );
        } catch (\Throwable $e) {
            error_log('CronJobs: enregistrement impossible — ' . $e->getMessage());
        }
    }

    /** Une ligne par tâche connue : dernière exécution, dernier échec, taux d'échec sur 24 h, retard. */
    public static function overview(): array
    {
        $last = Database::fetchAll(
            'SELECT r.* FROM cron_job_runs r JOIN (SELECT job_key, MAX(id) mid FROM cron_job_runs GROUP BY job_key) m ON m.mid = r.id'
        );
        $last = array_column($last, null, 'job_key');
        $stats = Database::fetchAll(
            "SELECT job_key, COUNT(*) runs, SUM(status = 'error') errors, ROUND(AVG(duration_ms)) avg_ms, MAX(duration_ms) max_ms
             FROM cron_job_runs WHERE started_at >= UTC_TIMESTAMP() - INTERVAL 24 HOUR GROUP BY job_key"
        );
        $stats = array_column($stats, null, 'job_key');
        $lastErr = array_column(Database::fetchAll(
            "SELECT job_key, MAX(started_at) at FROM cron_job_runs WHERE status = 'error' GROUP BY job_key"
        ), 'at', 'job_key');

        $out = [];
        foreach (self::JOBS as $key => [$label, $cadence, $lateAfter, $desc]) {
            $l = $last[$key] ?? null;
            $age = $l ? time() - strtotime($l['started_at'] . ' UTC') : null;
            $state = $l === null ? 'never' : ($l['status'] === 'error' ? 'error' : ($age > $lateAfter ? 'late' : 'ok'));
            $out[] = [
                'key' => $key, 'label' => $label, 'cadence' => $cadence, 'desc' => $desc, 'state' => $state,
                'last' => $l, 'age' => $age, 'last_error_at' => $lastErr[$key] ?? null,
                'runs24' => (int)($stats[$key]['runs'] ?? 0), 'errors24' => (int)($stats[$key]['errors'] ?? 0),
                'avg_ms' => (int)($stats[$key]['avg_ms'] ?? 0), 'max_ms' => (int)($stats[$key]['max_ms'] ?? 0),
            ];
        }
        return $out;
    }

    /** Dernières exécutions d'une tâche (détail : erreurs comprises). */
    public static function recent(string $key, int $limit = 15): array
    {
        return Database::fetchAll('SELECT * FROM cron_job_runs WHERE job_key = ? ORDER BY id DESC LIMIT ' . (int)$limit, [$key]);
    }

    /** Rétention : 30 jours d'historique. */
    public static function purgeOld(): int
    {
        return Database::execute('DELETE FROM cron_job_runs WHERE started_at < UTC_TIMESTAMP() - INTERVAL 30 DAY');
    }
}
