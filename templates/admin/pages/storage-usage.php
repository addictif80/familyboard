        <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:1rem">
            Consommation du quota familial partagé (<?= $storageFamilyQuotaUnlimited ? 'illimité' : $storageFamilyQuotaGb . ' Go' ?>), modules exclus non comptés dans le total ni le %, mais listés dans le détail. Seules les familles utilisant au moins un fichier enregistré apparaissent — avant le script de rattrapage (<code>scripts/backfill_stored_files.php</code>), les fichiers déjà existants n'y figurent pas encore.
        </p>
        <table class="admin-table">
            <thead><tr><th>Famille</th><th>Utilisé</th><th>% du quota</th><th>Détail par module</th></tr></thead>
            <tbody>
            <?php foreach ($familyStorageUsage as $fu): ?>
                <tr>
                    <td><?= htmlspecialchars($fu['family_name']) ?></td>
                    <td><?= number_format($fu['used_bytes'] / 1024 / 1024 / 1024, 2, ',', ' ') ?> Go</td>
                    <td style="<?= (!$fu['unlimited'] && $fu['pct'] >= $storageCapacityThresholdPct) ? 'color:var(--danger);font-weight:600' : '' ?>"><?= $fu['unlimited'] ? 'Illimité' : $fu['pct'] . '%' ?></td>
                    <td style="font-size:.8rem;color:var(--text-muted)">
                        <?php foreach ($fu['breakdown'] as $b): ?>
                            <?= htmlspecialchars($b['module']) ?> (<?= number_format($b['total_bytes'] / 1024 / 1024, 1, ',', ' ') ?> Mo)<?= in_array($b['module'], \App\Core\FileStore::excludedModules(), true) ? ' <em>hors quota</em>' : '' ?><br>
                        <?php endforeach; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($familyStorageUsage)): ?>
                <tr><td colspan="4" style="color:var(--text-muted)">Aucune famille avec des fichiers enregistrés pour le moment.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
