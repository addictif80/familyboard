<?php
/**
 * Confirmation de déconnexion. La déconnexion elle-même exige un POST avec jeton CSRF (AuthController::logout) : un lien,
 * une image ou une redirection venant d'un autre site ne peut donc plus déconnecter l'utilisateur. Cette page s'affiche
 * quand on arrive en GET sur /logout (ancien favori, JavaScript désactivé) ou avec un jeton périmé.
 */
$pageTitle = 'Déconnexion - ' . APP_NAME;
ob_start();
?>
<div class="mod-page">
    <div class="card" style="max-width:28rem;margin:2rem auto;text-align:center">
        <h2 class="u-mt-0">🚪 Se déconnecter ?</h2>
        <p class="u-muted">Vous devrez saisir à nouveau votre mot de passe pour revenir.</p>
        <form method="POST" action="<?= BASE_URL ?>/logout">
            <?= \App\Core\Csrf::field() ?>
            <button type="submit" class="btn btn-primary">Oui, me déconnecter</button>
            <a href="<?= BASE_URL ?>/" class="btn btn-secondary">Annuler</a>
        </form>
    </div>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
