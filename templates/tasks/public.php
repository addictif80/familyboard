<?php
$pageTitle = $list ? $list['name'] : 'Liste introuvable';
ob_start();
?>
<?php
use App\Core\Ui;
if (!$list) {
    Ui::publicInvalid('Lien introuvable', 'Ce lien de partage est invalide ou a été révoqué.', '🔗');
} else {
    Ui::publicStart($list['name'], $list['type'] === 'shopping' ? '🛒' : '✅', 'Cochez ou décochez un élément : la liste de la famille se met à jour immédiatement.', ['width' => 'sm']);
    echo '<ul id="public-task-list" class="public-list"></ul>';
    Ui::publicEnd('Liste partagée en direct avec FamilyBoard');
}
?>
<?php if ($list): ?>
<script nonce="<?= \App\Core\Csp::nonce() ?>">
const SHARE_TOKEN = <?= json_encode($token) ?>;

function publicEscapeHtml(s) { const d = document.createElement('div'); d.textContent = s || ''; return d.innerHTML; }

function renderPublicTasks(tasks) {
    const ul = document.getElementById('public-task-list');
    if (!tasks.length) {
        ul.innerHTML = '<li class="public-empty">Aucun élément.</li>';
        return;
    }
    ul.innerHTML = tasks.map(t => `
        <li class="public-task" data-on-click="togglePublicTask(${t.id})">
            <span class="public-task-icon">${t.is_completed ? '✅' : '⬜'}</span>
            <span class="${t.is_completed ? 'public-task-done' : ''}">${publicEscapeHtml(t.title)}</span>
        </li>
    `).join('');
}

async function fetchPublicTasks() {
    try {
        const res = await fetch(BASE_URL + '/share/list/' + SHARE_TOKEN + '/data');
        const data = await res.json();
        if (data.success) renderPublicTasks(data.tasks);
    } catch (e) { /* offline — on retente au prochain cycle */ }
}

async function togglePublicTask(taskId) {
    await fetch(BASE_URL + '/share/list/' + SHARE_TOKEN + '/toggle/' + taskId, { method: 'POST' });
    fetchPublicTasks();
}

fetchPublicTasks();
setInterval(fetchPublicTasks, 8000);
</script>
<?php endif; ?>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
