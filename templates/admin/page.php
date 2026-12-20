<?php
/** Page de /admin générique : coquille + template de page (templates/admin/pages/<template>.php). */
use App\Core\AdminPages;

$adminShell = [
    'title'  => $adminPage['title'],
    'desc'   => $adminPage['desc'],
    'active' => $adminPage['id'],
    'crumbs' => [
        [AdminPages::sections()[$adminPage['section']]['label'], null],
        [$adminPage['title'], null],
    ],
];
// URL de la page courante (formulaires GET de filtre, pagination).
$adminPageUrl = AdminPages::url($adminPage['id']);

require BASE_PATH . '/templates/admin/shell_start.php';

if (!empty($provisioningPermanentlyFailed) && $adminPage['id'] !== 'plateforme/maintenance') {
    // Rappel immédiat à l'arrivée : un job bloqué ne doit pas dépendre du clic sur le bon onglet.
    echo '<div class="admin-banner admin-banner-danger">' . \App\Core\AdminUi::icon('alert', 16)
        . ' ' . (int)$provisioningPermanentlyFailed . ' job(s) de provisioning LDAP/Synology ont épuisé leurs tentatives — <a href="'
        . AdminPages::url('plateforme/maintenance') . '">voir la maintenance</a>.</div>';
}

require BASE_PATH . '/templates/admin/pages/' . $adminPage['template'] . '.php';
require BASE_PATH . '/templates/admin/shell_end.php';
