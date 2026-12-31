<?php
/** Confirmation de déconnexion de l'administration : la déconnexion elle-même est un POST avec jeton CSRF (AdminController::logout). */
require BASE_PATH . '/templates/admin/shell_start.php';
?>
<div class="admin-empty">
    <div class="admin-empty-icon"><?= \App\Core\AdminUi::icon('log-out', 32) ?></div>
    <strong>Se déconnecter de l'administration ?</strong>
    <p>Vous devrez saisir à nouveau vos identifiants pour revenir.</p>
    <form method="post" action="<?= BASE_URL ?>/admin/logout" style="display:flex;gap:.5rem;justify-content:center">
        <?= \App\Core\Csrf::field() ?>
        <button type="submit" class="btn btn-primary btn-sm">Oui, me déconnecter</button>
        <a class="btn btn-secondary btn-sm" href="<?= \App\Core\AdminPages::url(\App\Core\AdminPages::DEFAULT_PAGE) ?>">Annuler</a>
    </form>
</div>
<?php require BASE_PATH . '/templates/admin/shell_end.php'; ?>
