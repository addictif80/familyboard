<div class="post-card" id="post-<?= $post['id'] ?>" data-post-id="<?= $post['id'] ?>">
    <div class="post-header">
        <?= \App\Core\Avatar::html($post['user_avatar'], $post['user_color'], $post['user_name']) ?>
        <div class="post-meta">
            <strong><?= htmlspecialchars($post['user_name']) ?></strong>
            <?php if (($post['post_type'] ?? 'personal') === 'family'): ?>
                <span class="badge-custom" title="Publié au nom de la famille">🏠 Famille</span>
            <?php elseif (($post['post_type'] ?? 'personal') === 'network'): ?>
                <span class="badge-custom" title="Visible par les familles amies">🤝 Familles amies</span>
            <?php endif; ?>
            <span class="post-date"><?= \App\Core\DateHelper::fromUtc($post['created_at'], 'd/m/Y \à H:i') ?></span>
        </div>
        <?php if ($post['user_id'] === $user['id'] || $user['role'] === 'admin'): ?>
            <div class="post-actions-btns">
                <button class="btn-icon-sm" title="Modifier"
                    data-on-click="openEditPost(<?= htmlspecialchars(json_encode(['id' => $post['id'], 'content' => $post['content']])) ?>)">✏️</button>
                <form method="POST" action="<?= BASE_URL ?>/wall/<?= $post['id'] ?>/delete" class="post-delete" data-on-submit="return confirmSubmit(this,'Supprimer ce post ?')"><?= \App\Core\Csrf::field() ?>
                    <button type="submit" class="btn-icon-sm">🗑</button>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($post['content']): ?>
        <div class="post-content ql-content">
            <?php if (str_starts_with(ltrim($post['content']), '<')): ?>
                <?= $post['content'] ?>
            <?php else: ?>
                <?= nl2br(htmlspecialchars($post['content'])) ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($post['image_path']): ?>
        <div class="post-image">
            <img src="<?= BASE_URL . htmlspecialchars($post['image_path']) ?>" alt="Photo" loading="lazy" data-on-click="openLightbox(this.src)">
        </div>
    <?php endif; ?>

    <div class="post-footer">
        <button class="reaction-btn <?= $post['user_reaction'] ? 'reacted' : '' ?>"
                data-on-click="toggleReaction(<?= $post['id'] ?>, this)"
                data-count="<?= $post['reaction_count'] ?>">
            <span class="heart" aria-hidden="true">❤️</span> <span class="reaction-count"><?= $post['reaction_count'] ?></span>
        </button>
        <button class="comment-toggle-btn" data-on-click="toggleComments(<?= $post['id'] ?>)">
            💬 <?= $post['comment_count'] ?> commentaire<?= $post['comment_count'] != 1 ? 's' : '' ?>
        </button>
    </div>

    <div class="comments-section" id="comments-<?= $post['id'] ?>" style="display:none">
        <div class="comments-list" id="comment-list-<?= $post['id'] ?>">
            <?php foreach ($post['comments'] as $comment): ?>
                <div class="comment-item">
                    <?= \App\Core\Avatar::html($comment['user_avatar'] ?? null, $comment['user_color'], $comment['user_name'], 'user-avatar-sm') ?>
                    <div class="comment-body">
                        <strong><?= htmlspecialchars($comment['user_name']) ?></strong>
                        <p><?= nl2br(htmlspecialchars($comment['content'])) ?></p>
                        <small><?= \App\Core\DateHelper::fromUtc($comment['created_at'], 'd/m \à H:i') ?></small>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="comment-form">
            <input type="text" placeholder="Ajouter un commentaire…" class="comment-input"
                   id="comment-input-<?= $post['id'] ?>"
                   data-on-keydown="addComment(<?= $post['id'] ?>)" data-key="Enter">
            <button data-on-click="addComment(<?= $post['id'] ?>)" class="btn btn-sm btn-primary">Envoyer</button>
        </div>
    </div>
</div>
