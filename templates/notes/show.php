<?php
use App\Core\Session;

$pageTitle = $note['title'] !== '' ? $note['title'] : 'Note';
$extraCss  = ['quill.snow.css'];
$extraJs   = ['quill.min.js', 'notes.js'];
$isOwner   = (int)$note['user_id'] === (int)Session::user()['id'];
ob_start();
?>
<div class="note-editor-container" data-note-id="<?= (int)$note['id'] ?>" data-is-owner="<?= $isOwner ? '1' : '0' ?>">
    <div class="note-editor-toolbar">
        <a href="<?= BASE_URL ?>/notes" class="btn btn-secondary btn-sm">← Notes</a>
        <div class="note-editor-toolbar-actions">
            <button class="btn btn-secondary btn-sm" id="note-pin-btn" data-on-click="toggleNotePin()">
                <?= $note['pinned'] ? '📌 Épinglée' : '📌 Épingler' ?>
            </button>
            <?php if ($isOwner): ?>
                <button class="btn btn-secondary btn-sm" data-on-click="openModal('note-share-modal')">🤝 Partager</button>
                <button class="btn btn-danger btn-sm" data-on-click="deleteNote()">🗑 Supprimer</button>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$isOwner): ?>
        <p class="note-shared-banner">🤝 Note partagée par <strong><?= htmlspecialchars($note['author_name']) ?></strong> — vous pouvez la modifier.</p>
    <?php elseif (!empty($note['members'])): ?>
        <p class="note-shared-banner">🤝 Partagée avec :
            <?php foreach ($note['members'] as $m): ?>
                <?= \App\Core\Avatar::html($m['avatar'], $m['color'], $m['name'], 'user-avatar-xs') ?> <?= htmlspecialchars($m['name']) ?>
            <?php endforeach; ?>
        </p>
    <?php endif; ?>

    <input type="text" id="note-title-input" placeholder="Titre" value="<?= htmlspecialchars($note['title']) ?>">
    <div class="post-quill-wrap u-mt-md">
        <div id="note-quill-editor"><?= $note['content'] ?></div>
    </div>
    <div id="note-save-status" class="note-save-status"></div>
</div>

<?php if ($isOwner): ?>
<?php \App\Core\Ui::modalStart('note-share-modal', 'Partager cette note'); ?>
            <p class="u-muted-sm u-mt-0">Les membres sélectionnés pourront lire et modifier cette note.</p>
            <div class="member-picker" id="note-member-picker">
                <?php $sharedIds = array_column($note['members'], 'id'); ?>
                <?php foreach ($members as $m): ?>
                    <label class="member-pick-item">
                        <input type="checkbox" class="note-member-cb" value="<?= (int)$m['id'] ?>" <?= in_array((int)$m['id'], $sharedIds, true) ? 'checked' : '' ?>>
                        <?= \App\Core\Avatar::html($m['avatar'] ?? null, $m['color'], $m['name'], 'user-avatar-xs') ?>
                        <?= htmlspecialchars($m['name']) ?>
                    </label>
                <?php endforeach; ?>
                <?php if (empty($members)): ?>
                    <p class="empty-state">Aucun autre membre dans la famille.</p>
                <?php endif; ?>
            </div>
<?php \App\Core\Ui::modalFooter(); ?>
            <button class="btn btn-secondary" data-on-click="closeModal('note-share-modal')">Annuler</button>
            <button class="btn btn-primary" data-on-click="saveNoteShare()">Enregistrer</button>
<?php \App\Core\Ui::modalEnd(); ?>
<?php endif; ?>

<?php
$content = ob_get_clean();
require BASE_PATH . '/templates/layout.php';
