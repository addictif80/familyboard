<?php
/**
 * Modale conditionnelle de l'admin (voir Admin > Modales conditionnelles). Contrairement à la
 * mise en avant ABHD (templates/partials/abhd_spotlight_modal.php, affichée une seule fois par
 * connexion), celle-ci est réévaluée à CHAQUE visite du tableau de bord, indépendamment de la
 * connexion — fermable à chaque fois (bouton ✕), mais réapparaît dès qu'on revient sur le
 * tableau de bord tant que ses conditions tiennent toujours, sans jamais attendre une
 * reconnexion. Voir templates/partials/admin_modal_blocking.php pour l'équivalent bloquant,
 * réévalué lui sur TOUTE page (pas seulement le tableau de bord) et jamais fermable.
 */
$_adminModal = \App\Models\AdminModal::eligibleModalForUser($user, $family);
if ($_adminModal):
    $_accent = $_adminModal['accent_color'] ?: 'var(--primary)';
?>
<div class="modal-overlay" id="admin-conditional-modal" style="display:none">
    <div class="modal" style="max-width:460px;border-top:4px solid <?= htmlspecialchars($_accent) ?>">
        <div class="modal-header">
            <span><?= $_adminModal['icon'] ? htmlspecialchars($_adminModal['icon']) . ' ' : '' ?><?= htmlspecialchars($_adminModal['title']) ?></span>
            <button data-on-click="closeModal('admin-conditional-modal')">✕</button>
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
<script nonce="<?= \App\Core\Csp::nonce() ?>">
document.addEventListener('DOMContentLoaded', function () { openModal('admin-conditional-modal'); });
</script>
<?php unset($_adminModal, $_accent); ?>
<?php endif; ?>
