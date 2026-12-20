<?php /** Liste d'alertes (AdminAlerts::all()) — variable attendue : $alerts. */ ?>
<ul class="admin-alert-list">
    <?php foreach ($alerts as $al): ?>
    <li class="admin-alert admin-alert-<?= htmlspecialchars($al['level']) ?>">
        <span class="admin-alert-dot" aria-hidden="true"></span>
        <div class="admin-alert-body">
            <div class="admin-alert-title"><?= htmlspecialchars($al['title']) ?>
                <span class="admin-badge admin-badge-<?= $al['level'] === 'critical' ? 'danger' : ($al['level'] === 'warning' ? 'warn' : 'info') ?>">
                    <?= $al['level'] === 'critical' ? 'Critique' : ($al['level'] === 'warning' ? 'Attention' : 'Info') ?>
                </span>
            </div>
            <div class="admin-alert-detail"><?= htmlspecialchars($al['detail']) ?></div>
        </div>
        <a class="btn btn-secondary btn-sm" href="<?= htmlspecialchars($al['url']) ?>">Ouvrir</a>
    </li>
    <?php endforeach; ?>
</ul>
