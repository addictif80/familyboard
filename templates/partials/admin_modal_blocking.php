<?php
/**
 * Modale BLOQUANTE de l'admin (voir Admin > Modales conditionnelles). Contrairement à
 * templates/partials/admin_modal.php (affichée une seule fois par connexion, sur le tableau de
 * bord uniquement, toujours fermable), celle-ci est incluse depuis layout.php pour TOUTE page de
 * l'application et réévaluée à chaque chargement : pas de bouton de fermeture, pas de fermeture
 * au clic en dehors ni à la touche Échap (voir la classe modal-overlay-blocking, exclue
 * explicitement de ces deux raccourcis dans public/js/app.js) — elle ne disparaît que si ses
 * conditions cessent de tenir, ou si l'admin la désactive. show_logout_button permet d'y ajouter
 * malgré tout un bouton de déconnexion, pour éviter qu'une condition mal réglée n'enferme
 * totalement un utilisateur.
 */
$_adminBlockingModal = \App\Models\AdminModal::blockingModalForUser($currentUser, $family ?? []);
if ($_adminBlockingModal):
    $_blockAccent = $_adminBlockingModal['accent_color'] ?: 'var(--primary)';
?>
<div class="modal-overlay modal-overlay-blocking" id="admin-blocking-modal" style="display:none">
    <div class="modal" style="max-width:460px;border-top:4px solid <?= htmlspecialchars($_blockAccent) ?>">
        <div class="modal-header">
            <span><?= $_adminBlockingModal['icon'] ? htmlspecialchars($_adminBlockingModal['icon']) . ' ' : '' ?><?= htmlspecialchars($_adminBlockingModal['title']) ?></span>
        </div>
        <div class="modal-body">
            <div><?= $_adminBlockingModal['content'] ?></div>
            <div style="display:flex;gap:.6rem;flex-wrap:wrap;margin-top:1rem">
                <?php if ($_adminBlockingModal['button_label'] && $_adminBlockingModal['button_url']): ?>
                    <a href="<?= htmlspecialchars($_adminBlockingModal['button_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary" style="background:<?= htmlspecialchars($_blockAccent) ?>;border-color:<?= htmlspecialchars($_blockAccent) ?>">
                        <?= htmlspecialchars($_adminBlockingModal['button_label']) ?>
                    </a>
                <?php endif; ?>
                <?php if (!empty($_adminBlockingModal['show_logout_button'])): ?>
                    <a href="<?= BASE_URL ?>/logout" class="btn btn-secondary">Se déconnecter</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<script nonce="<?= \App\Core\Csp::nonce() ?>">
document.addEventListener('DOMContentLoaded', function () { openModal('admin-blocking-modal'); });
</script>
<?php unset($_adminBlockingModal, $_blockAccent); ?>
<?php endif; ?>
