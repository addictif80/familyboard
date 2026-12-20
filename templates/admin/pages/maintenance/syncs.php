        <?php if ($nextcloudCalendarSyncEnabled): ?>
        <div class="card" style="padding:1.25rem;max-width:640px;margin-top:1rem">
            <h4 style="margin-top:0">Synchronisation calendrier → Nextcloud</h4>
            <form method="POST" action="<?= BASE_URL ?>/admin/nextcloud/calendar-sync/run"><?= \App\Core\Csrf::field() ?>
                <button type="submit" class="btn btn-secondary btn-sm">🔄 Synchroniser maintenant</button>
            </form>
            <?php if ($nextcloudCalendarSyncReport): ?>
            <p style="margin-top:.75rem;font-size:.9rem">
                <?= $nextcloudCalendarSyncReport['members'] ?> membre(s) synchronisé(s) —
                <?= $nextcloudCalendarSyncReport['pushed'] ?> événement(s) créé(s),
                <?= $nextcloudCalendarSyncReport['updated'] ?> mis à jour,
                <?= $nextcloudCalendarSyncReport['deleted'] ?> supprimé(s).
            </p>
            <?php if (!empty($nextcloudCalendarSyncReport['errors'])): ?>
            <ul style="margin:.5rem 0 0;padding-left:1.2rem;font-size:.85rem;color:var(--danger)">
                <?php foreach ($nextcloudCalendarSyncReport['errors'] as $err): ?>
                    <li><?= htmlspecialchars($err) ?></li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($nextcloudContactsSyncEnabled): ?>
        <div class="card" style="padding:1.25rem;max-width:640px;margin-top:1rem">
            <h4 style="margin-top:0">Synchronisation contacts → Nextcloud</h4>
            <form method="POST" action="<?= BASE_URL ?>/admin/nextcloud/contact-sync/run"><?= \App\Core\Csrf::field() ?>
                <button type="submit" class="btn btn-secondary btn-sm">🔄 Synchroniser maintenant</button>
            </form>
            <?php if ($nextcloudContactsSyncReport): ?>
            <p style="margin-top:.75rem;font-size:.9rem">
                <?= $nextcloudContactsSyncReport['families'] ?> famille(s) synchronisée(s) —
                <?= $nextcloudContactsSyncReport['pushed'] ?> contact(s) créé(s),
                <?= $nextcloudContactsSyncReport['updated'] ?> mis à jour,
                <?= $nextcloudContactsSyncReport['deleted'] ?> supprimé(s).
            </p>
            <?php if (!empty($nextcloudContactsSyncReport['errors'])): ?>
            <ul style="margin:.5rem 0 0;padding-left:1.2rem;font-size:.85rem;color:var(--danger)">
                <?php foreach ($nextcloudContactsSyncReport['errors'] as $err): ?>
                    <li><?= htmlspecialchars($err) ?></li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>
