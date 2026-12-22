<?php
/**
 * Menu principal de l'espace connecté, généré depuis App\Core\ModuleRegistry.
 * Attend : $currentUser, $_disabledModules, $currentPath, $_hasCustodyAccess, $_vaultwarden, $_ollamaConfigured.
 * Le balisage (classes nav-item / nav-link / data-section…) est celui qu'utilisent app.js (sections repliables,
 * recherche du tiroir, palette Ctrl K) : ne pas le modifier sans adapter ces scripts.
 */
use App\Core\ModuleRegistry;

$_nav = ModuleRegistry::navigation($_disabledModules, $currentUser['role'], [
    'custody_access' => !empty($_hasCustodyAccess),
    'vaultwarden'    => !empty($_vaultwarden),
    'ai_ready'       => !empty($_ollamaConfigured),
]);
$_activeSlug = ModuleRegistry::activeSlug($currentPath, BASE_URL);

$_renderNavItem = function (array $item, ?string $section) use ($_activeSlug, $currentUser): void {
    $isActive = $item['slug'] === $_activeSlug;
    ?>
            <li class="nav-item<?= $isActive ? ' active' : '' ?>"<?= $section !== null ? ' data-section="' . htmlspecialchars($section) . '"' : '' ?>>
                <?php if (isset($item['action'])): ?>
                <button type="button" onclick="<?= htmlspecialchars($item['action']) ?>" class="nav-link nav-link-button">
                <?php else: ?>
                <a href="<?= BASE_URL . htmlspecialchars($item['route']) ?>" class="nav-link"<?= $isActive ? ' aria-current="page"' : '' ?>>
                <?php endif; ?>
                    <span class="nav-icon"><?= $item['icon'] ?></span>
                    <span class="nav-label"><?= htmlspecialchars($item['label']) ?></span>
                    <?php if (($item['badge'] ?? null) === 'dm_unread'):
                        $_dmUnread = \App\Models\DirectMessage::getUnreadTotal($currentUser['id']);
                        if ($_dmUnread > 0): ?><span class="badge-dot"><?= (int)$_dmUnread ?></span><?php endif;
                    endif; ?>
                <?php if (isset($item['action'])): ?></button><?php else: ?></a><?php endif; ?>
            </li>
    <?php
};
?>
        <ul class="nav-menu">
            <?php foreach ($_nav['top'] as $_item) $_renderNavItem($_item, null); ?>
            <?php foreach ($_nav['sections'] as $_sectionKey => $_section): ?>
            <li class="nav-section-label" data-section-toggle="<?= htmlspecialchars($_sectionKey) ?>" role="button" tabindex="0">
                <span><?= htmlspecialchars($_section['label']) ?></span><span class="nav-section-chevron">▾</span>
            </li>
                <?php foreach ($_section['items'] as $_item) $_renderNavItem($_item, $_sectionKey); ?>
            <?php endforeach; ?>
        </ul>
