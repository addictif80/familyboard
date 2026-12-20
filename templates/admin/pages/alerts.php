<?php $alerts = $alerts ?? []; ?>
<?php if (empty($alerts)): ?>
    <div class="admin-empty">
        <div class="admin-empty-icon"><?= \App\Core\AdminUi::icon('check-circle') ?></div>
        <strong>Rien à signaler</strong>
        <p>Aucune action n'est requise pour le moment.</p>
    </div>
<?php else: ?>
    <?php require BASE_PATH . '/templates/admin/components/alert-list.php'; ?>
<?php endif; ?>
