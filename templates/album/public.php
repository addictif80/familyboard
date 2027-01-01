<?php
$pageTitle = $album['title'] ?? 'Album partagé';
$publicToken = $params['token'] ?? '';
$extraJs = ['album-public.js'];
ob_start();
?>
<?php
use App\Core\Ui;
if ($album) { $bannerFamilyId = (int)$album['family_id']; ?>
<div class="pub-page pub-page-banner"><?php require BASE_PATH . '/templates/partials/public_signup_banner.php'; ?></div>
<?php }
if (!$album) {
    Ui::publicInvalid('Lien invalide ou révoqué', 'Ce lien de partage d\'album n\'est plus valable. Demandez-en un nouveau à la famille.', '🖼️');
} else {
    Ui::publicStart($album['title'], '🖼️', trim(($album['description'] ? $album['description'] . ' · ' : '') . 'Partagé par ' . $album['user_name']), ['width' => 'lg']);
    if ($link['allow_upload']) { ?>
    <div class="album-public-upload">
        <div class="form-group">
            <label for="ap-uploader-name">Votre nom (optionnel)</label>
            <input type="text" id="ap-uploader-name" placeholder="Votre nom" maxlength="100">
        </div>
        <label class="btn btn-primary" for="ap-photo-input">
            📷 Ajouter une photo
            <input type="file" id="ap-photo-input" accept="image/*" hidden>
        </label>
    </div>
    <?php } ?>
    <div class="album-photo-grid" id="ap-photo-grid">
        <?php foreach ($photos as $photo): ?>
            <div class="album-photo">
                <img src="<?= BASE_URL ?>/album/<?= htmlspecialchars($publicToken) ?>/photo/<?= (int)$photo['id'] ?>" alt="" loading="lazy" data-on-click="apViewPhoto(this.src)">
                <div class="album-photo-meta">● <?= htmlspecialchars($photo['user_name'] ?? $photo['uploader_name'] ?? 'Invité') ?></div>
            </div>
        <?php endforeach; ?>
        <?php if (empty($photos)): ?>
            <?php Ui::emptyState('📷', 'Aucune photo pour l\'instant', $link['allow_upload'] ? 'Soyez le premier à en ajouter une !' : '', '', extraClass: 'empty-state-wide'); ?>
        <?php endif; ?>
    </div>
    <div class="modal-overlay" id="ap-lightbox" style="display:none" data-on-click="closeModal('ap-lightbox')">
        <img id="ap-lightbox-img" src="" alt="" class="ap-lightbox-img">
    </div>
    <?php Ui::publicEnd('Album partagé avec FamilyBoard');
}
?>

<style>
.pub-page-banner { padding-bottom: 0; }
.album-public-upload { display:flex; align-items:flex-end; gap:1rem; flex-wrap:wrap; padding-bottom:1rem; border-bottom:1px solid var(--border); }
.album-photo-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(150px,1fr)); gap:.75rem; }
.album-photo {
    border-radius:10px; overflow:hidden; background:var(--card-bg); border:1px solid var(--border);
    animation: fbFadeInUp .4s cubic-bezier(.2,1.4,.3,1) both;
    transition: transform .2s cubic-bezier(.2,1.4,.3,1), box-shadow .2s ease;
}
.album-photo:hover { transform: translateY(-3px) scale(1.02); box-shadow: var(--shadow-lg); }
.album-photo img { width:100%; aspect-ratio:1; object-fit:cover; cursor:pointer; display:block; }
@media (prefers-reduced-motion: reduce) { .album-photo { animation: none; } }
.album-photo-meta { padding:.35rem .5rem; font-size:.72rem; color:var(--text-muted); }
#ap-lightbox { background:rgba(0,0,0,.85); display:flex; align-items:center; justify-content:center; }
.ap-lightbox-img { max-width:92vw; max-height:92vh; border-radius:8px; }
</style>

<script nonce="<?= \App\Core\Csp::nonce() ?>">
const AP_TOKEN = <?= json_encode($publicToken) ?>;
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
