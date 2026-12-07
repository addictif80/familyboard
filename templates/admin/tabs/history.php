<?php
$sub = $_GET['sub'] ?? 'history-emails';
$emailPages = $historyEmailsTotal > 0 ? (int)ceil($historyEmailsTotal / $historyLimit) : 1;
$notifPages = $historyNotifsTotal > 0 ? (int)ceil($historyNotifsTotal / $historyLimit) : 1;
?>
<h2>📜 Historique des envois</h2>
<p style="color:var(--text-muted);font-size:.85rem;margin-bottom:1rem">
    Tous les e-mails et notifications envoyés par le système ou déclenchés par un administrateur, toutes
    familles confondues — y compris ce qui a été envoyé avant la création de ce panneau (les deux
    journaux existent depuis le tout début de l'application).
</p>

<div class="settings-tabs">
    <button type="button" class="settings-tab-btn active" data-tab="history-emails" onclick="switchAdminSubTab('history-emails')">📧 E-mails</button>
    <button type="button" class="settings-tab-btn" data-tab="history-notifications" onclick="switchAdminSubTab('history-notifications')">📨 Notifications</button>
</div>
<script>
function switchAdminSubTab(tab) {
    document.querySelectorAll('[data-admin-subtab-panel]').forEach(p => p.classList.toggle('active', p.dataset.adminSubtabPanel === tab));
    document.querySelectorAll('.settings-tab-btn[data-tab^="history-"]').forEach(b => b.classList.toggle('active', b.dataset.tab === tab));
}
<?php if ($sub): ?>
switchAdminSubTab(<?= json_encode($sub) ?>);
<?php endif; ?>
</script>

<!-- ── E-mails ──────────────────────────────────────────────────────────── -->
<div class="settings-tab-panel active" data-admin-subtab-panel="history-emails">
    <form method="GET" action="<?= BASE_URL ?>/admin" class="card" style="padding:1rem;margin-bottom:1rem;display:flex;gap:.5rem;flex-wrap:wrap;align-items:flex-end">
        <input type="hidden" name="tab" value="history">
        <input type="hidden" name="sub" value="history-emails">
        <div class="form-group" style="margin:0">
            <label>Famille</label>
            <select name="email_family">
                <option value="">Toutes</option>
                <?php foreach ($families as $f): ?>
                    <option value="<?= (int)$f['id'] ?>" <?= (int)($_GET['email_family'] ?? 0) === (int)$f['id'] ? 'selected' : '' ?>><?= htmlspecialchars($f['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin:0">
            <label>Type</label>
            <select name="email_type">
                <option value="">Tous</option>
                <?php foreach ($historyEmailTypes as $t): ?>
                    <option value="<?= htmlspecialchars($t) ?>" <?= ($_GET['email_type'] ?? '') === $t ? 'selected' : '' ?>><?= htmlspecialchars($t) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin:0">
            <label>Statut</label>
            <select name="email_status">
                <option value="">Tous</option>
                <option value="sent" <?= ($_GET['email_status'] ?? '') === 'sent' ? 'selected' : '' ?>>Envoyé</option>
                <option value="failed" <?= ($_GET['email_status'] ?? '') === 'failed' ? 'selected' : '' ?>>Échec</option>
            </select>
        </div>
        <div class="form-group" style="margin:0">
            <label>Recherche</label>
            <input type="text" name="email_q" value="<?= htmlspecialchars($_GET['email_q'] ?? '') ?>" placeholder="Sujet, destinataire…">
        </div>
        <div class="form-group" style="margin:0">
            <label>Du</label>
            <input type="date" name="email_from" value="<?= htmlspecialchars($_GET['email_from'] ?? '') ?>">
        </div>
        <div class="form-group" style="margin:0">
            <label>Au</label>
            <input type="date" name="email_to" value="<?= htmlspecialchars($_GET['email_to'] ?? '') ?>">
        </div>
        <button type="submit" class="btn btn-primary btn-sm">Filtrer</button>
        <a href="<?= BASE_URL ?>/admin?tab=history&sub=history-emails" class="btn btn-secondary btn-sm">Réinitialiser</a>
    </form>

    <p style="color:var(--text-muted);font-size:.85rem"><?= $historyEmailsTotal ?> e-mail(s) — page <?= $historyPage ?>/<?= $emailPages ?></p>
    <table class="admin-table">
        <thead><tr><th>Date</th><th>Famille</th><th>Destinataire</th><th>Sujet</th><th>Type</th><th>Statut</th><th>Expéditeur</th><th>Aperçu</th></tr></thead>
        <tbody>
        <?php foreach ($historyEmails as $e): ?>
            <tr>
                <td><?= \App\Core\DateHelper::fromUtc($e['created_at'], 'd/m/Y H:i') ?></td>
                <td><?= $e['family_name'] ? htmlspecialchars($e['family_name']) : '<span style="color:var(--text-muted)">— (système)</span>' ?></td>
                <td><?= htmlspecialchars($e['to_name'] ?: $e['to_email']) ?><div style="font-size:.72rem;color:var(--text-muted)"><?= htmlspecialchars($e['to_email']) ?></div></td>
                <td><?= htmlspecialchars($e['subject']) ?></td>
                <td><span class="doc-tag"><?= htmlspecialchars($e['type']) ?></span></td>
                <td><?= $e['status'] === 'sent' ? '✅ Envoyé' : '❌ Échec' ?><?= $e['error_message'] ? '<div style="font-size:.72rem;color:var(--danger-text)">' . htmlspecialchars($e['error_message']) . '</div>' : '' ?></td>
                <td><?= htmlspecialchars($e['sender_name'] ?: 'Système') ?></td>
                <td><button type="button" class="btn btn-secondary btn-sm" onclick="showHistoryPreview(<?= htmlspecialchars(json_encode($e['subject'])) ?>, this)" data-body-b64="<?= base64_encode($e['body']) ?>">👁 Voir</button></td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($historyEmails)): ?>
            <tr><td colspan="8" class="empty-state">Aucun e-mail.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    <?php if ($emailPages > 1): ?>
    <div style="display:flex;gap:.5rem;margin-top:.75rem">
        <?php for ($p = 1; $p <= $emailPages; $p++): ?>
            <a href="<?= BASE_URL ?>/admin?<?= http_build_query(array_merge($_GET, ['tab' => 'history', 'sub' => 'history-emails', 'page' => $p])) ?>"
               class="btn btn-sm <?= $p === $historyPage ? 'btn-primary' : 'btn-secondary' ?>"><?= $p ?></a>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
</div>

<!-- ── Notifications ────────────────────────────────────────────────────── -->
<div class="settings-tab-panel" data-admin-subtab-panel="history-notifications">
    <form method="GET" action="<?= BASE_URL ?>/admin" class="card" style="padding:1rem;margin-bottom:1rem;display:flex;gap:.5rem;flex-wrap:wrap;align-items:flex-end">
        <input type="hidden" name="tab" value="history">
        <input type="hidden" name="sub" value="history-notifications">
        <div class="form-group" style="margin:0">
            <label>Famille</label>
            <select name="notif_family">
                <option value="">Toutes</option>
                <?php foreach ($families as $f): ?>
                    <option value="<?= (int)$f['id'] ?>" <?= (int)($_GET['notif_family'] ?? 0) === (int)$f['id'] ? 'selected' : '' ?>><?= htmlspecialchars($f['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin:0">
            <label>Type</label>
            <select name="notif_type">
                <option value="">Tous</option>
                <?php foreach ($historyNotifTypes as $t): ?>
                    <option value="<?= htmlspecialchars($t) ?>" <?= ($_GET['notif_type'] ?? '') === $t ? 'selected' : '' ?>><?= htmlspecialchars($t) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin:0">
            <label>Recherche</label>
            <input type="text" name="notif_q" value="<?= htmlspecialchars($_GET['notif_q'] ?? '') ?>" placeholder="Titre, message, destinataire…">
        </div>
        <div class="form-group" style="margin:0">
            <label>Du</label>
            <input type="date" name="notif_from" value="<?= htmlspecialchars($_GET['notif_from'] ?? '') ?>">
        </div>
        <div class="form-group" style="margin:0">
            <label>Au</label>
            <input type="date" name="notif_to" value="<?= htmlspecialchars($_GET['notif_to'] ?? '') ?>">
        </div>
        <button type="submit" class="btn btn-primary btn-sm">Filtrer</button>
        <a href="<?= BASE_URL ?>/admin?tab=history&sub=history-notifications" class="btn btn-secondary btn-sm">Réinitialiser</a>
    </form>

    <p style="color:var(--text-muted);font-size:.85rem"><?= $historyNotifsTotal ?> notification(s) — page <?= $historyPage ?>/<?= $notifPages ?></p>
    <table class="admin-table">
        <thead><tr><th>Date</th><th>Famille</th><th>Destinataire</th><th>Titre</th><th>Aperçu</th><th>Type</th><th>Lu</th></tr></thead>
        <tbody>
        <?php foreach ($historyNotifs as $n): ?>
            <tr>
                <td><?= \App\Core\DateHelper::fromUtc($n['created_at'], 'd/m/Y H:i') ?></td>
                <td><?= htmlspecialchars($n['family_name']) ?></td>
                <td><?= htmlspecialchars($n['recipient_name']) ?><div style="font-size:.72rem;color:var(--text-muted)"><?= htmlspecialchars($n['recipient_email']) ?></div></td>
                <td><?= htmlspecialchars($n['title']) ?></td>
                <td>
                    <?php if ($n['system_content_html']): ?>
                        <button type="button" class="btn btn-secondary btn-sm" onclick="showHistoryPreview(<?= htmlspecialchars(json_encode($n['title'])) ?>, this)" data-body-b64="<?= base64_encode($n['system_content_html']) ?>">👁 Voir</button>
                    <?php else: ?>
                        <span style="font-size:.82rem;color:var(--text-muted)"><?= htmlspecialchars(mb_strimwidth((string)$n['message'], 0, 100, '…')) ?></span>
                    <?php endif; ?>
                </td>
                <td><span class="doc-tag"><?= htmlspecialchars($n['type']) ?></span></td>
                <td><?= $n['is_read'] ? '✅' : '—' ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($historyNotifs)): ?>
            <tr><td colspan="7" class="empty-state">Aucune notification.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    <?php if ($notifPages > 1): ?>
    <div style="display:flex;gap:.5rem;margin-top:.75rem">
        <?php for ($p = 1; $p <= $notifPages; $p++): ?>
            <a href="<?= BASE_URL ?>/admin?<?= http_build_query(array_merge($_GET, ['tab' => 'history', 'sub' => 'history-notifications', 'page' => $p])) ?>"
               class="btn btn-sm <?= $p === $historyPage ? 'btn-primary' : 'btn-secondary' ?>"><?= $p ?></a>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
</div>

<!-- ── Modal d'aperçu HTML partagé (e-mails + notifications système) ──────── -->
<div class="modal-overlay" id="history-preview-modal" style="display:none">
    <div class="modal modal-lg">
        <div class="modal-header">
            <h3 id="history-preview-title">Aperçu</h3>
            <button onclick="closeModal('history-preview-modal')">✕</button>
        </div>
        <div class="modal-body">
            <iframe id="history-preview-iframe" sandbox="" style="width:100%;height:60vh;border:1px solid var(--border);border-radius:var(--radius-sm);background:#fff"></iframe>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('history-preview-modal')">Fermer</button>
        </div>
    </div>
</div>
<script>
function b64DecodeUnicode(str) {
    // atob() ne décode que du Latin1 — le contenu (sujets accentués, emojis...) est de l'UTF-8,
    // il faut donc repasser par un décodage pourcent-encodé pour retrouver le texte d'origine.
    return decodeURIComponent(Array.prototype.map.call(atob(str), c =>
        '%' + ('00' + c.charCodeAt(0).toString(16)).slice(-2)
    ).join(''));
}
function showHistoryPreview(title, btn) {
    document.getElementById('history-preview-title').textContent = title;
    document.getElementById('history-preview-iframe').srcdoc = b64DecodeUnicode(btn.dataset.bodyB64);
    openModal('history-preview-modal');
}
</script>
