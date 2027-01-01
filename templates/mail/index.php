<?php
$pageTitle = 'Messagerie';
ob_start();
?>
<div class="mod-page">
<?php App\Core\Ui::pageHead('Messagerie', '📬', 'L\'adresse e-mail partagée de la famille et l\'adresse de scan de documents'); ?>
<?php if ($provisionError): ?>
    <div class="alert alert-error">
        La messagerie de la famille n'a pas pu être préparée pour le moment : <?= htmlspecialchars($provisionError) ?>
        Réessayez plus tard ; si le problème persiste, contactez le support.
    </div>
<?php else: ?>
    <div class="card mod-panel-card">
        <h2 class="mod-panel-title">📬 Courrier de la famille</h2>
        <p class="u-muted-sm">
            Une adresse partagée par toute la famille :
            <strong><?= htmlspecialchars($mail['mail_address']) ?></strong>
        </p>
        <form method="POST" action="<?= BASE_URL ?>/messagerie/ouvrir" target="_blank" rel="noopener"><?= \App\Core\Csrf::field() ?>
            <button type="submit" class="btn btn-primary">
                Ouvrir la messagerie
                <?php if ($unread): ?><span class="badge-dot" id="mail-unread-badge"><?= (int)$unread ?></span><?php endif; ?>
            </button>
        </form>
        <p class="u-muted-xs u-mt-md">
            Vous n'avez aucun mot de passe à retenir : FamilyBoard vous connecte directement.
        </p>
    </div>

    <div class="card mod-panel-card">
        <h2 class="mod-panel-title">🗂️ Adresse de scan</h2>
        <p style="font-size:.9rem">
            Envoyez ou faites suivre un PDF, une photo ou un document Word/Excel/PowerPoint à
            <strong id="mail-scan-address"><?= htmlspecialchars($mail['mail_scan_address']) ?></strong>
            <button type="button" class="btn btn-secondary btn-sm" data-on-click="navigator.clipboard.writeText(document.getElementById('mail-scan-address').textContent)">Copier</button>
        </p>
        <ul class="u-muted-sm mod-bullets">
            <li>Le texte est lu automatiquement (OCR) et le document est rangé dans <a href="<?= BASE_URL ?>/documents">Documents</a>.</li>
            <li>Seuls les e-mails envoyés <strong>depuis l'adresse d'un membre de la famille</strong> sont acceptés.</li>
            <li>Les fichiers contenant des macros sont refusés. Taille maximale : 20 Mo par fichier.</li>
            <li>Gardez cette adresse pour vous : toute personne qui la connaît peut essayer d'y écrire.</li>
        </ul>
    </div>

    <?php if (!empty($toReview)): ?>
    <div class="card mod-panel-card">
        <h2 class="mod-panel-title">⚠️ À trier à la main (<?= count($toReview) ?>)</h2>
        <p style="color:var(--text-muted);font-size:.85rem">Ces fichiers sont bien arrivés mais leur texte n'a pas pu être lu automatiquement.</p>
        <?php foreach ($toReview as $f): ?>
        <div class="mail-review-row mod-row" id="review-<?= (int)$f['id'] ?>">
            <span class="u-flex-1 u-break"><?= htmlspecialchars($f['original_name']) ?>
                <small class="u-muted"> — <?= htmlspecialchars(date('d/m/Y', strtotime($f['created_at']))) ?></small></span>
            <button class="btn btn-primary btn-sm" data-on-click="mailReview(<?= (int)$f['id'] ?>, 'adopt')">Ranger dans Documents</button>
            <button class="btn btn-secondary btn-sm" data-on-click="mailReview(<?= (int)$f['id'] ?>, 'dismiss')">Supprimer</button>
        </div>
        <?php endforeach; ?>
    </div>
    <script nonce="<?= \App\Core\Csp::nonce() ?>">
    function mailReview(id, action) {
        if (action === 'dismiss' && !confirm('Supprimer définitivement ce fichier ?')) return;
        fetch('<?= BASE_URL ?>/api/mail/scan/' + id + '/' + action, {method: 'POST', headers: {'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, body: '{}'})
            .then(r => r.json()).then(d => {
                if (d.success) { var el = document.getElementById('review-' + id); if (el) el.remove(); }
                else alert(d.error || 'Échec.');
            }).catch(() => alert('Erreur réseau.'));
    }
    </script>
    <?php endif; ?>
<?php endif; ?>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
