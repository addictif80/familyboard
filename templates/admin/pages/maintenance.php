<?php
/** Opérations ponctuelles (rattrapage, migrations, resynchronisations). Chaque bloc est un partiel de pages/maintenance/. */
$maintenanceSections = [
    ['Rattrapage des fichiers', 'backfill'],
    ['Fichiers et groupes Nextcloud', 'nextcloud-files'],
    ['Synchronisations Nextcloud', 'syncs'],
    ['File de provisioning LDAP / Synology', 'provisioning'],
    ['Comptes LDAP', 'ldap-accounts-a'],
    ['Comptes créés avant l\'intégration LDAP', 'ldap-accounts-b'],
];
?>
<p class="admin-page-sub" style="margin:-.6rem 0 1.25rem">
    Outils à lancer à la demande. Chaque opération propose une simulation avant d'appliquer, et son rapport s'affiche sur cette page.
</p>
<?php foreach ($maintenanceSections as [$mTitle, $mFile]): ?>
<section class="admin-section" id="<?= htmlspecialchars($mFile) ?>">
    <h3><?= htmlspecialchars($mTitle) ?></h3>
    <?php
    ob_start();
    require BASE_PATH . '/templates/admin/pages/maintenance/' . $mFile . '.php';
    $mHtml = trim(ob_get_clean());
    echo $mHtml !== '' ? $mHtml : '<p class="admin-page-sub">Rien à lancer ici : la fonctionnalité correspondante est désactivée.</p>';
    ?>
</section>
<?php endforeach; ?>

<section class="admin-section" id="historique">
    <h3>Historique des exécutions</h3>
    <table class="admin-table">
        <thead><tr><th>Date</th><th>Opération</th><th>Mode</th><th>Par</th><th>Résultat</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($operationRuns as $run): ?>
            <tr class="<?= $run['has_errors'] ? 'row-blocked' : '' ?>">
                <td style="white-space:nowrap"><?= \App\Core\DateHelper::fromUtc($run['created_at'], 'd/m/Y H:i') ?></td>
                <td><?= htmlspecialchars($run['label']) ?></td>
                <td><span class="admin-badge <?= $run['mode'] === 'apply' ? 'admin-badge-warn' : '' ?>"><?= ['apply' => 'Appliqué', 'simulation' => 'Simulation', 'run' => 'Exécuté'][$run['mode']] ?? htmlspecialchars($run['mode']) ?></span></td>
                <td><?= htmlspecialchars($run['admin_username']) ?></td>
                <td><?= htmlspecialchars($run['summary']) ?><?= $run['has_errors'] ? ' <span class="admin-badge admin-badge-danger">erreurs</span>' : '' ?></td>
                <td><a class="btn btn-secondary btn-sm" href="<?= BASE_URL ?>/admin/platform/operations/<?= (int)$run['id'] ?>">Rapport</a></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$operationRuns): ?><tr><td colspan="6" class="empty-state">Aucune opération lancée depuis la mise en place de l'historique.</td></tr><?php endif; ?>
        </tbody>
    </table>
</section>
