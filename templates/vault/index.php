<?php
$pageTitle = 'Coffre-fort numérique';
$extraJs = ['wizard.js', 'vault.js'];
ob_start();

use App\Core\Ui;

use App\Models\Vault;
?>
<?php ob_start(); ?>
        <div style="display:flex;gap:.5rem">
            <a class="btn btn-secondary btn-sm" href="<?= BASE_URL ?>/api/vault/download-all">⬇️ Tout télécharger</a>
            <button class="btn btn-primary btn-sm" onclick="openNewEntryModal()">+ Nouvelle entrée</button>
        </div>
    
<?php $__ph = ob_get_clean(); Ui::pageStart('Coffre-fort numérique', '🔐', '', $__ph); ?>
    <p style="color:var(--text-muted);font-size:.85rem;margin-top:-.5rem">Documents importants, comptes, contacts utiles et souhaits — accessibles à vos personnes de confiance uniquement après validation d'une demande d'accès d'urgence.</p>

    <div class="card settings-section">
        <?php foreach (Vault::CATEGORIES as $slug => $cat): ?>
            <?php $catEntries = array_values(array_filter($entries, fn($e) => $e['category'] === $slug)); ?>
            <?php if (!empty($catEntries)): ?>
                <h3><?= $cat['icon'] ?> <?= htmlspecialchars($cat['label']) ?></h3>
                <table class="admin-table" style="margin-bottom:1rem">
                    <tbody>
                    <?php foreach ($catEntries as $e): ?>
                        <tr>
                            <td>
                                <strong><?= htmlspecialchars($e['title']) ?></strong>
                                <?php if ($e['content']): ?><div style="color:var(--text-muted);font-size:.85rem;white-space:pre-wrap"><?= htmlspecialchars($e['content']) ?></div><?php endif; ?>
                                <?php if ($e['file_path']): ?><div><a href="<?= BASE_URL ?>/api/vault/entries/<?= $e['id'] ?>/file" target="_blank">📎 <?= htmlspecialchars($e['file_original']) ?></a></div><?php endif; ?>
                            </td>
                            <td style="width:80px;text-align:right">
                                <button class="btn-icon" title="Modifier" onclick='openEditEntryModal(<?= json_encode($e) ?>)'>✏️</button>
                                <button class="btn-icon" title="Supprimer" onclick="deleteEntry(<?= $e['id'] ?>)">🗑</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        <?php endforeach; ?>
        <?php if (empty($entries)): ?>
            <p class="empty-state">Aucune entrée dans le coffre-fort.</p>
        <?php endif; ?>
    </div>

    <div class="tasks-header" style="margin-top:1.5rem">
        <h2>🤝 Personnes de confiance</h2>
        <button class="btn btn-secondary btn-sm" onclick="openNewTrusteeModal()">+ Ajouter</button>
    </div>
    <div class="card settings-section">
        <table class="admin-table">
            <thead><tr><th>Nom</th><th>Lien</th><th>Statut</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($trustees as $t): ?>
                <tr>
                    <td><?= htmlspecialchars($t['name']) ?><div style="color:var(--text-muted);font-size:.8rem"><?= htmlspecialchars($t['email']) ?><?= $t['relationship'] ? ' — ' . htmlspecialchars($t['relationship']) : '' ?></div></td>
                    <td><a href="#" onclick="copyTrusteeLink('<?= htmlspecialchars($t['access_token']) ?>');return false;">🔗 Copier le lien</a></td>
                    <td>
                        <?php if ($t['status'] === 'none'): ?>
                            <span style="color:var(--text-muted)">Aucune demande</span>
                        <?php elseif ($t['status'] === 'requested'): ?>
                            <span style="color:var(--warning-text);font-weight:600">⏳ Demande en attente</span>
                            <div style="margin-top:.3rem">
                                <button class="btn btn-primary btn-sm" onclick="decideTrustee(<?= $t['id'] ?>, true)">Approuver</button>
                                <button class="btn btn-secondary btn-sm" onclick="decideTrustee(<?= $t['id'] ?>, false)">Refuser</button>
                            </div>
                        <?php elseif ($t['status'] === 'approved'): ?>
                            <span style="color:var(--success);font-weight:600">✅ Accès approuvé</span>
                            <div style="margin-top:.3rem">
                                <button class="btn btn-secondary btn-sm" onclick="revokeTrustee(<?= $t['id'] ?>)">Révoquer</button>
                            </div>
                        <?php else: ?>
                            <span style="color:var(--danger)">Refusé</span>
                        <?php endif; ?>
                    </td>
                    <td><button class="btn-icon" title="Supprimer" onclick="deleteTrustee(<?= $t['id'] ?>)">🗑</button></td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($trustees)): ?>
                <tr><td colspan="4" class="empty-state">Aucune personne de confiance désignée.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
<?php Ui::pageEnd(); ?>

<!-- Nouvelle/modifier entrée -->
<?php Ui::wizardStart('entry-modal', 'Nouvelle entrée', 'saveEntry()', ['icon' => '🔐']); ?>
<input type="hidden" id="entry-id">
<?php Ui::wizardStep('Quelle information protéger ?', 'Un titre et une catégorie.', 'Information'); ?>
<div class="form-group flex-2">
                    <label for="entry-title">Titre</label>
                    <input type="text" id="entry-title" placeholder="Contrat d'assurance-vie…" data-recap="Titre" required>
                </div>
<div class="form-group">
                    <label for="entry-category">Catégorie</label>
                    <select id="entry-category" data-recap="Catégorie">
                        <?php foreach (Vault::CATEGORIES as $slug => $cat): ?>
                            <option value="<?= $slug ?>"><?= $cat['icon'] ?> <?= htmlspecialchars($cat['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
<?php Ui::wizardStep('Que contient-elle ?', 'Du texte, un document déjà présent ou un fichier.', 'Contenu'); ?>
<div class="form-group">
                <label for="entry-content">Contenu</label>
                <textarea id="entry-content" rows="4" placeholder="Numéro de contrat, identifiants, instructions…" data-recap="Contenu"></textarea>
            </div>
<div class="form-group">
                <label for="entry-document-id">Document déjà présent dans « Documents »</label>
                <select id="entry-document-id" onchange="onEntryDocumentChange()" data-recap="Document déjà présent dans « Documents »">
                    <option value="">— Aucun, uploader un fichier ci-dessous —</option>
                    <?php foreach ($documents as $doc): ?>
                        <option value="<?= $doc['id'] ?>"><?= htmlspecialchars($doc['title']) ?><?= $doc['file_original'] ? ' (' . htmlspecialchars($doc['file_original']) . ')' : '' ?></option>
                    <?php endforeach; ?>
                </select>
                <p style="color:var(--text-muted);font-size:.78rem;margin:.3rem 0 0">
                    Une copie du fichier est ajoutée au coffre-fort — modifier ou supprimer le document original n'affecte pas cette copie.
                </p>
            </div>
<div class="form-group" id="entry-file-group">
                <label for="entry-file">Fichier (image/PDF)</label>
                <input type="file" id="entry-file" accept="image/*,application/pdf" data-recap="Fichier (image/PDF)">
                <div id="entry-current-file" style="font-size:.85rem;margin-top:.3rem"></div>
            </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<!-- Nouvelle personne de confiance -->
<?php Ui::wizardStart('trustee-modal', 'Ajouter une personne de confiance', 'saveTrustee()', ['icon' => '🤝']); ?>
<?php Ui::wizardStep('Qui est la personne de confiance ?', 'Son nom et son e-mail.', 'Personne'); ?>
<div class="form-group">
                    <label for="trustee-name">Nom</label>
                    <input type="text" id="trustee-name" data-recap="Nom" required>
                </div>
<div class="form-group">
                    <label for="trustee-email">E-mail</label>
                    <input type="email" id="trustee-email" data-recap="E-mail" required>
                </div>
<?php Ui::wizardStep('Quel lien avec la famille ?', 'Et une note si besoin.', 'Lien'); ?>
<div class="form-group">
                <label for="trustee-relationship">Lien avec la famille</label>
                <input type="text" id="trustee-relationship" placeholder="Frère, notaire, ami proche…" data-recap="Lien avec la famille">
            </div>
<div class="form-group">
                <label for="trustee-notes">Notes</label>
                <input type="text" id="trustee-notes" data-recap="Notes">
            </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
