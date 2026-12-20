        <div class="card" style="padding:1.25rem;max-width:640px;margin-top:1rem">
            <h4 style="margin-top:0">File de provisioning</h4>
            <p style="color:var(--text-muted);font-size:.85rem">
                Traitée automatiquement par le cron toutes les minutes. État : <strong><?= htmlspecialchars(\App\Core\StorageProvisionerFactory::summaryLabel()) ?></strong>.
            </p>
            <form method="POST" action="<?= BASE_URL ?>/admin/storage/provisioning/run"><?= \App\Core\Csrf::field() ?>
                <button type="submit" class="btn btn-secondary btn-sm">▶️ Traiter la file maintenant</button>
            </form>
            <?php if ($storageProvisioningReport): ?>
            <p style="margin-top:.75rem;font-size:.9rem">
                <?= $storageProvisioningReport['skipped_no_backend']
                    ? 'Aucun backend actif — rien à traiter.'
                    : $storageProvisioningReport['processed'] . ' job(s) traité(s), ' . $storageProvisioningReport['succeeded'] . ' réussi(s), ' . $storageProvisioningReport['failed'] . ' échoué(s).' ?>
            </p>
            <?php endif; ?>

            <table class="admin-table" style="margin-top:1rem">
                <thead><tr><th>Membre</th><th>Type</th><th>Statut</th><th>Tentatives</th><th>Dernière erreur</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($storageOutstandingJobs as $job): ?>
                    <tr>
                        <td><?= htmlspecialchars($job['user_name']) ?></td>
                        <td><?= htmlspecialchars($job['job_type']) ?></td>
                        <td><?= htmlspecialchars($job['status']) ?></td>
                        <td><?= $job['attempts'] ?></td>
                        <td style="font-size:.8rem;color:var(--danger)"><?= htmlspecialchars($job['last_error'] ?? '') ?></td>
                        <td>
                            <?php if ((int)$job['attempts'] >= 3): ?>
                            <form method="POST" action="<?= BASE_URL ?>/admin/storage/provisioning/<?= $job['id'] ?>/retry"><?= \App\Core\Csrf::field() ?>
                                <button type="submit" class="btn btn-secondary btn-sm" title="Tentatives épuisées : ce job n'est plus jamais repris par le cron ni par 'Traiter la file maintenant' tant qu'il n'est pas remis à zéro ici.">🔄 Réessayer</button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($storageOutstandingJobs)): ?>
                    <tr><td colspan="6" style="color:var(--text-muted)">Aucun job en attente ou en échec.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
