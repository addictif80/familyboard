        <div class="admin-stats-grid">
            <div class="admin-stat-card <?= $cronStatus['stale'] ? 'stat-warn' : '' ?>">
                <div class="stat-val"><?= $cronStatus['last_run'] ? ($cronStatus['minutes_ago'] . ' min' ) : '—' ?></div>
                <div class="stat-label">Dernier passage cron<?= $cronStatus['stale'] ? ' ⚠️' : '' ?></div>
            </div>
            <div class="admin-stat-card <?= $errorStats['last_24h'] ? 'stat-warn' : '' ?>">
                <div class="stat-val"><?= $errorStats['last_24h'] ?></div>
                <div class="stat-label">Erreurs techniques (24h)</div>
            </div>
            <div class="admin-stat-card <?= $emailStats['last_24h']['fail'] ? 'stat-warn' : '' ?>">
                <div class="stat-val"><?= $emailStats['last_24h']['ok'] ?> / <?= $emailStats['last_24h']['ok'] + $emailStats['last_24h']['fail'] ?></div>
                <div class="stat-label">E-mails envoyés avec succès (24h)</div>
            </div>
            <div class="admin-stat-card"><div class="stat-val"><?= \App\Core\PlatformHealth::formatBytes($dbSizeBytes) ?></div><div class="stat-label">Taille base de données</div></div>
            <div class="admin-stat-card"><div class="stat-val"><?= \App\Core\PlatformHealth::formatBytes($storageSizeBytes) ?></div><div class="stat-label">Fichiers stockés</div></div>
            <div class="admin-stat-card <?= !empty($migrationStatus['pending']) ? 'stat-warn' : '' ?>">
                <div class="stat-val"><?= $migrationStatus['applied'] ?> / <?= $migrationStatus['total'] ?></div>
                <div class="stat-label">Migrations SQL appliquées<?= !empty($migrationStatus['pending']) ? ' ⚠️' : '' ?></div>
            </div>
        </div>

        <?php if (!empty($migrationStatus['pending'])): ?>
        <div class="alert alert-error" style="margin-top:1rem">
            ⚠️ <?= count($migrationStatus['pending']) ?> migration(s) SQL en échec silencieux : <strong><?= htmlspecialchars(implode(', ', $migrationStatus['pending'])) ?></strong>.
            Elles sont retentées à chaque requête (<code>Database::autoMigrate()</code>) mais échouent toujours — regardez le error_log du serveur pour le message exact
            (<code>Migration &lt;fichier&gt; failed: …</code>), corrigez le fichier dans <code>database/</code> et redéployez.
        </div>
        <?php endif; ?>

        <?php if ($cronStatus['stale']): ?>
        <div class="alert alert-error" style="margin-top:1rem">
            ⚠️ Le cron n'a pas tourné depuis <?= $cronStatus['last_run'] ? $cronStatus['minutes_ago'] . ' minutes' : 'que l\'on sache' ?> — les rappels par e-mail, la synchro CalDAV et les autres tâches planifiées sont à l'arrêt. Vérifiez la configuration crontab du serveur.
        </div>
        <?php endif; ?>

        <div class="card settings-section" style="margin-top:1rem">
            <h3>E-mails — 7 derniers jours</h3>
            <p>✅ <?= $emailStats['last_7d']['ok'] ?> envoyés · <?php if ($emailStats['last_7d']['fail']): ?><span style="color:var(--danger)">❌ <?= $emailStats['last_7d']['fail'] ?> échoués</span><?php else: ?>❌ 0 échoué<?php endif; ?></p>
        </div>
