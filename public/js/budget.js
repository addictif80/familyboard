/** Filtre par compte : recharge la page du mois affiché (data-month) avec le compte choisi. */
function budgetSelectAccount(select) {
    location.href = '?month=' + select.dataset.month + (select.value ? '&account_id=' + select.value : '');
}

// ============================================
// FamilyBoard - Budget JS
// ============================================

function openTransactionModal() {
    document.getElementById('tx-title').value = '';
    document.getElementById('tx-amount').value = '';
    document.getElementById('tx-date').value = new Date().toISOString().slice(0,10);
    document.getElementById('tx-category').value = '';
    document.getElementById('tx-category-hint').textContent = '';
    document.getElementById('tx-account').value = CURRENT_ACCOUNT_ID || '';
    document.getElementById('tx-notes').value = '';
    document.getElementById('tx-type-expense').checked = true;
    openModal('transaction-modal');
}

// Saisie assistée : suggère une catégorie déjà utilisée pour un titre similaire.
async function suggestTxCategory() {
    const title = document.getElementById('tx-title').value.trim();
    const hint = document.getElementById('tx-category-hint');
    if (!title) { hint.textContent = ''; return; }

    const result = await apiFetch(`${BASE_URL}/api/budget/suggest-category?title=${encodeURIComponent(title)}`);
    if (result.suggestion) {
        document.getElementById('tx-category').value = result.suggestion.category_id;
        hint.textContent = `(suggéré : ${result.suggestion.icon} ${result.suggestion.name})`;
    } else {
        hint.textContent = '';
    }
}

async function saveTransaction() {
    const title = document.getElementById('tx-title').value.trim();
    const amount = parseFloat(document.getElementById('tx-amount').value);
    const date = document.getElementById('tx-date').value;

    if (!title || !amount || !date) { Dialog.toast('Titre, montant et date requis.', 'error'); return; }

    const type = document.querySelector('input[name="tx-type-r"]:checked').value;
    const data = {
        title, amount, date, type,
        category_id: document.getElementById('tx-category').value || null,
        account_id: document.getElementById('tx-account').value || null,
        notes: document.getElementById('tx-notes').value,
    };

    const result = await apiFetch(`${BASE_URL}/api/budget/transaction`, { method: 'POST', body: JSON.stringify(data) });
    if (result.success) { closeModal('transaction-modal'); location.reload(); }
}

async function deleteTransaction(id) {
    if (!await Dialog.confirm('Supprimer cette transaction ?')) return;
    const result = await apiFetch(`${BASE_URL}/api/budget/transaction/${id}/delete`, { method: 'POST' });
    if (result.success) {
        const el = document.querySelector(`.transaction-item[data-id="${id}"]`);
        if (el) el.remove();
    }
}

function openGoalModal() {
    document.getElementById('goal-modal-title').textContent = 'Nouvel objectif';
    document.getElementById('goal-id').value = '';
    document.getElementById('goal-name').value = '';
    document.getElementById('goal-target').value = '';
    document.getElementById('goal-current').value = '0';
    document.getElementById('goal-deadline').value = '';
    document.getElementById('goal-color').value = '#7C5CFF';
    openModal('goal-modal');
}

function openEditGoalModal(goal) {
    document.getElementById('goal-modal-title').textContent = 'Modifier l\'objectif';
    document.getElementById('goal-id').value = goal.id;
    document.getElementById('goal-name').value = goal.name;
    document.getElementById('goal-target').value = goal.target_amount;
    document.getElementById('goal-current').value = goal.current_amount;
    document.getElementById('goal-deadline').value = goal.deadline || '';
    document.getElementById('goal-color').value = goal.color;
    openModal('goal-modal');
}

async function saveGoal() {
    const name = document.getElementById('goal-name').value.trim();
    const target = parseFloat(document.getElementById('goal-target').value);
    if (!name || !target) { Dialog.toast('Nom et montant cible requis.', 'error'); return; }

    const data = {
        name, target_amount: target,
        current_amount: parseFloat(document.getElementById('goal-current').value) || 0,
        deadline: document.getElementById('goal-deadline').value || null,
        color: document.getElementById('goal-color').value,
    };

    const id = document.getElementById('goal-id').value;
    const url = id ? `${BASE_URL}/api/budget/goal/${id}` : `${BASE_URL}/api/budget/goal`;
    const result = await apiFetch(url, { method: 'POST', body: JSON.stringify(data) });
    if (result.success) { closeModal('goal-modal'); location.reload(); }
}

async function deleteGoal(id) {
    if (!await Dialog.confirm('Supprimer cet objectif ?')) return;
    const result = await apiFetch(`${BASE_URL}/api/budget/goal/${id}/delete`, { method: 'POST' });
    if (result.success) location.reload();
}

function openCategoryModal() {
    openModal('category-modal');
}

async function createCategory() {
    const name = document.getElementById('new-cat-name').value.trim();
    if (!name) return;
    const data = {
        name,
        icon: document.getElementById('new-cat-icon').value || '💰',
        color: document.getElementById('new-cat-color').value,
        budget_type: document.getElementById('new-cat-type').value,
    };
    const result = await apiFetch(`${BASE_URL}/api/budget/category`, { method: 'POST', body: JSON.stringify(data) });
    // Rechargement plutôt que patch DOM : la ligne doit afficher le sélecteur de type (voir
    // updateCategoryType()), plus simple à refaire rendre côté serveur qu'à reconstruire en JS.
    if (result.success) location.reload();
}

async function updateCategoryType(id, budgetType) {
    const result = await apiFetch(`${BASE_URL}/api/budget/category/${id}/type`, { method: 'POST', body: JSON.stringify({ budget_type: budgetType }) });
    // La carte "Règle 50/30/20" est calculée côté serveur au chargement de la page — un simple
    // toast ne suffirait pas à la mettre à jour, d'où le rechargement.
    if (result.success) location.reload();
}

async function deleteCategory(id) {
    if (!await Dialog.confirm('Supprimer cette catégorie ?')) return;
    const result = await apiFetch(`${BASE_URL}/api/budget/category/${id}/delete`, { method: 'POST' });
    if (result.success) {
        const el = document.querySelector(`.cat-manage-item[data-id="${id}"]`);
        if (el) el.remove();
    }
}

// ──────────────────────────────────────────────────────────────
// Recurring items
// ──────────────────────────────────────────────────────────────

function toggleRecurringFrequency() {
    const yearly = document.getElementById('rec-frequency').value === 'yearly';
    document.getElementById('rec-month-group').style.display = yearly ? '' : 'none';
    document.getElementById('rec-day-label-suffix').textContent = yearly ? 'du mois de renouvellement' : 'du mois';
}

function openRecurringModal() {
    document.getElementById('recurring-modal-title').textContent = 'Nouvelle opération récurrente';
    document.getElementById('rec-id').value = '';
    document.getElementById('rec-type-expense').checked = true;
    document.getElementById('rec-title').value = '';
    document.getElementById('rec-provider').value = '';
    document.getElementById('rec-amount').value = '';
    document.getElementById('rec-frequency').value = 'monthly';
    document.getElementById('rec-day').value = '1';
    document.getElementById('rec-month').value = String(new Date().getMonth() + 1);
    document.getElementById('rec-category').value = '';
    document.getElementById('rec-account').value = CURRENT_ACCOUNT_ID || '';
    document.getElementById('rec-end-date').value = '';
    document.getElementById('rec-alert').value = '3';
    document.getElementById('rec-notes').value = '';
    // Reset user to current user (first option)
    const sel = document.getElementById('rec-user');
    if (sel && sel.options.length) sel.selectedIndex = 0;
    toggleRecurringFrequency();
    openModal('recurring-modal');
}

function openEditRecurringModal(item) {
    document.getElementById('recurring-modal-title').textContent = 'Modifier l\'opération';
    document.getElementById('rec-id').value = item.id;
    document.querySelector(`input[name="rec-type-r"][value="${item.type}"]`).checked = true;
    document.getElementById('rec-title').value = item.title;
    document.getElementById('rec-provider').value = item.provider || '';
    document.getElementById('rec-amount').value = item.amount;
    document.getElementById('rec-frequency').value = item.frequency || 'monthly';
    document.getElementById('rec-day').value = item.day_of_month;
    document.getElementById('rec-month').value = String(item.renewal_month || (new Date().getMonth() + 1));
    document.getElementById('rec-category').value = item.category_id || '';
    document.getElementById('rec-account').value = item.account_id || '';
    document.getElementById('rec-end-date').value = item.end_date || '';
    document.getElementById('rec-alert').value = item.alert_days_before;
    document.getElementById('rec-notes').value = item.notes || '';
    const sel = document.getElementById('rec-user');
    if (sel) sel.value = item.user_id;
    toggleRecurringFrequency();
    openModal('recurring-modal');
}

async function saveRecurring() {
    const title = document.getElementById('rec-title').value.trim();
    const amount = parseFloat(document.getElementById('rec-amount').value);
    const day = parseInt(document.getElementById('rec-day').value, 10);
    if (!title || !amount || !day) { Dialog.toast('Titre, montant et jour requis.', 'error'); return; }

    const data = {
        title, amount,
        provider: document.getElementById('rec-provider').value.trim(),
        type: document.querySelector('input[name="rec-type-r"]:checked').value,
        frequency: document.getElementById('rec-frequency').value,
        day_of_month: day,
        renewal_month: parseInt(document.getElementById('rec-month').value, 10),
        category_id: document.getElementById('rec-category').value || null,
        account_id: document.getElementById('rec-account').value || null,
        end_date: document.getElementById('rec-end-date').value || null,
        user_id: document.getElementById('rec-user').value,
        alert_days_before: parseInt(document.getElementById('rec-alert').value, 10),
        notes: document.getElementById('rec-notes').value,
    };

    const id = document.getElementById('rec-id').value;
    const url = id ? `${BASE_URL}/api/budget/recurring/${id}` : `${BASE_URL}/api/budget/recurring`;
    const result = await apiFetch(url, { method: 'POST', body: JSON.stringify(data) });
    if (result.success) { closeModal('recurring-modal'); location.reload(); }
}

async function deleteRecurring(id) {
    if (!await Dialog.confirm('Supprimer cette opération récurrente ?')) return;
    const result = await apiFetch(`${BASE_URL}/api/budget/recurring/${id}/delete`, { method: 'POST' });
    if (result.success) location.reload();
}

// ──────────────────────────────────────────────────────────────
// Chart.js — fixed vs variable by category
// ──────────────────────────────────────────────────────────────

let _budgetChart = null;
let _chartData   = null;
let _chartType   = 'expense';

async function loadBudgetChart() {
    const acct = CURRENT_ACCOUNT_ID ? `&account_id=${CURRENT_ACCOUNT_ID}` : '';
    try {
        _chartData = await apiFetch(`${BASE_URL}/api/budget/chart?month=${CURRENT_MONTH}${acct}`);
    } catch(e) { return; }
    renderBudgetChart();
}

function setChartType(type) {
    _chartType = type;
    document.getElementById('chart-btn-expense').classList.toggle('btn-primary', type === 'expense');
    document.getElementById('chart-btn-expense').classList.toggle('btn-secondary', type !== 'expense');
    document.getElementById('chart-btn-income').classList.toggle('btn-primary', type === 'income');
    document.getElementById('chart-btn-income').classList.toggle('btn-secondary', type !== 'income');
    renderBudgetChart();
}

function renderBudgetChart() {
    if (!_chartData) return;
    const canvas = document.getElementById('budget-chart');
    // Chart.js est hébergé localement (public/js/vendor/chart.umd.min.js) : s'il manque malgré
    // tout, on n'affiche pas le graphique plutôt que de planter la page avec une erreur
    // "Chart is not defined" non interceptée.
    if (!canvas || typeof Chart === 'undefined') return;

    const rows = (_chartData[_chartType] || []);
    const labels   = rows.map(r => r.category || 'Sans catégorie');
    const fixed    = rows.map(r => parseFloat(r.fixed)    || 0);
    const variable = rows.map(r => parseFloat(r.variable) || 0);

    if (_budgetChart) { _budgetChart.destroy(); _budgetChart = null; }

    if (!rows.length) {
        const ctx = canvas.getContext('2d');
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        return;
    }

    const _rootStyle = getComputedStyle(document.documentElement);
    const _fixedColor = _rootStyle.getPropertyValue('--primary').trim() || '#7C5CFF';
    const _variableColor = _rootStyle.getPropertyValue('--warning').trim() || '#FFB84D';

    _budgetChart = new Chart(canvas, {
        type: 'bar',
        data: {
            labels,
            datasets: [
                { label: 'Fixes (récurrents)', data: fixed,    backgroundColor: _fixedColor, stack: 'a' },
                { label: 'Variables',           data: variable, backgroundColor: _variableColor, stack: 'a' },
            ],
        },
        options: {
            responsive: true,
            plugins: { legend: { display: false } },
            scales: {
                x: { stacked: true },
                y: {
                    stacked: true,
                    ticks: { callback: v => v + ' €' },
                },
            },
        },
    });
}

// ──────────────────────────────────────────────────────────────
// Chart.js — évolution mensuelle (12 derniers mois)
// ──────────────────────────────────────────────────────────────

let _trendChart = null;

async function loadBudgetTrend() {
    const acct = CURRENT_ACCOUNT_ID ? `&account_id=${CURRENT_ACCOUNT_ID}` : '';
    let data;
    try {
        data = await apiFetch(`${BASE_URL}/api/budget/trend?months=12${acct}`);
    } catch (e) { return; }
    const canvas = document.getElementById('budget-trend-chart');
    if (!canvas || !data.trend || typeof Chart === 'undefined') return;

    const rows = data.trend;
    const labels = rows.map(r => r.month);
    const income = rows.map(r => r.income);
    const expenses = rows.map(r => r.expenses);
    const balance = rows.map(r => r.balance);

    const _rootStyle = getComputedStyle(document.documentElement);
    const _incomeColor = _rootStyle.getPropertyValue('--success').trim() || '#2ECC71';
    const _expenseColor = _rootStyle.getPropertyValue('--danger').trim() || '#E74C3C';
    const _balanceColor = _rootStyle.getPropertyValue('--primary').trim() || '#7C5CFF';

    if (_trendChart) { _trendChart.destroy(); _trendChart = null; }

    _trendChart = new Chart(canvas, {
        type: 'line',
        data: {
            labels,
            datasets: [
                { label: 'Revenus', data: income, borderColor: _incomeColor, backgroundColor: 'transparent', tension: .3 },
                { label: 'Dépenses', data: expenses, borderColor: _expenseColor, backgroundColor: 'transparent', tension: .3 },
                { label: 'Solde', data: balance, borderColor: _balanceColor, backgroundColor: 'transparent', borderDash: [5,5], tension: .3 },
            ],
        },
        options: {
            responsive: true,
            plugins: { legend: { display: true } },
            scales: { y: { ticks: { callback: v => v + ' €' } } },
        },
    });
}

// ──────────────────────────────────────────────────────────────
// Comptes
// ──────────────────────────────────────────────────────────────

function openAccountsModal() {
    resetAccountForm();
    openModal('accounts-modal');
}

function resetAccountForm() {
    document.getElementById('account-form-title').textContent = 'Nouveau compte';
    document.getElementById('account-id').value = '';
    document.getElementById('account-name').value = '';
    document.getElementById('account-icon').value = '';
    document.getElementById('account-color').value = '#4A90D9';
    document.querySelectorAll('.account-owner-cb').forEach(cb => cb.checked = false);
    document.getElementById('account-closed').checked = false;
    document.getElementById('account-closed-wrap').style.display = 'none';
    document.getElementById('account-cancel-edit').style.display = 'none';
}

function openEditAccountModal(account) {
    document.getElementById('account-form-title').textContent = 'Modifier le compte';
    document.getElementById('account-id').value = account.id;
    document.getElementById('account-name').value = account.name;
    document.getElementById('account-icon').value = account.icon;
    document.getElementById('account-color').value = account.color;
    const ownerIds = (account.owners || []).map(o => String(o.id));
    document.querySelectorAll('.account-owner-cb').forEach(cb => cb.checked = ownerIds.includes(cb.value));
    document.getElementById('account-closed').checked = !!account.is_closed;
    document.getElementById('account-closed-wrap').style.display = '';
    document.getElementById('account-cancel-edit').style.display = '';
}

async function saveAccount() {
    const name = document.getElementById('account-name').value.trim();
    if (!name) { Dialog.toast('Nom requis.', 'error'); return; }
    const data = {
        name,
        icon: document.getElementById('account-icon').value.trim(),
        color: document.getElementById('account-color').value,
        owner_ids: Array.from(document.querySelectorAll('.account-owner-cb:checked')).map(cb => parseInt(cb.value, 10)),
        is_closed: document.getElementById('account-closed').checked,
    };
    const id = document.getElementById('account-id').value;
    const url = id ? `${BASE_URL}/api/budget/account/${id}` : `${BASE_URL}/api/budget/account`;
    const result = await apiFetch(url, { method: 'POST', body: JSON.stringify(data) });
    if (result.success) { location.reload(); } else { Dialog.toast(result.error || 'Erreur.', 'error'); }
}

async function deleteAccount(id) {
    if (!await Dialog.confirm('Supprimer ce compte ? Les transactions déjà enregistrées sont conservées, juste détachées du compte.')) return;
    const result = await apiFetch(`${BASE_URL}/api/budget/account/${id}/delete`, { method: 'POST' });
    if (result.success) location.reload();
}

// Init chart on page load
document.addEventListener('DOMContentLoaded', () => {
    setChartType('expense');
    loadBudgetChart();
    loadBudgetTrend();
});
