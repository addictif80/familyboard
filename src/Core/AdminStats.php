<?php
namespace App\Core;

/**
 * Statistiques de la plateforme pour /admin/statistiques/* : lecture seule (sauf recordActivity()
 * et snapshot()), toutes les requêtes agrègent côté SQL. Les pages passent une période
 * (period()) ; chaque méthode renvoie des tableaux prêts à afficher (KPI avec variation vs la
 * période précédente de même durée, séries temporelles, répartitions) plus un jeu « csv ».
 *
 * Ce qu'on peut reconstituer après coup (inscriptions, tickets, e-mails, fichiers…) vient des
 * colonnes created_at ; ce qu'on ne peut pas (activité quotidienne, MRR) vient de deux tables
 * alimentées au fil de l'eau — user_activity_daily et platform_stats_daily (voir
 * database/add_admin_stats.sql) : leurs courbes ne démarrent qu'à leur mise en place.
 */
class AdminStats
{
    public const PERIODS = ['7d' => '7 jours', '30d' => '30 jours', '90d' => '90 jours', '12m' => '12 mois'];

    /** Module → source de ses contenus (table portant la famille et la date de création). */
    public const MODULE_SOURCES = [
        'wall' => ['posts'], 'albums' => ['albums'], 'calendar' => ['events'],
        'tasks' => ['tasks t JOIN task_lists l ON l.id = t.list_id', 'l.family_id', 't.created_at'],
        'chat' => ['messages'], 'budget' => ['budget_transactions'], 'projects' => ['projects'],
        'contacts' => ['contacts'], 'warranties' => ['warranties'], 'documents' => ['documents'],
        'baby' => ['baby_events'], 'location' => ['location_checkins'], 'emergency' => ['emergency_cards'],
        'comm_log' => ['comm_log_messages'], 'meals' => ['meal_plans'], 'stock' => ['stock_items'],
        'wishlist' => ['wishlist_items'], 'polls' => ['polls'], 'additions' => ['additions'],
        'letters' => ['letters'], 'disputes' => ['dispute_cases'], 'school' => ['school_students'],
        'employment' => ['employment_profiles'], 'nanny' => ['nanny_hours_entries'], 'deals' => ['deals'],
        'health' => ['health_entries'], 'vehicles' => ['vehicles'], 'pets' => ['pets'], 'meters' => ['meters'],
        'admin_procedures' => ['admin_procedures'], 'leave' => ['leave_requests'], 'travels' => ['travels'],
        'vault' => ['vault_entries'], 'ai_assistant' => ['ai_assistant_messages'], 'medication' => ['medical_treatments'],
        'loyalty_cards' => ['loyalty_cards'], 'notes' => ['notes'], 'custody' => ['custody_schedules'],
    ];

    // ── Collecte ───────────────────────────────────────────────

    /** Marque l'utilisateur actif aujourd'hui (UTC). Au plus une écriture par jour et par session ;
     *  ignoré pendant une impersonation (ce n'est pas l'utilisateur qui est actif) ; jamais bloquant. */
    public static function recordActivity(array $user): void
    {
        try {
            if (!empty($_SESSION['impersonation'])) return;
            $today = gmdate('Y-m-d');
            if (($_SESSION['stats_activity_day'] ?? '') === $today) return;
            Database::execute(
                'INSERT IGNORE INTO user_activity_daily (day, user_id, family_id) VALUES (?, ?, ?)',
                [$today, (int)$user['id'], (int)$user['family_id']]
            );
            $_SESSION['stats_activity_day'] = $today;
        } catch (\Throwable) {
            // Les statistiques ne doivent jamais empêcher quelqu'un d'utiliser l'application.
        }
    }

    /** MRR courant en centimes : abonnements famille actifs/en retard hors attributions manuelles
     *  (gestes commerciaux), annuels ramenés au mois, + add-ons de stockage actifs. Calculé depuis les
     *  prix des plans, pas depuis les encaissements Stripe. */
    public static function currentMrrCents(): array
    {
        $plans = Database::fetchAll(
            "SELECT fs.billing_interval bi, p.price_monthly_cents pm, p.price_yearly_cents py, COUNT(*) n
             FROM family_subscriptions fs JOIN plans p ON p.id = fs.plan_id
             WHERE fs.status IN ('active','past_due') AND fs.manual = 0
             GROUP BY fs.billing_interval, p.id"
        );
        $subs = 0.0; $paying = 0;
        foreach ($plans as $r) {
            $subs += (int)$r['n'] * ($r['bi'] === 'yearly' ? (int)$r['py'] / 12 : (int)$r['pm']);
            $paying += (int)$r['n'];
        }
        $storage = 0;
        foreach (['family_storage_subscriptions', 'member_storage_subscriptions'] as $t) {
            try {
                $storage += (int)(Database::fetch(
                    "SELECT COALESCE(SUM(sp.price_monthly_cents),0) c FROM $t s JOIN storage_products sp ON sp.id = s.storage_product_id WHERE s.status = 'active'"
                )['c'] ?? 0);
            } catch (\Throwable) {}
        }
        return ['subscriptions' => (int)round($subs), 'storage' => $storage, 'total' => (int)round($subs) + $storage, 'paying' => $paying];
    }

    /** Instantané du jour (idempotent, à rappeler à volonté : met à jour la ligne du jour). */
    public static function snapshot(): void
    {
        $mrr = self::currentMrrCents();
        $one = fn(string $sql) => (int)(Database::fetch($sql)['c'] ?? 0);
        Database::execute(
            'INSERT INTO platform_stats_daily (day, families, users, paying_families, trialing_families, mrr_cents, storage_bytes, open_tickets)
             VALUES (?,?,?,?,?,?,?,?)
             ON DUPLICATE KEY UPDATE families=VALUES(families), users=VALUES(users), paying_families=VALUES(paying_families),
               trialing_families=VALUES(trialing_families), mrr_cents=VALUES(mrr_cents), storage_bytes=VALUES(storage_bytes), open_tickets=VALUES(open_tickets)',
            [
                gmdate('Y-m-d'),
                $one('SELECT COUNT(*) c FROM families'),
                $one('SELECT COUNT(*) c FROM users'),
                $mrr['paying'],
                $one("SELECT COUNT(*) c FROM family_subscriptions WHERE status = 'trialing'"),
                $mrr['total'],
                $one('SELECT COALESCE(SUM(size_bytes),0) c FROM stored_files'),
                $one("SELECT COUNT(*) c FROM support_tickets WHERE status != 'closed'"),
            ]
        );
    }

    // ── Périodes ───────────────────────────────────────────────

    /** @return array{key:string,label:string,bucket:string,from:string,to:string,prev_from:string,prev_to:string,from_ts:string,to_ts:string,prev_from_ts:string} */
    public static function period(?string $key): array
    {
        $key = isset(self::PERIODS[$key ?? '']) ? $key : '30d';
        $today = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        if ($key === '12m') {
            $from = $today->modify('first day of this month')->modify('-11 months');
            $prevFrom = $from->modify('-12 months');
            $prevTo = $from->modify('-1 day');
            $bucket = 'month';
        } else {
            $days = (int)$key;
            $from = $today->modify('-' . ($days - 1) . ' days');
            $prevFrom = $from->modify("-$days days");
            $prevTo = $from->modify('-1 day');
            $bucket = 'day';
        }
        return [
            'key' => $key, 'label' => self::PERIODS[$key], 'bucket' => $bucket,
            'from' => $from->format('Y-m-d'), 'to' => $today->format('Y-m-d'),
            'prev_from' => $prevFrom->format('Y-m-d'), 'prev_to' => $prevTo->format('Y-m-d'),
            // Bornes pour des comparaisons DATETIME : [from_ts, to_ts[ et [prev_from_ts, from_ts[
            'from_ts' => $from->format('Y-m-d') . ' 00:00:00',
            'to_ts' => $today->modify('+1 day')->format('Y-m-d') . ' 00:00:00',
            'prev_from_ts' => $prevFrom->format('Y-m-d') . ' 00:00:00',
        ];
    }

    /** Les x de la période (jours ou mois) sous forme de dates 'Y-m-d' (1er du mois pour les mois). */
    public static function buckets(array $p): array
    {
        $out = [];
        $d = new \DateTimeImmutable($p['from'], new \DateTimeZone('UTC'));
        $end = new \DateTimeImmutable($p['to'], new \DateTimeZone('UTC'));
        while ($d <= $end) {
            $out[] = $d->format('Y-m-d');
            $d = $p['bucket'] === 'month' ? $d->modify('+1 month') : $d->modify('+1 day');
        }
        return $out;
    }

    private static function bucketExpr(array $p, string $col): string
    {
        return $p['bucket'] === 'month' ? "DATE_FORMAT($col, '%Y-%m-01')" : "DATE($col)";
    }

    /** Série agrégée par x : COUNT/SUM par jour ou par mois, zéros inclus. */
    private static function countSeries(array $p, string $table, string $dateCol, string $agg = 'COUNT(*)', string $where = '1=1'): array
    {
        $rows = Database::fetchAll(
            'SELECT ' . self::bucketExpr($p, $dateCol) . " d, $agg c FROM $table WHERE $dateCol >= ? AND $dateCol < ? AND $where GROUP BY d",
            [$p['from_ts'], $p['to_ts']]
        );
        $by = array_column($rows, 'c', 'd');
        return array_map(fn($x) => (float)($by[$x] ?? 0), self::buckets($p));
    }

    private static function count(string $sql, array $args = []): int
    {
        return (int)(Database::fetch($sql, $args)['c'] ?? 0);
    }

    /** KPI avec variation relative (%) vs la période précédente ; null si la base de comparaison est nulle. */
    public static function kpi(string $label, float $cur, float $prev, string $fmt = 'int', bool $upIsGood = true, ?string $hint = null): array
    {
        $delta = $prev > 0 ? round(($cur - $prev) / $prev * 100, 1) : null;
        return ['label' => $label, 'value' => $cur, 'prev' => $prev, 'fmt' => $fmt, 'delta' => $delta, 'up_good' => $upIsGood, 'hint' => $hint];
    }

    private static function cached(string $key, int $ttlSeconds, callable $compute): array
    {
        try {
            $row = Database::fetch('SELECT payload, computed_at FROM admin_stats_cache WHERE cache_key = ?', [$key]);
            if ($row && strtotime($row['computed_at'] . ' UTC') > time() - $ttlSeconds) {
                $data = json_decode($row['payload'], true);
                if (is_array($data)) return $data;
            }
        } catch (\Throwable) {}
        $data = $compute();
        try {
            Database::execute(
                'INSERT INTO admin_stats_cache (cache_key, payload, computed_at) VALUES (?,?,UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE payload=VALUES(payload), computed_at=VALUES(computed_at)',
                [$key, json_encode($data, JSON_UNESCAPED_UNICODE)]
            );
        } catch (\Throwable) {}
        return $data;
    }

    // ── Croissance ─────────────────────────────────────────────

    /**
     * Entonnoir des familles inscrites pendant la période : inscription → onboarding terminé → de retour entre J+1 et J+7 → essai → payante.
     * Le retour à J+7 n'est mesurable que pour les familles d'au moins 8 jours ET créées après le début de la collecte d'activité
     * (user_activity_daily) : son dénominateur est donc propre (« mesurables ») et n'est pas comparé au total des inscrites. « Payante » = abonnement
     * actif ou en retard de paiement, hors attributions manuelles, à l'instant présent (pas à la fin de la période).
     * @return array{base:int, stages:list<array{key:string,label:string,count:int,of:int,pct:?int,hint:string}>}
     */
    public static function funnel(array $p): array
    {
        $args = [$p['from_ts'], $p['to_ts']];
        $base = self::count('SELECT COUNT(*) c FROM families WHERE created_at >= ? AND created_at < ?', $args);
        $onboarded = self::count('SELECT COUNT(*) c FROM families WHERE created_at >= ? AND created_at < ? AND onboarding_completed_at IS NOT NULL', $args);
        $trial = self::count("SELECT COUNT(*) c FROM families f JOIN family_subscriptions s ON s.family_id = f.id
            WHERE f.created_at >= ? AND f.created_at < ? AND (s.trial_used = 1 OR s.status IN ('trialing','active','past_due'))", $args);
        $paying = self::count("SELECT COUNT(*) c FROM families f JOIN family_subscriptions s ON s.family_id = f.id
            WHERE f.created_at >= ? AND f.created_at < ? AND s.status IN ('active','past_due') AND s.manual = 0", $args);

        $start = self::activityStart();
        $measurable = $returned = null;
        if ($start !== null) {
            $mArgs = [$p['from_ts'], $p['to_ts'], $start . ' 00:00:00'];
            $measurable = self::count('SELECT COUNT(*) c FROM families WHERE created_at >= ? AND created_at < ? AND created_at >= ? AND created_at <= UTC_TIMESTAMP() - INTERVAL 8 DAY', $mArgs);
            $returned = self::count(
                'SELECT COUNT(DISTINCT f.id) c FROM families f JOIN user_activity_daily a ON a.family_id = f.id
                 WHERE f.created_at >= ? AND f.created_at < ? AND f.created_at >= ? AND f.created_at <= UTC_TIMESTAMP() - INTERVAL 8 DAY
                   AND a.day > DATE(f.created_at) AND a.day <= DATE(f.created_at) + INTERVAL 7 DAY', $mArgs);
        }
        $pct = fn(int $n, int $of) => $of > 0 ? (int)round($n / $of * 100) : null;
        return ['base' => $base, 'stages' => [
            ['key' => 'signup', 'label' => 'Inscrites', 'count' => $base, 'of' => $base, 'pct' => $base > 0 ? 100 : null, 'hint' => 'Familles créées pendant la période.'],
            ['key' => 'onboarded', 'label' => 'Configuration terminée', 'count' => $onboarded, 'of' => $base, 'pct' => $pct($onboarded, $base), 'hint' => 'Choix des modules et premier paramétrage terminés.'],
            ['key' => 'returned', 'label' => 'De retour entre J+1 et J+7', 'count' => (int)$returned, 'of' => (int)$measurable, 'pct' => $measurable !== null ? $pct((int)$returned, (int)$measurable) : null,
                'hint' => $measurable === null ? 'Collecte d\'activité pas encore démarrée.' : 'Sur les ' . $measurable . ' famille(s) mesurables (au moins 8 jours, créées après le début de la collecte).'],
            ['key' => 'trial', 'label' => 'Essai démarré ou abonnée', 'count' => $trial, 'of' => $base, 'pct' => $pct($trial, $base), 'hint' => 'Au moins un essai ou un abonnement, quelle qu\'en soit l\'issue.'],
            ['key' => 'paying', 'label' => 'Payantes aujourd\'hui', 'count' => $paying, 'of' => $base, 'pct' => $pct($paying, $base), 'hint' => 'Abonnement actif ou en retard de paiement, hors gestes commerciaux.'],
        ]];
    }

    public static function growth(array $p): array
    {
        $labels = self::buckets($p);
        $newFam = self::countSeries($p, 'families', 'created_at');
        $newUsers = self::countSeries($p, 'users', 'created_at');
        $famBefore = self::count('SELECT COUNT(*) c FROM families WHERE created_at < ?', [$p['from_ts']]);
        $usrBefore = self::count('SELECT COUNT(*) c FROM users WHERE created_at < ?', [$p['from_ts']]);
        $cumFam = $cumUsers = []; $a = $famBefore; $b = $usrBefore;
        foreach ($labels as $i => $_) { $a += $newFam[$i]; $b += $newUsers[$i]; $cumFam[] = $a; $cumUsers[] = $b; }

        $periodCount = fn(string $t, string $from, string $to) => self::count("SELECT COUNT(*) c FROM $t WHERE created_at >= ? AND created_at < ?", [$from, $to]);
        $curFam = array_sum($newFam); $curUsers = array_sum($newUsers);
        $prevFam = $periodCount('families', $p['prev_from_ts'], $p['from_ts']);
        $prevUsers = $periodCount('users', $p['prev_from_ts'], $p['from_ts']);
        $totalFam = self::count('SELECT COUNT(*) c FROM families');
        $totalUsers = self::count('SELECT COUNT(*) c FROM users');
        $delCur = self::count('SELECT COUNT(*) c FROM deleted_users WHERE deleted_at >= ? AND deleted_at < ?', [$p['from_ts'], $p['to_ts']]);
        $delPrev = self::count('SELECT COUNT(*) c FROM deleted_users WHERE deleted_at >= ? AND deleted_at < ?', [$p['prev_from_ts'], $p['from_ts']]);
        $multi = self::count('SELECT COUNT(*) c FROM (SELECT family_id FROM users GROUP BY family_id HAVING COUNT(*) >= 2) x');

        // Conversion essai → payant : familles dont l'essai est terminé, part encore abonnée.
        $trialDone = self::count("SELECT COUNT(*) c FROM family_subscriptions WHERE trial_used = 1 AND trial_ends_at IS NOT NULL AND trial_ends_at < UTC_TIMESTAMP() AND manual = 0");
        $converted = self::count("SELECT COUNT(*) c FROM family_subscriptions WHERE trial_used = 1 AND trial_ends_at IS NOT NULL AND trial_ends_at < UTC_TIMESTAMP() AND manual = 0 AND status IN ('active','past_due')");

        // Ancienneté des comptes famille.
        $age = Database::fetch(
            "SELECT SUM(created_at >= UTC_TIMESTAMP() - INTERVAL 30 DAY) a,
                    SUM(created_at < UTC_TIMESTAMP() - INTERVAL 30 DAY AND created_at >= UTC_TIMESTAMP() - INTERVAL 90 DAY) b,
                    SUM(created_at < UTC_TIMESTAMP() - INTERVAL 90 DAY AND created_at >= UTC_TIMESTAMP() - INTERVAL 180 DAY) c,
                    SUM(created_at < UTC_TIMESTAMP() - INTERVAL 180 DAY AND created_at >= UTC_TIMESTAMP() - INTERVAL 365 DAY) d,
                    SUM(created_at < UTC_TIMESTAMP() - INTERVAL 365 DAY) e FROM families"
        );
        $ageParts = [['Moins de 30 j', (int)$age['a']], ['30 à 90 j', (int)$age['b']], ['90 à 180 j', (int)$age['c']], ['180 j à 1 an', (int)$age['d']], ['Plus d\'un an', (int)$age['e']]];

        // Cohortes mensuelles (6 derniers mois) : part des familles actives sur les 30 derniers jours.
        $cohorts = [];
        $activityStart = self::activityStart();
        for ($i = 5; $i >= 0; $i--) {
            $m = (new \DateTimeImmutable('first day of this month', new \DateTimeZone('UTC')))->modify("-$i months");
            $from = $m->format('Y-m-d 00:00:00'); $to = $m->modify('+1 month')->format('Y-m-d 00:00:00');
            $size = self::count('SELECT COUNT(*) c FROM families WHERE created_at >= ? AND created_at < ?', [$from, $to]);
            $active = $activityStart ? self::count(
                'SELECT COUNT(DISTINCT f.id) c FROM families f JOIN user_activity_daily a ON a.family_id = f.id
                 WHERE f.created_at >= ? AND f.created_at < ? AND a.day >= UTC_DATE() - INTERVAL 30 DAY', [$from, $to]) : null;
            $cohorts[] = ['month' => $m->format('Y-m-01'), 'size' => $size, 'active' => $active, 'pct' => ($active !== null && $size > 0) ? round($active / $size * 100) : null];
        }

        return [
            'labels' => $labels,
            'new_families' => $newFam, 'new_users' => $newUsers, 'cum_families' => $cumFam, 'cum_users' => $cumUsers,
            'kpis' => [
                self::kpi('Nouvelles familles', $curFam, $prevFam),
                self::kpi('Nouveaux utilisateurs', $curUsers, $prevUsers),
                self::kpi('Familles au total', $totalFam, $famBefore, 'int', true, 'Total actuel ; variation vs début de période'),
                self::kpi('Comptes supprimés', $delCur, $delPrev, 'int', false),
                ['label' => 'Membres par famille', 'value' => $totalFam ? round($totalUsers / $totalFam, 1) : 0, 'fmt' => 'dec', 'delta' => null, 'prev' => 0, 'up_good' => true, 'hint' => null],
                ['label' => 'Familles à 2 membres ou plus', 'value' => $totalFam ? round($multi / $totalFam * 100) : 0, 'fmt' => 'pct', 'delta' => null, 'prev' => 0, 'up_good' => true, 'hint' => "Signe d'adoption réelle : au moins deux personnes utilisent le compte"],
                ['label' => 'Conversion essai → payant', 'value' => $trialDone ? round($converted / $trialDone * 100) : 0, 'fmt' => 'pct', 'delta' => null, 'prev' => 0, 'up_good' => true, 'hint' => $trialDone ? "$converted sur $trialDone essais terminés" : 'Aucun essai terminé pour le moment'],
            ],
            'age' => $ageParts, 'cohorts' => $cohorts, 'activity_start' => $activityStart, 'funnel' => self::funnel($p),
            'csv' => ['name' => 'croissance', 'header' => ['date', 'nouvelles_familles', 'nouveaux_utilisateurs', 'familles_cumul', 'utilisateurs_cumul'],
                'rows' => array_map(fn($i) => [$labels[$i], $newFam[$i], $newUsers[$i], $cumFam[$i], $cumUsers[$i]], array_keys($labels))],
        ];
    }

    /** Premier jour d'activité enregistré (null tant que la collecte n'a rien enregistré). */
    public static function activityStart(): ?string
    {
        try {
            return Database::fetch('SELECT MIN(day) d FROM user_activity_daily')['d'] ?? null;
        } catch (\Throwable) {
            return null;
        }
    }

    // ── Engagement ─────────────────────────────────────────────

    public static function engagement(array $p): array
    {
        $labels = self::buckets($p);
        $start = self::activityStart();
        $rows = Database::fetchAll(
            'SELECT ' . self::bucketExpr($p, 'day') . ' d, COUNT(DISTINCT user_id) c FROM user_activity_daily WHERE day >= ? AND day <= ? GROUP BY d',
            [$p['from'], $p['to']]
        );
        $by = array_column($rows, 'c', 'd');
        $active = array_map(fn($x) => (float)($by[$x] ?? 0), $labels);

        $distinct = fn(int $days) => self::count('SELECT COUNT(DISTINCT user_id) c FROM user_activity_daily WHERE day > UTC_DATE() - INTERVAL ? DAY', [$days]);
        $dau = $distinct(1); $wau = $distinct(7); $mau = $distinct(30);
        $prevMau = self::count('SELECT COUNT(DISTINCT user_id) c FROM user_activity_daily WHERE day > UTC_DATE() - INTERVAL 60 DAY AND day <= UTC_DATE() - INTERVAL 30 DAY');
        $activeFam30 = self::count('SELECT COUNT(DISTINCT family_id) c FROM user_activity_daily WHERE day > UTC_DATE() - INTERVAL 30 DAY');
        $totalFam = self::count('SELECT COUNT(*) c FROM families');
        $totalUsers = self::count('SELECT COUNT(*) c FROM users WHERE blocked_at IS NULL');
        // Repli tant que la collecte est jeune : dernière connexion connue (une seule date par utilisateur).
        $seen7 = self::count('SELECT COUNT(*) c FROM users WHERE last_login_at > UTC_TIMESTAMP() - INTERVAL 7 DAY');
        $seen30 = self::count('SELECT COUNT(*) c FROM users WHERE last_login_at > UTC_TIMESTAMP() - INTERVAL 30 DAY');
        $dormant = self::count('SELECT COUNT(*) c FROM users WHERE blocked_at IS NULL AND (last_login_at IS NULL OR last_login_at < UTC_TIMESTAMP() - INTERVAL 30 DAY)');
        $tfa = self::count('SELECT COUNT(*) c FROM users WHERE two_factor_method IS NOT NULL');
        $totalAll = self::count('SELECT COUNT(*) c FROM users');
        $push = self::count('SELECT COUNT(DISTINCT user_id) c FROM push_subscriptions');

        $roles = Database::fetchAll('SELECT role, COUNT(*) c FROM users GROUP BY role ORDER BY c DESC');
        $top = Database::fetchAll(
            'SELECT f.id, f.name, COUNT(*) days_active, COUNT(DISTINCT a.user_id) members
             FROM user_activity_daily a JOIN families f ON f.id = a.family_id
             WHERE a.day >= ? AND a.day <= ? GROUP BY f.id, f.name ORDER BY days_active DESC LIMIT 10',
            [$p['from'], $p['to']]
        );

        return [
            'labels' => $labels, 'active' => $active, 'start' => $start,
            'kpis' => [
                self::kpi('Utilisateurs actifs (30 j)', $mau, $prevMau, 'int', true, 'MAU : utilisateurs distincts ayant ouvert l\'application sur 30 jours'),
                ['label' => 'Actifs sur 7 jours', 'value' => $wau, 'fmt' => 'int', 'delta' => null, 'prev' => 0, 'up_good' => true, 'hint' => 'WAU'],
                ['label' => 'Actifs aujourd\'hui', 'value' => $dau, 'fmt' => 'int', 'delta' => null, 'prev' => 0, 'up_good' => true, 'hint' => 'DAU'],
                ['label' => 'Stickiness (DAU / MAU)', 'value' => $mau ? round($dau / $mau * 100) : 0, 'fmt' => 'pct', 'delta' => null, 'prev' => 0, 'up_good' => true, 'hint' => 'Part des actifs du mois présents aujourd\'hui'],
                ['label' => 'Familles actives (30 j)', 'value' => $activeFam30, 'fmt' => 'int', 'delta' => null, 'prev' => 0, 'up_good' => true, 'hint' => $totalFam ? round($activeFam30 / $totalFam * 100) . ' % des familles' : null],
                ['label' => 'Comptes dormants', 'value' => $dormant, 'fmt' => 'int', 'delta' => null, 'prev' => 0, 'up_good' => false, 'hint' => 'Aucune connexion depuis plus de 30 jours (ou jamais)'],
            ],
            'seen7' => $seen7, 'seen30' => $seen30, 'total_users' => $totalUsers,
            'adoption' => [
                ['2FA activée', $totalAll ? round($tfa / $totalAll * 100) : 0, "$tfa / $totalAll comptes"],
                ['Notifications push', $totalAll ? round($push / $totalAll * 100) : 0, "$push / $totalAll comptes"],
            ],
            'roles' => array_map(fn($r) => [$r['role'] ?: '—', (int)$r['c']], $roles),
            'top' => $top,
            'csv' => ['name' => 'engagement', 'header' => ['date', 'utilisateurs_actifs'],
                'rows' => array_map(fn($i) => [$labels[$i], $active[$i]], array_keys($labels))],
        ];
    }

    // ── Modules ────────────────────────────────────────────────

    /** Usage par module (mis en cache 15 min : une quarantaine de tables agrégées). */
    public static function modules(array $p): array
    {
        $key = 'modules_' . $p['from'] . '_' . $p['to'];
        $rows = self::cached($key, 900, function () use ($p) {
            $out = [];
            foreach (self::MODULE_SOURCES as $slug => $src) {
                $from = $src[0];
                $fam = $src[1] ?? 'family_id';
                $date = $src[2] ?? 'created_at';
                try {
                    $r = Database::fetch(
                        "SELECT COUNT(DISTINCT CASE WHEN $date >= ? AND $date < ? THEN $fam END) fam,
                                SUM($date >= ? AND $date < ?) cur, SUM($date >= ? AND $date < ?) prev, COUNT(*) total
                         FROM $from",
                        [$p['from_ts'], $p['to_ts'], $p['from_ts'], $p['to_ts'], $p['prev_from_ts'], $p['from_ts']]
                    );
                    $everFam = (int)(Database::fetch("SELECT COUNT(DISTINCT $fam) c FROM $from")['c'] ?? 0);
                    $out[$slug] = ['families' => (int)$r['fam'], 'cur' => (int)$r['cur'], 'prev' => (int)$r['prev'], 'total' => (int)$r['total'], 'ever' => $everFam];
                } catch (\Throwable) {
                    // Table absente (module retiré / migration en échec) : ignoré.
                }
            }
            return $out;
        });
        $totalFam = max(1, self::count('SELECT COUNT(*) c FROM families'));
        $list = [];
        foreach ($rows as $slug => $r) {
            $meta = \App\Models\Family::MODULES[$slug] ?? ['label' => $slug, 'icon' => ''];
            $list[] = [
                'slug' => $slug, 'label' => $meta['label'], 'families' => $r['families'], 'adoption' => round($r['families'] / $totalFam * 100),
                'cur' => $r['cur'], 'prev' => $r['prev'], 'total' => $r['total'], 'ever' => $r['ever'],
                'trend' => $r['prev'] > 0 ? round(($r['cur'] - $r['prev']) / $r['prev'] * 100) : null,
            ];
        }
        usort($list, fn($a, $b) => [$b['families'], $b['cur']] <=> [$a['families'], $a['cur']]);
        $unused = array_values(array_filter($list, fn($m) => $m['ever'] === 0));
        return [
            'modules' => $list, 'unused' => $unused, 'total_families' => $totalFam,
            'csv' => ['name' => 'modules', 'header' => ['module', 'familles_actives_periode', 'adoption_pct', 'contenus_periode', 'contenus_periode_precedente', 'contenus_total'],
                'rows' => array_map(fn($m) => [$m['label'], $m['families'], $m['adoption'], $m['cur'], $m['prev'], $m['total']], $list)],
        ];
    }

    // ── Revenus ────────────────────────────────────────────────

    public static function revenue(array $p): array
    {
        $mrr = self::currentMrrCents();
        $trial = self::count("SELECT COUNT(*) c FROM family_subscriptions WHERE status = 'trialing'");
        $trialSoon = self::count("SELECT COUNT(*) c FROM family_subscriptions WHERE status = 'trialing' AND trial_ends_at BETWEEN UTC_TIMESTAMP() AND UTC_TIMESTAMP() + INTERVAL 7 DAY");
        $pastDue = self::count("SELECT COUNT(*) c FROM family_subscriptions WHERE status = 'past_due'");
        $manual = self::count("SELECT COUNT(*) c FROM family_subscriptions WHERE manual = 1 AND status IN ('active','trialing')");
        $canceled = self::count("SELECT COUNT(*) c FROM family_subscriptions WHERE status = 'canceled' AND updated_at >= ? AND updated_at < ?", [$p['from_ts'], $p['to_ts']]);
        $canceledPrev = self::count("SELECT COUNT(*) c FROM family_subscriptions WHERE status = 'canceled' AND updated_at >= ? AND updated_at < ?", [$p['prev_from_ts'], $p['from_ts']]);
        $churn = ($mrr['paying'] + $canceled) > 0 ? round($canceled / ($mrr['paying'] + $canceled) * 100, 1) : 0;

        $renew = Database::fetch(
            "SELECT COUNT(*) n, COALESCE(SUM(CASE WHEN fs.billing_interval = 'yearly' THEN p.price_yearly_cents ELSE p.price_monthly_cents END),0) amount
             FROM family_subscriptions fs JOIN plans p ON p.id = fs.plan_id
             WHERE fs.status = 'active' AND fs.manual = 0 AND fs.current_period_end BETWEEN UTC_TIMESTAMP() AND UTC_TIMESTAMP() + INTERVAL 30 DAY"
        );
        $mix = Database::fetchAll(
            "SELECT CONCAT(p.code, IF(fs.billing_interval = 'yearly', ' · annuel', ' · mensuel')) label, COUNT(*) c
             FROM family_subscriptions fs JOIN plans p ON p.id = fs.plan_id
             WHERE fs.status IN ('active','past_due') AND fs.manual = 0 GROUP BY p.id, fs.billing_interval ORDER BY c DESC"
        );
        $disputesOpen = self::count('SELECT COUNT(*) c FROM commercial_disputes WHERE resolved_at IS NULL');
        $disputesPeriod = self::count('SELECT COUNT(*) c FROM commercial_disputes WHERE created_at >= ? AND created_at < ?', [$p['from_ts'], $p['to_ts']]);

        // Historique du MRR : instantanés (une ligne par jour depuis la mise en place).
        $snap = Database::fetchAll('SELECT day, mrr_cents, paying_families, trialing_families FROM platform_stats_daily WHERE day >= ? AND day <= ? ORDER BY day', [$p['from'], $p['to']]);
        $labels = array_column($snap, 'day');
        $prevMrr = (int)(Database::fetch('SELECT mrr_cents c FROM platform_stats_daily WHERE day <= ? ORDER BY day DESC LIMIT 1', [$p['prev_to']])['c'] ?? 0);

        return [
            'mrr' => $mrr, 'snap_labels' => $labels,
            'snap_mrr' => array_map(fn($r) => (int)$r['mrr_cents'] / 100, $snap),
            'snap_paying' => array_map(fn($r) => (int)$r['paying_families'], $snap),
            'snap_trial' => array_map(fn($r) => (int)$r['trialing_families'], $snap),
            'snap_start' => Database::fetch('SELECT MIN(day) d FROM platform_stats_daily')['d'] ?? null,
            'mix' => array_map(fn($r) => [$r['label'], (int)$r['c']], $mix),
            'kpis' => [
                self::kpi('MRR', $mrr['total'], $prevMrr, 'eur', true, 'Revenu mensuel récurrent calculé depuis les prix des plans (hors gestes commerciaux)'),
                ['label' => 'ARR', 'value' => $mrr['total'] * 12, 'fmt' => 'eur', 'delta' => null, 'prev' => 0, 'up_good' => true, 'hint' => 'MRR × 12'],
                ['label' => 'Familles payantes', 'value' => $mrr['paying'], 'fmt' => 'int', 'delta' => null, 'prev' => 0, 'up_good' => true, 'hint' => $manual ? "+ $manual offert(s) manuellement" : null],
                ['label' => 'ARPU', 'value' => $mrr['paying'] ? (int)round($mrr['total'] / $mrr['paying']) : 0, 'fmt' => 'eur', 'delta' => null, 'prev' => 0, 'up_good' => true, 'hint' => 'Revenu mensuel moyen par famille payante'],
                ['label' => 'Essais en cours', 'value' => $trial, 'fmt' => 'int', 'delta' => null, 'prev' => 0, 'up_good' => true, 'hint' => $trialSoon ? "$trialSoon se termine(nt) sous 7 jours" : null],
                self::kpi('Résiliations', $canceled, $canceledPrev, 'int', false, 'Abonnements passés en « résilié » sur la période'),
                ['label' => 'Churn (période)', 'value' => $churn, 'fmt' => 'pct1', 'delta' => null, 'prev' => 0, 'up_good' => false, 'hint' => 'Résiliations ÷ (payants + résiliés) — estimation'],
                ['label' => 'Paiements en retard', 'value' => $pastDue, 'fmt' => 'int', 'delta' => null, 'prev' => 0, 'up_good' => false, 'hint' => null],
            ],
            'renewals' => ['count' => (int)$renew['n'], 'amount' => (int)$renew['amount']],
            'disputes' => ['open' => $disputesOpen, 'period' => $disputesPeriod],
            'csv' => ['name' => 'revenus', 'header' => ['date', 'mrr_eur', 'familles_payantes', 'essais'],
                'rows' => array_map(fn($i) => [$labels[$i], $snap[$i]['mrr_cents'] / 100, $snap[$i]['paying_families'], $snap[$i]['trialing_families']], array_keys($labels))],
        ];
    }

    // ── Stockage ───────────────────────────────────────────────

    public static function storage(array $p): array
    {
        $labels = self::buckets($p);
        $added = self::countSeries($p, 'stored_files', 'created_at', 'COALESCE(SUM(size_bytes),0)');
        $before = self::count('SELECT COALESCE(SUM(size_bytes),0) c FROM stored_files WHERE created_at < ?', [$p['from_ts']]);
        $cum = []; $acc = $before;
        foreach ($added as $v) { $acc += $v; $cum[] = $acc; }
        $total = self::count('SELECT COALESCE(SUM(size_bytes),0) c FROM stored_files');
        $files = self::count('SELECT COUNT(*) c FROM stored_files');
        $addedCur = array_sum($added);
        $addedPrev = self::count('SELECT COALESCE(SUM(size_bytes),0) c FROM stored_files WHERE created_at >= ? AND created_at < ?', [$p['prev_from_ts'], $p['from_ts']]);
        $byModule = Database::fetchAll('SELECT module, COALESCE(SUM(size_bytes),0) b, COUNT(*) n FROM stored_files GROUP BY module ORDER BY b DESC');
        $byBackend = Database::fetchAll('SELECT storage_backend b, COALESCE(SUM(size_bytes),0) s, COUNT(*) n FROM stored_files GROUP BY storage_backend ORDER BY s DESC');
        $top = Database::fetchAll(
            'SELECT f.id, f.name, SUM(s.size_bytes) b, COUNT(*) n FROM stored_files s JOIN families f ON f.id = s.family_id GROUP BY f.id, f.name ORDER BY b DESC LIMIT 15'
        );
        $disk = @disk_total_space(BASE_PATH); $free = @disk_free_space(BASE_PATH);
        $growth30 = self::count('SELECT COALESCE(SUM(size_bytes),0) c FROM stored_files WHERE created_at >= UTC_TIMESTAMP() - INTERVAL 30 DAY');
        $perDay = $growth30 / 30;
        return [
            'labels' => $labels, 'added' => $added, 'cumulative' => $cum,
            'kpis' => [
                ['label' => 'Stockage utilisé', 'value' => $total, 'fmt' => 'bytes', 'delta' => null, 'prev' => 0, 'up_good' => true, 'hint' => number_format($files, 0, ',', ' ') . ' fichiers'],
                self::kpi('Ajouté sur la période', $addedCur, $addedPrev, 'bytes', true),
                ['label' => 'Croissance moyenne', 'value' => (int)$perDay, 'fmt' => 'bytes_day', 'delta' => null, 'prev' => 0, 'up_good' => true, 'hint' => 'Moyenne des 30 derniers jours'],
                ['label' => 'Disque libre', 'value' => (int)($free ?: 0), 'fmt' => 'bytes', 'delta' => null, 'prev' => 0, 'up_good' => true, 'hint' => $disk ? 'sur ' . PlatformHealth::formatBytes((int)$disk) . ' · ' . round(100 - $free / $disk * 100) . ' % utilisé' : null],
                ['label' => 'Saturation estimée', 'value' => ($perDay > 0 && $free) ? (int)floor($free / $perDay) : -1, 'fmt' => 'days', 'delta' => null, 'prev' => 0, 'up_good' => true, 'hint' => 'Au rythme actuel, uniquement pour les fichiers gérés par FamilyBoard'],
            ],
            'by_module' => array_map(fn($r) => [$r['module'], (int)$r['b'], (int)$r['n']], $byModule),
            'by_backend' => array_map(fn($r) => [$r['b'] ?: 'local', (int)$r['s'], (int)$r['n']], $byBackend),
            'top' => $top,
            'csv' => ['name' => 'stockage', 'header' => ['date', 'octets_ajoutes', 'octets_cumules'],
                'rows' => array_map(fn($i) => [$labels[$i], $added[$i], $cum[$i]], array_keys($labels))],
        ];
    }

    // ── Technique & support ────────────────────────────────────

    public static function tech(array $p): array
    {
        $labels = self::buckets($p);
        $sent = self::countSeries($p, 'email_logs', 'created_at', 'COUNT(*)', "status = 'sent'");
        $failed = self::countSeries($p, 'email_logs', 'created_at', 'COUNT(*)', "status = 'failed'");
        $errors = self::countSeries($p, 'support_tickets', 'created_at', 'COUNT(*)', "source = 'auto'");
        $opened = self::countSeries($p, 'support_tickets', 'created_at', 'COUNT(*)', "source != 'auto'");
        $logins = self::countSeries($p, 'login_attempts', 'created_at');

        $range = [$p['from_ts'], $p['to_ts']]; $prev = [$p['prev_from_ts'], $p['from_ts']];
        $emailsPrev = self::count("SELECT COUNT(*) c FROM email_logs WHERE status='failed' AND created_at >= ? AND created_at < ?", $prev);
        $errorsPrev = self::count("SELECT COUNT(*) c FROM support_tickets WHERE source='auto' AND created_at >= ? AND created_at < ?", $prev);
        $ticketsPrev = self::count("SELECT COUNT(*) c FROM support_tickets WHERE source!='auto' AND created_at >= ? AND created_at < ?", $prev);
        $first = Database::fetch(
            'SELECT AVG(TIMESTAMPDIFF(MINUTE, t.created_at, m.first_reply)) mins, COUNT(*) n
             FROM support_tickets t JOIN (SELECT ticket_id, MIN(created_at) first_reply FROM support_messages WHERE is_admin = 1 GROUP BY ticket_id) m ON m.ticket_id = t.id
             WHERE t.source != \'auto\' AND t.created_at >= ? AND t.created_at < ?', $range
        );
        $resolved = Database::fetch(
            "SELECT AVG(TIMESTAMPDIFF(MINUTE, created_at, updated_at)) mins, COUNT(*) n FROM support_tickets WHERE source != 'auto' AND status = 'closed' AND updated_at >= ? AND updated_at < ?", $range
        );
        $byStatus = Database::fetchAll("SELECT status, COUNT(*) c FROM support_tickets WHERE source != 'auto' GROUP BY status");
        $statusLabels = ['open' => 'Ouverts', 'in_progress' => 'En cours', 'closed' => 'Fermés'];
        $jobsOut = self::count("SELECT COUNT(*) c FROM provisioning_jobs WHERE status != 'done'");
        $jobsFailed = \App\Models\ProvisioningJob::countPermanentlyFailed();
        $cron = PlatformHealth::cronStatus();
        $emailTotal = array_sum($sent) + array_sum($failed);

        return [
            'labels' => $labels, 'sent' => $sent, 'failed' => $failed, 'errors' => $errors, 'opened' => $opened, 'logins' => $logins,
            'kpis' => [
                ['label' => 'E-mails envoyés', 'value' => array_sum($sent), 'fmt' => 'int', 'delta' => null, 'prev' => 0, 'up_good' => true, 'hint' => $emailTotal ? str_replace('.', ',', (string)round(array_sum($failed) / $emailTotal * 100, 1)) . ' % d\'échecs' : null],
                self::kpi('E-mails en échec', array_sum($failed), $emailsPrev, 'int', false),
                self::kpi('Erreurs techniques', array_sum($errors), $errorsPrev, 'int', false),
                self::kpi('Tickets ouverts (période)', array_sum($opened), $ticketsPrev, 'int', false, 'Demandes et signalements des utilisateurs'),
                ['label' => '1re réponse (moyenne)', 'value' => (int)round((float)($first['mins'] ?? 0)), 'fmt' => 'minutes', 'delta' => null, 'prev' => 0, 'up_good' => false, 'hint' => (int)$first['n'] ? (int)$first['n'] . ' ticket(s) avec réponse' : 'Aucune réponse sur la période'],
                ['label' => 'Résolution (moyenne)', 'value' => (int)round((float)($resolved['mins'] ?? 0)), 'fmt' => 'minutes', 'delta' => null, 'prev' => 0, 'up_good' => false, 'hint' => (int)$resolved['n'] ? (int)$resolved['n'] . ' ticket(s) fermé(s)' : 'Aucun ticket fermé sur la période'],
                ['label' => 'Jobs de provisioning en attente', 'value' => $jobsOut, 'fmt' => 'int', 'delta' => null, 'prev' => 0, 'up_good' => false, 'hint' => $jobsFailed ? "$jobsFailed bloqué(s)" : null],
                ['label' => 'Dernier passage du cron', 'value' => $cron['minutes_ago'] ?? -1, 'fmt' => 'minutes_ago', 'delta' => null, 'prev' => 0, 'up_good' => false, 'hint' => $cron['stale'] ? 'En retard' : 'Normal'],
            ],
            'by_status' => array_map(fn($r) => [$statusLabels[$r['status']] ?? $r['status'], (int)$r['c']], $byStatus),
            'csv' => ['name' => 'technique', 'header' => ['date', 'emails_envoyes', 'emails_en_echec', 'erreurs_techniques', 'tickets_ouverts', 'tentatives_connexion'],
                'rows' => array_map(fn($i) => [$labels[$i], $sent[$i], $failed[$i], $errors[$i], $opened[$i], $logins[$i]], array_keys($labels))],
        ];
    }
}
