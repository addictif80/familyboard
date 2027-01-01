<?php
$pageTitle = 'Liste de cadeaux';
ob_start();
?>
<?php
use App\Core\Ui;
if ($child) { $bannerFamilyId = (int)$child['family_id']; ?>
<div class="pub-page pub-page-banner"><?php require BASE_PATH . '/templates/partials/public_signup_banner.php'; ?></div>
<?php }
if (!$child) {
    Ui::publicInvalid('Lien invalide', 'Ce lien de liste de cadeaux n\'existe pas. Contactez la famille pour en obtenir un nouveau.', '🎁');
} else {
    Ui::publicStart('Liste de cadeaux de ' . $child['name'], '🎁', $family['name'] ?? 'Famille', ['width' => 'lg']);
    Ui::note('Cliquez sur « Je le prends » pour réserver un cadeau : les autres visiteurs voient aussitôt qu\'il n\'est plus disponible, pour éviter les doublons. <strong>La famille ne voit jamais ce qui a été réservé</strong> : la surprise est garantie !', '🎁');
    ?>
    <div id="wishlist-child-items" class="gift-grid">
        <?php foreach ($items as $item): $reserved = !empty($item['reservation_token']); ?>
            <div class="card gift-card <?= $reserved ? 'is-reserved' : '' ?>" data-item-id="<?= $item['id'] ?>">
                <?php if ($item['image_path']): ?><img src="<?= BASE_URL ?>/wishlist/<?= (int)$item['id'] ?>/image" alt="" class="birth-item-img"><?php endif; ?>
                <strong><?= htmlspecialchars($item['title']) ?></strong>
                <?php if ($item['price']): ?><div class="u-muted-sm"><?= number_format((float)$item['price'], 2, ',', ' ') ?> €</div><?php endif; ?>
                <?php if ($item['description']): ?><div class="u-fs-85"><?= nl2br(htmlspecialchars($item['description'])) ?></div><?php endif; ?>
                <div class="gift-actions">
                    <?php if ($item['url']): ?><a class="btn btn-secondary btn-sm" href="<?= htmlspecialchars($item['url']) ?>" target="_blank" rel="noopener noreferrer nofollow">🔗 Voir le produit</a><?php endif; ?>
                    <div class="item-status">
                        <?php if ($reserved): ?>
                            <span class="u-danger">🎁 Réservé par <?= htmlspecialchars($item['reserved_by_name']) ?></span>
                        <?php else: ?>
                            <button class="btn btn-primary btn-sm" data-on-click="reserveChildWishlistItem(<?= $item['id'] ?>)">Je le prends</button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if (empty($items)): ?>
            <?php Ui::emptyState('🎁', 'La liste est encore vide', 'Revenez bientôt : la famille ajoute ses envies.', '', extraClass: 'empty-state-wide'); ?>
        <?php endif; ?>
    </div>
    <?php Ui::publicEnd('Liste partagée avec FamilyBoard');
}
?>

<style>
/* minmax(0, 1fr) et non 1fr seul : un 1fr "nu" a un minimum implicite de auto, donc une
   colonne ne rétrécit jamais sous la taille de son contenu (titre long, image...) — c'est ce
   qui faisait déborder la dernière colonne hors du cadre blanc plutôt que de s'y adapter. */
.gift-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1rem; }
.gift-card { padding: 1rem; display: flex; flex-direction: column; gap: .5rem; }
.gift-card.is-reserved { opacity: .6; }
.pub-page-banner { padding-bottom: 0; }
.gift-grid > .card { min-width: 0; animation: fbFadeInUp .4s cubic-bezier(.2,1.4,.3,1) both; }
.gift-grid > .card:nth-child(4n+1) { animation-delay: .02s; }
.gift-grid > .card:nth-child(4n+2) { animation-delay: .06s; }
.gift-grid > .card:nth-child(4n+3) { animation-delay: .1s; }
.gift-grid > .card:nth-child(4n+4) { animation-delay: .14s; }
@media (prefers-reduced-motion: reduce) { .gift-grid > .card { animation: none; } }
.gift-actions { display: flex; align-items: center; gap: .5rem; margin-top: auto; }
.gift-actions .btn, .gift-actions .item-status { flex: 1; min-width: 0; }
.gift-actions .item-status button { width: 100%; }
@media (max-width: 900px) { .gift-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 560px) { .gift-grid { grid-template-columns: minmax(0, 1fr); } }
</style>

<script nonce="<?= \App\Core\Csp::nonce() ?>">
const LIST_TOKEN = <?= json_encode($params['token'] ?? '') ?>;
const STORAGE_KEY = 'fb-child-wishlist-reservations-' + LIST_TOKEN;

function myReservations() {
    try { return JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}'); } catch (e) { return {}; }
}
function saveMyReservation(itemId, token) {
    const map = myReservations();
    map[itemId] = token;
    try { localStorage.setItem(STORAGE_KEY, JSON.stringify(map)); } catch (e) {}
}
function forgetMyReservation(itemId) {
    const map = myReservations();
    delete map[itemId];
    try { localStorage.setItem(STORAGE_KEY, JSON.stringify(map)); } catch (e) {}
}

function renderMyReservations() {
    const map = myReservations();
    Object.keys(map).forEach(itemId => {
        const card = document.querySelector(`[data-item-id="${itemId}"] .item-status`);
        if (card && card.querySelector('button')) {
            card.innerHTML = '<span style="color:var(--success)">✅ Réservé par vous</span> '
                + `<button class="btn btn-secondary btn-sm" data-on-click="unreserveChildWishlistItem(${itemId})">Annuler</button>`;
        }
    });
}
renderMyReservations();

async function reserveChildWishlistItem(itemId) {
    const name = prompt('Votre prénom (pour que les autres visiteurs sachent qui a réservé) :');
    if (!name || !name.trim()) return;
    const res = await fetch(`${BASE_URL}/liste-cadeaux/${LIST_TOKEN}/items/${itemId}/reserve`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ name: name.trim() }),
    }).then(r => r.json());
    if (res.success) {
        saveMyReservation(itemId, res.reservation_token);
        window.location.reload();
    } else {
        alert(res.error || 'Erreur.');
        window.location.reload();
    }
}

async function unreserveChildWishlistItem(itemId) {
    const map = myReservations();
    const token = map[itemId];
    if (!token) return;
    const res = await fetch(`${BASE_URL}/liste-cadeaux/${LIST_TOKEN}/items/${itemId}/unreserve`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ reservation_token: token }),
    }).then(r => r.json());
    if (res.success) forgetMyReservation(itemId);
    window.location.reload();
}
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
