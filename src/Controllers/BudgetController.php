<?php
namespace App\Controllers;

use App\Core\Session;
use App\Models\Budget;
use App\Models\BudgetAccount;
use App\Models\User;

class BudgetController extends BaseController
{
    public function index(array $params): void
    {
        $this->requireAuth();
        $this->requireModule('budget');
        $user = Session::user();
        $familyId = $user['family_id'];
        $month = $_GET['month'] ?? date('Y-m');
        $accountId = $this->currentAccountId($familyId);
        $categories      = Budget::getCategories($familyId);
        $accounts        = BudgetAccount::getByFamily($familyId);
        $transactions    = Budget::getTransactions($familyId, $month, null, $accountId);
        $summary         = Budget::getSummary($familyId, $month, $accountId);
        $breakdown       = Budget::getCategoryBreakdown($familyId, $month, $accountId);
        $goals           = Budget::getGoals($familyId);
        $members         = User::getByFamily($familyId);
        $recurring       = Budget::getRecurring($familyId, $accountId);
        $recurringSummary = Budget::getRecurringSummary($familyId, $accountId);
        $accountsOverview  = $accountId ? [] : Budget::getAccountsOverview($familyId, $month);
        $budgetRule       = Budget::getBudgetRuleExpenses($familyId, $month, $accountId);
        $upcoming         = Budget::getUpcoming($familyId, $accountId, 30);
        require BASE_PATH . '/templates/budget/index.php';
    }

    /** account_id passé en GET, validé comme appartenant à la famille — sinon traité comme
     *  "tous les comptes" plutôt que de planter ou de fuiter le compte d'une autre famille. */
    private function currentAccountId(int $familyId): ?int
    {
        $raw = $_GET['account_id'] ?? '';
        if ($raw === '') return null;
        $id = (int)$raw;
        return $id > 0 && BudgetAccount::accountBelongsToFamily($id, $familyId) ? $id : null;
    }

    public function createCategory(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $data = $this->jsonInput();
            $id = Budget::createCategory(
                $user['family_id'], $data['name'], $data['color'] ?? '#4A90D9', $data['icon'] ?? '💰',
                (string)($data['budget_type'] ?? 'needs')
            );
            return ['success' => true, 'id' => $id];
        });
    }

    public function updateCategoryType(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $id = (int)$params['id'];
            $data = $this->jsonInput();
            Budget::updateCategoryType($id, $user['family_id'], (string)($data['budget_type'] ?? ''));
            return ['success' => true];
        });
    }

    public function deleteCategory(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $id = (int)$params['id'];
            Budget::deleteCategory($id, $user['family_id']);
            return ['success' => true];
        });
    }

    public function createTransaction(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $data = $this->jsonInput();
            \App\Core\Validate::fields($data, [
                'title' => ['Le libellé', 'required'],
                'amount' => ['Le montant', 'required', 'number'],
                'type' => ['Le type', 'required', 'in:income,expense'],
                'date' => ['La date', 'required', 'date'],
            ]);
            if (!empty($data['category_id']) && !Budget::categoryBelongsToFamily((int)$data['category_id'], $user['family_id'])) {
                $data['category_id'] = null;
            }
            if (!empty($data['account_id']) && !BudgetAccount::accountBelongsToFamily((int)$data['account_id'], $user['family_id'])) {
                $data['account_id'] = null;
            }
            $id = Budget::createTransaction($user['family_id'], $user['id'], $data);
            return ['success' => true, 'id' => $id];
        });
    }

    public function updateTransaction(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $id = (int)$params['id'];
            $tx = Budget::getTransaction($id);
            if (!$tx || $tx['family_id'] !== $user['family_id']) return ['success' => false];
            $data = $this->jsonInput();
            \App\Core\Validate::fields($data, [
                'title' => ['Le libellé', 'required'],
                'amount' => ['Le montant', 'required', 'number'],
                'type' => ['Le type', 'required', 'in:income,expense'],
                'date' => ['La date', 'required', 'date'],
            ]);
            if (!empty($data['category_id']) && !Budget::categoryBelongsToFamily((int)$data['category_id'], $user['family_id'])) {
                $data['category_id'] = null;
            }
            if (!empty($data['account_id']) && !BudgetAccount::accountBelongsToFamily((int)$data['account_id'], $user['family_id'])) {
                $data['account_id'] = null;
            }
            Budget::updateTransaction($id, $data);
            return ['success' => true];
        });
    }

    public function deleteTransaction(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $id = (int)$params['id'];
            $tx = Budget::getTransaction($id);
            if (!$tx || $tx['family_id'] !== $user['family_id']) return ['success' => false];
            Budget::deleteTransaction($id);
            return ['success' => true];
        });
    }

    public function createGoal(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $data = $this->jsonInput();
            \App\Core\Validate::fields($data, [
                'name' => ['Le nom de l\'objectif', 'required'],
                'target_amount' => ['Le montant cible', 'required', 'number'],
            ]);
            $id = Budget::createGoal($user['family_id'], $data);
            return ['success' => true, 'id' => $id];
        });
    }

    public function updateGoal(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $id = (int)$params['id'];
            $data = $this->jsonInput();
            \App\Core\Validate::fields($data, [
                'name' => ['Le nom de l\'objectif', 'required'],
                'target_amount' => ['Le montant cible', 'required', 'number'],
            ]);
            Budget::updateGoal($id, $user['family_id'], $data);
            return ['success' => true];
        });
    }

    public function deleteGoal(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $id = (int)$params['id'];
            Budget::deleteGoal($id, $user['family_id']);
            return ['success' => true];
        });
    }

    public function apiData(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $month = $_GET['month'] ?? date('Y-m');
            $accountId = $this->currentAccountId((int)$user['family_id']);
            return [
                'transactions' => Budget::getTransactions($user['family_id'], $month, null, $accountId),
                'summary'      => Budget::getSummary($user['family_id'], $month, $accountId),
                'breakdown'    => Budget::getCategoryBreakdown($user['family_id'], $month, $accountId),
            ];
        });
    }

    // ---- Recurring items ----

    public function createRecurring(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $data = $this->jsonInput();
            \App\Core\Validate::fields($data, [
                'title' => ['Le libellé', 'required'],
                'amount' => ['Le montant', 'required', 'number'],
                'type' => ['Le type', 'required', 'in:income,expense'],
            ]);
            $userId = isset($data['user_id']) ? (int)$data['user_id'] : $user['id'];
            if (!User::belongsToFamily($userId, $user['family_id'])) $userId = $user['id'];
            if (!empty($data['category_id']) && !Budget::categoryBelongsToFamily((int)$data['category_id'], $user['family_id'])) {
                $data['category_id'] = null;
            }
            if (!empty($data['account_id']) && !BudgetAccount::accountBelongsToFamily((int)$data['account_id'], $user['family_id'])) {
                $data['account_id'] = null;
            }
            $id = Budget::createRecurring($user['family_id'], $userId, $data);
            return ['success' => true, 'id' => $id];
        });
    }

    public function updateRecurring(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $id   = (int)$params['id'];
            $item = Budget::getRecurringItem($id);
            if (!$item || $item['family_id'] !== $user['family_id']) return ['success' => false];
            $data = $this->jsonInput();
            \App\Core\Validate::fields($data, [
                'title' => ['Le libellé', 'required'],
                'amount' => ['Le montant', 'required', 'number'],
                'type' => ['Le type', 'required', 'in:income,expense'],
            ]);
            if (!isset($data['user_id']) || !User::belongsToFamily((int)$data['user_id'], $user['family_id'])) {
                $data['user_id'] = $item['user_id'];
            }
            if (!empty($data['category_id']) && !Budget::categoryBelongsToFamily((int)$data['category_id'], $user['family_id'])) {
                $data['category_id'] = $item['category_id'];
            }
            if (!empty($data['account_id']) && !BudgetAccount::accountBelongsToFamily((int)$data['account_id'], $user['family_id'])) {
                $data['account_id'] = $item['account_id'];
            }
            Budget::updateRecurring($id, $data);
            return ['success' => true];
        });
    }

    public function deleteRecurring(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $id   = (int)$params['id'];
            $item = Budget::getRecurringItem($id);
            if (!$item || $item['family_id'] !== $user['family_id']) return ['success' => false];
            Budget::deleteRecurring($id);
            return ['success' => true];
        });
    }

    public function chartData(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user  = Session::user();
            $month = $_GET['month'] ?? date('Y-m');
            $accountId = $this->currentAccountId((int)$user['family_id']);
            return Budget::getChartData($user['family_id'], $month, $accountId);
        });
    }

    public function trendData(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user  = Session::user();
            $months = max(1, min(24, (int)($_GET['months'] ?? 12)));
            $accountId = $this->currentAccountId((int)$user['family_id']);
            return ['trend' => Budget::getMonthlyTrend($user['family_id'], $months, $accountId)];
        });
    }

    // ---- Comptes ----

    public function createAccount(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $data = $this->jsonInput();
            $name = trim((string)($data['name'] ?? ''));
            if ($name === '') return ['success' => false, 'error' => 'Nom requis.'];
            $ownerIds = array_filter(array_map('intval', (array)($data['owner_ids'] ?? [])), fn($id) => User::belongsToFamily($id, $user['family_id']));
            $id = BudgetAccount::create($user['family_id'], $name, (string)($data['color'] ?? ''), (string)($data['icon'] ?? ''), $ownerIds);
            return ['success' => true, 'id' => $id];
        });
    }

    public function updateAccount(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $id = (int)$params['id'];
            if (!BudgetAccount::accountBelongsToFamily($id, $user['family_id'])) return ['success' => false];
            $data = $this->jsonInput();
            $name = trim((string)($data['name'] ?? ''));
            if ($name === '') return ['success' => false, 'error' => 'Nom requis.'];
            $ownerIds = array_filter(array_map('intval', (array)($data['owner_ids'] ?? [])), fn($oid) => User::belongsToFamily($oid, $user['family_id']));
            BudgetAccount::update($id, $user['family_id'], $name, (string)($data['color'] ?? ''), (string)($data['icon'] ?? ''), !empty($data['is_closed']), $ownerIds);
            return ['success' => true];
        });
    }

    public function deleteAccount(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $id = (int)$params['id'];
            BudgetAccount::delete($id, $user['family_id']);
            return ['success' => true];
        });
    }

    // ---- Saisie assistée ----

    public function suggestCategory(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user  = Session::user();
            $title = $_GET['title'] ?? '';
            return ['suggestion' => Budget::suggestCategory($user['family_id'], $title)];
        });
    }

    // ---- Rapport PDF ----

    /** Rapport imprimable (A4, une page) : résumé du mois, règle 50/30/20, charges fixes actives
     *  et répartition par catégorie — volontairement sans la liste des transactions (variable en
     *  longueur, casserait la contrainte "une page"). Même convention que
     *  NannyController::renderReportPdf() (dompdf, pas d'import, police DejaVu Sans). */
    public function reportPdf(array $params): void
    {
        $this->requireAuth();
        $this->requireModule('budget');
        $user = Session::user();
        $familyId = (int)$user['family_id'];
        $month = $_GET['month'] ?? date('Y-m');
        $accountId = $this->currentAccountId($familyId);

        $summary          = Budget::getSummary($familyId, $month, $accountId);
        $recurringSummary = Budget::getRecurringSummary($familyId, $accountId);
        $breakdown        = Budget::getCategoryBreakdown($familyId, $month, $accountId);
        $recurring        = array_filter(Budget::getRecurring($familyId, $accountId), function ($r) {
            return $r['is_active'] && (!$r['end_date'] || $r['end_date'] >= date('Y-m-d'));
        });
        $budgetRule = Budget::getBudgetRuleExpenses($familyId, $month, $accountId);
        $accountName = null;
        if ($accountId) {
            $acc = BudgetAccount::getById($accountId);
            $accountName = $acc['name'] ?? null;
        }

        $this->renderBudgetReportPdf($month, $summary, $recurringSummary, $breakdown, array_values($recurring), $budgetRule, $accountName);
    }

    private function renderBudgetReportPdf(
        string $month, array $summary, array $recurringSummary, array $breakdown,
        array $recurring, array $budgetRule, ?string $accountName
    ): void {
        $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $fmt = fn($n) => number_format((float)$n, 2, ',', ' ') . ' €';
        $monthLabel = ucfirst((new \DateTime($month . '-01'))->format('F Y'));

        $incomeTotal = $summary['income'] + $recurringSummary['income'];
        $expensesFixed = $recurringSummary['expenses'];
        $expensesVariable = $summary['expenses'];
        $budgetMensuel = $incomeTotal - $expensesFixed;
        $budgetRestant = $budgetMensuel - $expensesVariable;
        $expensesCumul = $expensesFixed + $expensesVariable;

        $breakdownRows = '';
        foreach ($breakdown as $cat) {
            $sign = $cat['type'] === 'income' ? '+' : '-';
            $breakdownRows .= '<tr><td>' . $h($cat['icon'] ?? '💰') . ' ' . $h($cat['name'] ?? 'Sans catégorie') . '</td><td class="amount">' . $sign . $h($fmt($cat['total'])) . '</td></tr>';
        }
        if ($breakdownRows === '') $breakdownRows = '<tr><td colspan="2" style="text-align:center;color:#888">Aucune transaction ce mois-ci.</td></tr>';

        $recurringRows = '';
        foreach ($recurring as $r) {
            $monthly = $r['frequency'] === 'yearly' ? ((float)$r['amount'] / 12) : (float)$r['amount'];
            $echeance = $r['end_date'] ? 'jusqu\'au ' . (new \DateTime($r['end_date']))->format('d/m/Y') : '—';
            $sign = $r['type'] === 'income' ? '+' : '-';
            $recurringRows .= '<tr><td>' . $h($r['title']) . '</td><td class="amount">' . $sign . $h($fmt($monthly)) . '</td><td>' . $h($echeance) . '</td></tr>';
        }
        if ($recurringRows === '') $recurringRows = '<tr><td colspan="3" style="text-align:center;color:#888">Aucune charge fixe active.</td></tr>';

        $ruleRows = '';
        $targets = ['needs' => 50, 'wants' => 30, 'savings' => 20];
        $labels = ['needs' => 'Besoins', 'wants' => 'Envies', 'savings' => 'Épargne'];
        foreach ($targets as $key => $target) {
            $actual = $incomeTotal > 0 ? ($budgetRule[$key] / $incomeTotal * 100) : 0;
            $barColor = $actual <= $target + 2 ? '#2ECC71' : '#E74C3C';
            $barWidth = max(2, min(100, $actual));
            $ruleRows .= '<tr><td>' . $h($labels[$key]) . ' (cible ' . $target . '%)</td>'
                . '<td class="amount">' . $h($fmt($budgetRule[$key])) . ' — ' . $h(number_format($actual, 1, ',', ' ')) . '%</td>'
                . '<td style="width:120px"><div style="background:#eee;height:8px;border-radius:4px;overflow:hidden"><div style="width:' . $barWidth . '%;background:' . $barColor . ';height:8px"></div></div></td></tr>';
        }

        $accountLine = $accountName ? '<p class="subtitle">Compte : ' . $h($accountName) . '</p>' : '';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="fr"><head><meta charset="UTF-8"><style>
    @page { margin: 12mm; }
    body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 9pt; color: #000; }
    h1 { font-size: 15pt; margin-bottom: 2px; }
    h2 { font-size: 10.5pt; margin-top: 14px; margin-bottom: 4px; }
    .subtitle { color: #666; font-size: 8.5pt; margin-top: 0; margin-bottom: 2px; }
    table { width: 100%; border-collapse: collapse; margin-top: 4px; }
    td, th { padding: 3px 6px; border-bottom: 1px solid #eee; text-align: left; font-size: 8.5pt; }
    .amount { text-align: right; white-space: nowrap; }
    .summary-grid { width: 100%; border-collapse: collapse; margin-top: 6px; }
    .summary-grid td { border: 1px solid #ddd; padding: 6px 8px; width: 33.3%; }
    .summary-grid .label { display: block; font-size: 7.5pt; color: #666; text-transform: uppercase; }
    .summary-grid .value { display: block; font-size: 11pt; font-weight: bold; }
    .cols { width: 100%; }
    .cols td { vertical-align: top; border: none; padding: 0 8px 0 0; }
</style></head><body>
<h1>Rapport budget familial</h1>
<p class="subtitle">{$h($monthLabel)}</p>
{$accountLine}

<table class="summary-grid">
    <tr>
        <td><span class="label">Revenus</span><span class="value">{$h($fmt($incomeTotal))}</span></td>
        <td><span class="label">Dépenses fixes</span><span class="value">-{$h($fmt($expensesFixed))}</span></td>
        <td><span class="label">Budget mensuel</span><span class="value">{$h($fmt($budgetMensuel))}</span></td>
    </tr>
    <tr>
        <td><span class="label">Dépenses variables</span><span class="value">-{$h($fmt($expensesVariable))}</span></td>
        <td><span class="label">Budget restant</span><span class="value">{$h($fmt($budgetRestant))}</span></td>
        <td><span class="label">Cumul dépenses</span><span class="value">-{$h($fmt($expensesCumul))}</span></td>
    </tr>
</table>

<h2>Règle 50/30/20</h2>
<table>
<tr><th>Catégorie</th><th class="amount">Montant / Réel</th><th>Répartition</th></tr>
{$ruleRows}
</table>

<table class="cols"><tr>
<td style="width:55%">
<h2>Charges fixes actives</h2>
<table>
<tr><th>Titre</th><th class="amount">Mensualisé</th><th>Échéance</th></tr>
{$recurringRows}
</table>
</td>
<td style="width:45%">
<h2>Dépenses variables par catégorie (mois)</h2>
<table>
<tr><th>Catégorie</th><th class="amount">Montant</th></tr>
{$breakdownRows}
</table>
</td>
</tr></table>

<p class="subtitle" style="margin-top:14px">Généré le {$h(date('d/m/Y à H:i'))} par FamilyBoard.</p>
</body></html>
HTML;

        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="rapport-budget-' . $month . '.pdf"');
        echo $dompdf->output();
    }
}
