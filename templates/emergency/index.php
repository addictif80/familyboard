<?php
$pageTitle = 'Fiches urgence';
$extraJs   = ['vendor/qrcode.js', 'emergency.js'];
ob_start();
?>
<?php
use App\Core\Ui;

$people = [];
foreach ($members as $m) $people[] = ['user', (int)$m['id'], $m['name'], '👤', $cards['user_' . $m['id']] ?? null];
foreach ($babies as $b) $people[] = ['baby', (int)$b['id'], $b['name'], '🍼', $cards['baby_' . $b['id']] ?? null];
$done = count(array_filter($people, fn($x) => $x[4]));

Ui::pageStart('Fiches urgence', '🚑', 'Une fiche par personne, partageable par QR code ou lien');
Ui::note('Allergies, groupe sanguin, médecin, contact d\'urgence : utile pour une baby-sitter, l\'école ou en cas d\'urgence. La fiche est visible par <strong>quiconque a le lien</strong>, sans avoir besoin de se connecter.', '🚑', 'warn');
Ui::stats([
    ['icon' => '✅', 'value' => $done . ' / ' . count($people), 'label' => 'Fiches créées', 'tone' => $done === count($people) && $people ? 'ok' : 'warn'],
]);
?>
    <?php foreach ($people as [$subjectType, $subjectId, $subjectName, $emoji, $card]): ?>
    <details class="card mod-fold" <?= count($people) === 1 || !$card ? 'open' : '' ?>>
        <summary class="mod-fold-head">
            <span class="mod-person"><span class="mod-person-icon" aria-hidden="true"><?= $emoji ?></span><?= htmlspecialchars($subjectName) ?></span>
            <?php if ($card): ?><span class="badge badge-ok">Fiche partagée</span><?php else: ?><span class="badge">À compléter</span><?php endif; ?>
        </summary>
        <div class="mod-fold-body">
            <?php include __DIR__ . '/_card_form.php'; ?>
        </div>
    </details>
    <?php endforeach; ?>
<?php Ui::pageEnd(); ?>

<!-- QR code -->
<?php Ui::modalStart('emergency-qr-modal', 'Fiche urgence — QR code', ['size' => 'sm', 'bodyClass' => 'u-center']); ?>
    <div id="emergency-qr-container" class="qr-box"></div>
    <p id="emergency-qr-link" class="share-link-text"></p>
<?php Ui::modalEnd(); ?>

<!-- Journal d'accès -->
<?php Ui::modalStart('emergency-log-modal', 'Journal d\'accès à la fiche'); ?>
    <p class="u-muted-xs u-mb-md">Chaque consultation du lien public (sans compte) est journalisée ici — 50 dernières consultations.</p>
    <div id="emergency-log-body"></div>
<?php Ui::modalEnd(); ?>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
