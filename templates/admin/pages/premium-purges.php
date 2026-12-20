        <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:1rem">
            Un instantané des données est conservé avant chaque suppression, consultable ci-dessous en cas de réclamation.
        </p>
        <table class="admin-table">
            <thead><tr><th>Famille</th><th>Modules purgés</th><th>Date</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($premiumDataPurges as $pp): ?>
                <tr>
                    <td><?= htmlspecialchars($pp['family_name']) ?> (#<?= $pp['family_id'] ?>)</td>
                    <td><?= htmlspecialchars($pp['modules_purged']) ?></td>
                    <td><?= (new DateTime($pp['purged_at']))->format('d/m/Y H:i') ?></td>
                    <td><a href="<?= BASE_URL ?>/admin/premium-purges/<?= $pp['id'] ?>/export" target="_blank" class="btn btn-secondary btn-sm">Voir l'instantané</a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($premiumDataPurges)): ?>
                <tr><td colspan="4" style="color:var(--text-muted)">Aucune suppression pour le moment.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
