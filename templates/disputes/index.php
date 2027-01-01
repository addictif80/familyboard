<?php
$pageTitle = 'Dossiers de litige';
$extraJs = ['wizard.js', 'vendor/qrcode.min.js', 'disputes.js'];
ob_start();

use App\Core\Ui;

use App\Core\DateHelper;

$exchangeTypeLabel = ['telephone' => '📞 Téléphone', 'email' => '✉️ E-mail', 'courrier' => '📮 Courrier'];
?>
<?php
$chips = array_map(fn($d) => ['label' => $d['title'] . ($d['status'] === 'closed' ? ' (clos)' : ''), 'icon' => $d['status'] === 'open' ? '🟠' : '⚪', 'href' => BASE_URL . '/disputes?id=' . $d['id'], 'active' => $selected && (int)$selected['id'] === (int)$d['id']], $disputes);
if ($selected) {
    $open = $selected['status'] === 'open';
    Ui::pageStart($selected['title'], '⚖️', $open ? '🟠 Dossier en cours' : '⚪ Dossier clos',
        '<button class="btn btn-secondary" data-on-click="openEditDisputeModal()">✏️ Modifier</button>'
        . '<button class="btn btn-secondary" data-on-click="toggleDisputeStatus()">' . ($open ? '✅ Clore' : '🔄 Rouvrir') . '</button>'
        . '<button class="btn btn-secondary" data-on-click="openShareModal()">🔗 Partager</button>'
        . '<button class="btn btn-ghost u-danger" data-on-click="deleteDispute()">🗑 Supprimer</button>');
} else {
    Ui::pageStart('Dossiers de litige', '⚖️', 'Pièces, échanges et chronologie : tout pour défendre vos droits');
}
if ($disputes) Ui::chips($chips, 'openNewDisputeModal()', '+ Nouveau dossier');

if (!$selected) {
    Ui::emptyState('⚖️', 'Ouvrez votre premier dossier', 'Rassemblez pièces jointes et échanges, et partagez le dossier par lien sécurisé.', '<button class="btn btn-primary" data-quick-add data-on-click="openNewDisputeModal()">+ Nouveau dossier</button>');
} else {
    Ui::facts([
        ['label' => 'Partie adverse', 'value' => (string)$selected['opposing_party']],
        ['label' => 'Début du litige', 'value' => DateHelper::format($selected['start_date'], 'd/m/Y')],
        ['label' => 'Créé par', 'value' => (string)$selected['author_name']],
    ], trim(strip_tags($selected['details'] ?? '')) ? (string)$selected['details'] : '');

    Ui::panelStart('📎 Pièces jointes', 'PDF, Word, Excel, images ou e-mail (.eml) — 20 Mo max.');
    ?>
    <div id="dispute-doc-list">
        <?php if (empty($documents)): ?><p class="u-muted-sm">Aucune pièce jointe.</p><?php endif; ?>
        <?php foreach ($documents as $doc): ?>
        <div class="member-item" data-doc-id="<?= $doc['id'] ?>">
            <div class="member-info">
                <strong><?= htmlspecialchars($doc['file_original']) ?></strong>
                <small>ajouté par <?= htmlspecialchars($doc['uploader_name']) ?> le <?= DateHelper::fromUtc($doc['uploaded_at'], 'd/m/Y à H:i') ?></small>
            </div>
            <a class="btn btn-secondary btn-sm" href="<?= BASE_URL ?>/disputes/<?= $selected['id'] ?>/documents/<?= $doc['id'] ?>" target="_blank">Télécharger</a>
            <button class="btn btn-ghost btn-sm u-danger" data-on-click="deleteDisputeDocument(<?= $doc['id'] ?>)">Supprimer</button>
        </div>
        <?php endforeach; ?>
    </div>
    <form id="dispute-doc-form" class="mod-inline-fields u-mt-md" data-on-submit="" data-prevent>
        <input type="file" id="dispute-doc-file" accept=".pdf,.doc,.docx,.xls,.xlsx,.eml,image/*" aria-label="Pièce jointe">
        <button type="button" class="btn btn-primary" data-on-click="uploadDisputeDocument()">+ Ajouter</button>
    </form>
    <?php Ui::panelEnd();

    Ui::panelStart('🗂️ Traçabilité des échanges', 'Appels, e-mails et courriers : datés, pour garder la preuve.',
        '<button type="button" class="btn btn-primary" data-on-click="openModal(\'exchange-modal\')">+ Ajouter un échange</button>');
    ?>
    <div id="dispute-exchange-list">
        <?php if (empty($exchanges)): ?><p class="u-muted-sm">Aucun échange enregistré.</p><?php endif; ?>
        <?php foreach ($exchanges as $ex): ?>
        <div class="member-item" data-exchange-id="<?= $ex['id'] ?>">
            <div class="member-info">
                <strong><?= $exchangeTypeLabel[$ex['type']] ?> — <?= htmlspecialchars($ex['contact_info']) ?></strong>
                <small><?= DateHelper::format($ex['exchange_date'], 'd/m/Y') ?> · <?= htmlspecialchars($ex['author_name']) ?><?= $ex['notes'] ? ' — ' . htmlspecialchars($ex['notes']) : '' ?></small>
            </div>
            <button class="btn btn-ghost btn-sm u-danger" data-on-click="deleteDisputeExchange(<?= $ex['id'] ?>)">Supprimer</button>
        </div>
        <?php endforeach; ?>
    </div>
    <?php Ui::panelEnd();

    if ($user['role'] === 'admin') {
        Ui::panelStart('🕵️ Ouvertures du lien public', 'Visible uniquement par les administrateurs de la famille.');
        if (empty($accessLog)) { ?>
            <p class="u-muted-sm">Aucune ouverture enregistrée.</p>
        <?php } else { ?>
            <div class="mod-scroll">
            <?php foreach ($accessLog as $log): ?>
                <div class="mod-log-row"><?= DateHelper::fromUtc($log['accessed_at'], 'd/m/Y à H:i') ?> — <code><?= htmlspecialchars($log['ip_address'] ?? 'IP inconnue') ?></code></div>
            <?php endforeach; ?>
            </div>
        <?php }
        Ui::panelEnd();
    }
}
Ui::pageEnd();
?>

<?php if ($selected): ?>
<!-- Nouvel échange -->
<?php Ui::wizardStart('exchange-modal', 'Nouvel échange', 'addDisputeExchange()', ['icon' => '🗂️', 'submitLabel' => 'Ajouter l\'échange']); ?>
<?php Ui::wizardStep('Par quel canal ?', 'Téléphone, e-mail ou courrier.', 'Canal'); ?>
    <div class="form-group"><label for="exchange-type">Canal</label>
        <select id="exchange-type" data-recap="Canal"><option value="telephone">📞 Téléphone</option><option value="email">✉️ E-mail</option><option value="courrier">📮 Courrier</option></select></div>
    <div class="form-group"><label for="exchange-contact" id="exchange-contact-label">Numéro de téléphone</label><input type="text" id="exchange-contact" data-recap="Contact" required placeholder="06 12 34 56 78"></div>
<?php Ui::wizardStep('Quand, et de quoi a-t-on parlé ?', 'La date et un résumé facultatif.', 'Date'); ?>
    <div class="form-group"><label for="exchange-date">Date</label><input type="date" id="exchange-date" data-recap="Date" value="<?= date('Y-m-d') ?>" required></div>
    <div class="form-group"><label for="exchange-notes">Résumé (facultatif)</label><input type="text" id="exchange-notes" data-recap="Résumé" placeholder="Objet de l'échange…"></div>
<?php Ui::wizardStep('On vérifie ?', '', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<?php endif; ?>

<!-- New/Edit Dispute Modal -->
<?php Ui::wizardStart('dispute-modal', 'Nouveau dossier', 'saveDispute()', ['icon' => '⚖️']); ?>
<input type="hidden" id="dispute-id">
<?php Ui::wizardStep('De quel litige s\'agit-il ?', 'Un titre et la partie adverse.', 'Litige'); ?>
<div class="form-group">
                <label for="dispute-title">Titre</label>
                <input type="text" id="dispute-title" placeholder="Litige avec le voisin, Réclamation opérateur…" data-recap="Titre" required>
            </div>
<div class="form-group flex-2">
                    <label for="dispute-opposing-party">Partie adverse</label>
                    <input type="text" id="dispute-opposing-party" data-recap="Partie adverse" required>
                </div>
<?php Ui::wizardStep('Depuis quand, et que s\'est-il passé ?', 'Date de début et détails.', 'Détails'); ?>
<div class="form-group">
                    <label for="dispute-start-date">Date de début du litige</label>
                    <input type="date" id="dispute-start-date" data-recap="Date de début du litige" required>
                </div>
<div class="form-group">
                <label for="dispute-details">Détails</label>
                <textarea id="dispute-details" rows="6" placeholder="Contexte, faits, demandes en cours…" data-recap="Détails"></textarea>
            </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<!-- Share Modal -->
<div class="modal-overlay" id="share-dispute-modal" style="display:none">
    <div class="modal">
        <div class="modal-header">
            <h3>Partager le dossier</h3>
            <button data-on-click="closeModal('share-dispute-modal')">✕</button>
        </div>
        <div class="modal-body u-center">
            <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:1rem">
                Toute personne avec ce lien peut consulter les détails et pièces jointes de ce
                dossier en lecture seule, sans compte — chaque ouverture est journalisée
                (date, heure, IP), visible par les administrateurs de la famille.
            </p>
            <div id="dispute-share-qr-container" style="display:inline-block;margin-bottom:1rem"></div>
            <p style="word-break:break-all;font-size:.8rem" id="dispute-share-link-text"></p>
            <div style="display:flex;gap:.5rem;justify-content:center;flex-wrap:wrap;margin-bottom:1rem">
                <button type="button" class="btn btn-secondary btn-sm" id="dispute-share-copy-btn">📋 Copier le lien</button>
                <a href="#" target="_blank" class="btn btn-secondary btn-sm" id="dispute-share-open-link">Ouvrir</a>
            </div>
            <div style="display:flex;gap:.5rem;justify-content:center">
                <button type="button" class="btn btn-secondary btn-sm" data-on-click="regenerateDisputeShare()">🔄 Régénérer</button>
                <button type="button" class="btn btn-danger btn-sm" data-on-click="revokeDisputeShare()">Révoquer</button>
            </div>
        </div>
    </div>
</div>

<script nonce="<?= \App\Core\Csp::nonce() ?>">
const DISPUTE_ID = <?= json_encode($selected['id'] ?? null) ?>;
const SELECTED_DISPUTE = <?= json_encode($selected) ?>;
const EXCHANGE_CONTACT_LABELS = {
    telephone: 'Numéro de téléphone',
    email: 'Adresse e-mail',
    courrier: 'Adresse postale',
};
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
