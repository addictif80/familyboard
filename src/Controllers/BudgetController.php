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
        $cumulativeBalance = Budget::getCumulativeBalance($familyId, $accountId);
        $accountsOverview  = $accountId ? [] : Budget::getAccountsOverview($familyId, $month);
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
            $id = Budget::createCategory($user['family_id'], $data['name'], $data['color'] ?? '#4A90D9', $data['icon'] ?? '💰');
            return ['success' => true, 'id' => $id];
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
            Budget::updateGoal($id, $user['family_id'], $this->jsonInput());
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
}
