<?php
require BASE_PATH . '/templates/admin/shell_start.php';
$roleLabel = \App\Core\AdminAuth::ROLES[\App\Core\AdminAuth::role()]['label'] ?? '';
?>
<div class="admin-empty">
    <div class="admin-empty-icon" style="color:var(--danger)"><?= \App\Core\AdminUi::icon('shield', 32) ?></div>
    <strong>Votre rôle ne donne pas accès à cette page</strong>
    <p>Rôle actuel : <?= htmlspecialchars($roleLabel) ?>. Demandez à un super-administrateur si vous avez besoin de cet accès.</p>
    <p><a class="btn btn-secondary btn-sm" href="<?= \App\Core\AdminPages::url(\App\Core\AdminPages::DEFAULT_PAGE) ?>">Retour au tableau de bord</a></p>
</div>
<?php require BASE_PATH . '/templates/admin/shell_end.php'; ?>
