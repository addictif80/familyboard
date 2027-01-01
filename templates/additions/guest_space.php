<?php
$pageTitle = 'Mon espace additions';
$guestToken = $params['token'] ?? '';
$extraJs = ['additions-guest.js'];
ob_start();
?>
<?php
use App\Core\Ui;
Ui::publicStart('Mon espace additions', '🧾', 'Bonjour ' . ($guest['name'] ?: $guest['email']) . ', voici les additions et cagnottes partagées avec vous.');
Ui::note('Créez un compte FamilyBoard avec la même adresse e-mail (<strong>' . htmlspecialchars($guest['email']) . '</strong>) pour les retrouver directement dans votre compte.', 'ℹ️');
$statusLbl = ['accepted' => 'Accepté', 'declined' => 'Refusé'];
$methodLbl = ['cash' => 'Espèces', 'transfer' => 'Virement', 'wero' => 'Wero'];
if (empty($participations)) {
    echo '<p class="pub-text">Rien pour l\'instant.</p>';
} else {
    foreach ($participations as $p) { ?>
    <section class="pub-item">
        <div class="mod-panel-head">
            <div class="mod-panel-head-main">
                <h3><?= $p['is_cagnotte'] ? '🪙 ' : '🧾 ' ?><?= htmlspecialchars($p['title']) ?></h3>
                <?php if ($p['description']): ?><p><?= nl2br(htmlspecialchars($p['description'])) ?></p><?php endif; ?>
                <p>Famille <?= htmlspecialchars($p['family_name']) ?></p>
            </div>
            <div class="mod-panel-actions">
            <?php if ($p['status'] === 'pending'): ?>
                <button class="btn btn-primary btn-sm" data-on-click="guestRespond(<?= (int)$p['id'] ?>, 'accept')">Accepter</button>
                <button class="btn btn-secondary btn-sm" data-on-click="guestRespond(<?= (int)$p['id'] ?>, 'decline')">Refuser</button>
            <?php else: ?>
                <span class="badge <?= $p['status'] === 'accepted' ? 'badge-ok' : '' ?>"><?= $statusLbl[$p['status']] ?? $p['status'] ?></span>
            <?php endif; ?>
            </div>
        </div>
        <?php if (!$p['is_cagnotte']): ?>
            <div class="mod-raised"><span class="mod-raised-value"><?= number_format((float)$p['share_value'], 2, ',', ' ') ?><?= $p['split_mode'] === 'percentage' ? ' %' : ' €' ?></span>
                <span class="u-muted-sm">votre part sur un total de <?= number_format((float)$p['total_amount'], 2, ',', ' ') ?> €</span></div>
        <?php else: $methods = $p['cagnotte_methods'] ? explode(',', $p['cagnotte_methods']) : []; ?>
            <?php if ($methods): ?>
            <p class="u-muted-sm">Moyens acceptés :
                <?php foreach ($methods as $m): ?><span class="badge"><?= $methodLbl[$m] ?? $m ?></span> <?php endforeach; ?>
                <?php if ($p['cagnotte_iban']): ?> · IBAN : <code><?= htmlspecialchars($p['cagnotte_iban']) ?></code><?php endif; ?>
                <?php if ($p['cagnotte_wero_phone']): ?> · Wero : <code><?= htmlspecialchars($p['cagnotte_wero_phone']) ?></code><?php endif; ?>
            </p>
            <?php endif; ?>
        <?php endif; ?>
    </section>
    <?php }
}
echo '<p class="u-muted-xs u-center">Votre nom et votre e-mail sont conservés pour vous donner accès à cet espace tant que vous restez invité(e) à au moins une addition. Voir la <a href="' . BASE_URL . '/confidentialite">politique de confidentialité</a> pour le détail et les moyens de nous contacter, y compris pour une demande de suppression de vos données.</p>';
Ui::publicEnd('Espace invité FamilyBoard');
?>

<script nonce="<?= \App\Core\Csp::nonce() ?>">var GUEST_TOKEN = <?= json_encode($guestToken) ?>;</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
