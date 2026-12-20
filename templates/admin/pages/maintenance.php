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
