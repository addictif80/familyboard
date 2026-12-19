<?php
/**
 * Modale conditionnelle de l'admin (voir Admin > Modales conditionnelles). Contrairement à la
 * mise en avant ABHD (templates/partials/abhd_spotlight_modal.php), affichée uniquement sur le
 * tableau de bord (voir templates/dashboard.php) et réévaluée à chaque connexion — le flag
 * admin_modal_pending est reposé par App\Core\Session::login() à chaque login, donc une modale
 * qui ne tient plus (condition retombée) disparaît simplement au login suivant, et une modale
 * encore valide réapparaît tant que l'admin ne la désactive pas.
 */
if (!empty($_SESSION['admin_modal_pending'])) {
    unset($_SESSION['admin_modal_pending']);
    $_adminModal = \App\Models\AdminModal::eligibleModalForUser($user, $family);
} else {
    $_adminModal = null;
}
if ($_adminModal):
    $_accent = $_adminModal['accent_color'] ?: 'var(--primary)';
?>
<div class="modal-overlay" id="admin-conditional-modal" style="display:none">
    <div class="modal" style="max-width:460px;border-top:4px solid <?= htmlspecialchars($_accent) ?>">
        <div class="modal-header">
            <span><?= $_adminModal['icon'] ? htmlspecialchars($_adminModal['icon']) . ' ' : '' ?><?= htmlspecialchars($_adminModal['title']) ?></span>
            <button onclick="closeModal('admin-conditional-modal')">✕</button>
        </div>
        <div class="modal-body">
            <div><?= $_adminModal['content'] ?></div>
            <?php if ($_adminModal['button_label'] && $_adminModal['button_url']): ?>
                <a href="<?= htmlspecialchars($_adminModal['button_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary" style="margin-top:1rem;background:<?= htmlspecialchars($_accent) ?>;border-color:<?= htmlspecialchars($_accent) ?>">
                    <?= htmlspecialchars($_adminModal['button_label']) ?>
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () { openModal('admin-conditional-modal'); });
</script>
<?php unset($_adminModal, $_accent); ?>
<?php endif; ?>
