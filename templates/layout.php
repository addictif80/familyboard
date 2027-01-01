<!DOCTYPE html>
<html lang="fr"<?= \App\Core\SeasonTheme::htmlAttr() ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?= htmlspecialchars($pageTitle ?? APP_NAME) ?></title>
    <!-- Apply saved theme before first paint to avoid a flash of the wrong theme -->
    <script nonce="<?= \App\Core\Csp::nonce() ?>">
    (function () {
        try {
            // Thème du compte (Paramètres › Apparence) : s'il est explicite, il suit l'utilisateur d'un appareil à l'autre ;
            // « auto » = choix local du navigateur, sinon préférence du système.
            var account = <?= json_encode(\App\Core\Session::isLoggedIn() ? (\App\Core\Session::user()['theme'] ?? 'auto') : 'auto') ?>;
            if (account === 'light' || account === 'dark') localStorage.setItem('fb-theme', account);
            var stored = localStorage.getItem('fb-theme');
            var theme = stored || (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
            document.documentElement.setAttribute('data-theme', theme);
        } catch (e) {}
    })();
    </script>
    <!-- Favicon -->
    <link rel="icon" href="<?= BASE_URL ?>/public/icons/icon.svg" type="image/svg+xml">
    <link rel="icon" href="<?= BASE_URL ?>/public/icons/icon-192.png" type="image/png">
    <!-- PWA -->
    <link rel="manifest" href="<?= BASE_URL ?>/public/manifest.json">
    <meta name="theme-color" content="#7C5CFF" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#15132A" media="(prefers-color-scheme: dark)">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="FamilyBoard">
    <link rel="apple-touch-icon" href="<?= BASE_URL ?>/public/icons/icon-192.png">
    <?php
    // Écrans de démarrage iOS (apple-touch-startup-image) : sans eux, Safari affiche un flash
    // blanc à l'ouverture de l'app installée le temps que la page charge, au lieu d'une
    // transition douce. Un fichier par profil d'appareil × orientation × thème (générés dans
    // public/icons/splash/ par scripts/generate-pwa-icons.js, à relancer si le logo ou les
    // couleurs changent). Ignoré par tout ce qui n'est pas Safari/iOS — sans coût ailleurs.
    $__iosSplashDevices = [
        ['iphone-se',       375, 667,  2],
        ['iphone-standard', 390, 844,  3],
        ['iphone-pro',      393, 852,  3],
        ['iphone-plus',     414, 736,  3],
        ['iphone-xr-11',    414, 896,  2],
        ['iphone-max',      428, 926,  3],
        ['iphone-pro-max',  430, 932,  3],
        ['ipad',            768, 1024, 2],
        ['ipad-air',        820, 1180, 2],
        ['ipad-pro-11',     834, 1194, 2],
        ['ipad-pro-129',    1024, 1366, 2],
    ];
    foreach ($__iosSplashDevices as [$__name, $__w, $__h, $__ratio]):
        foreach (['portrait', 'landscape'] as $__orientation):
            [$__mw, $__mh] = $__orientation === 'portrait' ? [$__w, $__h] : [$__h, $__w];
            foreach (['light', 'dark'] as $__theme):
                $__suffix = $__theme === 'dark' ? '-dark' : '';
                $__colorScheme = $__theme === 'dark' ? ' and (prefers-color-scheme: dark)' : ' and (prefers-color-scheme: light)';
    ?>
    <link rel="apple-touch-startup-image"
          media="(device-width: <?= $__mw ?>px) and (device-height: <?= $__mh ?>px) and (-webkit-device-pixel-ratio: <?= $__ratio ?>) and (orientation: <?= $__orientation ?>)<?= $__colorScheme ?>"
          href="<?= BASE_URL ?>/public/icons/splash/<?= $__name ?>-<?= $__orientation . $__suffix ?>.png">
    <?php
            endforeach;
        endforeach;
    endforeach;
    unset($__iosSplashDevices, $__name, $__w, $__h, $__ratio, $__orientation, $__mw, $__mh, $__theme, $__suffix, $__colorScheme);
    ?>
    <!-- Styles -->
    <link rel="stylesheet" href="<?= ASSETS_URL ?>/css/app.css?v=<?= APP_VERSION ?>">
    <?php if (isset($extraCss)): ?>
        <?php foreach ((array)$extraCss as $css): ?>
            <link rel="stylesheet" href="<?= ASSETS_URL ?>/css/<?= $css ?>?v=<?= APP_VERSION ?>">
        <?php endforeach; ?>
    <?php endif; ?>
    <?= \App\Core\SeasonTheme::headTags() ?>
    <link rel="stylesheet" href="<?= ASSETS_URL ?>/css/fonts.css?v=<?= APP_VERSION ?>">
</head>
<body<?= \App\Core\Session::isLoggedIn() ? ' data-auth="1"' : '' ?>>
<?php if (\App\Core\Session::isLoggedIn()): ?>
<form id="logout-form" method="POST" action="<?= BASE_URL ?>/logout" hidden><?= \App\Core\Csrf::field() ?></form>
<?php endif; ?>

<?php
// Splash animé dans l'app (Lot PWA, Phase A artefact "Splash" figé) : reprend exactement le
// splash natif (apple-touch-startup-image / icône Android ci-dessus) puis anime le logo avant
// de s'effacer sur le tableau de bord — jamais de rupture visible avec l'image statique du
// système. Affiché UNE SEULE FOIS par session de navigateur (sessionStorage), seulement quand
// l'app tourne "installée" (display-mode: standalone / navigator.standalone), jamais à chaque
// navigation. Le script ci-dessous le retire avant la première peinture s'il ne doit pas
// s'afficher — aucun flash possible. Le kiosque a son propre template (templates/kiosk/*),
// qui n'inclut pas layout.php : il n'est donc jamais concerné.
$__fbSplashSvg = file_get_contents(BASE_PATH . '/public/icons/icon.svg');
?>
<div id="fb-splash" class="fb-app-splash" aria-hidden="true">
    <div class="fb-splash-mark"><?= $__fbSplashSvg ?></div>
    <div class="fb-splash-word">FamilyBoard</div>
</div>
<script nonce="<?= \App\Core\Csp::nonce() ?>">
(function () {
    try {
        var el = document.getElementById('fb-splash');
        var standalone = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true;
        var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var seen = sessionStorage.getItem('fb-splash-shown');
        if (!standalone || reduced || seen) { el.remove(); return; }
        sessionStorage.setItem('fb-splash-shown', '1');
        var removed = false;
        function removeSplash() {
            if (removed) return;
            removed = true;
            el.classList.add('fade-out');
            setTimeout(function () { el.remove(); }, 220);
        }
        window.addEventListener('load', function () { setTimeout(removeSplash, 200); });
        setTimeout(removeSplash, 1400); // durée max avant retrait forcé, même si "load" tarde
    } catch (e) {
        var el2 = document.getElementById('fb-splash');
        if (el2) el2.remove();
    }
})();
</script>

<div id="top-banners">
<div class="impersonation-banner" id="offline-banner" style="background:#6B5B3D;display:none">
    📴 Hors connexion — les données affichées peuvent être obsolètes.
</div>
<?php if (\App\Core\Session::isLoggedIn() && !empty($_SESSION['impersonation'])): ?>
<div class="impersonation-banner">
    🕵️ Connecté en tant que <strong><?= htmlspecialchars(\App\Core\Session::user()['name'] ?? '') ?></strong> (accès support admin)
    <a href="<?= BASE_URL ?>/admin/stop-impersonating" class="btn btn-sm">Revenir à l'admin</a>
</div>
<?php endif; ?>

<?php if (\App\Core\Session::isLoggedIn()):
    $_tfaStatus = \App\Models\TwoFactorAuth::getPolicyStatus((int)\App\Core\Session::user()['id']);
    if (!empty($_tfaStatus['enforced']) && empty($_tfaStatus['blocked'])): ?>
<div class="impersonation-banner" style="background:#B8860B">
    🔐 La double authentification devient obligatoire dans <strong><?= (int)$_tfaStatus['days_left'] ?> jour<?= $_tfaStatus['days_left'] > 1 ? 's' : '' ?></strong>.
    <a href="<?= BASE_URL ?>/settings/securite" class="btn btn-sm">Activer maintenant</a>
</div>
<?php endif; endif; ?>

<?php if (\App\Core\Session::isLoggedIn() && (\App\Core\Session::user()['role'] ?? null) !== 'coparent'):
    $_billingAlert = \App\Models\FamilySubscription::getBillingAlert((int)\App\Core\Session::user()['family_id']);
    if ($_billingAlert): ?>
<div class="impersonation-banner" style="background:<?= $_billingAlert['type'] === 'grace' ? '#B33A3A' : '#B8860B' ?>">
    <?= $_billingAlert['type'] === 'grace' ? '💳' : '⏳' ?> <?= htmlspecialchars($_billingAlert['message']) ?>
    <a href="<?= BASE_URL ?>/settings/offre" class="btn btn-sm">Gérer mon abonnement</a>
</div>
<?php endif; endif; ?>

<?php if (\App\Core\Session::isLoggedIn() && (\App\Core\Session::user()['role'] ?? null) === 'admin'):
    $_storageOverQuota = \App\Core\StorageQuota::familyOverQuota((int)\App\Core\Session::user()['family_id']);
    if ($_storageOverQuota): ?>
<div class="impersonation-banner" style="background:#B8860B">
    📦 Stockage familial dépassé : <?= number_format($_storageOverQuota['used_gb'], 1, ',', ' ') ?> Go utilisés pour <?= $_storageOverQuota['quota_gb'] ?> Go autorisés — les fichiers déjà là restent accessibles, mais aucun nouvel envoi n'est possible tant que l'espace n'est pas libéré ou augmenté.
    <a href="<?= BASE_URL ?>/settings/stockage" class="btn btn-sm">Gérer le stockage</a>
</div>
<?php endif; endif; ?>

<?php if (\App\Core\Session::isLoggedIn() && (\App\Core\Session::user()['role'] ?? null) !== 'coparent'): ?>
<div class="impersonation-banner" id="pwa-onboarding-banner" style="background:#2E6E4A;display:none">
    <span id="pwa-onboarding-text"></span>
    <a href="<?= BASE_URL ?>/settings/apparence#pwa-install-section" id="pwa-onboarding-link" class="btn btn-sm">Voir comment faire</a>
    <button type="button" id="pwa-onboarding-close" class="btn btn-sm" aria-label="Masquer ce message" title="Masquer ce message" style="padding:.15rem .5rem">✕</button>
</div>
<?php endif; ?>
</div>

<!-- Barre de chargement (navigation, apiFetch, actualisation) — artefact figé "Barre épaisse".
     position:fixed hors du DOM de .topbar : .topbar a overflow:hidden + backdrop-filter, qui
     piègerait tout élément positionné à l'intérieur (même bug déjà rencontré sur le menu "⋯"
     et la modale du guide). aria-live discret : l'arrivée du contenu lui-même suffit, la barre
     n'a pas besoin d'être annoncée mot pour mot à chaque requête. -->
<div class="fb-loadbar" id="fb-loadbar" role="status" aria-live="polite"><span class="fb-loadbar-fill" id="fb-loadbar-fill"></span><span class="sr-only" id="fb-loadbar-sr"></span></div>

<script nonce="<?= \App\Core\Csp::nonce() ?>">
// Fixe --banners-h dès le parsing du HTML (avant même le chargement d'app.js en bas de page) :
// sans ça, la sidebar/topbar (position fixed/sticky) démarrent brièvement à top:0, sous les
// bandeaux, le temps que le script principal se charge — un flash bref sur PC, mais qui peut
// sembler permanent sur une connexion lente ou un appareil peu puissant.
document.documentElement.style.setProperty('--banners-h', document.getElementById('top-banners').offsetHeight + 'px');
</script>

<?php if (\App\Core\Session::isLoggedIn() && (\App\Core\Session::user()['role'] ?? null) === 'coparent'):
    // Requis par le menu "⋯" partagé plus bas (topbar-menu-popover / tour_widget.php /
    // tour_modal.php), qui s'affiche aussi pour ce rôle — sans ça $currentUser/$currentPath
    // restent indéfinis pour ce rôle et User::hasSeenTour(array $user, ...) plante (TypeError),
    // coupant le rendu avant les <script nonce="<?= \App\Core\Csp::nonce() ?>"> de bas de page (app.js, coparent.js).
    $currentUser = \App\Core\Session::user();
    $currentPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $unreadAnnouncements = \App\Models\Announcement::unreadCountForUser($currentUser['id']);
?>
<!-- Compte à accès restreint : pas de sidebar complète, seulement l'essentiel — et pas de
     mise en avant ABHD non plus (ni bandeau, ni modale), contrairement au reste de l'app. -->
<div class="coparent-shell">
    <header class="coparent-topbar">
        <div class="coparent-brand">
            <span class="logo-icon">🔒</span>
            <span>Garde partagée</span>
        </div>
        <div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">
            <a href="<?= BASE_URL ?>/settings" class="btn btn-secondary btn-sm">⚙️ Paramètres</a>
            <a href="<?= BASE_URL ?>/aide" class="btn btn-secondary btn-sm">🧭 Guide</a>
            <a href="<?= BASE_URL ?>/faq" class="btn btn-secondary btn-sm">❓ FAQ</a>
            <a href="<?= BASE_URL ?>/support" class="btn btn-secondary btn-sm">🎫 Support</a>
            <button class="btn btn-secondary btn-sm" data-on-click="openReportIssueModal()" title="Signaler un problème">🐞 Signaler un problème</button>
            <a href="<?= BASE_URL ?>/logout" class="btn btn-secondary btn-sm">Déconnexion</a>
        </div>
    </header>
    <?php $success = \App\Core\Session::getFlash('success'); $error = \App\Core\Session::getFlash('error'); ?>
    <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <div class="coparent-content">
        <?= $content ?? '' ?>
    </div>
</div>
<?php elseif (\App\Core\Session::isLoggedIn()): ?>
<?php
$currentUser = \App\Core\Session::user();
$currentPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$unreadCount = \App\Models\Notification::getUnreadCount($currentUser['id']);
$unreadAnnouncements = \App\Models\Announcement::unreadCountForUser($currentUser['id']);
$family = \App\Models\Family::findById($currentUser['family_id']);
$_disabledModules = \App\Models\Family::getDisabledModules($family ?? []);
$_hasCustodyAccess = \App\Models\Custody::getSchedulesForUser($currentUser['id']);
$_navEnabled = fn (string $module) => \App\Core\ModuleRegistry::moduleEnabled($module, $_disabledModules, $currentUser['role']);
$_vaultwarden = \App\Models\VaultwardenSettings::get();
$_ollamaConfigured = \App\Core\AiProvider::isConfigured();
$_lockedModules = \App\Models\FamilySubscription::lockedModulesForFamily((int)$currentUser['family_id']);
?>
<?php require BASE_PATH . '/templates/partials/abhd_spotlight_modal.php'; ?>
<?php require BASE_PATH . '/templates/partials/admin_modal_blocking.php'; ?>
<div class="app-wrapper">
    <div class="sidebar-backdrop" id="sidebar-backdrop" data-on-click="toggleSidebar()"></div>
    <!-- Sidebar -->
    <nav class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <div class="sidebar-logo">
                <span class="logo-icon"><?= \App\Core\SeasonTheme::logo('🏠') ?></span>
                <span class="logo-text"><?= htmlspecialchars($family['name'] ?? APP_NAME) ?></span>
            </div>
            <button class="sidebar-toggle" data-on-click="toggleSidebar()">✕</button>
        </div>

        <!-- Compte (identité + Paramètres/Abonnement/Déconnexion...) : juste sous le logo, pas en
             bas du tiroir — sur mobile le tiroir est une feuille de ~85vh, la liste des modules est
             longue, et un bouton en bas du flux normal exigeait de tout faire défiler pour l'atteindre. -->
        <div class="sidebar-account">
            <div class="user-menu" id="user-menu">
                <button type="button" class="user-menu-trigger" id="user-menu-trigger" data-on-click="toggleUserMenu()">
                    <div class="user-avatar" style="background:<?= htmlspecialchars($currentUser['color']) ?>">
                        <?php if ($currentUser['avatar']): ?>
                            <img src="<?= BASE_URL . htmlspecialchars($currentUser['avatar']) ?>" alt="">
                        <?php else: ?>
                            <?= mb_substr($currentUser['name'], 0, 1) ?>
                        <?php endif; ?>
                    </div>
                    <span class="user-menu-identity">
                        <span class="user-menu-name"><?= htmlspecialchars($currentUser['name']) ?></span>
                        <span class="user-menu-role"><?= ['admin' => 'Administrateur', 'coparent' => 'Co-parent'][$currentUser['role']] ?? 'Membre' ?></span>
                    </span>
                    <span class="user-menu-caret">▾</span>
                </button>

                <div class="user-menu-popover" id="user-menu-popover" style="display:none">
                    <a href="<?= BASE_URL ?>/settings" class="user-menu-item">
                        <span class="user-menu-item-icon">⚙️</span> Paramètres
                    </a>
                    <?php if ($currentUser['role'] === 'admin'): ?>
                    <a href="<?= BASE_URL ?>/settings/offre" class="user-menu-item">
                        <span class="user-menu-item-icon">💳</span> Abonnement
                    </a>
                    <?php endif; ?>
                    <button type="button" id="pwa-install-btn" data-on-click="installPWA()" class="user-menu-item" style="display:none">
                        <span class="user-menu-item-icon">📲</span> Installer l'app
                    </button>
                    <a href="<?= BASE_URL ?>/migration" class="user-menu-item">
                        <span class="user-menu-item-icon">🚚</span> Vous venez d'une autre app ?
                    </a>
                    <a href="<?= BASE_URL ?>/aide" class="user-menu-item">
                        <span class="user-menu-item-icon">🧭</span> Guide d'utilisation
                    </a>
                    <a href="<?= BASE_URL ?>/support" class="user-menu-item">
                        <span class="user-menu-item-icon">🎫</span> Support
                    </a>
                    <a href="<?= BASE_URL ?>/faq" class="user-menu-item">
                        <span class="user-menu-item-icon">❓</span> FAQ
                    </a>
                    <a href="<?= BASE_URL ?>/confidentialite" class="user-menu-item">
                        <span class="user-menu-item-icon">📜</span> Confidentialité & CGU
                    </a>
                    <div class="user-menu-divider"></div>
                    <a href="<?= BASE_URL ?>/logout" class="user-menu-item user-menu-item-danger">
                        <span class="user-menu-item-icon">🚪</span> Déconnexion
                    </a>
                </div>
            </div>
        </div>

        <?php require BASE_PATH . '/templates/partials/abhd_spotlight_sidebar.php'; ?>

        <div class="sidebar-search">
            <span class="sidebar-search-icon">🔎</span>
            <input type="text" id="sidebar-search-input" placeholder="Rechercher un module ou un enregistrement…" autocomplete="off">
        </div>
        <p class="sidebar-search-empty" id="sidebar-search-empty" style="display:none">Aucun résultat.</p>

<?php require BASE_PATH . '/templates/partials/sidebar_nav.php'; ?>

        <!-- Le contenu trouvé (tâches, contacts...) vient APRÈS la liste des modules — un module
             qui correspond à la recherche doit toujours apparaître en premier. -->
        <div class="sidebar-content-results" id="sidebar-content-results"></div>
    </nav>

    <?php if ($currentUser['role'] !== 'coparent'):
        // Barre du bas (mobile/PWA uniquement, voir CSS) : Accueil + les 3 premiers favoris de l'utilisateur (étoile du
        // menu ; ordre réglable dans Paramètres › Apparence) ou, à défaut, une sélection par défaut — jamais recalculée
        // depuis l'usage réel, pour ne pas casser la mémoire musculaire d'une barre qui changerait toute seule.
        // $_nav, $_favItems et $_activeSlug viennent de templates/partials/sidebar_nav.php.
        $_barItems = array_slice($_favItems, 0, 3);
        if (!$_barItems) {
            $_routed = array_column(array_filter(\App\Core\ModuleRegistry::flatten($_nav), fn ($i) => isset($i['route'])), 'slug');
            $_barItems = \App\Core\ModuleRegistry::pick($_nav, \App\Models\Family::defaultQuickNav($_routed));
        }
    ?>
    <nav class="bottom-nav" aria-label="Navigation rapide">
        <a href="<?= BASE_URL ?>/" class="bottom-nav-item <?= $_activeSlug === 'dashboard' ? 'active' : '' ?>">
            <span class="bottom-nav-icon">🏠</span>
            <span class="bottom-nav-label">Accueil</span>
        </a>
        <?php foreach ($_barItems as $_barItem): ?>
        <a href="<?= BASE_URL . htmlspecialchars($_barItem['route']) ?>" class="bottom-nav-item <?= $_barItem['slug'] === $_activeSlug ? 'active' : '' ?>">
            <span class="bottom-nav-icon"><?= $_barItem['icon'] ?></span>
            <span class="bottom-nav-label"><?= htmlspecialchars($_barItem['label']) ?></span>
        </a>
        <?php endforeach; ?>
        <button type="button" class="bottom-nav-item bottom-nav-more" data-on-click="toggleSidebar()">
            <span class="bottom-nav-icon">☰</span>
            <span class="bottom-nav-label">Plus</span>
        </button>
        <?php if ($_navEnabled('ai_assistant') && $_ollamaConfigured && !in_array('ai_assistant', $_lockedModules, true)): ?>
        <button type="button" class="bottom-nav-item" data-on-click="toggleAiAssistantPanel(true)">
            <span class="bottom-nav-icon">🎤</span>
            <span class="bottom-nav-label">Assistant</span>
        </button>
        <?php endif; ?>
    </nav>
    <?php endif; ?>

    <!-- Main content -->
    <div class="main-content">
        <!-- Top bar -->
        <header class="topbar">
            <h1 class="page-title"><?= htmlspecialchars($pageTitle ?? '') ?></h1>
            <div class="alert-banner" id="alert-banner" style="display:none">
                <div class="alert-banner-track" id="alert-banner-track"></div>
            </div>
            <div class="topbar-actions">
                <?php if (!empty($_quickActions)): ?>
                <button type="button" class="btn btn-primary btn-sm topbar-create" id="quick-add-trigger" data-on-click="toggleQuickAdd()"
                        aria-haspopup="menu" aria-expanded="false" aria-controls="quick-add-popover" title="Créer (touche n)">
                    <span aria-hidden="true">＋</span><span class="topbar-create-label"> Créer</span>
                </button>
                <?php endif; ?>
                <button class="nav-search-trigger" data-on-click="openNavSearch()" title="Recherche rapide (Ctrl/Cmd+K)">
                    <span>🔎 Rechercher…</span>
                    <span class="nav-search-kbd">Ctrl K</span>
                </button>
                <button class="btn-icon nav-search-trigger-mobile" data-on-click="openNavSearch()" title="Rechercher">🔎</button>

                <button type="button" class="btn-icon topbar-menu-trigger" id="topbar-menu-trigger" data-on-click="toggleTopbarMenu()" title="Plus d'options">
                    ⋯
                    <?php if ($unreadAnnouncements > 0): ?>
                        <span class="badge-dot"><?= $unreadAnnouncements ?></span>
                    <?php endif; ?>
                </button>

                <?php if ($_navEnabled('mail') && \App\Models\AbmailSettings::configured()): ?>
                <?php $_topMailUnread = (int)\App\Core\FamilyMail::unreadCached($family ?? [], false, false); // cache seul : jamais d'attente d'abmailserver, le badge se rafraîchit en différé ?>
                <a class="btn-icon" href="<?= BASE_URL ?>/messagerie" title="Messagerie" aria-label="Messagerie" style="text-decoration:none;position:relative">
                    📬
                    <span class="badge-dot" id="topbar-mail-unread"<?= $_topMailUnread ? '' : ' style="display:none"' ?>><?= $_topMailUnread ?></span>
                </a>
                <?php endif; ?>

                <button class="btn-icon" id="notif-bell" data-on-click="toggleNotifications()" title="Notifications" aria-label="Notifications" aria-haspopup="dialog" aria-expanded="false">
                    🔔
                    <?php if ($unreadCount > 0): ?>
                        <span class="badge-dot" id="notif-badge"><?= $unreadCount ?></span>
                    <?php endif; ?>
                </button>
            </div>
        </header>

        <!-- Notifications panel -->
        <div class="notifications-panel" id="notifications-panel" role="dialog" aria-label="Notifications" style="display:none">
            <div class="notif-header">
                <span>Notifications</span>
                <button data-on-click="markAllRead()" class="btn-text">Tout lire</button>
            </div>
            <div class="notif-tabs" role="tablist">
                <button type="button" role="tab" class="notif-tab" data-filter="unread" aria-selected="true" data-on-click="setNotifFilter('unread')">Non lues <span class="notif-tab-count" id="notif-tab-count"></span></button>
                <button type="button" role="tab" class="notif-tab" data-filter="all" aria-selected="false" data-on-click="setNotifFilter('all')">Toutes</button>
            </div>
            <div id="notif-list"></div>
            <div class="notif-footer">
                <a href="<?= BASE_URL ?>/notifications">Voir tout →</a>
                <a href="<?= BASE_URL ?>/settings/notifications">⚙️ Préférences</a>
            </div>
        </div>

        <!-- Prévisualisation lecture seule d'une notification — voir readNotif() dans app.js.
             Volontairement sans aucune action : seul un lien "Ouvrir la page complète" permet
             d'agir, pour que cette modal reste un simple raccourci de consultation. -->
        <div class="modal-overlay" id="notif-preview-modal" style="display:none">
            <div class="modal">
                <div class="modal-header">
                    <h3 id="notif-preview-title"></h3>
                    <button data-on-click="closeModal('notif-preview-modal')">✕</button>
                </div>
                <div class="modal-body">
                    <p id="notif-preview-time" style="color:var(--text-muted);font-size:.8rem;margin-top:0"></p>
                    <div id="notif-preview-fields"></div>
                </div>
                <div class="modal-footer">
                    <a href="#" id="notif-preview-link" class="btn btn-primary">Ouvrir la page complète</a>
                    <button class="btn btn-secondary" data-on-click="closeModal('notif-preview-modal')">Fermer</button>
                </div>
            </div>
        </div>

        <?php if ($_navEnabled('ai_assistant') && $_ollamaConfigured && !in_array('ai_assistant', $_lockedModules, true)): ?>
        <!-- Assistant IA : bulle superposée, pas une page (voir toggleAiAssistantPanel()) -->
        <div class="ai-assistant-panel" id="ai-assistant-panel">
            <div class="ai-assistant-panel-header">
                <span>🤖 Assistant</span>
                <div style="display:flex;gap:.5rem;align-items:center">
                    <a href="<?= BASE_URL ?>/ai-assistant" class="btn-text" title="Historique complet">Historique</a>
                    <button data-on-click="toggleAiAssistantPanel()" class="btn-text" title="Fermer">✕</button>
                </div>
            </div>
            <div class="chat-container">
                <div class="chat-messages" id="chat-messages"></div>
                <div class="chat-input-bar">
                    <input type="text" id="chat-input" placeholder="Écrire à l'assistant…" data-on-keydown="sendAssistantMessage()" data-key="Enter">
                    <button type="button" class="voice-record-btn" id="chat-mic-btn" data-on-click="toggleVoiceInput()" title="Dicter votre message" style="display:none">🎤</button>
                    <button class="btn btn-primary" id="chat-send-btn" data-on-click="sendAssistantMessage()">Envoyer</button>
                </div>
            </div>
        </div>
        <script src="<?= ASSETS_URL ?>/js/ai_assistant.js?v=<?= APP_VERSION ?>"></script>
        <?php endif; ?>

        <!-- Flash messages -->
        <?php $success = \App\Core\Session::getFlash('success'); $error = \App\Core\Session::getFlash('error'); ?>
        <?php if ($success): ?>
            <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <!-- Page content -->
        <div class="content-area">
            <?php
            // Mise en avant ABHD sur la page d'accueil de chaque module — jamais sur les
            // sous-pages (fiche d'un projet, d'un album…), pour éviter la lassitude.
            $_moduleHomePaths = ['/wall','/albums','/calendar','/custody','/comm-log','/tasks',
                '/projects','/budget','/documents','/warranties','/baby','/location','/emergency',
                '/wishlist','/polls','/links','/contacts','/meals','/chat','/stock'];
            if (in_array(rtrim(substr($currentPath, strlen(BASE_URL)), '/'), $_moduleHomePaths, true)) {
                $placement = 'module_pages';
                require BASE_PATH . '/templates/partials/abhd_spotlight.php';
            }
            ?>
            <?= $content ?? '' ?>
        </div>
    </div>
</div>
<?php else: ?>
<div class="auth-wrapper">
    <?= $content ?? '' ?>
</div>
<?php endif; ?>

<?php if (!empty($_quickActions)): ?>
<!-- Menu « Créer » : même principe que le menu « ⋯ » (hors du DOM de .topbar, positionné en JS). -->
<div class="topbar-menu-popover" id="quick-add-popover" role="menu" aria-label="Créer" style="display:none">
    <?php foreach ($_quickActions as $_qa): ?>
    <a href="<?= BASE_URL . htmlspecialchars($_qa['route']) ?>" class="topbar-menu-item" role="menuitem" data-action-slug="<?= htmlspecialchars($_qa['slug']) ?>" data-keywords="<?= htmlspecialchars($_qa['keywords']) ?>">
        <span class="topbar-menu-item-icon" aria-hidden="true"><?= $_qa['icon'] ?></span> <?= htmlspecialchars($_qa['label']) ?>
    </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (\App\Core\Session::isLoggedIn()): // pages publiques (connexion, inscription…) : ni menu ni visite guidée, et ces fragments lisent $currentUser / $currentPath / $unreadAnnouncements posés plus haut pour les comptes connectés ?>
<!-- Menu "⋯" de la topbar (Annonces, thème, signaler un problème, comment ça marche) — hors du
     DOM de .topbar, qui a overflow:hidden + backdrop-filter (containing block pour
     position:fixed) : dedans, ce menu serait tronqué/mal empilé quel que soit son z-index. -->
<div class="topbar-menu-popover" id="topbar-menu-popover" style="display:none">
    <a href="<?= BASE_URL ?>/announcements" class="topbar-menu-item">
        <span class="topbar-menu-item-icon">📣</span> Annonces
        <?php if ($unreadAnnouncements > 0): ?>
            <span class="topbar-menu-item-badge"><?= $unreadAnnouncements ?></span>
        <?php endif; ?>
    </a>
    <button type="button" class="topbar-menu-item" data-on-click="toggleTheme()">
        <span class="topbar-menu-item-icon theme-icon-sun">☀️</span><span class="topbar-menu-item-icon theme-icon-moon">🌙</span> Changer de thème
    </button>
    <?php require BASE_PATH . '/templates/partials/tour_widget.php'; ?>
    <button type="button" class="topbar-menu-item" data-on-click="openReportIssueModal()">
        <span class="topbar-menu-item-icon">🐞</span> Signaler un problème
    </button>
</div>

<?php require BASE_PATH . '/templates/partials/tour_modal.php'; ?>
<?php endif; ?>

<!-- Signaler un problème (disponible sur toutes les pages, y compris l'accès co-parent restreint) -->
<div class="modal-overlay" id="report-issue-modal" style="display:none">
    <div class="modal">
        <div class="modal-header">
            <h3>🐞 Signaler un problème</h3>
            <button data-on-click="closeModal('report-issue-modal')">✕</button>
        </div>
        <div class="modal-body">
            <p style="color:var(--text-muted);font-size:.85rem">
                Décrivez brièvement ce qui ne va pas (facultatif) : un diagnostic technique (navigateur, page, cache…) sera joint automatiquement pour le support.
            </p>
            <div class="form-group">
                <textarea id="report-issue-description" rows="3" placeholder="Ex : le calendrier ne s'affiche pas…"></textarea>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" data-on-click="closeModal('report-issue-modal')">Annuler</button>
            <button class="btn btn-primary" id="report-issue-submit-btn" data-on-click="submitReportIssue()">Envoyer</button>
        </div>
    </div>
</div>

<script nonce="<?= \App\Core\Csp::nonce() ?>">
window.NOTIF_TYPES = <?= json_encode(\App\Core\NotificationTypes::TYPES, JSON_UNESCAPED_UNICODE) ?>;
const BASE_URL = <?= json_encode(BASE_URL) ?>;
const APP_TIMEZONE = <?= json_encode(defined('APP_TIMEZONE') ? APP_TIMEZONE : 'Europe/Paris') ?>;
const APP_VERSION = <?= json_encode((string)APP_VERSION) ?>;
const LOCATION_TRACKING_ENABLED = <?= json_encode(\App\Core\Session::isLoggedIn() && !empty(\App\Core\Session::user()['location_tracking_enabled'])) ?>;
const CURRENT_USER_NAME = <?= json_encode(\App\Core\Session::isLoggedIn() ? (\App\Core\Session::user()['name'] ?? '') : '') ?>;
</script>
<script src="<?= ASSETS_URL ?>/js/actions-allowed.js?v=<?= APP_VERSION ?>"></script>
<script src="<?= ASSETS_URL ?>/js/actions.js?v=<?= APP_VERSION ?>"></script>
<script src="<?= ASSETS_URL ?>/js/app.js?v=<?= APP_VERSION ?>"></script>
<?php if (isset($_nav)): ?><script src="<?= ASSETS_URL ?>/js/quick-actions.js?v=<?= APP_VERSION ?>"></script><?php endif; ?>
<script nonce="<?= \App\Core\Csp::nonce() ?>">
if ('serviceWorker' in navigator) {
    // Register as early as possible so .ready resolves before initPushSubscription runs
    navigator.serviceWorker.register('<?= BASE_URL ?>/sw.js?v=<?= APP_VERSION ?>')
        .then(() => initPushSubscription());
}
// PWA install prompt
let deferredPrompt;
window.addEventListener('beforeinstallprompt', e => {
    e.preventDefault();
    deferredPrompt = e;
    ['pwa-install-btn', 'pwa-install-btn-settings'].forEach(id => {
        const btn = document.getElementById(id);
        if (btn) btn.style.display = id === 'pwa-install-btn' ? 'flex' : 'inline-block';
    });
});
function installPWA() {
    if (!deferredPrompt) return;
    deferredPrompt.prompt();
    deferredPrompt.userChoice.then(() => {
        deferredPrompt = null;
        ['pwa-install-btn', 'pwa-install-btn-settings'].forEach(id => {
            const btn = document.getElementById(id);
            if (btn) btn.style.display = 'none';
        });
    });
}
if (typeof isStandalonePWA === 'function' && isStandalonePWA()) {
    const statusEl = document.getElementById('pwa-install-status');
    if (statusEl) statusEl.style.display = 'block';
}
</script>
<?php if (isset($extraJs)): ?>
    <?php foreach ((array)$extraJs as $js): ?>
        <script src="<?= ASSETS_URL ?>/js/<?= $js ?>?v=<?= APP_VERSION ?>"></script>
    <?php endforeach; ?>
<?php endif; ?>
</body>
</html>
