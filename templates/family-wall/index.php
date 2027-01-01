<?php
/* Standalone fullscreen page — does NOT use templates/layout.php */
$jours  = ['Dimanche','Lundi','Mardi','Mercredi','Jeudi','Vendredi','Samedi'];
$moisFr = ['','jan.','fév.','mar.','avr.','mai','juin','juil.','août','sep.','oct.','nov.','déc.'];
$moisLong = ['','Janvier','Février','Mars','Avril','Mai','Juin','Juillet','Août','Septembre','Octobre','Novembre','Décembre'];
$todayStr = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="fr"<?= \App\Core\SeasonTheme::htmlAttr() ?> data-theme="<?= $isDark ? 'dark' : 'light' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <title><?= htmlspecialchars($family['name'] ?? 'FamilyBoard') ?> — Écran mural</title>
    <link rel="stylesheet" href="<?= ASSETS_URL ?>/css/fonts.css?v=<?= APP_VERSION ?>">
    <link rel="stylesheet" href="<?= ASSETS_URL ?>/css/app.css?v=<?= APP_VERSION ?>">
    <link rel="stylesheet" href="<?= ASSETS_URL ?>/css/family-wall.css?v=<?= APP_VERSION ?>">
    <?= \App\Core\SeasonTheme::headTags() ?>
</head>
<body>
<div class="fw-wrap">

    <!-- ══ HEADER BANNER ═══════════════════════════════════════ -->
    <header class="fw-banner">
        <div class="fw-banner-family">
            🏠 <?= htmlspecialchars($family['name'] ?? 'Famille') ?>
        </div>

        <div class="fw-banner-center">
            <div class="fw-clock">
                <span id="fwH">--</span><span class="fw-clock-sep">:</span><span id="fwM">--</span>
            </div>
            <div class="fw-date" id="fwDate">Chargement…</div>
        </div>

        <div class="fw-banner-right">
            <?php if ($todayNameDay): ?>
            <div class="fw-nameday">🎉 Fête : <?= htmlspecialchars($todayNameDay) ?></div>
            <?php endif; ?>
            <div class="fw-weather" id="fwWeather">
                <span id="fwWIcon"></span>
                <span id="fwWTemp"></span>
                <span class="fw-weather-city" id="fwWCity"></span>
            </div>
            <a href="<?= BASE_URL ?>/" class="fw-exit">← Retour</a>
        </div>
    </header>

    <!-- ══ MINUTEURS ═══════════════════════════════════════════ -->
    <?php if (!empty($timers)): ?>
    <div class="fw-timers" id="fwTimers">
        <?php foreach ($timers as $t): ?>
        <div class="fw-timer<?= $t['run_id'] ? ' running' : '' ?>"
             id="fw-timer-<?= (int)$t['id'] ?>"
             data-timer-id="<?= (int)$t['id'] ?>"
             data-duration-min="<?= (int)$t['duration_minutes'] ?>"
             data-label="<?= htmlspecialchars($t['label']) ?>"
             <?php if ($t['run_id']): ?>
             data-run-id="<?= (int)$t['run_id'] ?>"
             data-ends-at="<?= htmlspecialchars($t['ends_at']) ?>"
             data-held="<?= $t['held_for_return'] ? '1' : '0' ?>"
             <?php endif; ?>>
            <span class="fw-timer-label"><?= htmlspecialchars($t['label']) ?></span>
            <span class="fw-timer-value"><?= $t['run_id'] ? '--:--' : (int)$t['duration_minutes'] . ' min' ?></span>
            <button type="button" class="fw-timer-btn fw-timer-start" data-on-click="wallStartTimer(<?= (int)$t['id'] ?>)" <?= $t['run_id'] ? 'style="display:none"' : '' ?>>▶</button>
            <button type="button" class="fw-timer-btn fw-timer-stop" data-on-click="wallStopTimer(<?= (int)$t['id'] ?>)" <?= $t['run_id'] ? '' : 'style="display:none"' ?>>⏹</button>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- ══ ALARME PLEIN ÉCRAN ══════════════════════════════════ -->
    <div id="fwAlarmOverlay" class="fw-alarm-overlay" style="display:none">
        <div class="fw-alarm-icon">⏰</div>
        <div class="fw-alarm-label" id="fwAlarmLabel"></div>
        <div class="fw-alarm-hint">Touchez l'écran pour arrêter</div>
    </div>

    <!-- ══ GRID ════════════════════════════════════════════════ -->
    <div class="fw-grid">

        <!-- ── CARTE 1 : AGENDA ── -->
        <div class="fw-card">
            <div class="fw-card-head">
                <span>📅</span>
                <span class="fw-card-title">Agenda — 7 jours</span>
            </div>
            <div class="fw-card-body">
                <?php $first = true; ?>
                <?php foreach ($byDate as $dateStr => $day): ?>
                <?php
                    $dt      = new DateTime($dateStr);
                    $isToday = ($dateStr === $todayStr);
                    $label   = $jours[(int)$dt->format('w')] . ' ' . (int)$dt->format('j') . ' ' . $moisFr[(int)$dt->format('n')];
                    $hasContent = !empty($day['events']) || !empty($day['custody']);
                ?>
                <?php if (!$first): ?><div class="fw-day-sep"></div><?php endif; ?>
                <?php $first = false; ?>
                <div class="fw-day">
                    <div class="fw-day-label <?= $isToday ? 'fw-today' : '' ?>">
                        <?= htmlspecialchars($label) ?>
                        <?php if ($isToday): ?><span class="fw-today-chip">Aujourd'hui</span><?php endif; ?>
                    </div>
                    <?php foreach ($day['events'] as $ev): ?>
                    <div class="fw-ev">
                        <div class="fw-ev-bar" style="background:<?= htmlspecialchars($ev['color'] ?? '#4A90D9') ?>"></div>
                        <?php if ($ev['is_all_day']): ?>
                        <span class="fw-ev-time" style="font-style:italic;font-size:.68rem">Journée</span>
                        <?php else: ?>
                        <span class="fw-ev-time"><?= substr($ev['start_datetime'], 11, 5) ?></span>
                        <?php endif; ?>
                        <span class="fw-ev-title"><?= htmlspecialchars($ev['title']) ?></span>
                    </div>
                    <?php endforeach; ?>
                    <?php foreach ($day['custody'] as $cu): ?>
                    <div class="fw-custody">
                        <div class="fw-custody-dot" style="background:<?= htmlspecialchars($cu['parent_color'] ?? '#888') ?>"></div>
                        <span class="fw-custody-lbl">
                            <?php if (!empty($cu['child_name'])): ?>
                                <?= htmlspecialchars($cu['child_name']) ?> : <strong><?= htmlspecialchars($cu['parent_name'] ?? '—') ?></strong>
                            <?php else: ?>
                                Garde <strong><?= htmlspecialchars($cu['parent_name'] ?? '—') ?></strong>
                            <?php endif; ?>
                        </span>
                    </div>
                    <?php endforeach; ?>
                    <?php if (!$hasContent): ?>
                    <div class="fw-day-empty">Rien de prévu</div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- ── CARTE 2 : TÂCHES & COURSES ── -->
        <div class="fw-card">
            <div class="fw-card-head">
                <span>✅</span>
                <span class="fw-card-title">Tâches & Courses</span>
            </div>
            <div class="fw-card-body">
                <?php if (!empty($taskLists)): ?>
                <?php if (!empty($shoppingLists)): ?><div class="fw-sub-title">Tâches</div><?php endif; ?>
                <?php foreach ($taskLists as $list): ?>
                <div class="fw-list">
                    <div class="fw-list-head">
                        <div class="fw-list-dot" style="background:<?= htmlspecialchars($list['color']) ?>"></div>
                        <?= htmlspecialchars($list['name']) ?>
                        <?php if (!empty($list['pending'])): ?>
                        <span class="fw-list-count"><?= count($list['pending']) ?> restante<?= count($list['pending']) > 1 ? 's' : '' ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if (empty($list['pending'])): ?>
                    <div class="fw-all-done">✓ Tout est fait !</div>
                    <?php else: ?>
                    <?php foreach ($list['pending'] as $task): ?>
                    <div class="fw-task" id="fwt-<?= $task['id'] ?>" data-on-click="wallToggle(<?= $task['id'] ?>, this)">
                        <div class="fw-task-cb"></div>
                        <span class="fw-task-lbl"><?= htmlspecialchars($task['title']) ?></span>
                        <?php if ($task['due_date'] && $task['due_date'] < $todayStr): ?>
                        <span class="fw-task-due" title="En retard">⏰</span>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>

                <?php if (!empty($shoppingLists)): ?>
                <?php if (!empty($taskLists)): ?><div class="fw-subsep"></div><?php endif; ?>
                <?php if (!empty($taskLists)): ?><div class="fw-sub-title">Courses</div><?php endif; ?>
                <?php if (empty($taskLists)): ?><?php /* no extra header needed */ ?><?php endif; ?>
                <?php foreach ($shoppingLists as $list): ?>
                <div class="fw-list">
                    <div class="fw-list-head">
                        <div class="fw-list-dot" style="background:<?= htmlspecialchars($list['color']) ?>"></div>
                        <?= htmlspecialchars($list['name']) ?>
                        <?php if (!empty($list['pending'])): ?>
                        <span class="fw-list-count"><?= count($list['pending']) ?> article<?= count($list['pending']) > 1 ? 's' : '' ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if (empty($list['pending'])): ?>
                    <div class="fw-all-done">✓ Liste vide</div>
                    <?php else: ?>
                    <?php foreach ($list['pending'] as $task): ?>
                    <div class="fw-task" id="fwt-<?= $task['id'] ?>" data-on-click="wallToggle(<?= $task['id'] ?>, this)">
                        <div class="fw-task-cb"></div>
                        <span class="fw-task-lbl"><?= htmlspecialchars($task['title']) ?></span>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>

                <?php if (empty($taskLists) && empty($shoppingLists)): ?>
                <div class="fw-empty-list">Aucune liste active.</div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ── CARTE 3 : BUDGET ── -->
        <div class="fw-card">
            <div class="fw-card-head">
                <span>💰</span>
                <span class="fw-card-title">Budget</span>
            </div>
            <div class="fw-card-body">
                <?php
                    $inc    = $budget['income'];
                    $exp    = $budget['expenses'];
                    $bal    = $budget['balance'];
                    $bCls   = $bal >= 0 ? 'pos' : 'neg';
                    $mlbl   = $moisLong[(int)date('n')] . ' ' . date('Y');
                ?>
                <div class="fw-budget-month"><?= $mlbl ?></div>
                <div class="fw-brow">
                    <span class="fw-brow-lbl">Revenus</span>
                    <span class="fw-brow-val pos">+<?= number_format($inc, 0, ',', '\u{202F}') ?> €</span>
                </div>
                <div class="fw-brow">
                    <span class="fw-brow-lbl">Dépenses</span>
                    <span class="fw-brow-val neg">−<?= number_format($exp, 0, ',', '\u{202F}') ?> €</span>
                </div>

                <div class="fw-balance <?= $bCls ?>">
                    <div class="fw-balance-lbl">Solde du mois</div>
                    <div class="fw-balance-amt <?= $bCls ?>">
                        <?= ($bal >= 0 ? '+' : '−') . number_format(abs($bal), 0, ',', '\u{202F}') ?> €
                    </div>
                </div>

                <?php if (!empty($goals)): ?>
                <div class="fw-expenses-title">Objectifs</div>
                <?php foreach ($goals as $g): ?>
                <?php $pct = $g['target_amount'] > 0 ? min(100, round($g['current_amount'] / $g['target_amount'] * 100)) : 0; ?>
                <div class="fw-goal">
                    <div class="fw-goal-hd">
                        <span class="fw-goal-name"><?= htmlspecialchars($g['name']) ?></span>
                        <span class="fw-goal-pct"><?= $pct ?>%</span>
                    </div>
                    <div class="fw-goal-bar">
                        <div class="fw-goal-fill" style="width:<?= $pct ?>%;background:<?= htmlspecialchars($g['color'] ?? '#4A90D9') ?>"></div>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>

                <?php if (!empty($recentExpenses)): ?>
                <div class="fw-expenses-title">Dernières dépenses</div>
                <?php foreach ($recentExpenses as $tx): ?>
                <div class="fw-expense">
                    <span class="fw-expense-cat"><?= htmlspecialchars($tx['category_icon'] ?? '💸') ?></span>
                    <span class="fw-expense-title"><?= htmlspecialchars($tx['title']) ?></span>
                    <span class="fw-expense-date"><?= date('d/m', strtotime($tx['date'])) ?></span>
                    <span class="fw-expense-amount">−<?= number_format((float)$tx['amount'], 0, ',', '\u{202F}') ?> €</span>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>

                <?php if (empty($recentExpenses) && $inc == 0 && $exp == 0): ?>
                <div class="fw-empty-list" style="margin-top:.5rem">Aucune transaction ce mois.</div>
                <?php endif; ?>
            </div>
        </div>

    </div><!-- .fw-grid -->

    <!-- ══ FOOTER ══════════════════════════════════════════════ -->
    <footer class="fw-footer">
        <div class="fw-footer-dot"></div>
        <span class="fw-footer-txt" id="fwRefresh">Actualisation dans 5:00</span>
    </footer>

</div><!-- .fw-wrap -->

<script nonce="<?= \App\Core\Csp::nonce() ?>">
const BASE_URL     = <?= json_encode(BASE_URL) ?>;
const APP_TIMEZONE = <?= json_encode(APP_TIMEZONE) ?>;
const WALL_WEATHER_CITY = <?= json_encode($weatherCity ?? '') ?>;
</script>
<script src="<?= ASSETS_URL ?>/js/actions-allowed.js?v=<?= APP_VERSION ?>"></script>
<script src="<?= ASSETS_URL ?>/js/actions.js?v=<?= APP_VERSION ?>"></script>
<script src="<?= ASSETS_URL ?>/js/app.js?v=<?= APP_VERSION ?>"></script>
<script src="<?= ASSETS_URL ?>/js/family-wall.js?v=<?= APP_VERSION ?>"></script>
</body>
</html>
