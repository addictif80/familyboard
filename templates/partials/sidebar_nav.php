<?php
/**
 * Menu principal de l'espace connecté, généré depuis App\Core\ModuleRegistry.
 * Attend : $currentUser, $_disabledModules, $currentPath, $_hasCustodyAccess, $_vaultwarden, $_ollamaConfigured,
 * $_lockedModules (modules premium non inclus dans l'offre de la famille, voir FamilySubscription::lockedModulesForFamily()).
 * Produit : $_nav (menu visible), $_activeSlug, $_navPrefs, $_favSlugs (favoris visibles), $_quickActions (actions rapides
 * permises) et $_shortcutList (raccourcis clavier), pour la barre du bas et la barre du haut (layout.php).
 *
 * Blocs : entrées hors section, « Favoris » (étoile), « Récents » (3 derniers modules ouverts, hors favoris et page
 * courante), puis les sections. Les entrées des blocs Favoris / Récents sont des doublons de celles des sections
 * (data-dup) : app.js les ignore pour la recherche et la palette Ctrl K.
 * Le balisage (nav-item / nav-link / data-section…) est celui qu'utilisent app.js (sections repliables, recherche du
 * tiroir) : ne pas le modifier sans adapter ces scripts.
 */
use App\Core\ModuleRegistry;
use App\Core\NavPreferences;

$_nav = ModuleRegistry::navigation($_disabledModules, $currentUser['role'], [
    'custody_access'  => !empty($_hasCustodyAccess),
    'vaultwarden'     => !empty($_vaultwarden),
    'ai_ready'        => !empty($_ollamaConfigured),
    'mail_ready'      => \App\Models\AbmailSettings::configured(),
    'locked_modules'  => $_lockedModules ?? [],
]);
$_activeSlug  = ModuleRegistry::activeSlug($currentPath, BASE_URL);
$_navPrefs    = NavPreferences::load((int)$currentUser['id']);
$_favItems    = ModuleRegistry::pick($_nav, $_navPrefs['favorites']);
$_favSlugs    = array_column($_favItems, 'slug');

// Modules récents : on note l'ouverture une seule fois par module consécutif (pas à chaque rechargement ni à
// chaque page d'un même module), pour ne pas écrire en base à chaque affichage.
if ($_activeSlug !== null && $_activeSlug !== 'dashboard' && ($_SESSION['nav_last_slug'] ?? null) !== $_activeSlug) {
    NavPreferences::touchRecent((int)$currentUser['id'], $_activeSlug);
    $_SESSION['nav_last_slug'] = $_activeSlug;
}
$_recentItems = array_slice(array_values(array_filter(
    ModuleRegistry::pick($_nav, NavPreferences::recents((int)$currentUser['id'])),
    fn ($i) => !in_array($i['slug'], $_favSlugs, true) && $i['slug'] !== $_activeSlug
)), 0, NavPreferences::MAX_RECENTS_SHOWN);

$_collapsedKeys = $_navPrefs['collapsed'] ?? [];

// Actions rapides (bouton « Créer », palette Ctrl K) et raccourcis clavier « g puis lettre » : mêmes règles de visibilité que le menu.
$_quickActions = ModuleRegistry::actions($_disabledModules, $currentUser['role']);
$_shortcutList = $_navPrefs['shortcuts']
    ? array_merge(ModuleRegistry::shortcuts($_nav), [['s', 'Paramètres', '/settings']])
    : [];

$_renderNavItem = function (array $item, ?string $section, bool $dup = false) use ($_activeSlug, $currentUser, $_favSlugs, $_collapsedKeys): void {
    $isActive = $item['slug'] === $_activeSlug;
    $isFav = in_array($item['slug'], $_favSlugs, true);
    $isLocked = !empty($item['locked']);
    $hasBadge = ($item['badge'] ?? null) === 'dm_unread';
    $dmUnread = $hasBadge ? (int)\App\Models\DirectMessage::getUnreadTotal($currentUser['id']) : 0;
    $isMail = ($item['badge'] ?? null) === 'mail_unread';
    $mailUnread = $isMail ? (int)\App\Core\FamilyMail::unreadCached($family ?? [], false, false) : 0;
    $classes = ['nav-item'];
    if ($isActive) $classes[] = 'active';
    if ($isLocked) $classes[] = 'nav-locked';
    if ($dmUnread > 0 || $mailUnread > 0) $classes[] = 'has-badge';
    if ($section !== null && in_array($section, $_collapsedKeys, true)) $classes[] = 'nav-section-collapsed';
    $upsellHref = BASE_URL . '/abonnement?upsell=' . urlencode($item['slug']);
    ?>
            <li class="<?= implode(' ', $classes) ?>"<?= $section !== null ? ' data-section="' . htmlspecialchars($section) . '"' : '' ?><?= $dup ? ' data-dup="1"' : '' ?><?= isset($item['route']) ? ' data-slug="' . htmlspecialchars($item['slug']) . '"' : '' ?>>
                <?php if ($isLocked): ?>
                <a href="<?= htmlspecialchars($upsellHref) ?>" class="nav-link" title="Débloquer avec Premium">
                <?php elseif (isset($item['action'])): ?>
                <button type="button" data-on-click="<?= htmlspecialchars($item['action']) ?>" class="nav-link nav-link-button">
                <?php else: ?>
                <a href="<?= BASE_URL . htmlspecialchars($item['route']) ?>" class="nav-link"<?= $isActive ? ' aria-current="page"' : '' ?>>
                <?php endif; ?>
                    <span class="nav-icon"><?= $item['icon'] ?></span>
                    <span class="nav-label"><?= htmlspecialchars($item['label']) ?></span>
                    <?php if ($isLocked): ?><span class="nav-lock" aria-hidden="true">🔒</span><?php endif; ?>
                    <?php if ($dmUnread > 0): ?><span class="badge-dot"><?= $dmUnread ?></span><?php endif; ?>
                    <?php if ($isMail): ?><span class="badge-dot" id="nav-mail-unread"<?= $mailUnread ? '' : ' style="display:none"' ?>><?= $mailUnread ?></span><?php endif; ?>
                <?php if ($isLocked || !isset($item['action'])): ?></a><?php else: ?></button><?php endif; ?>
                <?php if (isset($item['route']) && !$isLocked): ?>
                <button type="button" class="nav-fav-btn<?= $isFav ? ' is-fav' : '' ?>" data-fav-slug="<?= htmlspecialchars($item['slug']) ?>"
                        aria-pressed="<?= $isFav ? 'true' : 'false' ?>"
                        aria-label="<?= htmlspecialchars(($isFav ? 'Retirer des favoris : ' : 'Ajouter aux favoris : ') . $item['label']) ?>"
                        title="<?= $isFav ? 'Retirer des favoris' : 'Ajouter aux favoris' ?>"><?= $isFav ? '★' : '☆' ?></button>
                <?php endif; ?>
            </li>
    <?php
};

$_renderExtraBlock = function (string $key, string $label, array $items) use ($_renderNavItem, $_collapsedKeys): void {
    $collapsed = in_array($key, $_collapsedKeys, true);
    ?>
            <li class="nav-section-label<?= $collapsed ? ' collapsed' : '' ?>" data-section-toggle="<?= $key ?>" role="button" tabindex="0"<?= $items ? '' : ' hidden' ?>>
                <span><?= htmlspecialchars($label) ?></span><span class="nav-section-chevron">▾</span>
            </li>
            <?php foreach ($items as $item) $_renderNavItem($item, $key, true); ?>
    <?php
};
?>
        <ul class="nav-menu" data-nav-collapsed="<?= $_navPrefs['collapsed'] === null ? '' : htmlspecialchars(implode(',', $_navPrefs['collapsed'])) ?>" data-nav-saved="<?= $_navPrefs['collapsed'] === null ? '0' : '1' ?>" data-nav-favorites="<?= htmlspecialchars(implode(',', $_favSlugs)) ?>" data-shortcuts="<?= htmlspecialchars(json_encode($_shortcutList, JSON_UNESCAPED_UNICODE)) ?>" data-can-create="<?= $_quickActions ? '1' : '0' ?>">
            <?php foreach ($_nav['top'] as $_item) $_renderNavItem($_item, null); ?>
            <?php if (!empty($_lockedModules)): ?>
            <li class="nav-premium-cta">
                <a href="<?= BASE_URL ?>/abonnement" class="nav-premium-cta-link">
                    <span class="nav-premium-cta-icon">✨</span>
                    <span class="nav-premium-cta-text">
                        <strong>Passer Premium</strong>
                        <span>Débloquez tous les modules</span>
                    </span>
                </a>
            </li>
            <?php endif; ?>
            <?php $_renderExtraBlock('favoris', 'Favoris', $_favItems); ?>
            <?php $_renderExtraBlock('recents', 'Récents', $_recentItems); ?>
            <?php foreach ($_nav['sections'] as $_sectionKey => $_section): ?>
            <li class="nav-section-label<?= in_array($_sectionKey, $_collapsedKeys, true) ? ' collapsed' : '' ?>" data-section-toggle="<?= htmlspecialchars($_sectionKey) ?>" role="button" tabindex="0">
                <span><?= htmlspecialchars($_section['label']) ?></span><span class="nav-section-chevron">▾</span>
            </li>
                <?php foreach ($_section['items'] as $_item) $_renderNavItem($_item, $_sectionKey); ?>
            <?php endforeach; ?>
        </ul>
<?php
// Le badge de la messagerie n'est interrogé que si le module est utilisable : un module grisé (hors offre) répond 402 à son API.
$_mailNavItem = null;
foreach (ModuleRegistry::flatten($_nav) as $_candidate) { if (($_candidate['module'] ?? null) === 'mail') { $_mailNavItem = $_candidate; break; } }
if ($_mailNavItem !== null && empty($_mailNavItem['locked'])): ?>
<script nonce="<?= \App\Core\Csp::nonce() ?>">
(function () { // rafraîchit le badge de la messagerie sans jamais retarder l'affichage de la page
    fetch(<?= json_encode(BASE_URL) ?> + '/api/mail/unread', {headers: {'X-Requested-With': 'XMLHttpRequest'}}).then(function (r) { return r.json(); }).then(function (d) {
        document.querySelectorAll('#nav-mail-unread, #topbar-mail-unread').forEach(function (b) {
            if (d.unread === null || d.unread === undefined) return;
            b.textContent = d.unread; b.style.display = d.unread > 0 ? '' : 'none';
        });
    }).catch(function () {});
})();
</script>
<?php endif; ?>
