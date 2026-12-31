<?php
$pageTitle = 'Journal parental';
$extraJs = ['tone-check.js', 'comm_log.js'];
ob_start();
?>
<div class="chat-container">
    <p style="color:var(--text-muted);font-size:.8rem;padding:.5rem 1rem 0">
        📝 Ces messages sont horodatés et ne sont ni modifiables ni supprimables depuis l'application — utile comme trace
        de communication entre parents. Chacun est scellé par une empreinte liée au précédent.
        <a href="<?= BASE_URL ?>/comm-log/export" target="_blank" style="margin-left:.5rem">⚖️ Export judiciaire (PDF)</a>
        <button type="button" id="cl-verify" class="btn btn-link" style="margin-left:.5rem;padding:0;font-size:inherit">🔒 Vérifier l'intégrité</button>
        <span id="cl-verify-result" role="status" aria-live="polite" style="margin-left:.4rem"></span>
    </p>
    <div class="chat-messages" id="chat-messages">
        <?php foreach ($messages as $msg): ?>
            <?php $isOwn = $msg['user_id'] === $user['id']; ?>
            <div class="message-row <?= $isOwn ? 'own' : '' ?>" data-id="<?= $msg['id'] ?>">
                <?php if (!$isOwn): ?>
                    <div class="user-avatar-sm" style="background:<?= htmlspecialchars($msg['user_color'] ?: '#4A90D9') ?>" title="<?= htmlspecialchars($msg['user_name']) ?>">
                        <?php if ($msg['user_avatar']): ?>
                            <img src="<?= BASE_URL . htmlspecialchars($msg['user_avatar']) ?>" alt="">
                        <?php else: ?>
                            <?= mb_substr($msg['user_name'], 0, 1) ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <div class="message-bubble <?= $isOwn ? 'bubble-own' : 'bubble-other' ?>">
                    <?php if (!$isOwn): ?>
                        <div class="message-author" style="color:<?= htmlspecialchars($msg['user_color'] ?: '#4A90D9') ?>"><?= htmlspecialchars($msg['user_name']) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($msg['audio_path'])): ?>
                        <div class="voice-msg">🎤<audio controls preload="none" src="<?= BASE_URL ?>/api/comm-log/<?= $msg['id'] ?>/audio"></audio><?php if ($msg['audio_duration']): ?><span class="voice-duration"><?= sprintf('%02d:%02d', intdiv($msg['audio_duration'], 60), $msg['audio_duration'] % 60) ?></span><?php endif; ?></div>
                    <?php endif; ?>
                    <?php if ($msg['content'] !== ''): ?>
                        <div class="message-text"><?= nl2br(htmlspecialchars($msg['content'])) ?></div>
                    <?php endif; ?>
                    <div class="message-time">
                        <?= \App\Core\DateHelper::fromUtc($msg['created_at'], 'd/m/Y H:i') ?>
                        <?php if (!empty($reads[$msg['id']])): ?>
                            · lu par <?= htmlspecialchars(implode(', ', array_column($reads[$msg['id']], 'user_name'))) ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="chat-input-bar">
        <input type="text" id="chat-input" placeholder="Votre message… (définitif, non modifiable)" maxlength="4000"
               onkeydown="if(event.key==='Enter'&&!event.shiftKey){event.preventDefault();sendCommLogMessage();}">
        <span class="voice-record-timer" id="chat-voice-timer"></span>
        <button type="button" class="voice-record-btn" id="chat-voice-btn" title="Message vocal">🎤</button>
        <button onclick="sendCommLogMessage()" class="btn btn-primary">➤</button>
    </div>
</div>

<script nonce="<?= \App\Core\Csp::nonce() ?>">
const LAST_MSG_ID = <?= json_encode($lastId) ?>;
const CURRENT_USER_ID = <?= json_encode($user['id']) ?>;
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
