<?php
$pageTitle = 'Notes';
$extraJs   = ['notes.js'];
ob_start();
?>
<div class="notes-container">
    <div class="notes-toolbar">
        <h2 class="u-m-0">🗒️ Notes</h2>
        <button class="btn btn-primary" data-quick-add data-on-click="createNote()">+ Nouvelle note</button>
    </div>

    <?php if (empty($notes)): ?>
        <p class="empty-state">Aucune note pour l'instant. Les notes sont personnelles : seules celles que vous
            partagez explicitement avec un membre lui sont visibles.</p>
    <?php else: ?>
        <div class="notes-grid">
            <?php foreach ($notes as $n): ?>
                <a class="note-card" href="<?= BASE_URL ?>/notes/<?= (int)$n['id'] ?>">
                    <div class="note-card-head">
                        <div class="note-card-title">
                            <?= $n['pinned'] ? '📌 ' : '' ?><?= htmlspecialchars($n['title'] !== '' ? $n['title'] : 'Sans titre') ?>
                        </div>
                    </div>
                    <div class="note-card-snippet"><?= htmlspecialchars(mb_strimwidth(trim(strip_tags($n['content'])), 0, 140, '…')) ?></div>
                    <div class="note-card-footer">
                        <span class="note-card-date"><?= \App\Core\DateHelper::fromUtc($n['updated_at'], 'd/m/Y H:i') ?></span>
                        <?php if (!$n['is_owner']): ?>
                            <span class="note-card-shared-by">Partagée par <?= htmlspecialchars($n['author_name']) ?></span>
                        <?php elseif (!empty($n['members'])): ?>
                            <span class="note-card-shared-by">🤝 Partagée (<?= count($n['members']) ?>)</span>
                        <?php endif; ?>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
require BASE_PATH . '/templates/layout.php';
