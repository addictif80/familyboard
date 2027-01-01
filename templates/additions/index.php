<?php
$pageTitle = 'Additions';
$extraJs = ['wizard.js', 'additions.js'];
ob_start();

use App\Core\Ui;
?>
<?php
$statusLabel = ['pending' => 'En attente', 'accepted' => 'Accepté', 'declined' => 'Refusé'];
$methodLabel = ['cash' => 'Espèces', 'transfer' => 'Virement', 'wero' => 'Wero'];
Ui::pageStart('Additions', '🧾', 'Partagez une dépense ou lancez une cagnotte, sans paiement en ligne',
    '<button class="btn btn-secondary" data-on-click="openAdditionModal(true)">🪙 Nouvelle cagnotte</button>'
    . '<button class="btn btn-primary" data-quick-add data-on-click="openAdditionModal(false)">+ Nouvelle addition</button>');
Ui::note('Partagez une dépense (restaurant, cadeau commun, activité…) avec des membres de la famille, un co-parent, une famille amie ou une personne invitée par e-mail. Chaque participant accepte individuellement. La cagnotte est gratuite : juste un registre de perceptions saisi à la main.', '🧾');

$otherFamilyParticipations = array_filter($myParticipations, fn($p) => (int)$p['family_id'] !== (int)$user['family_id']);
if (!empty($otherFamilyParticipations)) {
    Ui::panelStart('Partagées avec vous par une autre famille');
    foreach ($otherFamilyParticipations as $p) { ?>
        <div class="mod-row">
            <div class="u-flex-1">
                <strong><?= $p['is_cagnotte'] ? '🪙 ' : '' ?><?= htmlspecialchars($p['title']) ?></strong>
                <div class="u-muted-xs"><?= htmlspecialchars($p['family_name']) ?><?php if (!$p['is_cagnotte']): ?> — votre part : <?= number_format((float)$p['share_value'], 2, ',', ' ') ?><?= $p['split_mode'] === 'percentage' ? ' %' : ' €' ?><?php endif; ?></div>
            </div>
            <?php if ($p['status'] === 'pending'): ?>
                <button class="btn btn-primary btn-sm" data-on-click="respondParticipant(<?= (int)$p['id'] ?>, 'accept')">Accepter</button>
                <button class="btn btn-secondary btn-sm" data-on-click="respondParticipant(<?= (int)$p['id'] ?>, 'decline')">Refuser</button>
            <?php elseif ($p['status'] === 'accepted' && !$p['is_cagnotte']): ?>
                <?php if (!empty($p['paid_at'])): ?>
                    <span class="badge badge-ok">✅ Payé</span>
                    <button class="btn-icon-sm" title="Marquer comme non payé" data-on-click="toggleParticipantPaid(<?= (int)$p['id'] ?>, false)">↺</button>
                <?php else: ?>
                    <button class="btn btn-secondary btn-sm" data-on-click="toggleParticipantPaid(<?= (int)$p['id'] ?>, true)">Marquer ma part payée</button>
                <?php endif; ?>
            <?php else: ?>
                <span class="badge"><?= $statusLabel[$p['status']] ?? $p['status'] ?></span>
            <?php endif; ?>
        </div>
    <?php }
    Ui::panelEnd();
}
?>
<div class="tasks-container mod-masterchips mod-masterchips-noadd">
    <div class="tasks-sidebar">
        <div class="tasks-sidebar-header"><h3>Additions</h3></div>
        <ul class="lists-menu">
            <?php foreach ($additions as $i => $a): ?>
                <li class="list-item <?= $i === 0 ? 'active' : '' ?>">
                    <a href="javascript:void(0)" class="list-link" data-on-click="selectAddition(<?= (int)$a['id'] ?>)">
                        <span class="list-name"><?= $a['is_cagnotte'] ? '🪙 ' : '🧾 ' ?><?= htmlspecialchars($a['title']) ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>

    <div class="tasks-main">
    <?php if (empty($additions)): ?>
        <?php Ui::emptyState('🧾', 'Aucune addition pour le moment', 'Créez une addition à partager, ou une cagnotte pour collecter.', '<button class="btn btn-primary" data-on-click="openAdditionModal(false)">+ Nouvelle addition</button>'); ?>
    <?php else: ?>
    <?php foreach ($additions as $i => $a): ?>
    <div class="addition-detail" id="addition-detail-<?= (int)$a['id'] ?>" style="<?= $i === 0 ? '' : 'display:none' ?>">
    <section class="card mod-panel-card" data-addition-id="<?= (int)$a['id'] ?>" data-split-mode="<?= htmlspecialchars($a['split_mode']) ?>" data-is-cagnotte="<?= $a['is_cagnotte'] ? '1' : '0' ?>">
        <header class="mod-panel-head">
            <div class="mod-panel-head-main">
                <h3><?= $a['is_cagnotte'] ? '🪙 ' : '🧾 ' ?><?= htmlspecialchars($a['title']) ?></h3>
                <?php if ($a['description']): ?><p><?= nl2br(htmlspecialchars($a['description'])) ?></p><?php endif; ?>
                <p>Créée par <?= htmlspecialchars($a['creator_name']) ?></p>
            </div>
            <div class="mod-panel-actions"><button class="btn btn-ghost u-danger" data-on-click="deleteAddition(<?= (int)$a['id'] ?>)">🗑 Supprimer</button></div>
        </header>

        <?php if ($a['is_cagnotte']): ?>
            <?php $goal = (float)($a['cagnotte_goal'] ?? 0); $collected = (float)($a['collected_amount'] ?? 0); $pct = $goal > 0 ? min(100, round($collected / $goal * 100)) : null; ?>
            <div class="mod-raised">
                <span class="mod-raised-value"><?= number_format($collected, 2, ',', ' ') ?> €</span>
                <?php if ($goal > 0): ?><span class="u-muted-sm">collectés sur <?= number_format($goal, 2, ',', ' ') ?> € (<?= $pct ?>%)</span>
                    <div class="mod-progress"><div class="mod-progress-bar" style="width:<?= $pct ?>%"></div></div>
                <?php else: ?><span class="u-muted-sm">collectés</span><?php endif; ?>
            </div>
            <?php if (!empty($a['cagnotte_methods_list'])): ?>
            <p class="u-muted-sm">Moyens acceptés :
                <?php foreach ($a['cagnotte_methods_list'] as $m): ?><span class="badge"><?= $methodLabel[$m] ?? $m ?></span> <?php endforeach; ?>
                <?php if ($a['cagnotte_iban']): ?> · IBAN : <code><?= htmlspecialchars($a['cagnotte_iban']) ?></code><?php endif; ?>
                <?php if ($a['cagnotte_wero_phone']): ?> · Wero : <code><?= htmlspecialchars($a['cagnotte_wero_phone']) ?></code><?php endif; ?>
            </p>
            <?php endif; ?>
            <?php if ($user['role'] === 'admin'): ?>
            <button class="btn btn-secondary btn-sm" data-on-click="openPaymentModal(<?= (int)$a['id'] ?>)">+ Enregistrer une perception</button>
            <?php endif; ?>
        <?php else: ?>
            <div class="mod-raised"><span class="mod-raised-value"><?= number_format((float)$a['total_amount'], 2, ',', ' ') ?> €</span>
                <span class="u-muted-sm">répartition <?= $a['split_mode'] === 'percentage' ? 'en pourcentage' : 'en montant libre' ?></span></div>
        <?php endif; ?>

        <h4 class="mod-subtitle">Participants</h4>
        <div class="mod-list">
            <?php foreach ($a['participants'] as $p): ?>
            <div class="mod-row">
                <span class="u-flex-1"><?= htmlspecialchars($p['display_name']) ?><?= $p['guest_email'] ? ' <span class="u-muted-xs">(invité externe)</span>' : '' ?></span>
                <?php if (!$a['is_cagnotte']): ?><span class="u-muted-sm"><?= number_format((float)$p['share_value'], 2, ',', ' ') ?><?= $a['split_mode'] === 'percentage' ? ' %' : ' €' ?></span><?php endif; ?>
                <?php if ($p['status'] === 'pending' && (int)($p['user_id'] ?? 0) === (int)$user['id']): ?>
                    <button class="btn btn-primary btn-sm" data-on-click="respondParticipant(<?= (int)$p['id'] ?>, 'accept')">Accepter</button>
                    <button class="btn btn-secondary btn-sm" data-on-click="respondParticipant(<?= (int)$p['id'] ?>, 'decline')">Refuser</button>
                <?php else: ?>
                    <span class="badge"><?= $statusLabel[$p['status']] ?? $p['status'] ?></span>
                <?php endif; ?>
                <?php if (!$a['is_cagnotte'] && $p['status'] === 'accepted'): ?>
                    <?php $canTogglePaid = (int)($p['user_id'] ?? 0) === (int)$user['id'] || (int)($a['created_by'] ?? 0) === (int)$user['id']; ?>
                    <?php if (!empty($p['paid_at'])): ?>
                        <span class="badge badge-ok">✅ Payé</span>
                        <?php if ($canTogglePaid): ?><button class="btn-icon-sm" title="Marquer comme non payé" data-on-click="toggleParticipantPaid(<?= (int)$p['id'] ?>, false)">↺</button><?php endif; ?>
                    <?php elseif ($canTogglePaid): ?>
                        <button class="btn btn-secondary btn-sm" data-on-click="toggleParticipantPaid(<?= (int)$p['id'] ?>, true)">Marquer payé</button>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <button class="btn btn-secondary btn-sm u-mt-md" data-on-click="openInviteModal(<?= (int)$a['id'] ?>)">+ Inviter un participant</button>

        <?php $payments = $a['payments'] ?? []; ?>
        <?php if ($a['is_cagnotte'] && !empty($payments)): ?>
        <h4 class="mod-subtitle">Perceptions enregistrées</h4>
        <div class="mod-list">
            <?php foreach ($payments as $pay): ?>
            <div class="mod-row">
                <span class="u-flex-1"><?= htmlspecialchars($pay['payer_name']) ?> — <?= $methodLabel[$pay['method']] ?? $pay['method'] ?> — <?= htmlspecialchars(substr($pay['paid_at'], 0, 10)) ?></span>
                <strong><?= number_format((float)$pay['amount'], 2, ',', ' ') ?> €</strong>
                <?php if ($user['role'] === 'admin'): ?><button class="btn-icon" aria-label="Supprimer la perception" data-on-click="deletePayment(<?= (int)$a['id'] ?>, <?= (int)$pay['id'] ?>)">🗑</button><?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
    </div>
</div>
<?php Ui::pageEnd(); ?>

<!-- Créer une addition / cagnotte -->
<?php Ui::wizardStart('addition-modal', 'Nouvelle addition', 'saveAddition()', ['icon' => '🧾']); ?>
<input type="hidden" id="addition-is-cagnotte" value="0">
<?php Ui::wizardStep('Quelle addition ?', 'Un titre et, si besoin, une description.', 'Addition'); ?>
<div class="form-group">
                <label for="addition-title">Titre</label>
                <input type="text" id="addition-title" placeholder="Restaurant, cadeau commun, activité…" required data-recap="Titre">
            </div>
<div class="form-group">
                <label for="addition-description">Description (optionnel)</label>
                <textarea id="addition-description" rows="2" data-recap="Description"></textarea>
            </div>
<?php Ui::wizardStep('Combien, et comment partager ?', 'Le montant total et la répartition.', 'Montant'); ?>
<div class="form-group" id="addition-amount-wrap">
                <label for="addition-total-amount">Montant total (€)</label>
                <input type="number" id="addition-total-amount" min="0" step="0.01" data-recap="Montant total (€)">
            </div>
<div class="form-group" id="addition-split-wrap">
                <label for="addition-split-mode">Répartition</label>
                <select id="addition-split-mode" data-recap="Répartition">
                    <option value="percentage">En pourcentage</option>
                    <option value="amount">En montant libre</option>
                </select>
            </div>
<div id="addition-cagnotte-fields" style="display:none">
                <div class="form-group">
                    <label>Objectif (€, optionnel)</label>
                    <input type="number" id="addition-cagnotte-goal" min="0" step="0.01">
                </div>
                <div class="form-group">
                    <label>Moyens de paiement acceptés</label>
                    <label class="radio-option"><input type="checkbox" class="addition-cagnotte-method" value="cash"> Espèces</label>
                    <label class="radio-option"><input type="checkbox" class="addition-cagnotte-method" value="transfer"> Virement</label>
                    <label class="radio-option"><input type="checkbox" class="addition-cagnotte-method" value="wero"> Wero</label>
                </div>
                <div class="form-group">
                    <label>IBAN (si virement)</label>
                    <input type="text" id="addition-cagnotte-iban" placeholder="FR76...">
                </div>
                <div class="form-group">
                    <label>Numéro de téléphone Wero (si Wero)</label>
                    <input type="text" id="addition-cagnotte-wero" placeholder="06...">
                </div>
            </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<!-- Inviter un participant -->
<?php Ui::wizardStart('invite-modal', 'Inviter un participant', 'submitInvite()', ['icon' => '👥']); ?>
<input type="hidden" id="invite-addition-id">
<?php Ui::wizardStep('Qui invitez-vous ?', 'Un membre de la famille, ou une personne sans compte (par e-mail).', 'Participant'); ?>
<div class="form-group">
                <label for="invite-user-select">Membre existant</label>
                <select id="invite-user-select" data-recap="Membre existant">
                    <option value="">— Choisir —</option>
                    <?php foreach ($invitableUsers as $iu): ?>
                        <option value="<?= (int)$iu['id'] ?>">
                            <?= htmlspecialchars($iu['name']) ?><?= $iu['role'] === 'coparent' ? ' (co-parent)' : '' ?><?= !empty($iu['friend_family_name']) ? ' — ' . htmlspecialchars($iu['friend_family_name']) : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
<p style="text-align:center;color:var(--text-muted);font-size:.85rem;margin:.5rem 0">— ou —</p>
<div class="form-group">
                <label for="invite-email">E-mail d'une personne sans compte</label>
                <input type="email" id="invite-email" placeholder="prenom@exemple.fr" data-recap="E-mail d&#x27;une personne sans compte">
            </div>
<div class="form-group">
                <label for="invite-name">Nom (si e-mail renseigné)</label>
                <input type="text" id="invite-name" data-recap="Nom (si e-mail renseigné)">
            </div>
<?php Ui::wizardStep('Quelle part ?', 'Sa part du total, en pourcentage.', 'Part'); ?>
<div class="form-group" id="invite-share-wrap">
                <label>Part <span id="invite-share-unit">(%)</span></label>
                <input type="number" id="invite-share-value" min="0" step="0.01" data-recap="Part (%)">
            </div>
<p id="invite-modal-error" style="color:var(--danger,#E74C3C);font-size:.82rem;display:none"></p>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<!-- Enregistrer une perception (cagnotte) -->
<?php Ui::wizardStart('payment-modal', 'Enregistrer une perception', 'submitPayment()', ['icon' => '💶']); ?>
<input type="hidden" id="payment-addition-id">
<?php Ui::wizardStep('Qui a payé, combien ?', '', 'Paiement'); ?>
<div class="form-group">
                <label for="payment-payer-name">Qui a payé</label>
                <input type="text" id="payment-payer-name" required data-recap="Qui a payé">
            </div>
<div class="form-group">
                <label for="payment-amount">Montant (€)</label>
                <input type="number" id="payment-amount" min="0" step="0.01" required data-recap="Montant (€)">
            </div>
<?php Ui::wizardStep('Comment et quand ?', 'Moyen de paiement, date et note.', 'Détails'); ?>
<div class="form-group">
                <label for="payment-method">Moyen de paiement</label>
                <select id="payment-method" data-recap="Moyen de paiement">
                    <option value="cash">Espèces</option>
                    <option value="transfer">Virement</option>
                    <option value="wero">Wero</option>
                </select>
            </div>
<div class="form-group">
                <label for="payment-date">Date</label>
                <input type="date" id="payment-date" value="<?= date('Y-m-d') ?>" data-recap="Date">
            </div>
<div class="form-group">
                <label for="payment-note">Note (optionnel)</label>
                <input type="text" id="payment-note" data-recap="Note">
            </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<script nonce="<?= \App\Core\Csp::nonce() ?>">
function selectAddition(id) {
    document.querySelectorAll('.addition-detail').forEach(function (el) {
        el.style.display = el.id === 'addition-detail-' + id ? '' : 'none';
    });
    document.querySelectorAll('.tasks-sidebar .list-item').forEach(function (el) {
        el.classList.remove('active');
    });
    var link = document.querySelector('.tasks-sidebar .list-link[onclick="selectAddition(' + id + ')"]');
    if (link) link.closest('.list-item').classList.add('active');
}
</script>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
