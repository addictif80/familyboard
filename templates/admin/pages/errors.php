        <div class="card settings-section" style="margin-top:1rem">
            <h3>Erreurs techniques récentes (auto-détectées)</h3>
            <p style="color:var(--text-muted);font-size:.85rem"><?= $errorStats['last_7d'] ?> sur les 7 derniers jours.</p>
            <table class="admin-table">
                <thead><tr><th>Sujet</th><th>Famille</th><th>Date</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($errorStats['recent'] as $e): ?>
                <tr>
                    <td><?= htmlspecialchars($e['subject']) ?></td>
                    <td><?= htmlspecialchars($e['family_name']) ?></td>
                    <td><?= \App\Core\DateHelper::fromUtc($e['created_at'], 'd/m/Y H:i') ?></td>
                    <td><a href="<?= BASE_URL ?>/admin/tickets/<?= $e['id'] ?>" class="btn btn-secondary btn-sm">Voir</a></td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($errorStats['recent'])): ?>
                    <tr><td colspan="4" class="empty-state">Aucune erreur technique détectée récemment.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
