<?php
$pageTitle = 'Gestionnaire de documents';
$extraJs = ['wizard.js', 'document.js', 'twodoc.js'];
ob_start();

use App\Core\Ui;

use App\Core\OcrHelper;
use App\Core\DateHelper;

$totalDocs = array_sum($typeCounts);
?>
<div class="tasks-container">
    <div class="tasks-sidebar">
        <div class="tasks-sidebar-header">
            <h3>Types</h3>
        </div>
        <ul class="lists-menu">
            <li class="list-item <?= $filterType === '' ? 'active' : '' ?>">
                <a href="javascript:void(0)" class="list-link" data-on-click="filterByType('')">
                    <span class="list-name">📁 Tous</span>
                    <span class="list-count"><?= $totalDocs ?></span>
                </a>
            </li>
            <?php foreach ($allTypes as $tKey => $tDef): ?>
                <?php $cnt = $typeCounts[$tKey] ?? 0; if ($cnt === 0 && $filterType !== $tKey) continue; ?>
                <li class="list-item <?= $filterType === $tKey ? 'active' : '' ?>">
                    <a href="javascript:void(0)" class="list-link" data-on-click="filterByType('<?= $tKey ?>')">
                        <span class="list-dot" style="background:<?= htmlspecialchars($tDef['color']) ?>"></span>
                        <span class="list-name"><?= $tDef['icon'] ?> <?= htmlspecialchars($tDef['label']) ?></span>
                        <?php if ($cnt > 0): ?><span class="list-count"><?= $cnt ?></span><?php endif; ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>

    <div class="tasks-main">
        <div class="docs-page-head">
            <div>
                <h2 class="docs-page-title">Documents</h2>
                <p class="docs-page-sub"><strong id="docs-count-anim" data-count="<?= $totalDocs ?>">0</strong> document<?= $totalDocs > 1 ? 's' : '' ?></p>
            </div>
        </div>
        <!-- Toolbar -->
        <div class="docs-toolbar">
            <div class="docs-search-wrap">
                <input type="search" id="docs-search" class="docs-search"
                       placeholder="🔍 Rechercher dans vos documents…"
                       value="<?= htmlspecialchars($search) ?>"
                       data-on-input="searchDocs(this.value)">
            </div>
            <button class="btn btn-primary" data-quick-add data-on-click="openDocModal()">+ Ajouter un document</button>
        </div>

        <!-- Expiry alert -->
        <?php if (!empty($expiring)): ?>
        <div class="warranty-alert-strip u-mb-md">
            ⚠️ <strong><?= count($expiring) ?> document<?= count($expiring) > 1 ? 's' : '' ?> expire<?= count($expiring) > 1 ? 'nt' : '' ?> dans les 90 jours :</strong>
            <?php foreach ($expiring as $d): ?>
                <span class="warranty-alert-chip <?= $d['expiry_status'] === 'critical' ? 'w-critical' : 'w-soon' ?>">
                    <?= htmlspecialchars($d['title']) ?>
                    (<?= $d['days_until_expiry'] ?>j)
                </span>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- Member filter (if >1 member) -->
        <?php if (count($members) > 1): ?>
        <div class="docs-member-filters">
            <span class="inline-label">Membre :</span>
            <button class="doc-filter-chip small <?= $filterUser === 0 ? 'active' : '' ?>" data-on-click="filterByUser(0)">Tous</button>
            <?php foreach ($members as $m): ?>
                <button class="doc-filter-chip small <?= $filterUser === (int)$m['id'] ? 'active' : '' ?>"
                        data-on-click="filterByUser(<?= $m['id'] ?>)">
                    <?= \App\Core\Avatar::html($m['avatar'] ?? null, $m['color'], $m['name'], 'user-avatar-xs') ?>
                    <?= htmlspecialchars($m['name']) ?>
                </button>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- Document grid -->
        <div class="docs-grid" id="docs-grid">
            <?php if (empty($documents)): ?>
                <?php \App\Core\Ui::emptyState('🗂️', 'Aucun document', "Ajoutez vos pièces d'identité, justificatifs, contrats…",
                    '<button class="btn btn-primary" data-on-click="openDocModal()">+ Ajouter un document</button>', extraClass: 'empty-state-wide'); ?>
            <?php else: ?>
            <?php foreach ($documents as $doc): ?>
        <div class="doc-card" data-id="<?= $doc['id'] ?>" data-type="<?= htmlspecialchars($doc['doc_type']) ?>"
             style="border-left:4px solid <?= htmlspecialchars($doc['type_color']) ?>"
             data-on-click="openDocDetail(<?= htmlspecialchars(json_encode($doc)) ?>)">

            <div class="doc-card-head">
                <span class="doc-card-icon-badge" style="background:color-mix(in srgb, <?= htmlspecialchars($doc['type_color']) ?> 16%, var(--card-bg))"><?= $doc['type_icon'] ?></span>
                <?php if (in_array($doc['expiry_status'] ?? '', ['critical', 'soon'], true)): ?>
                    <span class="doc-expiring-pill">expire bientôt</span>
                <?php endif; ?>
                <div class="doc-card-actions" data-on-click="event.stopPropagation()">
                    <button class="btn-icon-sm" data-on-click="openEditDocModal(<?= htmlspecialchars(json_encode($doc)) ?>)" title="Modifier">✏️</button>
                    <button class="btn-icon-sm" data-on-click="deleteDoc(<?= $doc['id'] ?>)" title="Supprimer">🗑</button>
                </div>
            </div>

            <div class="doc-card-body">
                <div class="doc-card-title">
                    <?= htmlspecialchars($doc['title']) ?>
                    <?php if (!empty($doc['custody_schedule_ids'])): ?><span title="Partagé avec le co-parent">🔒</span><?php endif; ?>
                </div>
                <div class="doc-card-type-label"><?= htmlspecialchars($doc['type_label']) ?></div>

                <div class="doc-card-meta">
                    <?php if ($doc['issuer']): ?>
                        <span>🏢 <?= htmlspecialchars($doc['issuer']) ?></span>
                    <?php endif; ?>
                    <?php if ($doc['issue_date']): ?>
                        <span>📅 <?= DateHelper::format($doc['issue_date'], 'd/m/Y') ?></span>
                    <?php endif; ?>
                    <?php if ($doc['expiry_date']): ?>
                        <span class="doc-expiry <?= $doc['expiry_status'] ?>">
                            ⏳ <?= DateHelper::format($doc['expiry_date'], 'd/m/Y') ?>
                            <?php if ($doc['days_until_expiry'] !== null): ?>
                                <?php if ($doc['days_until_expiry'] < 0): ?>
                                    (expirée)
                                <?php elseif ($doc['days_until_expiry'] <= 90): ?>
                                    (<?= $doc['days_until_expiry'] ?>j)
                                <?php endif; ?>
                            <?php endif; ?>
                        </span>
                    <?php endif; ?>
                </div>

                <div class="doc-card-footer">
                    <div class="doc-card-members">
                        <?php foreach ($doc['members'] as $m): ?>
                            <?= \App\Core\Avatar::html($m['avatar'] ?? null, $m['color'], $m['name'], 'user-avatar-xs', $m['name']) ?>
                        <?php endforeach; ?></div>
                    <?php if ($doc['file_path']): ?>
                        <a href="<?= BASE_URL ?>/documents/file/<?= $doc['id'] ?>" target="_blank"
                           class="doc-file-badge" data-on-click="event.stopPropagation()">📎 Voir</a>
                        <a href="<?= BASE_URL ?>/documents/file/<?= $doc['id'] ?>?download=1"
                           class="doc-file-badge" data-on-click="event.stopPropagation()" title="Télécharger">⬇️</a>
                    <?php endif; ?>
                    <?php if ($doc['tags']): ?>
                        <?php foreach (array_slice(explode(',', $doc['tags']), 0, 3) as $tag): ?>
                            <span class="doc-tag"><?= htmlspecialchars(trim($tag)) ?></span>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
        </div>
    </div>
</div>

<!-- ── Add / Edit Modal ─────────────────────────────────────────────────── -->
<?php Ui::wizardStart('doc-modal', 'Ajouter un document', 'saveDoc()', ['icon' => '🗂️']); ?>
<input type="hidden" id="doc-id">
<?php Ui::wizardStep('Quel document ?', 'Déposez le fichier : on détecte le type et on remplit les champs.', 'Document'); ?>
<!-- File upload zone -->
<div class="wm-upload-zone" id="doc-drop-zone"
                 data-on-dragover="this.classList.add('drag-over')" data-prevent
                 data-on-dragleave="this.classList.remove('drag-over')"
                 data-on-drop="handleDocDrop(event)">
                <input type="file" id="doc-file" accept="image/*,application/pdf" style="display:none"
                       data-on-change="handleDocFile(this.files[0])">
                <div id="doc-upload-label" data-on-click="fb.click('doc-file')" class="u-pointer">
                    <span class="upload-icon">📄</span>
                    <p>Glissez votre document ici ou <u>cliquez pour choisir</u></p>
                    <small class="u-muted">JPEG, PNG, PDF — max 20 Mo · OCR + 2D-Doc automatique</small>
                </div>
                <div id="doc-file-preview" style="display:none"></div>
            </div>
<!-- 2D-Doc scan actions (always visible) -->
<div class="twodoc-actions">
                <button class="btn btn-secondary btn-sm" id="doc-btn-scan-image"
                        style="display:none" data-on-click="scan2DDocFromUpload()">🔲 Lire le 2D-Doc</button>
                <button class="btn btn-secondary btn-sm" data-on-click="openCameraScanner()">📷 Scanner avec la caméra</button>
                <span class="twodoc-hint">Lit le code 2D-Doc des CNI, avis d'imposition, cartes grises…</span>
            </div>
<div id="doc-ocr-status" class="status-line" style="display:none"></div>
<!-- 2D-Doc result panel -->
<div id="doc-2ddoc-result" style="display:none" class="twodoc-result">
                <div class="twodoc-result-head">
                    <div id="doc-2ddoc-type" class="twodoc-type-badge"></div>
                    <button class="btn btn-sm btn-primary" data-on-click="apply2DocAndCollapse()">✅ Pré-remplir le formulaire</button>
                    <button class="btn btn-sm btn-secondary" data-on-click="fb.display('doc-2ddoc-result', 'none')">✕</button>
                </div>
                <table class="twodoc-fields-table" id="doc-2ddoc-fields"></table>
            </div>
<!-- OCR detected type banner -->
<div id="doc-detected-type" class="status-pill" style="display:none"></div>
<div class="form-group u-flex-2">
                    <label for="doc-title">Intitulé</label>
                    <input type="text" id="doc-title" placeholder="Carte d'identité de Marie, Avis d'imposition 2024…" data-recap="Intitulé" required>
                </div>
<div class="form-group u-flex-1">
                    <label>Appartient à</label>
                    <div class="member-picker" id="doc-member-picker">
                        <?php foreach ($members as $m): ?>
                        <label class="member-pick-item">
                            <input type="checkbox" class="doc-member-cb" value="<?= (int)$m['id'] ?>">
                            <?= \App\Core\Avatar::html($m['avatar'] ?? null, $m['color'], $m['name'], 'user-avatar-xs') ?>
                            <?= htmlspecialchars($m['name']) ?>
                        </label>
                        <?php endforeach; ?>
                    </div>
                    <small class="form-hint">Sélectionnez un ou plusieurs membres</small>
                </div>
<div class="form-group">
                    <label for="doc-type">Type de document</label>
                    <select id="doc-type" data-recap="Type de document">
                        <option value="auto">🤖 Détection automatique</option>
                        <?php foreach ($allTypes as $tKey => $tDef): ?>
                            <option value="<?= $tKey ?>"><?= $tDef['icon'] ?> <?= htmlspecialchars($tDef['label']) ?></option>
                        <?php endforeach; ?>
                        <option value="other">📄 Autre</option>
                    </select>
                </div>
<?php Ui::wizardStep('Qui l\'a émis, quand ?', 'Organisme, date d\'émission et d\'expiration.', 'Émission'); ?>
<div class="form-group">
                    <label for="doc-issuer">Organisme émetteur</label>
                    <input type="text" id="doc-issuer" placeholder="Mairie, DGFiP, employeur…" data-recap="Organisme émetteur">
                </div>
<div class="form-group">
                    <label for="doc-issue-date">Date d'émission</label>
                    <input type="date" id="doc-issue-date" data-recap="Date d&#x27;émission">
                </div>
<div class="form-group">
                    <label for="doc-expiry-date">Date d'expiration</label>
                    <input type="date" id="doc-expiry-date" data-recap="Date d&#x27;expiration">
                    <small class="u-muted">Laisser vide si illimité</small>
                </div>
<?php Ui::wizardStep('Détails', 'Tags, garde alternée, notes.', 'Détails'); ?>
<div class="form-group">
                <label>Tags <small class="u-muted">(séparés par des virgules)</small></label>
                <input type="text" id="doc-tags" placeholder="2024, important, à renouveler…" data-recap="Tags (séparés par des virgules)">
            </div>
<?php if (!empty($custodySchedules)): ?>
            <div class="form-group">
                <label class="radio-option radio-plain">
                    <input type="checkbox" id="doc-custody-toggle" data-on-change="fb.displayIf('doc-custody-select-wrap', this.checked, '', 'none')">
                    <span>Garde alternée</span>
                </label>
                <div id="doc-custody-select-wrap" class="u-mt-sm" style="display:none">
                    <?php foreach ($custodySchedules as $cs): ?>
                        <label class="radio-option">
                            <input type="checkbox" class="doc-custody-child-cb" value="<?= (int)$cs['id'] ?>">
                            <span><?= htmlspecialchars($cs['child_name']) ?></span>
                        </label>
                    <?php endforeach; ?>
                    <small class="form-hint">Ce document sera visible par le(s) co-parent(s) à accès restreint des enfants sélectionnés.</small>
                </div>
            </div>
            <?php endif; ?>
<div class="form-group">
                <label for="doc-notes">Notes</label>
                <textarea id="doc-notes" rows="2" data-recap="Notes"></textarea>
            </div>
<details id="doc-ocr-details" style="display:none">
                <summary class="summary-quiet">Texte extrait par OCR</summary>
                <textarea id="doc-ocr-text" rows="5" class="mono-sm"></textarea>
            </details>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<!-- ── Camera / 2D-Doc scanner Modal ────────────────────────────────────── -->
<div class="modal-overlay" id="twodoc-camera-modal" style="display:none">
    <div class="modal twodoc-camera-modal">
        <div class="modal-header">
            <h3>📷 Scanner le 2D-Doc</h3>
            <button data-on-click="stopCameraScanner()">✕</button>
        </div>
        <div class="modal-body modal-body-flush">
            <div class="camera-container">
                <video id="twodoc-video" playsinline autoplay muted></video>
                <!-- animated crosshair overlay -->
                <div class="camera-overlay">
                    <div class="camera-frame">
                        <span class="camera-corner tl"></span>
                        <span class="camera-corner tr"></span>
                        <span class="camera-corner bl"></span>
                        <span class="camera-corner br"></span>
                        <div class="camera-scan-line"></div>
                    </div>
                </div>
            </div>
            <p class="camera-hint" id="twodoc-camera-status">Pointez la caméra vers le code 2D-Doc</p>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" data-on-click="stopCameraScanner()">Annuler</button>
        </div>
    </div>
</div>

<!-- ── Detail Modal ─────────────────────────────────────────────────────── -->
<div class="modal-overlay" id="doc-detail-modal" style="display:none">
    <div class="modal modal-lg">
        <div class="modal-header" id="doc-detail-header">
            <h3 id="doc-detail-title">Document</h3>
            <button data-on-click="closeModal('doc-detail-modal')">✕</button>
        </div>
        <div class="modal-body" id="doc-detail-body"></div>
        <div class="modal-footer">
            <button class="btn btn-secondary" data-on-click="closeModal('doc-detail-modal')">Fermer</button>
            <button class="btn btn-primary" id="doc-detail-edit-btn">✏️ Modifier</button>
        </div>
    </div>
</div>

<!-- ── Duplicate detection Modal ────────────────────────────────────────── -->
<?php \App\Core\Ui::modalStart('duplicate-doc-modal', 'Document similaire trouvé', ['size' => 'sm']); ?>
            <p>
                Un document au titre proche existe déjà : <strong id="duplicate-doc-title"></strong>
                (ajouté le <span id="duplicate-doc-date"></span>).
            </p>
            <p class="u-muted-sm">
                « Remplacer » garde l'ancien en archive (retiré de la liste, mais consultable depuis
                l'historique du nouveau document) — ou gardez les deux comme documents distincts.
            </p>
<?php \App\Core\Ui::modalFooter('modal-footer-wrap'); ?>
            <button class="btn btn-secondary" data-on-click="closeModal('duplicate-doc-modal')">Annuler</button>
            <button class="btn btn-secondary" data-on-click="resolveDuplicateDoc('keep')">Garder les deux</button>
            <button class="btn btn-primary" data-on-click="resolveDuplicateDoc('replace')">Remplacer</button>
<?php \App\Core\Ui::modalEnd(); ?>

<script nonce="<?= \App\Core\Csp::nonce() ?>">
const DOC_TYPES = <?= json_encode(array_map(fn($k, $v) => ['key'=>$k,'label'=>$v['label'],'icon'=>$v['icon'],'color'=>$v['color']], array_keys($allTypes), $allTypes)) ?>;
const DOC_CURRENT_FILTER_TYPE = <?= json_encode($filterType) ?>;
const DOC_CURRENT_FILTER_USER = <?= json_encode($filterUser) ?>;
const DOC_CURRENT_USER_ID = <?= json_encode((int)($_SESSION['user_id'] ?? 0)) ?>;
(function () {
    var el = document.getElementById('docs-count-anim');
    if (!el) return;
    var target = parseInt(el.dataset.count, 10) || 0;
    if (!target) { el.textContent = '0'; return; }
    var start = Date.now(), duration = 700;
    (function step() {
        var t = Math.min(1, (Date.now() - start) / duration);
        var eased = 1 - Math.pow(1 - t, 3);
        el.textContent = Math.round(target * eased);
        if (t < 1) requestAnimationFrame(step);
    })();
})();
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
