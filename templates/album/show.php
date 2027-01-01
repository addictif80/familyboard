<?php
$pageTitle = $album['title'];
$extraJs = ['wizard.js', 'album.js'];
ob_start();

use App\Core\Ui;
?>
<div class="album-header">
    <a href="<?= BASE_URL ?>/albums" class="btn-text">← Tous les albums</a>
    <div class="album-header-row">
        <div>
            <h2 style="margin:.25rem 0"><?= htmlspecialchars($album['title']) ?></h2>
            <?php if ($album['description']): ?><p style="color:var(--text-muted);margin:0 0 .25rem"><?= nl2br(htmlspecialchars($album['description'])) ?></p><?php endif; ?>
            <span class="album-meta">Créé par <?= htmlspecialchars($album['user_name']) ?><?php if (!empty($album['custody_schedule_ids'])): ?> · 🔒 Partagé avec le co-parent<?php endif; ?></span>
        </div>
        <?php if ($canManage): ?>
        <div class="album-header-actions">
            <select class="album-wall-scope-select" title="Afficher dans l'onglet Photos du mur" data-on-change="albumSetWallScope(<?= (int)$album['id'] ?>, this.value)">
                <option value="" <?= empty($album['wall_scope']) ? 'selected' : '' ?>>🚫 Pas sur le mur</option>
                <option value="family" <?= ($album['wall_scope'] ?? '') === 'family' ? 'selected' : '' ?>>🏠 Mur — Famille</option>
                <option value="personal" <?= ($album['wall_scope'] ?? '') === 'personal' ? 'selected' : '' ?>>🙋 Mur — Amis</option>
                <option value="network" <?= ($album['wall_scope'] ?? '') === 'network' ? 'selected' : '' ?>>🤝 Mur — Familles amies</option>
            </select>
            <button class="btn btn-secondary btn-sm" data-on-click="albumOpenEditModal(<?= (int)$album['id'] ?>, <?= htmlspecialchars(json_encode($album['title']), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($album['description'] ?? ''), ENT_QUOTES) ?>)">Renommer</button>
            <?php if ($user['role'] === 'admin'): ?>
            <button class="btn btn-secondary btn-sm" data-on-click="albumOpenShareModal(<?= (int)$album['id'] ?>, <?= htmlspecialchars(json_encode($album['custody_schedule_ids'] ?? '')) ?>)">Partager</button>
            <button class="btn btn-secondary btn-sm" data-on-click="albumOpenPublicLinkModal(<?= (int)$album['id'] ?>, <?= htmlspecialchars(json_encode($shareLink ?: null), ENT_QUOTES) ?>)">🔗 Lien public</button>
            <?php endif; ?>
            <button class="btn btn-danger btn-sm" data-on-click="albumDelete(<?= (int)$album['id'] ?>)">Supprimer l'album</button>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canManage): ?>
<div class="card album-upload-card">
    <form method="POST" action="<?= BASE_URL ?>/albums/<?= (int)$album['id'] ?>/photos" enctype="multipart/form-data"><?= \App\Core\Csrf::field() ?>
        <label class="btn btn-secondary" for="album-photo-input">
            📷 Ajouter des photos
            <input type="file" id="album-photo-input" name="image" accept="image/*" style="display:none" data-on-change="fb.submitForm(this)">
        </label>
    </form>
</div>
<?php endif; ?>

<div class="album-photo-grid">
    <?php foreach ($photos as $photo): ?>
        <?php
            $canDeletePhoto = $user['role'] === 'admin' || (int)$photo['user_id'] === (int)$user['id'];
            $photoAuthor = $photo['user_name'] ?? $photo['uploader_name'] ?? 'Invité';
            $photoColor  = $photo['user_color'] ?? '#95A5A6';
        ?>
        <div class="album-photo">
            <img src="<?= BASE_URL . htmlspecialchars($photo['image_path']) ?>" alt="" loading="lazy" data-on-click="albumViewPhoto(this.src)">
            <div class="album-photo-meta">
                <span title="<?= htmlspecialchars($photoAuthor) ?>" style="color:<?= htmlspecialchars($photoColor) ?>">● <?= htmlspecialchars($photoAuthor) ?></span>
                <?php if ((int)$photo['user_id'] === (int)$user['id']): ?>
                    <button class="album-photo-delete" data-on-click="openShareToWallModal(<?= (int)$photo['id'] ?>)" title="Partager sur le mur">📤</button>
                <?php endif; ?>
                <?php if ($canDeletePhoto): ?>
                    <button class="album-photo-delete" data-on-click="albumDeletePhoto(<?= (int)$photo['id'] ?>, this)" title="Supprimer">✕</button>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if (empty($photos)): ?>
        <div class="empty-state-card">
            <p>📷 Aucune photo pour l'instant.</p>
        </div>
    <?php endif; ?>
</div>

<!-- Edit album modal -->
<?php Ui::wizardStart('album-edit-modal', 'Renommer l\'album', 'albumSaveEdit()', ['icon' => '🖼️']); ?>
<input type="hidden" id="album-edit-id">
<?php Ui::wizardStep('Comment s\'appelle l\'album ?', '', 'Album'); ?>
<div class="form-group">
                <label for="album-edit-title">Titre</label>
                <input type="text" id="album-edit-title" data-recap="Titre">
            </div>
<div class="form-group">
                <label for="album-edit-description">Description (optionnel)</label>
                <textarea id="album-edit-description" rows="2" data-recap="Description"></textarea>
            </div>
<?php Ui::wizardEnd(); ?>
<!-- Share modal (admin only) -->
<div class="modal-overlay" id="album-share-modal" style="display:none">
    <div class="modal">
        <div class="modal-header">
            <h3>🔒 Partager avec le co-parent</h3>
            <button data-on-click="closeModal('album-share-modal')">✕</button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="album-share-id">
            <p class="u-muted-sm">Le co-parent ayant accès au planning de garde sélectionné pourra voir cet album et y ajouter ses propres photos (il ne pourra pas les modifier ni les supprimer).</p>
            <div class="form-group">
                <label>Enfant(s)</label>
                <?php if (empty($schedules)): ?>
                    <p class="u-muted-sm">Aucun planning de garde configuré pour l'instant.</p>
                <?php endif; ?>
                <?php foreach ($schedules as $s): ?>
                    <label class="radio-option">
                        <input type="checkbox" class="album-share-child-cb" value="<?= (int)$s['id'] ?>">
                        <span><?= htmlspecialchars($s['child_name']) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" data-on-click="closeModal('album-share-modal')">Annuler</button>
            <button class="btn btn-primary" data-on-click="albumSaveShare()">Enregistrer</button>
        </div>
    </div>
</div>

<!-- Public link modal (admin only) -->
<div class="modal-overlay" id="album-public-link-modal" style="display:none">
    <div class="modal">
        <div class="modal-header">
            <h3>🔗 Lien public</h3>
            <button data-on-click="closeModal('album-public-link-modal')">✕</button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="album-public-link-album-id">
            <p class="u-muted-sm">Toute personne disposant de ce lien peut voir les photos de l'album, sans avoir de compte FamilyBoard. Vous pouvez l'autoriser à ajouter ses propres photos.</p>

            <div id="album-public-link-inactive">
                <div class="form-group album-public-link-checkbox">
                    <label><input type="checkbox" id="album-public-link-allow-upload-new"> Autoriser l'ajout de photos par le destinataire</label>
                </div>
                <button class="btn btn-primary btn-sm" data-on-click="albumGeneratePublicLink()">Générer un lien public</button>
            </div>

            <div id="album-public-link-active" style="display:none">
                <div class="form-group">
                    <label>Lien à partager</label>
                    <div style="display:flex;gap:.5rem">
                        <input type="text" id="album-public-link-url" readonly class="u-flex-1">
                        <button class="btn btn-secondary btn-sm" data-on-click="albumCopyPublicLink()">Copier</button>
                    </div>
                </div>
                <div class="form-group album-public-link-checkbox">
                    <label><input type="checkbox" id="album-public-link-allow-upload" data-on-change="albumToggleAllowUpload()"> Autoriser l'ajout de photos par le destinataire</label>
                </div>
                <button class="btn btn-danger btn-sm" data-on-click="albumRevokePublicLink()">Révoquer le lien</button>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" data-on-click="closeModal('album-public-link-modal')">Fermer</button>
        </div>
    </div>
</div>

<!-- Share to wall modal -->
<?php Ui::wizardStart('album-share-to-wall-modal', '📤 Partager sur le mur', 'confirmShareToWall()', []); ?>
<input type="hidden" id="share-to-wall-photo-id">
<?php Ui::wizardStep('Que publier sur le mur ?', 'Une légende et la visibilité.', 'Publication'); ?>
<div class="form-group">
                <label for="share-to-wall-caption">Légende (optionnel)</label>
                <textarea id="share-to-wall-caption" rows="2" data-recap="Légende"></textarea>
            </div>
<div class="form-group">
                <label for="share-to-wall-scope">Visible par</label>
                <select id="share-to-wall-scope" data-recap="Visible par">
                    <option value="personal">🙋 Amis (mes abonnés)</option>
                    <option value="family">🏠 Ma famille</option>
                    <option value="network">🤝 Familles amies</option>
                </select>
            </div>
<?php Ui::wizardEnd(); ?>
<!-- Lightbox -->
<div class="modal-overlay" id="album-lightbox" style="display:none" data-on-click="closeModal('album-lightbox')">
    <img id="album-lightbox-img" src="" alt="" style="max-width:92vw;max-height:92vh;border-radius:8px">
</div>

<style>
.album-header { margin-bottom: 1rem; }
.album-header-row { display:flex; justify-content:space-between; align-items:flex-start; gap:1rem; flex-wrap:wrap; margin-top:.5rem; }
.album-header-actions { display:flex; gap:.5rem; flex-wrap:wrap; align-items:center; }
.album-wall-scope-select { padding:.4rem .6rem; border-radius:8px; border:1px solid var(--border); background:var(--card-bg); color:var(--text); font-size:.8rem; }
.album-upload-card { padding:1rem; margin-bottom:1rem; }
.album-meta { font-size:.8rem; color:var(--text-muted); }
.album-photo-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(160px,1fr)); gap:.75rem; }
.album-photo {
    position:relative; border-radius:10px; overflow:hidden; background:var(--card-bg); border:1px solid var(--border);
    animation: fbFadeInUp .4s cubic-bezier(.2,1.4,.3,1) both;
    transition: transform .2s cubic-bezier(.2,1.4,.3,1), box-shadow .2s ease;
}
.album-photo:hover { transform: translateY(-3px) scale(1.02); box-shadow: var(--shadow-lg); }
.album-photo img { width:100%; aspect-ratio:1; object-fit:cover; cursor:pointer; display:block; }
.album-photo-meta { display:flex; justify-content:space-between; align-items:center; padding:.35rem .5rem; font-size:.72rem; }
.album-photo-delete { background:none; border:none; color:var(--text-muted); cursor:pointer; font-size:.85rem; transition: transform .15s cubic-bezier(.3,1.5,.5,1), color .15s; }
.album-photo-delete:hover { color:var(--danger); transform: scale(1.15); }
@media (prefers-reduced-motion: reduce) { .album-photo { animation: none; } }
#album-lightbox { background:rgba(0,0,0,.85); display:flex; align-items:center; justify-content:center; }
</style>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
