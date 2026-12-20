        <?php $topAlerts = array_slice($alerts ?? [], 0, 5); if ($topAlerts): ?>
        <section class="admin-section">
            <h3 style="display:flex;justify-content:space-between;align-items:center">À traiter
                <a href="<?= \App\Core\AdminPages::url('pilotage/alertes') ?>" style="font-size:.8rem;font-weight:600">Tout voir →</a>
            </h3>
            <?php $alerts = $topAlerts; require BASE_PATH . '/templates/admin/components/alert-list.php'; ?>
        </section>
        <?php endif; ?>

        <div class="admin-stats-grid">
            <div class="admin-stat-card">
                <div class="admin-stat-label">Familles actives</div>
                <div class="stat-val"><?= $stats['families'] ?></div>
                <?php if ($stats['families_month'] > 0): ?><div class="admin-stat-delta admin-stat-delta-up">+<?= $stats['families_month'] ?> ce mois</div><?php endif; ?>
            </div>
            <div class="admin-stat-card">
                <div class="admin-stat-label">Utilisateurs</div>
                <div class="stat-val"><?= $stats['users'] ?></div>
                <?php if ($stats['users_month'] > 0): ?><div class="admin-stat-delta admin-stat-delta-up">+<?= $stats['users_month'] ?> ce mois</div><?php endif; ?>
            </div>
            <div class="admin-stat-card">
                <div class="admin-stat-label">Stockage utilisé</div>
                <div class="stat-val"><?= \App\Core\PlatformHealth::formatBytes($stats['storage_bytes']) ?></div>
            </div>
            <div class="admin-stat-card <?= $stats['tickets'] ? 'stat-warn' : '' ?>">
                <div class="admin-stat-label">Tickets ouverts</div>
                <div class="stat-val"><?= $stats['tickets'] ?></div>
            </div>
        </div>

        <div class="card admin-recent-families">
            <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;border:none;margin-bottom:.6rem;padding-bottom:0">
                <h3 style="margin:0">Familles récemment créées</h3>
                <a href="<?= \App\Core\AdminPages::legacyUrl('families') ?>" style="font-size:.8rem;font-weight:600">Voir tout →</a>
            </div>
            <?php if (empty($recentFamilies)): ?>
                <p class="empty-state">Aucune famille pour le moment.</p>
            <?php else: ?>
            <div class="admin-recent-list">
                <?php foreach ($recentFamilies as $f): ?>
                <div class="admin-recent-row">
                    <div class="admin-recent-name"><span class="admin-recent-icon">🏠</span><?= htmlspecialchars($f['name']) ?></div>
                    <span class="badge <?= $f['plan_name'] ? 'badge-ok' : '' ?>"><?= htmlspecialchars($f['plan_name'] ?? 'Gratuit') ?></span>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <p class="admin-page-sub" style="margin-top:1rem">Évolution, engagement, revenus et usage des modules : <a href="<?= \App\Core\AdminPages::url('statistiques/croissance') ?>">Statistiques détaillées →</a></p>
