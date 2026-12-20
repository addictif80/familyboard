        <table class="admin-table">
            <thead><tr><th>Famille</th><th>Palier</th><th>Statut</th><th>Manuel</th><th>Fin de période</th><th>Données supprimées le</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($familySubscriptions as $fs): ?>
                <tr>
                    <td><?= htmlspecialchars($fs['family_name']) ?></td>
                    <td><?= htmlspecialchars($fs['plan_name'] ?? '—') ?></td>
                    <td>
                        <?= htmlspecialchars($fs['status']) ?>
                        <?php if (in_array($fs['status'], ['past_due', 'canceled'], true) && $fs['grace_ends_at'] && !$fs['data_purged_at']): ?>
                            <br><small style="color:var(--danger)">Purge le <?= (new DateTime($fs['grace_ends_at']))->format('d/m/Y') ?></small>
                        <?php endif; ?>
                    </td>
                    <td><?= $fs['manual'] ? '✅' : '' ?></td>
                    <td><?= $fs['current_period_end'] ? (new DateTime($fs['current_period_end']))->format('d/m/Y') : '—' ?></td>
                    <td><?= $fs['data_purged_at'] ? (new DateTime($fs['data_purged_at']))->format('d/m/Y') : '—' ?></td>
                    <td>
                        <?php if ($fs['manual']): ?>
                        <form method="POST" action="<?= BASE_URL ?>/admin/families/<?= $fs['family_id'] ?>/subscription/revoke"><?= \App\Core\Csrf::field() ?>
                            <button type="submit" class="btn btn-danger btn-sm">Retirer</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($familySubscriptions)): ?>
                <tr><td colspan="7" style="color:var(--text-muted)">Aucun abonnement pour le moment.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
        <p style="color:var(--text-muted);font-size:.8rem;margin-top:.5rem">Pour attribuer un palier manuellement à une famille (geste commercial, partenariat…), utilisez le formulaire depuis l'page « Familles ».</p>
