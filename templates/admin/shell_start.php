<?php
/**
 * Coquille commune de /admin : <head>, menu latéral, barre supérieure, ouverture de <main>.
 * Attendu : $adminShell = [
 *   'title'  => titre de la page (onglet + <h1>),
 *   'desc'   => (optionnel) sous-titre,
 *   'active' => (optionnel) id « section/page » à surligner dans le menu,
 *   'crumbs' => (optionnel) [[libellé, url|null], …],
 *   'head'   => (optionnel, défaut true) false pour ne pas afficher <h1> ni la description,
 * ]
 * Fermeture : templates/admin/shell_end.php
 */
use App\Core\AdminPages;
use App\Core\AdminUi;

$adminShell += ['desc' => '', 'active' => null, 'crumbs' => [], 'head' => true];
$adminSections = AdminPages::visibleSections();
$adminActiveSection = $adminShell['active'] ? explode('/', $adminShell['active'], 2)[0] : null;
$adminAlertCount = \App\Core\AdminAlerts::actionableCount();
?><!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($adminShell['title']) ?> — Administration FamilyBoard</title>
    <meta name="robots" content="noindex, nofollow">
    <script>
    (function () {
        try {
            var stored = localStorage.getItem('fb-theme');
            var theme = stored || (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
            document.documentElement.setAttribute('data-theme', theme);
            if (localStorage.getItem('fb-admin-side') === 'collapsed') document.documentElement.setAttribute('data-admin-side', 'collapsed');
            if (localStorage.getItem('fb-admin-density') === 'compact') document.documentElement.setAttribute('data-admin-density', 'compact');
        } catch (e) {}
    })();
    </script>
    <link rel="icon" href="<?= BASE_URL ?>/public/icons/icon.svg" type="image/svg+xml">
    <link rel="icon" href="<?= BASE_URL ?>/public/icons/icon-192.png" type="image/png">
    <link rel="stylesheet" href="<?= ASSETS_URL ?>/css/app.css?v=<?= APP_VERSION ?>">
    <link rel="stylesheet" href="<?= ASSETS_URL ?>/css/quill.snow.css?v=<?= APP_VERSION ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap">
    <link rel="stylesheet" href="<?= ASSETS_URL ?>/css/admin.css?v=<?= APP_VERSION ?>">
</head>
<body class="admin-body">
<a class="admin-skip" href="#admin-main">Aller au contenu</a>
<div class="admin-app">
    <aside class="admin-side" id="admin-side" aria-label="Menu d'administration">
        <a class="admin-brand" href="<?= AdminPages::url(AdminPages::DEFAULT_PAGE) ?>">
            <span class="admin-brand-mark" aria-hidden="true">FB</span>
            <span class="admin-brand-text">FamilyBoard<small>Administration</small></span>
        </a>
        <nav class="admin-nav" aria-label="Navigation d'administration">
            <?php foreach ($adminSections as $sKey => $section): $isOpenSection = $sKey === $adminActiveSection; ?>
            <details class="admin-nav-section" data-section="<?= $sKey ?>"<?= $isOpenSection ? ' open data-current="1"' : '' ?>>
                <summary title="<?= htmlspecialchars($section['label']) ?>">
                    <?= AdminUi::icon($section['icon']) ?>
                    <span class="admin-nav-label"><?= htmlspecialchars($section['label']) ?></span>
                    <?= AdminUi::icon('chevron-down', 14) ?>
                </summary>
                <ul>
                    <?php foreach ($section['pages'] as $slug => $page): $pid = "$sKey/$slug"; if (!empty($page['hidden'])) continue; ?>
                    <li>
                        <a href="<?= AdminPages::url($pid) ?>"<?= $pid === $adminShell['active'] ? ' class="active" aria-current="page"' : '' ?>>
                            <?= htmlspecialchars($page['title']) ?>
                            <?php if ($pid === 'pilotage/alertes' && $adminAlertCount > 0): ?><span class="admin-count"><?= $adminAlertCount ?></span><?php endif; ?>
                        </a>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </details>
            <?php endforeach; ?>
        </nav>
        <div class="admin-side-foot">
            <button type="button" class="admin-iconbtn" id="admin-side-toggle" title="Réduire / agrandir le menu" aria-label="Réduire ou agrandir le menu"><?= AdminUi::icon('chevrons-left') ?></button>
        </div>
    </aside>
    <div class="admin-scrim" id="admin-scrim" hidden></div>

    <div class="admin-wrap">
        <header class="admin-topbar">
            <button type="button" class="admin-iconbtn admin-menu-btn" id="admin-menu-btn" aria-label="Ouvrir le menu" aria-controls="admin-side"><?= AdminUi::icon('menu', 20) ?></button>
            <nav class="admin-crumbs" aria-label="Fil d'Ariane">
                <?php foreach ($adminShell['crumbs'] as $i => [$cLabel, $cUrl]): ?>
                    <?php if ($i > 0): ?><span class="admin-crumb-sep" aria-hidden="true">/</span><?php endif; ?>
                    <?php if ($cUrl): ?><a href="<?= htmlspecialchars($cUrl) ?>"><?= htmlspecialchars($cLabel) ?></a>
                    <?php else: ?><span aria-current="page"><?= htmlspecialchars($cLabel) ?></span><?php endif; ?>
                <?php endforeach; ?>
            </nav>
            <button type="button" class="admin-search-btn" id="admin-search-btn" aria-haspopup="dialog">
                <?= AdminUi::icon('search', 16) ?><span>Rechercher…</span><kbd>Ctrl K</kbd>
            </button>
            <a class="admin-iconbtn admin-bell<?= $adminAlertCount ? ' has-alerts' : '' ?>" href="<?= AdminPages::url('pilotage/alertes') ?>" title="<?= $adminAlertCount ? $adminAlertCount . ' alerte(s) à traiter' : 'Aucune alerte' ?>" aria-label="Centre d'alertes<?= $adminAlertCount ? ' : ' . $adminAlertCount . ' à traiter' : '' ?>">
                <?= AdminUi::icon('bell', 18) ?><?php if ($adminAlertCount): ?><span class="admin-bell-count"><?= $adminAlertCount ?></span><?php endif; ?>
            </a>
            <details class="admin-usermenu">
                <summary class="admin-iconbtn" aria-label="Mon compte"><?= AdminUi::icon('user', 18) ?></summary>
                <div class="admin-menu-pop">
                    <a href="<?= BASE_URL ?>/admin/profile"><?= AdminUi::icon('user', 16) ?> Mon profil</a>
                    <a href="<?= BASE_URL ?>/"><?= AdminUi::icon('external', 16) ?> Voir le site</a>
                    <button type="button" onclick="toggleTheme()"><?= AdminUi::icon('moon', 16) ?> Thème clair / sombre</button>
                    <button type="button" id="admin-density-btn"><?= AdminUi::icon('menu', 16) ?> Affichage compact</button>
                    <form method="post" action="<?= BASE_URL ?>/admin/logout" style="margin:0"><?= \App\Core\Csrf::field() ?>
                        <button type="submit" class="danger"><?= AdminUi::icon('log-out', 16) ?> Déconnexion</button></form>
                </div>
            </details>
        </header>

        <main class="admin-content" id="admin-main" tabindex="-1">
<?php if (\App\Core\MaintenanceMode::state() !== null): ?>
            <div class="admin-banner admin-banner-danger" role="status"><?= AdminUi::icon('alert', 16) ?> Mode maintenance actif : les visiteurs voient la page de maintenance. <a href="<?= AdminPages::url('plateforme/mode-maintenance') ?>">Gérer</a></div>
<?php endif; ?>
<?php if (($flash = \App\Core\AdminUi::flash($_GET['msg'] ?? ($_GET['error'] ?? null)))): ?>
            <div id="admin-flash" data-kind="<?= $flash['kind'] ?>" data-text="<?= htmlspecialchars($flash['text']) ?>" hidden></div>
<?php endif; ?>
<?php if ($adminShell['head']): ?>
            <div class="admin-page-head">
                <h1><?= htmlspecialchars($adminShell['title']) ?></h1>
                <?php if ($adminShell['desc'] !== ''): ?><p class="admin-page-sub"><?= htmlspecialchars($adminShell['desc']) ?></p><?php endif; ?>
            </div>
<?php endif; ?>
