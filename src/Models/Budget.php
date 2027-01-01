<?php
namespace App\Models;

use App\Core\Database;

class Budget
{
    // Categories
    public static function getCategories(int $familyId): array
    {
        return Database::fetchAll('SELECT * FROM budget_categories WHERE family_id=? ORDER BY name', [$familyId]);
    }

    /** À valider avant d'accepter un category_id reçu du client (transaction, item récurrent) —
     *  sinon une famille peut faire pointer sa propre transaction vers la catégorie d'une autre
     *  famille et en afficher le nom/icône/couleur dans sa propre vue budget. */
    public static function categoryBelongsToFamily(int $categoryId, int $familyId): bool
    {
        return (bool)Database::fetch('SELECT 1 FROM budget_categories WHERE id=? AND family_id=?', [$categoryId, $familyId]);
    }

    public const BUDGET_TYPES = ['needs' => 'Besoin', 'wants' => 'Envie', 'savings' => 'Épargne'];

    public static function createCategory(int $familyId, string $name, string $color = '#4A90D9', string $icon = '💰', string $budgetType = 'needs'): int
    {
        if (!isset(self::BUDGET_TYPES[$budgetType])) $budgetType = 'needs';
        return Database::insert(
            'INSERT INTO budget_categories (family_id, name, color, icon, budget_type) VALUES (?,?,?,?,?)',
            [$familyId, $name, $color, $icon, $budgetType]
        );
    }

    public static function updateCategoryType(int $id, int $familyId, string $budgetType): void
    {
        if (!isset(self::BUDGET_TYPES[$budgetType])) return;
        Database::execute('UPDATE budget_categories SET budget_type=? WHERE id=? AND family_id=?', [$budgetType, $id, $familyId]);
    }

    public static function deleteCategory(int $id, int $familyId): void
    {
        Database::execute('DELETE FROM budget_categories WHERE id=? AND family_id=?', [$id, $familyId]);
    }

    // Transactions
    public static function getTransactions(int $familyId, ?string $month = null, ?int $categoryId = null, ?int $accountId = null): array
    {
        $sql = 'SELECT bt.*, u.name as user_name, bc.name as category_name, bc.color as category_color, bc.icon as category_icon,
                       ba.name as account_name, ba.color as account_color, ba.icon as account_icon
                FROM budget_transactions bt
                JOIN users u ON u.id=bt.user_id
                LEFT JOIN budget_categories bc ON bc.id=bt.category_id
                LEFT JOIN budget_accounts ba ON ba.id=bt.account_id
                WHERE bt.family_id=?';
        $params = [$familyId];

        if ($month) {
            $sql .= ' AND DATE_FORMAT(bt.date, "%Y-%m") = ?';
            $params[] = $month;
        }
        if ($categoryId) {
            $sql .= ' AND bt.category_id = ?';
            $params[] = $categoryId;
        }
        if ($accountId) {
            $sql .= ' AND bt.account_id = ?';
            $params[] = $accountId;
        }
        $sql .= ' ORDER BY bt.date DESC, bt.created_at DESC';
        return Database::fetchAll($sql, $params);
    }

    public static function createTransaction(int $familyId, int $userId, array $data): int
    {
        return Database::insert(
            'INSERT INTO budget_transactions (family_id, user_id, category_id, account_id, title, amount, type, date, notes) VALUES (?,?,?,?,?,?,?,?,?)',
            [$familyId, $userId, $data['category_id'] ?? null, $data['account_id'] ?? null, $data['title'], abs((float)$data['amount']), $data['type'], $data['date'], $data['notes'] ?? null]
        );
    }

    public static function updateTransaction(int $id, array $data): void
    {
        Database::execute(
            'UPDATE budget_transactions SET category_id=?, account_id=?, title=?, amount=?, type=?, date=?, notes=? WHERE id=?',
            [$data['category_id'] ?? null, $data['account_id'] ?? null, $data['title'], abs((float)$data['amount']), $data['type'], $data['date'], $data['notes'] ?? null, $id]
        );
    }

    public static function deleteTransaction(int $id): void
    {
        Database::execute('DELETE FROM budget_transactions WHERE id=?', [$id]);
    }

    /**
     * Saisie assistée : suggère une catégorie déjà utilisée pour un titre similaire,
     * en se basant sur les transactions saisies précédemment par la famille.
     */
    public static function suggestCategory(int $familyId, string $title): ?array
    {
        $title = trim($title);
        if ($title === '') return null;
        $row = Database::fetch(
            'SELECT bt.category_id, bc.name, bc.icon, bc.color
             FROM budget_transactions bt
             JOIN budget_categories bc ON bc.id = bt.category_id
             WHERE bt.family_id = ? AND bt.category_id IS NOT NULL AND LOWER(bt.title) = LOWER(?)
             GROUP BY bt.category_id
             ORDER BY COUNT(*) DESC, MAX(bt.created_at) DESC
             LIMIT 1',
            [$familyId, $title]
        );
        return $row ?: null;
    }

    public static function getTransaction(int $id): ?array
    {
        return Database::fetch('SELECT * FROM budget_transactions WHERE id=?', [$id]);
    }

    public static function getSummary(int $familyId, string $month, ?int $accountId = null): array
    {
        $sql = 'SELECT
               SUM(CASE WHEN type="income" THEN amount ELSE 0 END) as income,
               SUM(CASE WHEN type="expense" THEN amount ELSE 0 END) as expenses
             FROM budget_transactions WHERE family_id=? AND DATE_FORMAT(date, "%Y-%m")=?';
        $params = [$familyId, $month];
        if ($accountId) { $sql .= ' AND account_id=?'; $params[] = $accountId; }
        $row = Database::fetch($sql, $params);
        return [
            'income' => (float)($row['income'] ?? 0),
            'expenses' => (float)($row['expenses'] ?? 0),
            'balance' => (float)($row['income'] ?? 0) - (float)($row['expenses'] ?? 0),
        ];
    }

    public static function getCategoryBreakdown(int $familyId, string $month, ?int $accountId = null): array
    {
        $sql = 'SELECT bc.name, bc.color, bc.icon, SUM(bt.amount) as total, bt.type
             FROM budget_transactions bt
             LEFT JOIN budget_categories bc ON bc.id=bt.category_id
             WHERE bt.family_id=? AND DATE_FORMAT(bt.date, "%Y-%m")=?';
        $params = [$familyId, $month];
        if ($accountId) { $sql .= ' AND bt.account_id=?'; $params[] = $accountId; }
        $sql .= ' GROUP BY bt.category_id, bt.type ORDER BY total DESC';
        return Database::fetchAll($sql, $params);
    }

    /** Évolution mensuelle sur $monthsBack mois (jusqu'au mois courant inclus), avec les mois
     *  sans transaction remplis à zéro plutôt qu'absents — sinon le graphique afficherait des
     *  trous au lieu d'un vrai historique continu. */
    public static function getMonthlyTrend(int $familyId, int $monthsBack = 12, ?int $accountId = null): array
    {
        $start = date('Y-m-01', strtotime('-' . ($monthsBack - 1) . ' months'));
        $sql = 'SELECT DATE_FORMAT(date, "%Y-%m") as month,
                   SUM(CASE WHEN type="income" THEN amount ELSE 0 END) as income,
                   SUM(CASE WHEN type="expense" THEN amount ELSE 0 END) as expenses
                FROM budget_transactions WHERE family_id=? AND date >= ?';
        $params = [$familyId, $start];
        if ($accountId) { $sql .= ' AND account_id=?'; $params[] = $accountId; }
        $sql .= ' GROUP BY month';
        $byMonth = [];
        foreach (Database::fetchAll($sql, $params) as $r) $byMonth[$r['month']] = $r;

        $result = [];
        for ($i = $monthsBack - 1; $i >= 0; $i--) {
            $m = date('Y-m', strtotime("-$i months"));
            $income = (float)($byMonth[$m]['income'] ?? 0);
            $expenses = (float)($byMonth[$m]['expenses'] ?? 0);
            $result[] = ['month' => $m, 'income' => $income, 'expenses' => $expenses, 'balance' => $income - $expenses];
        }
        return $result;
    }

    /** Vue comparative par compte (carte "par compte" de la page Budget) : pour chaque compte,
     *  revenus/dépenses du mois, solde cumulé depuis toujours, et charges fixes mensualisées
     *  (un élément récurrent annuel est divisé par 12 pour rester comparable au mensuel — voir
     *  getRecurringByAccount() qui fait le même calcul isolément). Trois requêtes group-by, peu
     *  importe le nombre de comptes, plutôt qu'une requête par compte. */
    public static function getAccountsOverview(int $familyId, string $month): array
    {
        $byId = [];
        foreach (BudgetAccount::getByFamily($familyId) as $a) {
            $byId[(int)$a['id']] = $a + [
                'month_income' => 0.0, 'month_expenses' => 0.0,
                'cumulative_balance' => 0.0,
                'recurring_monthly_income' => 0.0, 'recurring_monthly_expenses' => 0.0,
            ];
        }
        if (!$byId) return [];

        foreach (Database::fetchAll(
            'SELECT account_id,
                SUM(CASE WHEN type="income" THEN amount ELSE 0 END) as income,
                SUM(CASE WHEN type="expense" THEN amount ELSE 0 END) as expenses
             FROM budget_transactions WHERE family_id=? AND account_id IS NOT NULL AND DATE_FORMAT(date,"%Y-%m")=?
             GROUP BY account_id',
            [$familyId, $month]
        ) as $r) {
            $id = (int)$r['account_id'];
            if (!isset($byId[$id])) continue;
            $byId[$id]['month_income'] = (float)$r['income'];
            $byId[$id]['month_expenses'] = (float)$r['expenses'];
        }

        foreach (Database::fetchAll(
            'SELECT account_id, SUM(CASE WHEN type="income" THEN amount ELSE -amount END) as balance
             FROM budget_transactions WHERE family_id=? AND account_id IS NOT NULL GROUP BY account_id',
            [$familyId]
        ) as $r) {
            $id = (int)$r['account_id'];
            if (isset($byId[$id])) $byId[$id]['cumulative_balance'] = (float)$r['balance'];
        }

        foreach (self::getRecurringByAccount($familyId) as $id => $rec) {
            if (isset($byId[$id])) {
                $byId[$id]['recurring_monthly_income'] = $rec['income'];
                $byId[$id]['recurring_monthly_expenses'] = $rec['expenses'];
            }
        }

        return array_values($byId);
    }

    /** @return array<int,array{income:float,expenses:float}> indexé par account_id */
    public static function getRecurringByAccount(int $familyId): array
    {
        $rows = Database::fetchAll(
            'SELECT account_id, type, amount, frequency FROM budget_recurring
             WHERE family_id=? AND is_active=1 AND account_id IS NOT NULL AND (end_date IS NULL OR end_date >= CURDATE())',
            [$familyId]
        );
        $byAccount = [];
        foreach ($rows as $r) {
            $id = (int)$r['account_id'];
            $monthly = $r['frequency'] === 'yearly' ? ((float)$r['amount'] / 12) : (float)$r['amount'];
            $byAccount[$id] ??= ['income' => 0.0, 'expenses' => 0.0];
            $byAccount[$id][$r['type'] === 'income' ? 'income' : 'expenses'] += $monthly;
        }
        return $byAccount;
    }

    // Recurring items
    /**
     * Prochaine échéance d'un élément récurrent à partir de $today (aujourd'hui inclus), ou null s'il n'y en a plus :
     * élément inactif, ou date de fin dépassée avant l'échéance. Mensuel : le jour du mois (1–28) du mois courant, sinon du suivant ;
     * annuel : ce jour du mois de renouvellement (janvier à défaut), cette année ou la suivante. Même règle que le rappel du cron.
     */
    public static function nextDueDate(array $item, \DateTimeImmutable $today): ?\DateTimeImmutable
    {
        if (empty($item['is_active'])) return null;
        $day = max(1, min((int)($item['day_of_month'] ?? 1), 28));
        $y = (int)$today->format('Y');
        if (($item['frequency'] ?? 'monthly') === 'yearly') {
            $m = (int)($item['renewal_month'] ?? 0) ?: 1;
            $due = new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $y, $m, $day));
            if ($due < $today->setTime(0, 0)) $due = $due->modify('+1 year');
        } else {
            $due = new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $y, (int)$today->format('n'), $day));
            if ($due < $today->setTime(0, 0)) {
                $next = $today->modify('first day of next month');
                $due = new \DateTimeImmutable(sprintf('%04d-%02d-%02d', (int)$next->format('Y'), (int)$next->format('n'), $day));
            }
        }
        if (!empty($item['end_date']) && $due->format('Y-m-d') > $item['end_date']) return null;
        return $due;
    }

    /**
     * Échéances des $days prochains jours (aujourd'hui inclus), triées par date, avec les totaux. Les montants sont
     * ceux saisis (un annuel compte pour son montant complet le jour où il tombe).
     * @return array{items:list<array>, expense:float, income:float, days:int}
     */
    public static function getUpcoming(int $familyId, ?int $accountId = null, int $days = 30, ?\DateTimeImmutable $today = null): array
    {
        $today = ($today ?? new \DateTimeImmutable('today'))->setTime(0, 0);
        $limit = $today->modify('+' . max(1, $days) . ' days');
        $out = ['items' => [], 'expense' => 0.0, 'income' => 0.0, 'days' => $days];
        foreach (self::getRecurring($familyId, $accountId) as $r) {
            $due = self::nextDueDate($r, $today);
            if ($due === null || $due >= $limit) continue;
            $r['due_date'] = $due->format('Y-m-d');
            $r['days_left'] = (int)$today->diff($due)->days;
            $out['items'][] = $r;
            $out[$r['type'] === 'income' ? 'income' : 'expense'] += (float)$r['amount'];
        }
        usort($out['items'], fn($a, $b) => [$a['due_date'], $a['id']] <=> [$b['due_date'], $b['id']]);
        return $out;
    }

    public static function getRecurring(int $familyId, ?int $accountId = null): array
    {
        $sql = 'SELECT br.*, u.name as user_name, u.color as user_color, u.avatar as user_avatar,
                    bc.name as category_name, bc.icon as category_icon, bc.color as category_color,
                    ba.name as account_name, ba.color as account_color, ba.icon as account_icon
             FROM budget_recurring br
             JOIN users u ON u.id = br.user_id
             LEFT JOIN budget_categories bc ON bc.id = br.category_id
             LEFT JOIN budget_accounts ba ON ba.id = br.account_id
             WHERE br.family_id = ?';
        $params = [$familyId];
        if ($accountId) { $sql .= ' AND br.account_id = ?'; $params[] = $accountId; }
        $sql .= ' ORDER BY br.type DESC, br.day_of_month ASC';
        return Database::fetchAll($sql, $params);
    }

    public static function getRecurringItem(int $id): ?array
    {
        return Database::fetch('SELECT * FROM budget_recurring WHERE id=?', [$id]);
    }

    public static function createRecurring(int $familyId, int $userId, array $data): int
    {
        [$frequency, $renewalMonth] = self::normalizeFrequency($data);
        return Database::insert(
            'INSERT INTO budget_recurring (family_id, user_id, title, amount, type, category_id, account_id, day_of_month, alert_days_before, is_active, notes, frequency, renewal_month, provider, end_date)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$familyId, $userId, $data['title'], $data['amount'], $data['type'],
             $data['category_id'] ?? null, $data['account_id'] ?? null, (int)$data['day_of_month'], (int)($data['alert_days_before'] ?? 3),
             isset($data['is_active']) ? (int)$data['is_active'] : 1,
             $data['notes'] ?? null, $frequency, $renewalMonth, trim((string)($data['provider'] ?? '')) ?: null,
             trim((string)($data['end_date'] ?? '')) ?: null]
        );
    }

    public static function updateRecurring(int $id, array $data): void
    {
        [$frequency, $renewalMonth] = self::normalizeFrequency($data);
        Database::execute(
            'UPDATE budget_recurring SET title=?, amount=?, type=?, category_id=?, account_id=?, day_of_month=?, alert_days_before=?, user_id=?, is_active=?, notes=?, frequency=?, renewal_month=?, provider=?, end_date=? WHERE id=?',
            [$data['title'], $data['amount'], $data['type'], $data['category_id'] ?? null, $data['account_id'] ?? null,
             (int)$data['day_of_month'], (int)($data['alert_days_before'] ?? 3), (int)$data['user_id'],
             isset($data['is_active']) ? (int)$data['is_active'] : 1,
             $data['notes'] ?? null, $frequency, $renewalMonth, trim((string)($data['provider'] ?? '')) ?: null,
             trim((string)($data['end_date'] ?? '')) ?: null, $id]
        );
    }

    /** @return array{0:string,1:?int} [frequency, renewal_month] */
    private static function normalizeFrequency(array $data): array
    {
        $frequency = ($data['frequency'] ?? 'monthly') === 'yearly' ? 'yearly' : 'monthly';
        if ($frequency !== 'yearly') return ['monthly', null];
        $month = (int)($data['renewal_month'] ?? 0);
        return ['yearly', $month >= 1 && $month <= 12 ? $month : (int)date('n')];
    }

    public static function deleteRecurring(int $id): void
    {
        Database::execute('DELETE FROM budget_recurring WHERE id=?', [$id]);
    }

    public static function markAlertSent(int $id): void
    {
        Database::execute('UPDATE budget_recurring SET last_alert_sent=CURDATE() WHERE id=?', [$id]);
    }

    /**
     * Total MENSUEL des récurrents actifs (chiffres de tête de la page budget et du rapport). Un élément annuel compte pour 1/12 de son
     * montant, comme dans getRecurringByAccount(), getBudgetRuleExpenses() et le rapport par catégorie : avant, il comptait pour son
     * montant complet, ce qui gonflait « Dépenses fixes » et faussait « Budget mensuel » et « Budget restant » de tout le mois.
     */
    public static function getRecurringSummary(int $familyId, ?int $accountId = null): array
    {
        $sql = 'SELECT type, amount, frequency FROM budget_recurring
                WHERE family_id=? AND is_active=1 AND (end_date IS NULL OR end_date >= CURDATE())';
        $params = [$familyId];
        if ($accountId) { $sql .= ' AND account_id=?'; $params[] = $accountId; }
        $income = 0.0; $expenses = 0.0;
        foreach (Database::fetchAll($sql, $params) as $r) {
            $monthly = $r['frequency'] === 'yearly' ? ((float)$r['amount'] / 12) : (float)$r['amount'];
            if ($r['type'] === 'income') $income += $monthly; else $expenses += $monthly;
        }
        return ['income' => $income, 'expenses' => $expenses];
    }

    /** Returns chart data: fixed (recurring) and variable (transactions) by category for given month. */
    public static function getChartData(int $familyId, string $month, ?int $accountId = null): array
    {
        $fixedSql = 'SELECT COALESCE(bc.name,"Sans catégorie") as name,
                    COALESCE(bc.color,"#95a5a6") as color,
                    br.type, SUM(br.amount) as total
             FROM budget_recurring br
             LEFT JOIN budget_categories bc ON bc.id = br.category_id
             WHERE br.family_id=? AND br.is_active=1 AND (br.end_date IS NULL OR br.end_date >= CURDATE())';
        $fixedParams = [$familyId];
        if ($accountId) { $fixedSql .= ' AND br.account_id=?'; $fixedParams[] = $accountId; }
        $fixedSql .= ' GROUP BY br.category_id, br.type ORDER BY total DESC';
        $fixed = Database::fetchAll($fixedSql, $fixedParams);

        $variableSql = 'SELECT COALESCE(bc.name,"Sans catégorie") as name,
                    COALESCE(bc.color,"#95a5a6") as color,
                    bt.type, SUM(bt.amount) as total
             FROM budget_transactions bt
             LEFT JOIN budget_categories bc ON bc.id = bt.category_id
             WHERE bt.family_id=? AND DATE_FORMAT(bt.date,"%Y-%m")=?';
        $variableParams = [$familyId, $month];
        if ($accountId) { $variableSql .= ' AND bt.account_id=?'; $variableParams[] = $accountId; }
        $variableSql .= ' GROUP BY bt.category_id, bt.type ORDER BY total DESC';
        $variable = Database::fetchAll($variableSql, $variableParams);

        return ['fixed' => $fixed, 'variable' => $variable];
    }

    /** Répartition des dépenses (fixes mensualisées + variables du mois) par type de catégorie
     *  (besoins/envies/épargne) — alimente la carte "Règle 50/30/20". Une catégorie non reclassée
     *  (ou une dépense sans catégorie) tombe dans "needs" par défaut, jamais ignorée en silence. */
    public static function getBudgetRuleExpenses(int $familyId, string $month, ?int $accountId = null): array
    {
        $buckets = ['needs' => 0.0, 'wants' => 0.0, 'savings' => 0.0];

        $fixedSql = "SELECT COALESCE(bc.budget_type,'needs') as budget_type, br.amount, br.frequency
             FROM budget_recurring br LEFT JOIN budget_categories bc ON bc.id = br.category_id
             WHERE br.family_id=? AND br.is_active=1 AND br.type='expense' AND (br.end_date IS NULL OR br.end_date >= CURDATE())";
        $fixedParams = [$familyId];
        if ($accountId) { $fixedSql .= ' AND br.account_id=?'; $fixedParams[] = $accountId; }
        foreach (Database::fetchAll($fixedSql, $fixedParams) as $r) {
            $monthly = $r['frequency'] === 'yearly' ? ((float)$r['amount'] / 12) : (float)$r['amount'];
            $buckets[$r['budget_type']] += $monthly;
        }

        $variableSql = 'SELECT COALESCE(bc.budget_type,"needs") as budget_type, SUM(bt.amount) as total
             FROM budget_transactions bt LEFT JOIN budget_categories bc ON bc.id = bt.category_id
             WHERE bt.family_id=? AND bt.type="expense" AND DATE_FORMAT(bt.date,"%Y-%m")=?';
        $variableParams = [$familyId, $month];
        if ($accountId) { $variableSql .= ' AND bt.account_id=?'; $variableParams[] = $accountId; }
        $variableSql .= ' GROUP BY budget_type';
        foreach (Database::fetchAll($variableSql, $variableParams) as $r) {
            $buckets[$r['budget_type']] += (float)$r['total'];
        }

        return $buckets;
    }

    // Goals
    public static function getGoals(int $familyId): array
    {
        return Database::fetchAll('SELECT * FROM budget_goals WHERE family_id=? ORDER BY created_at DESC', [$familyId]);
    }

    public static function createGoal(int $familyId, array $data): int
    {
        return Database::insert(
            'INSERT INTO budget_goals (family_id, name, target_amount, current_amount, deadline, color) VALUES (?,?,?,?,?,?)',
            [$familyId, $data['name'], $data['target_amount'], $data['current_amount'] ?? 0, $data['deadline'] ?? null, $data['color'] ?? '#4A90D9']
        );
    }

    public static function updateGoal(int $id, int $familyId, array $data): void
    {
        Database::execute(
            'UPDATE budget_goals SET name=?, target_amount=?, current_amount=?, deadline=?, color=? WHERE id=? AND family_id=?',
            [$data['name'], $data['target_amount'], $data['current_amount'] ?? 0, $data['deadline'] ?? null, $data['color'] ?? '#4A90D9', $id, $familyId]
        );
    }

    public static function deleteGoal(int $id, int $familyId): void
    {
        Database::execute('DELETE FROM budget_goals WHERE id=? AND family_id=?', [$id, $familyId]);
    }
}
