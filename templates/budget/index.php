<?php
$pageTitle = 'Budget familial';
$extraJs = ['wizard.js', 'budget.js'];
ob_start();

use App\Core\Ui;
?>
<div class="budget-container">
    <!-- Month nav -->
    <div class="budget-nav">
        <?php
        $prevMonth = date('Y-m', strtotime($month . '-01 -1 month'));
        $nextMonth = date('Y-m', strtotime($month . '-01 +1 month'));
        $accountQs = $accountId ? '&account_id=' . $accountId : '';
        ?>
        <a href="?month=<?= $prevMonth . $accountQs ?>" class="btn btn-secondary btn-sm">‹</a>
        <h3><?= \App\Core\DateHelper::monthYearUc($month . '-01') ?></h3>
        <a href="?month=<?= $nextMonth . $accountQs ?>" class="btn btn-secondary btn-sm">›</a>

        <select id="budget-account-filter" data-on-change="budgetSelectAccount(this)" data-month="<?= $month ?>" class="u-ml-auto">
            <option value="">Tous les comptes</option>
            <?php foreach ($accounts as $a): ?>
                <option value="<?= $a['id'] ?>" <?= ((int)($accountId ?? 0) === (int)$a['id']) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($a['icon']) ?> <?= htmlspecialchars($a['name']) ?><?= $a['is_closed'] ? ' (clôturé)' : '' ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-secondary btn-sm" data-on-click="openAccountsModal()">🏦 Comptes</button>
        <a class="btn btn-secondary btn-sm" href="<?= BASE_URL ?>/budget/report.pdf?month=<?= $month . $accountQs ?>" target="_blank">🖨️ Rapport</a>
    </div>

    <!-- Summary cards -->
    <?php
    // Revenus = cumul du prévu (récurrent) et du réellement encaissé ce mois-ci (une transaction
    // ponctuelle en plus d'un salaire récurrent, par exemple). Budget mensuel = ce qu'il reste une
    // fois les charges fixes couvertes par ces revenus, avant même de compter les dépenses
    // variables réellement engagées. Budget restant = ce même budget mensuel, après déduction des
    // dépenses variables déjà engagées ce mois-ci — l'indicateur "il me reste X€ à dépenser".
    $incomeTotal = $summary['income'] + $recurringSummary['income'];
    $expensesFixed = $recurringSummary['expenses'];
    $expensesVariable = $summary['expenses'];
    $budgetMensuel = $incomeTotal - $expensesFixed;
    $budgetRestant = $budgetMensuel - $expensesVariable;
    $expensesCumul = $expensesFixed + $expensesVariable;
    ?>
    <div class="budget-summary">
        <div class="summary-card summary-income">
            <span class="summary-label">Revenus</span>
            <span class="summary-amount">+<?= number_format($incomeTotal, 2, ',', ' ') ?> €</span>
        </div>
        <div class="summary-card card-accent">
            <span class="summary-label">Dépenses fixes</span>
            <span class="summary-amount">-<?= number_format($expensesFixed, 2, ',', ' ') ?> €</span>
        </div>
        <div class="summary-card <?= $budgetMensuel >= 0 ? 'summary-positive' : 'summary-negative' ?>">
            <span class="summary-label">Budget mensuel</span>
            <span class="summary-amount"><?= ($budgetMensuel >= 0 ? '+' : '') . number_format($budgetMensuel, 2, ',', ' ') ?> €</span>
        </div>
        <div class="summary-card summary-expenses">
            <span class="summary-label">Dépenses variables</span>
            <span class="summary-amount">-<?= number_format($expensesVariable, 2, ',', ' ') ?> €</span>
        </div>
        <div class="summary-card <?= $budgetRestant >= 0 ? 'summary-positive' : 'summary-negative' ?>">
            <span class="summary-label">Budget restant</span>
            <span class="summary-amount"><?= ($budgetRestant >= 0 ? '+' : '') . number_format($budgetRestant, 2, ',', ' ') ?> €</span>
        </div>
        <div class="summary-card summary-expenses">
            <span class="summary-label">Cumul dépenses (fixes + variables)</span>
            <span class="summary-amount">-<?= number_format($expensesCumul, 2, ',', ' ') ?> €</span>
        </div>
    </div>

    <!-- Règle 50/30/20 -->
    <div class="card u-mb-lg">
        <div class="card-header">
            <h3>⚖️ Règle 50/30/20</h3>
            <small class="u-muted">Besoins / Envies / Épargne, par rapport aux revenus</small>
        </div>
        <?php
        $ruleTargets = ['needs' => 50, 'wants' => 30, 'savings' => 20];
        $ruleLabels  = ['needs' => '🏠 Besoins', 'wants' => '🎈 Envies', 'savings' => '💰 Épargne'];
        ?>
        <?php foreach ($ruleTargets as $key => $target): ?>
            <?php
            $actual = $incomeTotal > 0 ? ($budgetRule[$key] / $incomeTotal * 100) : 0;
            $over = $actual > $target + 2;
            ?>
            <div class="cat-bar">
                <div class="cat-label">
                    <span><?= $ruleLabels[$key] ?> <small class="u-muted">(cible <?= $target ?>%)</small></span>
                    <span class="<?= $over ? 'amount-expense' : 'amount-income' ?>">
                        <?= number_format($budgetRule[$key], 2, ',', ' ') ?> € — <?= number_format($actual, 1, ',', ' ') ?>%
                    </span>
                </div>
                <div class="progress-bar">
                    <div class="progress-fill" style="width:<?= max(2, min(100, $actual)) ?>%;background:<?= $over ? 'var(--danger)' : 'var(--success)' ?>"></div>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if ($incomeTotal <= 0): ?>
            <p class="empty-state">Renseignez des revenus (réels ou récurrents) pour calculer la règle.</p>
        <?php endif; ?>
    </div>

    <!-- Échéances à venir -->
    <div class="card u-mb-lg" id="budget-upcoming">
        <div class="card-header">
            <h3>📅 Échéances des <?= (int)$upcoming['days'] ?> prochains jours</h3>
        </div>
        <?php if (empty($upcoming['items'])): ?>
            <p class="empty-state">Aucune échéance à venir. Les prélèvements et virements récurrents apparaîtront ici avant leur date.</p>
        <?php else: ?>
            <ul class="upcoming-list">
                <?php foreach ($upcoming['items'] as $u): ?>
                    <li class="upcoming-item">
                        <span class="upcoming-date"><?= htmlspecialchars(\App\Core\DateHelper::format($u['due_date'], 'j F')) ?>
                            <small class="u-muted"><?= $u['days_left'] === 0 ? "aujourd'hui" : ($u['days_left'] === 1 ? 'demain' : 'dans ' . (int)$u['days_left'] . ' j') ?></small></span>
                        <span class="upcoming-title"><?= htmlspecialchars($u['title']) ?></span>
                        <span class="<?= $u['type'] === 'income' ? 'amount-income' : 'amount-expense' ?>"><?= $u['type'] === 'income' ? '+' : '-' ?><?= number_format((float)$u['amount'], 2, ',', ' ') ?> €</span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p class="u-muted u-text-xs">À payer : <strong class="amount-expense"><?= number_format($upcoming['expense'], 2, ',', ' ') ?> €</strong>
                · À recevoir : <strong class="amount-income"><?= number_format($upcoming['income'], 2, ',', ' ') ?> €</strong>.
                Les montants sont ceux saisis ; un élément annuel compte pour son montant complet le jour où il tombe.</p>
        <?php endif; ?>
    </div>

    <!-- Recurring section -->
    <div class="card u-mb-lg">
        <div class="card-header">
            <h3>🔁 Dépenses fixes &amp; revenus récurrents</h3>
            <button class="btn btn-primary btn-sm" data-on-click="openRecurringModal()">+ Ajouter</button>
        </div>
        <?php if (empty($recurring)): ?>
            <p class="empty-state">Aucun élément récurrent. Ajoutez vos loyers, salaires, abonnements…</p>
        <?php else: ?>
        <div class="recurring-table-wrap">
            <table class="recurring-table">
                <thead>
                    <tr>
                        <th>Type</th>
                        <th>Titre</th>
                        <th>Montant</th>
                        <th>Catégorie</th>
                        <th>Membre</th>
                        <th>Jour</th>
                        <th>Échéance</th>
                        <th>Alerte</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recurring as $r): ?>
                    <?php $expired = !empty($r['end_date']) && $r['end_date'] < date('Y-m-d'); ?>
                    <tr class="<?= ($r['is_active'] && !$expired) ? '' : 'recurring-inactive' ?>">
                        <td>
                            <span class="badge <?= $r['type'] === 'income' ? 'badge-income' : 'badge-expense' ?>">
                                <?= $r['type'] === 'income' ? '💵 Virement' : '💸 Prélèvement' ?>
                            </span>
                        </td>
                        <td><strong><?= htmlspecialchars($r['title']) ?></strong>
                            <?php if (!empty($r['provider'])): ?>
                                <br><small class="u-muted"><?= htmlspecialchars($r['provider']) ?></small>
                            <?php endif; ?>
                            <?php if ($r['notes']): ?>
                                <br><small class="u-muted"><?= htmlspecialchars(mb_substr($r['notes'],0,40)) ?></small>
                            <?php endif; ?>
                        </td>
                        <td class="<?= $r['type'] === 'income' ? 'amount-income' : 'amount-expense' ?>">
                            <?= $r['type'] === 'income' ? '+' : '-' ?><?= number_format($r['amount'], 2, ',', ' ') ?> €
                        </td>
                        <td>
                            <?= $r['category_icon'] ? htmlspecialchars($r['category_icon']) . ' ' : '' ?><?= htmlspecialchars($r['category_name'] ?? '—') ?>
                            <?php if ($r['account_name']): ?><br><small class="u-muted"><?= htmlspecialchars($r['account_icon']) ?> <?= htmlspecialchars($r['account_name']) ?></small><?php endif; ?>
                        </td>
                        <td>
                            <div class="u-row-sm">
                                <?= \App\Core\Avatar::html($r['user_avatar'] ?? null, $r['user_color'], $r['user_name'], 'user-avatar user-avatar-xs') ?>
                                <?= htmlspecialchars($r['user_name']) ?>
                            </div>
                        </td>
                        <td>
                            <?php if (($r['frequency'] ?? 'monthly') === 'yearly'): ?>
                                <span class="badge u-text-xs">annuel</span>
                                le <strong><?= \App\Core\DateHelper::format(sprintf('2000-%02d-%02d', $r['renewal_month'] ?: 1, min((int)$r['day_of_month'], 28)), 'j F') ?></strong>
                            <?php else: ?>
                                le <strong><?= $r['day_of_month'] ?></strong>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($r['end_date'])): ?>
                                <span class="<?= $expired ? 'amount-expense' : '' ?>">
                                    <?= $expired ? 'Terminé le' : 'Jusqu\'au' ?> <?= (new \DateTime($r['end_date']))->format('d/m/Y') ?>
                                </span>
                            <?php else: ?>—<?php endif; ?>
                        </td>
                        <td><?= $r['alert_days_before'] > 0 ? $r['alert_days_before'] . 'j avant' : '—' ?></td>
                        <td>
                            <button class="btn-icon-sm" data-on-click="openEditRecurringModal(<?= htmlspecialchars(json_encode($r)) ?>)" title="Modifier">✏️</button>
                            <button class="btn-icon-sm" data-on-click="deleteRecurring(<?= $r['id'] ?>)" title="Supprimer">🗑</button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <?php if (!$accountId && $accounts): ?>
    <!-- Comparatif par compte -->
    <div class="card u-mb-lg">
        <div class="card-header">
            <h3>🏦 Par compte</h3>
        </div>
        <div class="recurring-table-wrap">
            <table class="recurring-table">
                <thead>
                    <tr>
                        <th>Compte</th>
                        <th>Propriétaires</th>
                        <th>Solde du mois</th>
                        <th>Solde cumulé</th>
                        <th>Charges fixes / mois</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($accountsOverview as $a): ?>
                    <tr>
                        <td><a href="?month=<?= $month ?>&account_id=<?= $a['id'] ?>"><?= htmlspecialchars($a['icon']) ?> <?= htmlspecialchars($a['name']) ?></a></td>
                        <td><?= htmlspecialchars(implode(', ', array_map(fn($o) => $o['name'], $a['owners']))) ?: '—' ?></td>
                        <td class="<?= ($a['month_income'] - $a['month_expenses']) >= 0 ? 'amount-income' : 'amount-expense' ?>">
                            <?= number_format($a['month_income'] - $a['month_expenses'], 2, ',', ' ') ?> €
                        </td>
                        <td class="<?= $a['cumulative_balance'] >= 0 ? 'amount-income' : 'amount-expense' ?>">
                            <?= number_format($a['cumulative_balance'], 2, ',', ' ') ?> €
                        </td>
                        <td>
                            <span class="u-success">+<?= number_format($a['recurring_monthly_income'], 2, ',', ' ') ?> €</span>
                            &nbsp;/&nbsp;
                            <span class="u-danger">-<?= number_format($a['recurring_monthly_expenses'], 2, ',', ' ') ?> €</span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- Évolution mensuelle -->
    <div class="card u-mb-lg">
        <div class="card-header">
            <h3>📈 Évolution (12 derniers mois)<?= $accountId ? ' — ce compte' : '' ?></h3>
        </div>
        <div class="chart-box">
            <canvas id="budget-trend-chart"></canvas>
        </div>
    </div>

    <div class="budget-main-grid">
        <!-- Transactions -->
        <div class="card">
            <div class="card-header">
                <h3>Transactions du mois</h3>
                <button class="btn btn-primary btn-sm" data-quick-add data-on-click="openTransactionModal()">+ Ajouter</button>
            </div>
            <div class="transactions-list" id="transactions-list">
                <?php foreach ($transactions as $tx): ?>
                    <div class="transaction-item" data-id="<?= $tx['id'] ?>">
                        <div class="tx-icon"><?= htmlspecialchars($tx['category_icon'] ?? '💰') ?></div>
                        <div class="tx-body">
                            <strong><?= htmlspecialchars($tx['title']) ?></strong>
                            <small><?= htmlspecialchars($tx['category_name'] ?? 'Sans catégorie') ?> · <?= date('d/m', strtotime($tx['date'])) ?> · <?= htmlspecialchars($tx['user_name']) ?><?= $tx['account_name'] ? ' · ' . htmlspecialchars($tx['account_icon']) . ' ' . htmlspecialchars($tx['account_name']) : '' ?></small>
                        </div>
                        <span class="tx-amount <?= $tx['type'] === 'income' ? 'amount-income' : 'amount-expense' ?>">
                            <?= $tx['type'] === 'income' ? '+' : '-' ?><?= number_format($tx['amount'], 2, ',', ' ') ?> €
                        </span>
                        <button class="btn-icon-sm" data-on-click="deleteTransaction(<?= $tx['id'] ?>)">🗑</button>
                    </div>
                <?php endforeach; ?>
                <?php if (empty($transactions)): ?>
                    <p class="empty-state">Aucune transaction ce mois-ci.</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Right column -->
        <div>
            <!-- Goals -->
            <div class="card">
                <div class="card-header">
                    <h3>Objectifs d'épargne</h3>
                    <button class="btn btn-sm btn-secondary" data-on-click="openGoalModal()">+</button>
                </div>
                <?php foreach ($goals as $goal): ?>
                    <?php $pct = $goal['target_amount'] > 0 ? min(100, round($goal['current_amount'] / $goal['target_amount'] * 100)) : 0; ?>
                    <div class="goal-item" data-id="<?= $goal['id'] ?>">
                        <div class="goal-header">
                            <strong><?= htmlspecialchars($goal['name']) ?></strong>
                            <span><?= number_format($goal['current_amount'], 0, ',', ' ') ?> / <?= number_format($goal['target_amount'], 0, ',', ' ') ?> €</span>
                        </div>
                        <div class="progress-bar">
                            <div class="progress-fill" style="width:<?= $pct ?>%;background:<?= htmlspecialchars($goal['color']) ?>"></div>
                        </div>
                        <div class="goal-footer">
                            <small><?= $pct ?>%</small>
                            <?php if ($goal['deadline']): ?>
                                <small>Échéance: <?= \App\Core\DateHelper::long($goal['deadline']) ?></small>
                            <?php endif; ?>
                            <button class="btn-icon-sm" data-on-click="openEditGoalModal(<?= htmlspecialchars(json_encode($goal)) ?>)">✏️</button>
                            <button class="btn-icon-sm" data-on-click="deleteGoal(<?= $goal['id'] ?>)">🗑</button>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if (empty($goals)): ?>
                    <p class="empty-state">Aucun objectif.</p>
                <?php endif; ?>
            </div>

            <!-- Chart: fixed vs variable by category -->
            <div class="card u-mt-lg">
                <div class="card-header">
                    <h3>📊 Graphique par catégorie</h3>
                    <div class="u-row-gap">
                        <button class="btn btn-sm btn-secondary" id="chart-btn-expense" data-on-click="setChartType('expense')">Dépenses</button>
                        <button class="btn btn-sm btn-secondary" id="chart-btn-income"  data-on-click="setChartType('income')">Revenus</button>
                    </div>
                </div>
                <div class="chart-box">
                    <canvas id="budget-chart"></canvas>
                </div>
                <div class="chart-legend">
                    <span><span class="legend-swatch legend-swatch-primary"></span>Fixes (récurrents)</span>
                    <span><span class="legend-swatch legend-swatch-warning"></span>Variables (transactions)</span>
                </div>
            </div>

            <!-- Category breakdown (text) -->
            <div class="card u-mt-lg">
                <div class="card-header">
                    <h3>Par catégorie</h3>
                    <button class="btn btn-sm btn-secondary" data-on-click="openCategoryModal()">⚙️</button>
                </div>
                <?php foreach ($breakdown as $cat): ?>
                    <div class="cat-bar">
                        <div class="cat-label">
                            <span><?= htmlspecialchars($cat['icon'] ?? '💰') ?></span>
                            <span><?= htmlspecialchars($cat['name'] ?? 'Sans catégorie') ?></span>
                            <span class="<?= $cat['type'] === 'income' ? 'amount-income' : 'amount-expense' ?>"><?= number_format($cat['total'], 2, ',', ' ') ?> €</span>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if (empty($breakdown)): ?><p class="empty-state">Aucune donnée.</p><?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Transaction Modal -->
<?php Ui::wizardStart('transaction-modal', 'Nouvelle transaction', 'saveTransaction()', ['icon' => '💰']); ?>
<?php Ui::wizardStep('Dépense ou recette ?', 'Choisissez le type, puis le titre et le montant.', 'Mouvement'); ?>
<label class="radio-option"><input type="radio" name="tx-type-r" id="tx-type-expense" value="expense" checked> 💸 Dépense</label>
<label class="radio-option"><input type="radio" name="tx-type-r" id="tx-type-income"  value="income">  💵 Revenu</label>
<div class="form-group"><label>Titre</label><input type="text" id="tx-title" placeholder="Courses, salaire…" data-on-blur="suggestTxCategory()" data-recap="Titre"></div>
<div class="form-group"><label>Montant (€)</label><input type="number" id="tx-amount" step="0.01" min="0" data-recap="Montant (€)"></div>
<?php Ui::wizardStep('Quand, et dans quelle catégorie ?', 'Date, catégorie et compte.', 'Classement'); ?>
<div class="form-group"><label>Date</label><input type="date" id="tx-date" value="<?= date('Y-m-d') ?>" data-recap="Date"></div>
<div class="form-group">
                    <label>Catégorie <small id="tx-category-hint" class="u-muted"></small></label>
                    <select id="tx-category" data-recap="Catégorie">
                        <option value="">Sans catégorie</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['icon']) ?> <?= htmlspecialchars($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
<div class="form-group">
                    <label for="tx-account">Compte</label>
                    <select id="tx-account" data-recap="Compte">
                        <option value="">Sans compte</option>
                        <?php foreach ($accounts as $a): ?>
                            <option value="<?= $a['id'] ?>"><?= htmlspecialchars($a['icon']) ?> <?= htmlspecialchars($a['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
<?php Ui::wizardStep('Une note ?', 'Optionnel.', 'Notes'); ?>
<div class="form-group"><label>Notes</label><textarea id="tx-notes" rows="2" data-recap="Notes"></textarea></div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<!-- Recurring Modal -->
<?php Ui::wizardStart('recurring-modal', 'Nouvelle opération récurrente', 'saveRecurring()', ['icon' => '🔁']); ?>
<input type="hidden" id="rec-id">
<?php Ui::wizardStep('Quelle opération récurrente ?', 'Un titre, le fournisseur et le montant.', 'Opération'); ?>
<label class="radio-option"><input type="radio" name="rec-type-r" id="rec-type-expense" value="expense" checked> 💸 Prélèvement</label>
<label class="radio-option"><input type="radio" name="rec-type-r" id="rec-type-income"  value="income">  💵 Virement</label>
<div class="form-group u-flex-2"><label>Titre</label><input type="text" id="rec-title" placeholder="Loyer, salaire, abonnement…" data-recap="Titre"></div>
<div class="form-group"><label>Fournisseur / service</label><input type="text" id="rec-provider" placeholder="Netflix, MAIF… (optionnel)" data-recap="Fournisseur / service"></div>
<div class="form-group"><label>Montant (€)</label><input type="number" id="rec-amount" step="0.01" min="0" data-recap="Montant (€)"></div>
<?php Ui::wizardStep('À quel rythme ?', 'Fréquence, jour du mois et mois de renouvellement.', 'Rythme'); ?>
<div class="form-group">
                    <label for="rec-frequency">Fréquence</label>
                    <select id="rec-frequency" data-on-change="toggleRecurringFrequency()" data-recap="Fréquence">
                        <option value="monthly">Mensuelle</option>
                        <option value="yearly">Annuelle</option>
                    </select>
                </div>
<div class="form-group">
                    <label>Jour <span id="rec-day-label-suffix">du mois</span></label>
                    <input type="number" id="rec-day" min="1" max="28" value="1" data-recap="Jour du mois">
                    <small class="u-muted">Entre 1 et 28</small>
                </div>
<div class="form-group" id="rec-month-group" style="display:none">
                    <label for="rec-month">Mois de renouvellement</label>
                    <select id="rec-month" data-recap="Mois de renouvellement">
                        <option value="1">Janvier</option><option value="2">Février</option><option value="3">Mars</option>
                        <option value="4">Avril</option><option value="5">Mai</option><option value="6">Juin</option>
                        <option value="7">Juillet</option><option value="8">Août</option><option value="9">Septembre</option>
                        <option value="10">Octobre</option><option value="11">Novembre</option><option value="12">Décembre</option>
                    </select>
                </div>
<?php Ui::wizardStep('Comment la classer ?', 'Catégorie, membre concerné et compte.', 'Classement'); ?>
<div class="form-group">
                    <label for="rec-category">Catégorie</label>
                    <select id="rec-category" data-recap="Catégorie">
                        <option value="">Sans catégorie</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['icon']) ?> <?= htmlspecialchars($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
<div class="form-group">
                    <label for="rec-user">Membre concerné</label>
                    <select id="rec-user" data-recap="Membre concerné">
                        <?php foreach ($members as $m): ?>
                            <option value="<?= $m['id'] ?>" <?= $m['id'] === $user['id'] ? 'selected' : '' ?>><?= htmlspecialchars($m['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
<div class="form-group">
                    <label for="rec-account">Compte</label>
                    <select id="rec-account" data-recap="Compte">
                        <option value="">Sans compte</option>
                        <?php foreach ($accounts as $a): ?>
                            <option value="<?= $a['id'] ?>"><?= htmlspecialchars($a['icon']) ?> <?= htmlspecialchars($a['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
<?php Ui::wizardStep('Échéance et alerte', 'Fin de prélèvement, alerte e-mail et notes.', 'Échéance'); ?>
<div class="form-group">
                    <label for="rec-end-date">Échéance (fin de prélèvement)</label>
                    <input type="date" id="rec-end-date" data-recap="Échéance (fin de prélèvement)">
                    <small class="form-hint">Optionnel — arrête automatiquement de compter dans les totaux après cette date.</small>
                </div>
<div class="form-group">
                <label for="rec-alert">Alerte email (jours avant)</label>
                <select id="rec-alert" data-recap="Alerte email (jours avant)">
                    <option value="0">Aucune alerte</option>
                    <option value="1">1 jour avant</option>
                    <option value="2">2 jours avant</option>
                    <option value="3" selected>3 jours avant</option>
                    <option value="5">5 jours avant</option>
                    <option value="7">7 jours avant</option>
                </select>
            </div>
<div class="form-group"><label>Notes</label><textarea id="rec-notes" rows="2" placeholder="Optionnel" data-recap="Notes"></textarea></div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<!-- Goal Modal -->
<?php Ui::wizardStart('goal-modal', 'Nouvel objectif', 'saveGoal()', ['icon' => '🎯']); ?>
<input type="hidden" id="goal-id">
<?php Ui::wizardStep('Quel objectif d\'épargne ?', 'Son nom et le montant visé.', 'Objectif'); ?>
<div class="form-group"><label>Nom</label><input type="text" id="goal-name" placeholder="Vacances, voiture…" data-recap="Nom"></div>
<div class="form-group"><label>Objectif (€)</label><input type="number" id="goal-target" step="0.01" placeholder="5000" data-recap="Objectif (€)"></div>
<?php Ui::wizardStep('Où en êtes-vous ?', 'Déjà épargné et échéance.', 'Progression'); ?>
<div class="form-group"><label>Épargné (€)</label><input type="number" id="goal-current" step="0.01" placeholder="0" data-recap="Épargné (€)"></div>
<div class="form-group"><label>Échéance</label><input type="date" id="goal-deadline" data-recap="Échéance"></div>
<?php Ui::wizardStep('Une couleur ?', 'Pour le repérer.', 'Couleur'); ?>
<div class="form-group"><label>Couleur</label><input type="color" id="goal-color" value="#7C5CFF" data-recap="Couleur"></div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<!-- Category Modal -->
<?php \App\Core\Ui::modalStart('category-modal', 'Catégories', ['size' => 'sm']); ?>
            <div id="cat-list">
                <?php foreach ($categories as $cat): ?>
                    <div class="cat-manage-item" data-id="<?= $cat['id'] ?>">
                        <span><?= htmlspecialchars($cat['icon']) ?> <?= htmlspecialchars($cat['name']) ?></span>
                        <span class="u-row-sm">
                            <select data-on-change="updateCategoryType(<?= $cat['id'] ?>, this.value)" class="select-sm">
                                <?php foreach (\App\Models\Budget::BUDGET_TYPES as $slug => $label): ?>
                                    <option value="<?= $slug ?>" <?= ($cat['budget_type'] ?? 'needs') === $slug ? 'selected' : '' ?>><?= $label ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button data-on-click="deleteCategory(<?= $cat['id'] ?>)" class="btn-icon-sm">🗑</button>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
            <hr>
            <div class="form-row">
                <input type="text" id="new-cat-name" placeholder="Nouvelle catégorie">
                <input type="text" id="new-cat-icon" placeholder="💡" class="input-sm">
                <input type="color" id="new-cat-color" value="#7C5CFF" class="input-xs">
                <select id="new-cat-type">
                    <?php foreach (\App\Models\Budget::BUDGET_TYPES as $slug => $label): ?>
                        <option value="<?= $slug ?>"><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-primary btn-sm" data-on-click="createCategory()">Ajouter</button>
            </div>
            <small class="form-hint">Le type (Besoin/Envie/Épargne) alimente la carte "Règle 50/30/20" ci-dessus.</small>
<?php \App\Core\Ui::modalEnd(); ?>

<!-- Accounts Modal -->
<?php \App\Core\Ui::modalStart('accounts-modal', 'Comptes'); ?>
            <div id="account-list">
                <?php foreach ($accounts as $a): ?>
                    <div class="cat-manage-item" data-id="<?= $a['id'] ?>">
                        <span><?= htmlspecialchars($a['icon']) ?> <?= htmlspecialchars($a['name']) ?><?= $a['is_closed'] ? ' (clôturé)' : '' ?>
                            — <small class="u-muted"><?= htmlspecialchars(implode(', ', array_map(fn($o) => $o['name'], $a['owners']))) ?: 'aucun propriétaire' ?></small>
                        </span>
                        <span>
                            <button data-on-click='openEditAccountModal(<?= htmlspecialchars(json_encode($a)) ?>)' class="btn-icon-sm">✏️</button>
                            <button data-on-click="deleteAccount(<?= $a['id'] ?>)" class="btn-icon-sm">🗑</button>
                        </span>
                    </div>
                <?php endforeach; ?>
                <?php if (empty($accounts)): ?><p class="empty-state">Aucun compte. Un compte joint, c'est juste un compte avec plusieurs propriétaires cochés ci-dessous.</p><?php endif; ?>
            </div>
            <hr>
            <h4 id="account-form-title">Nouveau compte</h4>
            <input type="hidden" id="account-id">
            <div class="form-row">
                <div class="form-group u-flex-2"><label>Nom</label><input type="text" id="account-name" placeholder="Compte courant, Livret A, Compte joint…"></div>
                <div class="form-group"><label>Icône</label><input type="text" id="account-icon" placeholder="🏦" class="input-sm"></div>
                <div class="form-group"><label>Couleur</label><input type="color" id="account-color" value="#4A90D9"></div>
            </div>
            <div class="form-group">
                <label>Propriétaire(s)</label>
                <div id="account-owners">
                    <?php foreach ($members as $m): ?>
                        <label class="radio-option"><input type="checkbox" class="account-owner-cb" value="<?= $m['id'] ?>"> <?= htmlspecialchars($m['name']) ?></label>
                    <?php endforeach; ?>
                </div>
                <small class="form-hint">Plusieurs membres cochés = compte joint.</small>
            </div>
            <label class="radio-option" id="account-closed-wrap" style="display:none">
                <input type="checkbox" id="account-closed"> Compte clôturé (gardé pour l'historique, masqué des sélecteurs actifs)
            </label>
            <div class="u-row-start">
                <button class="btn btn-secondary btn-sm" id="account-cancel-edit" style="display:none" data-on-click="resetAccountForm()">Annuler la modification</button>
                <button class="btn btn-primary btn-sm" data-on-click="saveAccount()">Enregistrer</button>
            </div>
<?php \App\Core\Ui::modalEnd(); ?>

<script src="<?= BASE_URL ?>/public/js/vendor/chart.umd.min.js"></script>
<script nonce="<?= \App\Core\Csp::nonce() ?>">
const CURRENT_MONTH = <?= json_encode($month) ?>;
const CURRENT_ACCOUNT_ID = <?= json_encode($accountId) ?>;
const BUDGET_MEMBERS = <?= json_encode(array_map(fn($m) => ['id'=>$m['id'],'name'=>$m['name']], $members)) ?>;
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
