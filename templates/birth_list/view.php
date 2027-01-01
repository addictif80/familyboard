<?php
$pageTitle = 'Liste de naissance';
ob_start();
?>
<?php
use App\Core\Ui;
if ($list) { $bannerFamilyId = (int)$list['family_id']; ?>
<div class="pub-page pub-page-banner"><?php require BASE_PATH . '/templates/partials/public_signup_banner.php'; ?></div>
<?php }
if (!$list) {
    Ui::publicInvalid('Lien invalide', 'Ce lien de liste de naissance n\'existe pas. Contactez la famille pour en obtenir un nouveau.', '🍼');
} else {
    Ui::publicStart('Liste de naissance', '🍼', $family['name'] ?? 'Famille', ['width' => 'lg']);
    Ui::note('Cliquez sur « Je le prends » pour réserver un cadeau : les autres visiteurs voient aussitôt qu\'il n\'est plus disponible, pour éviter les doublons. <strong>Les parents ne voient jamais ce qui a été réservé</strong> : la surprise est garantie !', '🎁');
    ?>
    <div id="birth-list-items" class="birth-list-grid">
        <?php foreach ($items as $item): $reserved = !empty($item['reserved_at']); ?>
            <div class="card birth-item <?= $reserved ? 'is-reserved' : '' ?>" data-item-id="<?= $item['id'] ?>">
                <?php if ($item['image_path']): ?><img src="<?= BASE_URL ?>/liste-naissance/items/<?= (int)$item['id'] ?>/image" alt="" class="birth-item-img"><?php endif; ?>
                <strong><?= htmlspecialchars($item['title']) ?></strong>
                <?php if ($item['price']): ?><div class="u-muted-sm"><?= number_format((float)$item['price'], 2, ',', ' ') ?> €</div><?php endif; ?>
                <?php if ($item['notes']): ?><div class="u-fs-85"><?= nl2br(htmlspecialchars($item['notes'])) ?></div><?php endif; ?>
                <?php if ($item['url']): ?><a href="<?= htmlspecialchars($item['url']) ?>" target="_blank" rel="noopener" class="u-fs-85">🔗 Voir le produit</a><?php endif; ?>
                <div class="item-status">
                    <?php if ($reserved): ?>
                        <span class="u-danger">🎁 Réservé par <?= htmlspecialchars($item['reserved_by_name']) ?></span>
                    <?php else: ?>
                        <button class="btn btn-primary btn-sm" data-on-click="reserveItem(<?= $item['id'] ?>)">Je le prends</button>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if (empty($items)): ?>
            <?php Ui::emptyState('🧸', 'La liste est encore vide', 'Revenez bientôt : la famille ajoute ses envies.', '', extraClass: 'empty-state-wide'); ?>
        <?php endif; ?>
    </div>
    <?php Ui::publicEnd('Liste partagée avec FamilyBoard');
}
?>

<style>
.birth-list-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(220px,1fr)); gap:1rem; }
.birth-item { padding:1rem; display:flex; flex-direction:column; gap:.5rem; animation:fbFadeInUp .4s cubic-bezier(.2,1.4,.3,1) both; }
.birth-item.is-reserved { opacity:.6; }
.birth-item-img { width:100%; aspect-ratio:1; object-fit:cover; border-radius:8px; }
.birth-item .item-status { margin-top:auto; font-size:.85rem; }
.birth-item .item-status .btn { width:100%; }
.pub-page-banner { padding-bottom:0; }
@media (prefers-reduced-motion: reduce) { .birth-item { animation:none; } }
</style>

<script nonce="<?= \App\Core\Csp::nonce() ?>">
const LIST_TOKEN = <?= json_encode($params['token'] ?? '') ?>;
const STORAGE_KEY = 'fb-birth-list-reservations';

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
                + `<button class="btn btn-secondary btn-sm" data-on-click="unreserveItem(${itemId})">Annuler</button>`;
        }
    });
}
renderMyReservations();

async function reserveItem(itemId) {
    const name = prompt('Votre prénom (pour que la famille et les autres visiteurs sachent qui a réservé) :');
    if (!name || !name.trim()) return;
    const res = await fetch(`${BASE_URL}/liste-naissance/${LIST_TOKEN}/items/${itemId}/reserve`, {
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

async function unreserveItem(itemId) {
    const map = myReservations();
    const token = map[itemId];
    if (!token) return;
    const res = await fetch(`${BASE_URL}/liste-naissance/${LIST_TOKEN}/items/${itemId}/unreserve`, {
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
