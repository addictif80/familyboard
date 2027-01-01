<?php
$pageTitle = 'Coffre-fort numérique';
ob_start();

use App\Models\Vault;
?>
<?php
use App\Core\Ui;
$vtoken = htmlspecialchars($params['token'] ?? '');
if ($trustee) { $bannerFamilyId = (int)$trustee['family_id']; ?>
<div class="pub-page pub-page-banner"><?php require BASE_PATH . '/templates/partials/public_signup_banner.php'; ?></div>
<?php }
if (!$trustee) {
    Ui::publicInvalid('Lien invalide', 'Ce lien d\'accès n\'existe pas. Contactez la famille pour en obtenir un nouveau.', '🔐');
} else {
    Ui::publicStart('Coffre-fort numérique', '🔐', ($family['name'] ?? 'Famille') . ' — bonjour ' . $trustee['name'] . ', vous êtes la personne de confiance.');
    if ($trustee['status'] === 'none' || $trustee['status'] === 'denied') {
        Ui::note('En cas de décès ou d\'incapacité d\'un membre de cette famille, vous pouvez demander l\'accès au coffre-fort numérique. Un administrateur de la famille devra valider votre demande avant toute ouverture.', '🔐');
        echo '<button class="btn btn-primary btn-lg" data-on-click="requestVaultAccess()">Demander l\'accès</button>';
    } elseif ($trustee['status'] === 'requested') {
        Ui::note('⏳ Votre demande d\'accès est en attente de validation par un administrateur de la famille.', '⏳', 'warn');
    } elseif ($trustee['status'] === 'approved') {
        Ui::note('Votre accès a été validé. Vous pouvez consulter le contenu du coffre-fort ci-dessous.', '✅', 'ok');
        if (!empty($entries)) echo '<a class="btn btn-primary" href="' . BASE_URL . '/vault-access/' . $vtoken . '/download-all">⬇️ Tout télécharger (.zip)</a>';
        foreach (\App\Models\Vault::CATEGORIES as $slug => $cat) {
            $catEntries = array_values(array_filter($entries, fn($e) => $e['category'] === $slug));
            if (empty($catEntries)) continue;
            Ui::publicSection($cat['label'], $cat['icon']); ?>
            <ul class="pub-list">
            <?php foreach ($catEntries as $e): ?>
                <li class="pub-item">
                    <strong><?= htmlspecialchars($e['title']) ?></strong>
                    <?php if ($e['content']): ?><div class="u-mt-sm"><?= nl2br(htmlspecialchars($e['content'])) ?></div><?php endif; ?>
                    <?php if ($e['file_path']): ?><div class="u-mt-sm u-fs-85">📎 <a href="<?= BASE_URL ?>/vault-access/<?= $vtoken ?>/entries/<?= $e['id'] ?>/file" target="_blank">📥 <?= htmlspecialchars($e['file_original']) ?></a></div><?php endif; ?>
                </li>
            <?php endforeach; ?>
            </ul>
        <?php }
        if (empty($entries)) echo '<p class="pub-text">Le coffre-fort ne contient encore aucune entrée.</p>';
    }
    Ui::publicEnd('Accès réservé à la personne de confiance désignée — confidentiel');
}
?>

<style>.pub-page-banner { padding-bottom: 0; }</style>

<script nonce="<?= \App\Core\Csp::nonce() ?>">
const VAULT_TOKEN = <?= json_encode($params['token'] ?? '') ?>;

async function requestVaultAccess() {
    const r = await fetch(`${BASE_URL}/vault-access/${VAULT_TOKEN}/request`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    }).then(res => res.json());
    if (r.success) {
        window.location.reload();
    } else {
        alert(r.error || 'Erreur.');
    }
}
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
