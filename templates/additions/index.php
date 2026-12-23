<?php
$pageTitle = 'Additions';
$extraJs = ['wizard.js', 'additions.js'];
ob_start();

use App\Core\Ui;
?>
<p style="color:var(--text-muted);font-size:.85rem;margin-bottom:1.25rem">
    Partagez une dépense (restaurant, cadeau commun, activité...) avec des membres de la famille,
    un co-parent, une famille amie, ou une personne invitée par e-mail sans compte. Chaque
    participant doit accepter individuellement. La cagnotte est gratuite : aucun paiement en ligne,
    juste un registre de perceptions saisi à la main.
</p>

<?php $otherFamilyParticipations = array_filter($myParticipations, fn($p) => (int)$p['family_id'] !== (int)$user['family_id']); ?>
<?php if (!empty($otherFamilyParticipations)): ?>
<div class="card settings-section" style="margin-bottom:1.25rem">
    <h3 style="margin-top:0">Additions partagées avec vous par une autre famille</h3>
    <div style="display:flex;flex-direction:column;gap:.5rem">
        <?php foreach ($otherFamilyParticipations as $p): ?>
        <div class="card" style="padding:.85rem 1rem;display:flex;align-items:center;gap:.75rem;flex-wrap:wrap">
            <div style="flex:1">
                <strong><?= $p['is_cagnotte'] ? '🪙 ' : '' ?><?= htmlspecialchars($p['title']) ?></strong>
                <div style="color:var(--text-muted);font-size:.82rem">
                    <?= htmlspecialchars($p['family_name']) ?>
                    <?php if (!$p['is_cagnotte']): ?> — votre part : <?= number_format((float)$p['share_value'], 2, ',', ' ') ?><?= $p['split_mode'] === 'percentage' ? ' %' : ' €' ?><?php endif; ?>
                </div>
            </div>
            <?php if ($p['status'] === 'pending'): ?>
                <button class="btn btn-primary btn-sm" onclick="respondParticipant(<?= (int)$p['id'] ?>, 'accept')">Accepter</button>
                <button class="btn btn-secondary btn-sm" onclick="respondParticipant(<?= (int)$p['id'] ?>, 'decline')">Refuser</button>
            <?php elseif ($p['status'] === 'accepted' && !$p['is_cagnotte']): ?>
                <?php if (!empty($p['paid_at'])): ?>
                    <span class="badge-custom" style="background:var(--success)">✅ Payé</span>
                    <button class="btn-icon-sm" title="Marquer comme non payé" onclick="toggleParticipantPaid(<?= (int)$p['id'] ?>, false)">↺</button>
                <?php else: ?>
                    <button class="btn btn-secondary btn-sm" onclick="toggleParticipantPaid(<?= (int)$p['id'] ?>, true)">Marquer ma part payée</button>
                <?php endif; ?>
            <?php else: ?>
                <span class="badge-custom"><?= ['pending' => 'En attente', 'accepted' => 'Accepté', 'declined' => 'Refusé'][$p['status']] ?? $p['status'] ?></span>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<div class="tasks-container mod-masterchips">
    <div class="tasks-sidebar">
        <div class="tasks-sidebar-header">
            <h3>Additions</h3>
            <div style="display:flex;gap:.25rem">
                <button class="btn-icon" onclick="openAdditionModal(false)" title="Créer une addition">🧾+</button>
                <button class="btn-icon" onclick="openAdditionModal(true)" title="Créer une cagnotte">🪙+</button>
            </div>
        </div>
        <ul class="lists-menu">
            <?php foreach ($additions as $i => $a): ?>
                <li class="list-item <?= $i === 0 ? 'active' : '' ?>">
                    <a href="javascript:void(0)" class="list-link" onclick="selectAddition(<?= (int)$a['id'] ?>)">
                        <span class="list-name"><?= $a['is_cagnotte'] ? '🪙 ' : '🧾 ' ?><?= htmlspecialchars($a['title']) ?></span>
                        <?php if ($a['is_cagnotte']): ?>
                            <span class="list-badge badge-shopping">cagnotte</span>
                        <?php endif; ?>
                    </a>
                </li>
            <?php endforeach; ?>
            <?php if (empty($additions)): ?>
                <li class="empty-state">Aucune addition.</li>
            <?php endif; ?>
        </ul>
    </div>

    <div class="tasks-main">
    <?php if (empty($additions)): ?>
        <div class="empty-state-card">
            <p>Créez une addition ou une cagnotte pour commencer.</p>
            <button class="btn btn-primary" onclick="openAdditionModal(false)">+ Créer une addition</button>
        </div>
    <?php else: ?>
    <?php foreach ($additions as $i => $a): ?>
    <div class="addition-detail" id="addition-detail-<?= (int)$a['id'] ?>" style="<?= $i === 0 ? '' : 'display:none' ?>">
    <div class="card" style="padding:1.25rem" data-addition-id="<?= (int)$a['id'] ?>" data-split-mode="<?= htmlspecialchars($a['split_mode']) ?>" data-is-cagnotte="<?= $a['is_cagnotte'] ? '1' : '0' ?>">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:1rem;flex-wrap:wrap">
            <div>
                <h3 style="margin:0"><?= $a['is_cagnotte'] ? '🪙 ' : '' ?><?= htmlspecialchars($a['title']) ?></h3>
                <?php if ($a['description']): ?><p style="color:var(--text-muted);font-size:.85rem;margin:.3rem 0"><?= nl2br(htmlspecialchars($a['description'])) ?></p><?php endif; ?>
                <p style="font-size:.85rem;color:var(--text-muted);margin:.2rem 0">Créée par <?= htmlspecialchars($a['creator_name']) ?></p>
            </div>
            <button class="btn btn-danger btn-sm" onclick="deleteAddition(<?= (int)$a['id'] ?>)">🗑️ Supprimer</button>
        </div>

        <?php if ($a['is_cagnotte']): ?>
            <?php $goal = (float)($a['cagnotte_goal'] ?? 0); $collected = (float)($a['collected_amount'] ?? 0); $pct = $goal > 0 ? min(100, round($collected / $goal * 100)) : null; ?>
            <div style="margin:.75rem 0">
                <strong><?= number_format($collected, 2, ',', ' ') ?> €</strong>
                <?php if ($goal > 0): ?> collectés sur <?= number_format($goal, 2, ',', ' ') ?> € (<?= $pct ?>%)
                    <div style="background:var(--card-bg-alt);border-radius:6px;height:8px;margin-top:.3rem;overflow:hidden">
                        <div style="background:var(--primary);height:100%;width:<?= $pct ?>%"></div>
                    </div>
                <?php else: ?> collectés<?php endif; ?>
            </div>
            <?php if (!empty($a['cagnotte_methods_list'])): ?>
            <p style="font-size:.82rem;color:var(--text-muted)">
                Moyens acceptés :
                <?php foreach ($a['cagnotte_methods_list'] as $m): ?>
                    <span class="badge-custom"><?= ['cash' => 'Espèces', 'transfer' => 'Virement', 'wero' => 'Wero'][$m] ?? $m ?></span>
                <?php endforeach; ?>
                <?php if ($a['cagnotte_iban']): ?> · IBAN : <code><?= htmlspecialchars($a['cagnotte_iban']) ?></code><?php endif; ?>
                <?php if ($a['cagnotte_wero_phone']): ?> · Wero : <code><?= htmlspecialchars($a['cagnotte_wero_phone']) ?></code><?php endif; ?>
            </p>
            <?php endif; ?>
            <?php if ($user['role'] === 'admin'): ?>
            <button class="btn btn-secondary btn-sm" onclick="openPaymentModal(<?= (int)$a['id'] ?>)">+ Enregistrer une perception</button>
            <?php endif; ?>
        <?php else: ?>
            <p style="margin:.5rem 0"><strong><?= number_format((float)$a['total_amount'], 2, ',', ' ') ?> €</strong>
                — répartition <?= $a['split_mode'] === 'percentage' ? 'en pourcentage' : 'en montant libre' ?></p>
        <?php endif; ?>

        <div style="margin-top:.75rem">
            <strong style="font-size:.85rem">Participants</strong>
            <ul style="list-style:none;padding:0;margin:.4rem 0 0;display:flex;flex-direction:column;gap:.3rem">
                <?php foreach ($a['participants'] as $p): ?>
                <li style="display:flex;align-items:center;gap:.5rem;font-size:.85rem">
                    <span style="flex:1"><?= htmlspecialchars($p['display_name']) ?><?= $p['guest_email'] ? ' (invité externe)' : '' ?></span>
                    <?php if (!$a['is_cagnotte']): ?>
                    <span><?= number_format((float)$p['share_value'], 2, ',', ' ') ?><?= $a['split_mode'] === 'percentage' ? ' %' : ' €' ?></span>
                    <?php endif; ?>
                    <?php if ($p['status'] === 'pending' && (int)($p['user_id'] ?? 0) === (int)$user['id']): ?>
                        <button class="btn btn-primary btn-sm" onclick="respondParticipant(<?= (int)$p['id'] ?>, 'accept')">Accepter</button>
                        <button class="btn btn-secondary btn-sm" onclick="respondParticipant(<?= (int)$p['id'] ?>, 'decline')">Refuser</button>
                    <?php else: ?>
                        <span class="badge-custom"><?= ['pending' => 'En attente', 'accepted' => 'Accepté', 'declined' => 'Refusé'][$p['status']] ?? $p['status'] ?></span>
                    <?php endif; ?>
                    <?php if (!$a['is_cagnotte'] && $p['status'] === 'accepted'): ?>
                        <?php $canTogglePaid = (int)($p['user_id'] ?? 0) === (int)$user['id'] || (int)($a['created_by'] ?? 0) === (int)$user['id']; ?>
                        <?php if (!empty($p['paid_at'])): ?>
                            <span class="badge-custom" style="background:var(--success)">✅ Payé</span>
                            <?php if ($canTogglePaid): ?><button class="btn-icon-sm" title="Marquer comme non payé" onclick="toggleParticipantPaid(<?= (int)$p['id'] ?>, false)">↺</button><?php endif; ?>
                        <?php elseif ($canTogglePaid): ?>
                            <button class="btn btn-secondary btn-sm" onclick="toggleParticipantPaid(<?= (int)$p['id'] ?>, true)">Marquer payé</button>
                        <?php endif; ?>
                    <?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ul>
            <button class="btn btn-secondary btn-sm" style="margin-top:.5rem" onclick="openInviteModal(<?= (int)$a['id'] ?>)">+ Inviter un participant</button>
        </div>

        <?php if ($a['is_cagnotte']): ?>
        <?php $payments = $a['payments'] ?? []; ?>
        <?php if (!empty($payments)): ?>
        <div style="margin-top:.75rem">
            <strong style="font-size:.85rem">Perceptions enregistrées</strong>
            <ul style="list-style:none;padding:0;margin:.4rem 0 0;display:flex;flex-direction:column;gap:.3rem">
                <?php foreach ($payments as $pay): ?>
                <li style="display:flex;align-items:center;gap:.5rem;font-size:.85rem">
                    <span style="flex:1"><?= htmlspecialchars($pay['payer_name']) ?> — <?= ['cash' => 'Espèces', 'transfer' => 'Virement', 'wero' => 'Wero'][$pay['method']] ?? $pay['method'] ?> — <?= htmlspecialchars(substr($pay['paid_at'], 0, 10)) ?></span>
                    <strong><?= number_format((float)$pay['amount'], 2, ',', ' ') ?> €</strong>
                    <?php if ($user['role'] === 'admin'): ?>
                        <button class="btn btn-secondary btn-sm" onclick="deletePayment(<?= (int)$a['id'] ?>, <?= (int)$pay['id'] ?>)">✕</button>
                    <?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
    </div>
</div>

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
<script>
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
