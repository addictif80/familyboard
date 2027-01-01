<?php
$pageTitle = 'Suivi salarié';
$extraJs = ['wizard.js', 'employment.js'];
ob_start();

use App\Core\Ui;

use App\Core\DateHelper;

$dayNames = [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 7 => 'Dimanche'];
$scheduleByDay = [];
foreach ($schedule as $slot) $scheduleByDay[(int)$slot['day_of_week']] = $slot;
$contractLabels = ['cdi' => 'CDI', 'cdd' => 'CDD', 'temps_partiel' => 'Temps partiel', 'apprentissage' => 'Apprentissage', 'autre' => 'Autre'];
$monthNames = [1 => 'Janvier', 2 => 'Février', 3 => 'Mars', 4 => 'Avril', 5 => 'Mai', 6 => 'Juin', 7 => 'Juillet', 8 => 'Août', 9 => 'Septembre', 10 => 'Octobre', 11 => 'Novembre', 12 => 'Décembre'];
$euros = fn($cents) => number_format(((int)$cents) / 100, 2, ',', ' ') . ' €';
?>
<?php
$chips = array_map(fn($pf) => ['label' => $pf['user_name'] . ($pf['employer_name'] ? ' · ' . $pf['employer_name'] : ''), 'icon' => '💼', 'href' => BASE_URL . '/employment?id=' . $pf['id'], 'active' => $selected && (int)$selected['id'] === (int)$pf['id']], $profiles);
if ($selected) {
    $sub = implode(' · ', array_filter([$selected['employer_name'], $contractLabels[$selected['contract_type']] ?? $selected['contract_type']]));
    Ui::pageStart($selected['user_name'], '💼', $sub,
        '<button class="btn btn-secondary" data-on-click="openEditProfileModal()">✏️ Modifier</button>'
        . '<button class="btn btn-ghost u-danger" data-on-click="deleteProfile()">🗑 Supprimer</button>');
} else {
    Ui::pageStart('Suivi salarié', '💼', 'Planning, congés, RTT, arrêts et estimation de paie');
}
if ($profiles) Ui::chips($chips, 'openNewProfileModal()', '+ Nouveau profil');

if (!$selected) {
    Ui::emptyState('💼', 'Ajoutez un premier profil salarié', 'Suivez planning, congés, RTT, arrêts de travail et estimation de paie.', '<button class="btn btn-primary" data-quick-add data-on-click="openNewProfileModal()">+ Nouveau profil</button>');
} else {
    Ui::note('Ce module fournit une <strong>estimation personnelle</strong> (congés, heures, paie), pas un bulletin de paie officiel ni un document légal. Vérifiez toujours avec votre vrai bulletin de paie.', '⚠️', 'warn');
    Ui::stats([
        ['icon' => '🏖️', 'value' => $paidLeaveBalance['balance'], 'label' => 'Solde de congés payés'],
        ['icon' => '⏱️', 'value' => $rttBalance['balance'], 'label' => 'Solde de RTT'],
        ['icon' => '💶', 'value' => $payslip ? $euros($payslip['net_a_verser_cents']) : '—', 'label' => 'Net estimé ' . $monthNames[$periodMonth]],
    ]);
    Ui::tabs([
        ['key' => 'planning', 'icon' => '📅', 'label' => 'Planning'],
        ['key' => 'conges', 'icon' => '🏖️', 'label' => 'Congés & RTT'],
        ['key' => 'absences', 'icon' => '📋', 'label' => 'Absences', 'count' => count($unpaidAbsences) ?: null],
        ['key' => 'arrets', 'icon' => '🏥', 'label' => 'Arrêts de travail', 'count' => count($sickLeaves) ?: null],
        ['key' => 'paie', 'icon' => '💶', 'label' => 'Paie'],
        ['key' => 'documents', 'icon' => '📎', 'label' => 'Documents'],
    ], 'switchEmploymentTab', 'planning');
?>

            <!-- Planning -->
            <div class="mod-panel settings-tab-panel active" data-tab="planning">
                <div class="card settings-section">
                    <h3 class="u-mt-0">Horaire hebdomadaire récurrent</h3>
                    <div class="form-row" style="flex-wrap:wrap;gap:.5rem">
                        <?php foreach ($dayNames as $dow => $label): ?>
                            <?php $slot = $scheduleByDay[$dow] ?? null; ?>
                            <div class="card" style="padding:.6rem;min-width:150px">
                                <label style="font-weight:600"><input type="checkbox" class="sched-day-enabled" data-day="<?= $dow ?>" <?= $slot ? 'checked' : '' ?> data-on-change="toggleSchedDay(<?= $dow ?>)"> <?= $label ?></label>
                                <div id="sched-day-<?= $dow ?>-fields" style="margin-top:.4rem;<?= $slot ? '' : 'display:none' ?>">
                                    <input type="time" class="sched-start" data-day="<?= $dow ?>" value="<?= $slot['start_time'] ?? '09:00' ?>" style="margin-bottom:.3rem">
                                    <input type="time" class="sched-end" data-day="<?= $dow ?>" value="<?= $slot['end_time'] ?? '17:00' ?>" style="margin-bottom:.3rem">
                                    <input type="number" class="sched-break" data-day="<?= $dow ?>" value="<?= $slot['break_minutes'] ?? 0 ?>" placeholder="Pause (min)">
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="btn btn-primary btn-sm u-mt-lg" data-on-click="saveSchedule()">Enregistrer le planning</button>
                </div>

                <div class="card settings-section">
                    <h3 class="u-mt-0">Correctifs jour par jour</h3>
                    <p class="u-muted-sm">Remplace le gabarit récurrent pour une date précise (heure supplémentaire ponctuelle, jour normalement travaillé mais chômé…). 0h = jour non travaillé ce jour-là.</p>
                    <?php if (empty($exceptions)): ?>
                        <p class="u-muted-sm">Aucun correctif.</p>
                    <?php else: ?>
                    <?php foreach ($exceptions as $ex): ?>
                    <div class="member-item">
                        <div class="member-info">
                            <strong><?= DateHelper::format($ex['exception_date'], 'd/m/Y') ?></strong> — <?= htmlspecialchars((string)$ex['hours_worked']) ?> h
                            <?php if ($ex['note']): ?><br><small><?= htmlspecialchars($ex['note']) ?></small><?php endif; ?>
                        </div>
                        <button class="btn btn-danger btn-sm" data-on-click="deleteException(<?= $ex['id'] ?>)">✕</button>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                    <button type="button" class="btn btn-primary u-mt-md" data-on-click="openModal('exception-modal')">+ Ajouter un correctif</button>
                </div>
            </div>

            <!-- Congés & RTT -->
            <div class="mod-panel settings-tab-panel" data-tab="conges">
                <div class="card settings-section">
                    <h3 class="u-mt-0">🏖️ Congés payés</h3>
                    <p class="u-muted-sm">Depuis le <?= DateHelper::format($paidLeaveBalance['anchor'], 'd/m/Y') ?> (remise à zéro annuelle).</p>
                    <div style="display:flex;gap:1.5rem;flex-wrap:wrap;margin-bottom:1rem">
                        <div><strong style="font-size:1.4rem"><?= $paidLeaveBalance['acquired'] ?></strong><br><small>Acquis</small></div>
                        <div><strong style="font-size:1.4rem"><?= $paidLeaveBalance['taken'] ?></strong><br><small>Pris</small></div>
                        <div><strong style="font-size:1.4rem"><?= $paidLeaveBalance['adjustments'] >= 0 ? '+' : '' ?><?= $paidLeaveBalance['adjustments'] ?></strong><br><small>Ajustements</small></div>
                        <div><strong style="font-size:1.6rem;color:var(--primary)"><?= $paidLeaveBalance['balance'] ?></strong><br><small>Solde</small></div>
                    </div>
                    <p class="u-muted-sm">Les congés posés se gèrent depuis le <a href="<?= BASE_URL ?>/calendar">Calendrier</a> (coche « Congé / absence salarié » → « Congé payé » sur un événement) — ils apparaissent ici automatiquement, en ne déduisant que les jours normalement travaillés.</p>
                    <?php if (!empty($paidLeaveEvents)): ?>
                    <details class="u-mt-sm"><summary class="u-pointer">Voir les congés posés (<?= count($paidLeaveEvents) ?>)</summary>
                        <?php foreach ($paidLeaveEvents as $ev): ?>
                        <div class="member-item"><div class="member-info"><?= htmlspecialchars($ev['title']) ?> — <?= DateHelper::format($ev['start_datetime'], 'd/m/Y') ?> → <?= DateHelper::format($ev['end_datetime'], 'd/m/Y') ?></div></div>
                        <?php endforeach; ?>
                    </details>
                    <?php endif; ?>
                    <hr style="margin:1rem 0;border-color:var(--border)">
                    <strong>Ajustements manuels (report, régularisation…)</strong>
                    <?php foreach (\App\Models\EmploymentProfile::getLeaveAdjustments((int)$selected['id'], 'paid_leave') as $adj): ?>
                    <div class="member-item">
                        <div class="member-info"><?= DateHelper::format($adj['adjustment_date'], 'd/m/Y') ?> — <?= $adj['days'] >= 0 ? '+' : '' ?><?= $adj['days'] ?> j<?= $adj['note'] ? ' — ' . htmlspecialchars($adj['note']) : '' ?></div>
                        <button class="btn btn-danger btn-sm" data-on-click="deleteLeaveAdjustment(<?= $adj['id'] ?>)">✕</button>
                    </div>
                    <?php endforeach; ?>
                    <button type="button" class="btn btn-secondary btn-sm u-mt-md" data-on-click="openModal('cp-adj-modal')">+ Ajouter un ajustement</button>
                </div>

                <div class="card settings-section">
                    <h3 class="u-mt-0">⏱️ RTT</h3>
                    <div style="display:flex;gap:1.5rem;flex-wrap:wrap;margin-bottom:1rem">
                        <div><strong style="font-size:1.4rem"><?= $rttBalance['acquired'] ?></strong><br><small>Acquis</small></div>
                        <div><strong style="font-size:1.4rem"><?= $rttBalance['taken'] ?></strong><br><small>Pris</small></div>
                        <div><strong style="font-size:1.4rem"><?= $rttBalance['adjustments'] >= 0 ? '+' : '' ?><?= $rttBalance['adjustments'] ?></strong><br><small>Ajustements</small></div>
                        <div><strong style="font-size:1.6rem;color:var(--primary)"><?= $rttBalance['balance'] ?></strong><br><small>Solde</small></div>
                    </div>
                    <?php if (!empty($rttEvents)): ?>
                    <details class="u-mt-sm"><summary class="u-pointer">Voir les RTT posées (<?= count($rttEvents) ?>)</summary>
                        <?php foreach ($rttEvents as $ev): ?>
                        <div class="member-item"><div class="member-info"><?= htmlspecialchars($ev['title']) ?> — <?= DateHelper::format($ev['start_datetime'], 'd/m/Y') ?> → <?= DateHelper::format($ev['end_datetime'], 'd/m/Y') ?></div></div>
                        <?php endforeach; ?>
                    </details>
                    <?php endif; ?>
                    <hr style="margin:1rem 0;border-color:var(--border)">
                    <strong>Ajustements manuels</strong>
                    <?php foreach (\App\Models\EmploymentProfile::getLeaveAdjustments((int)$selected['id'], 'rtt') as $adj): ?>
                    <div class="member-item">
                        <div class="member-info"><?= DateHelper::format($adj['adjustment_date'], 'd/m/Y') ?> — <?= $adj['days'] >= 0 ? '+' : '' ?><?= $adj['days'] ?> j<?= $adj['note'] ? ' — ' . htmlspecialchars($adj['note']) : '' ?></div>
                        <button class="btn btn-danger btn-sm" data-on-click="deleteLeaveAdjustment(<?= $adj['id'] ?>)">✕</button>
                    </div>
                    <?php endforeach; ?>
                    <button type="button" class="btn btn-secondary btn-sm u-mt-md" data-on-click="openModal('rtt-adj-modal')">+ Ajouter un ajustement</button>
                </div>
            </div>

            <!-- Absences -->
            <div class="mod-panel settings-tab-panel" data-tab="absences">
                <div class="card settings-section">
                    <p class="u-muted-sm">Absences non payées, saisies depuis le <a href="<?= BASE_URL ?>/calendar">Calendrier</a> (« Congé / absence salarié » → « Absence non payée »).</p>
                    <?php if (empty($unpaidAbsences)): ?>
                        <p class="u-muted-sm">Aucune absence enregistrée.</p>
                    <?php else: ?>
                    <?php foreach ($unpaidAbsences as $ab): ?>
                    <div class="member-item"><div class="member-info"><strong><?= htmlspecialchars($ab['title']) ?></strong><br><small><?= DateHelper::format($ab['start_datetime'], 'd/m/Y') ?> → <?= DateHelper::format($ab['end_datetime'], 'd/m/Y') ?></small></div></div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Arrêts de travail -->
            <div class="mod-panel settings-tab-panel" data-tab="arrets">
                <div class="card settings-section">
                    <?php if (empty($sickLeaves)): ?>
                        <p class="u-muted-sm">Aucun arrêt de travail enregistré.</p>
                    <?php else: ?>
                    <?php foreach ($sickLeaves as $sl): ?>
                    <div class="member-item" data-sick-id="<?= $sl['id'] ?>">
                        <div class="member-info">
                            <strong><?= DateHelper::format($sl['start_date'], 'd/m/Y') ?> → <?= DateHelper::format($sl['end_date'], 'd/m/Y') ?></strong>
                            <?= $sl['reason'] ? ' — ' . htmlspecialchars($sl['reason']) : '' ?>
                            <br><small>
                                <?php if ($sl['ijss_total_cents'] !== null): ?>IJSS : <?= $euros($sl['ijss_total_cents']) ?><?php endif; ?>
                                <?php if ($sl['employer_complement_cents'] !== null): ?> · Complément employeur : <?= $euros($sl['employer_complement_cents']) ?><?php endif; ?>
                            </small>
                        </div>
                        <button class="btn btn-danger btn-sm" data-on-click="deleteSickLeave(<?= $sl['id'] ?>)">✕</button>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                    <button type="button" class="btn btn-primary u-mt-md" data-on-click="openModal('sick-modal')">+ Ajouter un arrêt de travail</button>
                    <p style="color:var(--text-muted);font-size:.8rem;margin-top:.5rem">Pour joindre l'arrêt de travail lui-même, uploadez-le dans le module <a href="<?= BASE_URL ?>/documents">Documents</a> puis liez-le depuis l'onglet « Documents » ci-contre.</p>
                </div>
            </div>

            <!-- Paie -->
            <div class="mod-panel settings-tab-panel" data-tab="paie">
                <div class="card settings-section">
                    <h3 class="u-mt-0">Estimation du mois</h3>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Mois</label>
                            <select id="pay-month" data-on-change="reloadPayPeriod()">
                                <?php foreach ($monthNames as $n => $label): ?><option value="<?= $n ?>" <?= $n === $periodMonth ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Année</label>
                            <input type="number" id="pay-year" value="<?= $periodYear ?>" data-on-change="reloadPayPeriod()" style="max-width:100px">
                        </div>
                        <div class="form-group" style="align-self:flex-end">
                            <button type="button" class="btn btn-primary btn-sm" data-on-click="computePayslip()">⚙️ Calculer</button>
                        </div>
                    </div>

                    <strong>Primes de <?= $monthNames[$periodMonth] ?> <?= $periodYear ?></strong>
                    <?php foreach (($primes ?? []) as $pr): ?>
                    <div class="member-item">
                        <div class="member-info"><?= htmlspecialchars($pr['label']) ?> — <?= $euros($pr['amount_cents']) ?></div>
                        <button class="btn btn-danger btn-sm" data-on-click="deletePrime(<?= $pr['id'] ?>)">✕</button>
                    </div>
                    <?php endforeach; ?>
                    <button type="button" class="btn btn-secondary btn-sm u-mt-sm" data-on-click="openModal('prime-modal')">+ Ajouter une prime</button>

                    <hr style="margin:1.25rem 0;border-color:var(--border)">

                    <?php if ($payslip): ?>
                    <table class="admin-table">
                        <tr><td>Heures travaillées</td><td class="u-right"><?= $payslip['worked_hours'] ?> h</td></tr>
                        <tr><td>Salaire de base</td><td class="u-right"><?= $euros($payslip['base_gross_cents']) ?></td></tr>
                        <tr><td>Heures supplémentaires (<?= $payslip['overtime_tier1_hours'] ?> h + <?= $payslip['overtime_tier2_hours'] ?> h)</td><td class="u-right"><?= $euros($payslip['overtime_gross_cents']) ?></td></tr>
                        <tr><td>Primes</td><td class="u-right"><?= $euros($payslip['primes_cents']) ?></td></tr>
                        <tr style="font-weight:700"><td>Total brut</td><td class="u-right"><?= $euros($payslip['gross_total_cents']) ?></td></tr>
                        <tr><td>Cotisations estimées (<?= $payslip['cotisation_rate_pct'] ?>%)</td><td class="u-right">-<?= $euros($payslip['gross_total_cents'] - $payslip['net_social_cents']) ?></td></tr>
                        <tr style="font-weight:700"><td>Net social estimé</td><td class="u-right"><?= $euros($payslip['net_social_cents']) ?></td></tr>
                        <tr><td>Prélèvement à la source estimé (<?= $payslip['pas_rate_pct'] ?>%)</td><td class="u-right">-<?= $euros($payslip['net_social_cents'] - $payslip['net_a_verser_cents']) ?></td></tr>
                        <tr style="font-weight:700;color:var(--primary)"><td>Net estimé à verser</td><td class="u-right"><?= $euros($payslip['net_a_verser_cents']) ?></td></tr>
                    </table>
                    <a class="btn btn-secondary btn-sm u-mt-md" href="<?= BASE_URL ?>/employment/profiles/<?= $selected['id'] ?>/payslip/<?= $periodYear ?>/<?= $periodMonth ?>/pdf" target="_blank">⬇️ Télécharger le PDF</a>
                    <?php else: ?>
                    <p class="u-muted">Aucune estimation calculée pour cette période — cliquez sur « Calculer ».</p>
                    <?php endif; ?>
                </div>

                <?php if (!empty($payslips)): ?>
                <div class="card settings-section">
                    <h3 class="u-mt-0">Historique</h3>
                    <?php foreach ($payslips as $ps): ?>
                    <div class="member-item">
                        <div class="member-info"><?= $monthNames[(int)$ps['period_month']] ?> <?= $ps['period_year'] ?> — Net à verser estimé : <?= $euros($ps['net_a_verser_cents']) ?></div>
                        <a class="btn btn-secondary btn-sm" href="<?= BASE_URL ?>/employment/profiles/<?= $selected['id'] ?>/payslip/<?= $ps['period_year'] ?>/<?= $ps['period_month'] ?>/pdf" target="_blank">PDF</a>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- Documents -->
            <div class="mod-panel settings-tab-panel" data-tab="documents">
                <div class="card settings-section">
                    <p class="u-muted-sm">Bulletins de paie, contrat de travail, arrêts de travail scannés… uploadez-les dans le module <a href="<?= BASE_URL ?>/documents">Documents</a> puis liez-les ici.</p>
                    <div style="max-height:260px;overflow-y:auto;border:1px solid var(--border);border-radius:6px;padding:.5rem">
                        <?php $linkedIds = array_column($linkedDocuments, 'id'); ?>
                        <?php if (empty($familyDocuments)): ?>
                            <p style="color:var(--text-muted);font-size:.85rem;margin:0">Aucun document dans le module Documents.</p>
                        <?php endif; ?>
                        <?php foreach ($familyDocuments as $doc): ?>
                            <label style="display:block;font-weight:normal;margin-bottom:.3rem">
                                <input type="checkbox" class="link-doc-cb" value="<?= $doc['id'] ?>" <?= in_array($doc['id'], $linkedIds) ? 'checked' : '' ?>>
                                <?= htmlspecialchars($doc['title']) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="btn btn-primary btn-sm u-mt-md" data-on-click="saveLinkedDocuments()">Enregistrer</button>
                </div>
            </div>
<?php } Ui::pageEnd(); ?>

<!-- Modal Profil -->
<?php Ui::wizardStart('profile-modal', 'Nouveau profil salarié', 'saveProfile()', ['icon' => '💼']); ?>
<input type="hidden" id="profile-id">
<?php Ui::wizardStep('Qui est le salarié ?', 'Le membre de la famille concerné.', 'Salarié'); ?>
<div class="form-group">
                <label for="profile-user-id">Membre de la famille</label>
                <select id="profile-user-id" data-recap="Membre de la famille" required>
                    <?php foreach ($familyMembers as $m): ?>
                        <?php if ($m['role'] === 'coparent') continue; ?>
                        <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
<?php Ui::wizardStep('Qui est l\'employeur ?', 'Avec le SIREN, l\'entreprise se remplit toute seule.', 'Employeur'); ?>
<h4>Employeur</h4>
<div class="form-group">
                    <label for="profile-siren">SIREN</label>
                    <input type="text" id="profile-siren" maxlength="9" placeholder="9 chiffres" data-recap="SIREN">
                </div>
<div class="form-group" style="align-self:flex-end">
                    <button type="button" class="btn btn-secondary btn-sm" data-on-click="lookupSiren()">🔍 Rechercher</button>
                </div>
<div id="siren-lookup-result" style="margin-bottom:.5rem"></div>
<div class="form-group flex-2"><label>Nom de l'entreprise</label><input type="text" id="profile-employer-name" data-recap="Nom de l&#x27;entreprise"></div>
<div class="form-group flex-2"><label>Adresse</label><input type="text" id="profile-employer-address" data-recap="Adresse"></div>
<?php Ui::wizardStep('Quel contrat ?', 'Poste, type de contrat et dates clés.', 'Contrat'); ?>
<h4>Contrat</h4>
<div class="form-group flex-2"><label>Intitulé du poste</label><input type="text" id="profile-job-title" data-recap="Intitulé du poste"></div>
<div class="form-group">
                    <label for="profile-contract-type">Type de contrat</label>
                    <select id="profile-contract-type" data-recap="Type de contrat">
                        <option value="cdi">CDI</option>
                        <option value="cdd">CDD</option>
                        <option value="temps_partiel">Temps partiel</option>
                        <option value="apprentissage">Apprentissage</option>
                        <option value="autre">Autre</option>
                    </select>
                </div>
<div class="form-group"><label>Date d'embauche</label><input type="date" id="profile-hire-date" data-recap="Date d&#x27;embauche"></div>
<div class="form-group"><label>Fin de période d'essai</label><input type="date" id="profile-trial-end" data-recap="Fin de période d&#x27;essai"></div>
<div class="form-group"><label>Couleur</label><input type="color" id="profile-color" value="#7C5CFF" data-recap="Couleur"></div>
<?php Ui::wizardStep('Quelle rémunération ?', 'Salaire, heures contractuelles et majorations.', 'Rémunération'); ?>
<h4>Rémunération</h4>
<div class="form-group">
                    <label for="profile-pay-mode">Mode de rémunération</label>
                    <select id="profile-pay-mode" data-on-change="toggleMonthlyGrossField()" data-recap="Mode de rémunération">
                        <option value="hourly">Taux horaire</option>
                        <option value="monthly">Salaire mensuel fixe</option>
                    </select>
                </div>
<div class="form-group"><label>Taux horaire brut (€)</label><input type="text" id="profile-hourly-rate" placeholder="11.65" data-recap="Taux horaire brut (€)" required></div>
<div class="form-group" id="profile-monthly-gross-wrap" style="display:none"><label>Salaire mensuel brut fixe (€)</label><input type="text" id="profile-monthly-gross" data-recap="Salaire mensuel brut fixe (€)"></div>
<div class="form-group"><label>Heures contractuelles/semaine</label><input type="number" id="profile-weekly-hours" value="35" step="0.5" data-recap="Heures contractuelles/semaine"></div>
<div class="form-group"><label>Seuil heures sup. tranche 2 (h/sem.)</label><input type="number" id="profile-overtime-threshold" value="8" step="0.5" data-recap="Seuil heures sup. tranche 2 (h/sem.)"></div>
<div class="form-group"><label>Majoration tranche 1 (%)</label><input type="number" id="profile-overtime-rate1" value="25" data-recap="Majoration tranche 1 (%)"></div>
<div class="form-group"><label>Majoration tranche 2 (%)</label><input type="number" id="profile-overtime-rate2" value="50" data-recap="Majoration tranche 2 (%)"></div>
<?php Ui::wizardStep('Congés et RTT', 'Acquisition et remise à zéro.', 'Congés'); ?>
<h4>Congés &amp; RTT</h4>
<div class="form-group"><label>Remise à zéro — jour</label><input type="number" id="profile-reset-day" value="1" min="1" max="31" data-recap="Remise à zéro — jour"></div>
<div class="form-group"><label>Remise à zéro — mois</label>
                    <select id="profile-reset-month" data-recap="Remise à zéro — mois">
                        <?php foreach ($monthNames as $n => $label): ?><option value="<?= $n ?>" <?= $n === 6 ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
                    </select>
                </div>
<div class="form-group"><label>Congés acquis / mois</label><input type="number" id="profile-leave-accrual" value="2.5" step="0.1" data-recap="Congés acquis / mois"></div>
<div class="form-group"><label>RTT / an</label><input type="number" id="profile-rtt-per-year" value="0" step="0.5" data-recap="RTT / an"></div>
<?php Ui::wizardStep('Estimation de paie', 'Taux utilisés pour estimer le net.', 'Paie'); ?>
<h4>Estimation de paie</h4>
<div class="form-group"><label>Taux de cotisations salariales (%)</label><input type="number" id="profile-cotisation-rate" step="0.1" placeholder="ex. 23" data-recap="Taux de cotisations salariales (%)"></div>
<div class="form-group"><label>Taux de prélèvement à la source (%)</label><input type="number" id="profile-pas-rate" step="0.1" placeholder="ex. 5" data-recap="Taux de prélèvement à la source (%)"></div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<script nonce="<?= \App\Core\Csp::nonce() ?>">
const PROFILE_ID = <?= json_encode($selected['id'] ?? null) ?>;
const SELECTED_PROFILE = <?= json_encode($selected) ?>;
</script>
<?php if ($selected): ?>
<!-- Correctif jour par jour -->
<?php Ui::wizardStart('exception-modal', 'Nouveau correctif', 'addException()', ['icon' => '📅', 'submitLabel' => 'Ajouter le correctif']); ?>
<?php Ui::wizardStep('Quel jour corriger ?', '0 h = jour non travaillé ce jour-là.', 'Jour'); ?>
    <div class="form-group"><label for="exception-date">Date</label><input type="date" id="exception-date" data-recap="Date" required></div>
    <div class="form-group"><label for="exception-hours">Heures travaillées</label><input type="number" id="exception-hours" data-recap="Heures" step="0.25" value="0"></div>
<?php Ui::wizardStep('Une note ?', 'Optionnel, puis on vérifie.', 'Note'); ?>
    <div class="form-group"><label for="exception-note">Note</label><input type="text" id="exception-note" data-recap="Note"></div>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>

<?php foreach (['cp' => ['paid_leave', 'Congés payés'], 'rtt' => ['rtt', 'RTT']] as $px => [$leaveType, $leaveLabel]): ?>
<!-- Ajustement <?= $leaveLabel ?> -->
<?php Ui::wizardStart($px . '-adj-modal', 'Ajustement — ' . $leaveLabel, "addLeaveAdjustment('" . $leaveType . "')", ['icon' => '🏖️', 'submitLabel' => 'Ajouter l\'ajustement']); ?>
<?php Ui::wizardStep('Combien de jours ?', 'Positif pour ajouter, négatif pour retirer (report, régularisation…).', 'Jours'); ?>
    <div class="form-group"><label for="<?= $px ?>-adj-days">Jours (+/-)</label><input type="number" id="<?= $px ?>-adj-days" data-recap="Jours" step="0.5" required></div>
    <div class="form-group"><label for="<?= $px ?>-adj-date">Date</label><input type="date" id="<?= $px ?>-adj-date" data-recap="Date" value="<?= date('Y-m-d') ?>"></div>
<?php Ui::wizardStep('Pourquoi ?', 'Une note pour vous en souvenir.', 'Note'); ?>
    <div class="form-group"><label for="<?= $px ?>-adj-note">Note</label><input type="text" id="<?= $px ?>-adj-note" data-recap="Note"></div>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<?php endforeach; ?>

<!-- Arrêt de travail -->
<?php Ui::wizardStart('sick-modal', 'Nouvel arrêt de travail', 'addSickLeave()', ['icon' => '🏥', 'submitLabel' => 'Ajouter l\'arrêt']); ?>
<?php Ui::wizardStep('Quelle période ?', 'Premier et dernier jour d\'arrêt, et le motif.', 'Période'); ?>
    <div class="form-group"><label for="sick-start">Début</label><input type="date" id="sick-start" data-recap="Début" required></div>
    <div class="form-group"><label for="sick-end">Fin</label><input type="date" id="sick-end" data-recap="Fin" required></div>
    <div class="form-group"><label for="sick-reason">Motif</label><input type="text" id="sick-reason" data-recap="Motif"></div>
<?php Ui::wizardStep('Quelles indemnités ?', 'Montants communiqués par l\'Assurance Maladie et l\'employeur.', 'Indemnités'); ?>
    <div class="form-group"><label for="sick-ijss">IJSS reçues (€)</label><input type="text" id="sick-ijss" data-recap="IJSS (€)" inputmode="decimal"></div>
    <div class="form-group"><label for="sick-complement">Complément employeur (€)</label><input type="text" id="sick-complement" data-recap="Complément (€)" inputmode="decimal"></div>
    <div class="form-group"><label for="sick-notes">Notes</label><textarea id="sick-notes" data-recap="Notes" rows="2"></textarea></div>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>

<!-- Prime -->
<?php Ui::wizardStart('prime-modal', 'Nouvelle prime', 'addPrime()', ['icon' => '💶', 'submitLabel' => 'Ajouter la prime']); ?>
<?php Ui::wizardStep('Quelle prime ?', 'Son libellé et son montant, pour ' . $monthNames[$periodMonth] . ' ' . $periodYear . '.', 'Prime'); ?>
    <div class="form-group"><label for="prime-label">Libellé</label><input type="text" id="prime-label" data-recap="Libellé" required placeholder="13e mois, prime exceptionnelle…"></div>
    <div class="form-group"><label for="prime-amount">Montant (€)</label><input type="text" id="prime-amount" data-recap="Montant (€)" inputmode="decimal" required></div>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<?php endif; ?>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
