<?php
$pageTitle = 'Support';
$extraJs = ['wizard.js'];
ob_start();

use App\Core\Ui;
?>
<div class="support-page">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.75rem;margin-bottom:1.5rem">
        <div>
            <h2 class="u-m-0">🎫 Tickets de support</h2>
            <p style="color:var(--text-muted);font-size:.85rem;margin:.25rem 0 0">Contactez l'administrateur pour toute question ou problème.</p>
        </div>
        <button class="btn btn-primary" data-on-click="openModal('new-ticket-modal')">+ Nouveau ticket</button>
    </div>

    <?php if (empty($tickets)): ?>
        <div class="empty-state-full">
            <div style="font-size:3rem">🎫</div>
            <p>Aucun ticket de support pour le moment.</p>
            <button class="btn btn-primary" data-on-click="openModal('new-ticket-modal')">Ouvrir un ticket</button>
        </div>
    <?php else: ?>
    <div class="card">
        <div class="mod-table-wrap">
        <table class="admin-table mod-table">
            <thead><tr><th>#</th><th>Sujet</th><th>Statut</th><th>Messages</th><th>Mis à jour</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($tickets as $t): ?>
            <tr>
                <td data-label="#"><?= $t['id'] ?></td>
                <td data-label="Sujet"><a href="<?= BASE_URL ?>/support/<?= $t['id'] ?>"><?= htmlspecialchars($t['subject']) ?></a></td>
                <td data-label="Statut"><span class="badge badge-<?= $t['status'] === 'closed' ? 'ok' : ($t['status'] === 'in_progress' ? 'warn' : 'new') ?>">
                    <?= match($t['status']) { 'open'=>'🆕 Ouvert','in_progress'=>'💬 En cours','closed'=>'✅ Fermé',default=>$t['status'] } ?>
                </span></td>
                <td data-label="Messages"><?= $t['msg_count'] ?></td>
                <td data-label="Mis à jour"><?= \App\Core\DateHelper::fromUtc($t['updated_at'], 'd/m/Y H:i') ?></td>
                <td class="col-actions" data-label=""><a href="<?= BASE_URL ?>/support/<?= $t['id'] ?>" class="btn btn-secondary btn-sm">Voir</a></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Nouveau ticket (assistant) -->
<form id="new-ticket-form" method="POST" action="<?= BASE_URL ?>/support"><?= \App\Core\Csrf::field() ?></form>
<?php Ui::wizardStart('new-ticket-modal', 'Nouveau ticket de support', "document.getElementById('new-ticket-form').requestSubmit()", ['icon' => '🎫', 'submitLabel' => 'Envoyer']); ?>
<?php Ui::wizardStep('Quel est le sujet ?', 'Résumez votre problème ou votre question en une phrase.', 'Sujet'); ?>
    <div class="form-group"><label for="ticket-subject">Sujet</label><input type="text" id="ticket-subject" form="new-ticket-form" name="subject" data-recap="Sujet" required placeholder="Décrivez brièvement votre problème…"></div>
<?php Ui::wizardStep('Dites-nous tout', 'Plus vous donnez de détails, plus vite nous pourrons vous aider.', 'Message'); ?>
    <div class="form-group"><label for="ticket-message">Message</label><textarea id="ticket-message" form="new-ticket-form" name="message" rows="6" data-recap="Message" required placeholder="Décrivez en détail votre problème ou question…"></textarea></div>
<?php Ui::wizardStep('On vérifie ?', 'Votre message part à l\'équipe support.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
