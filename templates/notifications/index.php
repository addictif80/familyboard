<?php
// Centre de notifications : historique complet. Variables : $types (typeCounts), $unread. Rendu par public/js/notifications.js.
ob_start();
?>
<div class="notif-page">
    <div class="notif-page-head">
        <div>
            <h2>🔔 Notifications</h2>
            <p class="notif-page-sub">Tout ce qui vous concerne, du plus récent au plus ancien.</p>
        </div>
        <div class="notif-page-actions">
            <a class="btn btn-secondary btn-sm" href="<?= BASE_URL ?>/settings/notifications">⚙️ Préférences</a>
            <button type="button" class="btn btn-secondary btn-sm" data-on-click="notifPage.markAll()">Tout marquer comme lu</button>
            <button type="button" class="btn btn-secondary btn-sm" data-on-click="notifPage.clearRead()">Effacer les lues</button>
        </div>
    </div>

    <div class="notif-filters" role="toolbar" aria-label="Filtres">
        <div class="notif-tabs" role="tablist">
            <button type="button" role="tab" class="notif-tab" data-filter="all" aria-selected="true">Toutes</button>
            <button type="button" role="tab" class="notif-tab" data-filter="unread" aria-selected="false">Non lues <span class="notif-tab-count" id="notif-page-unread"><?= (int)$unread ?></span></button>
        </div>
        <div class="notif-chips" id="notif-chips">
            <button type="button" class="notif-chip active" data-type="">Tous les types</button>
            <?php foreach ($types as $t):
                $meta = \App\Core\NotificationTypes::for($t['type']); ?>
            <button type="button" class="notif-chip" data-type="<?= htmlspecialchars($t['type']) ?>">
                <?= $meta['icon'] ?> <?= htmlspecialchars($meta['level'] ?? ucfirst(str_replace('_', ' ', $t['type']))) ?>
                <span class="notif-chip-n"><?= (int)$t['total'] ?></span>
            </button>
            <?php endforeach; ?>
        </div>
    </div>

    <div id="notif-page-list" class="notif-page-list" aria-live="polite"></div>
    <div class="notif-page-more"><button type="button" class="btn btn-secondary" id="notif-page-more" style="display:none" data-on-click="notifPage.more()">Charger plus</button></div>
</div>
<?php
$content = ob_get_clean();
require BASE_PATH . '/templates/layout.php';
