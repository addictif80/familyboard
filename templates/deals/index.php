<?php
$pageTitle = 'Bons plans';
$extraJs = ['wizard.js', 'deals.js'];
ob_start();

use App\Core\Ui;

use App\Models\Deal;

$today = date('Y-m-d');
?>
<?php ob_start(); ?>
        <div style="display:flex;gap:.4rem;flex-wrap:wrap">
            <select id="deal-filter-category" onchange="filterDeals()">
                <option value="">— Toutes les catégories —</option>
                <?php foreach (Deal::CATEGORIES as $slug => $c): ?>
                    <option value="<?= $slug ?>"><?= $c['icon'] ?> <?= htmlspecialchars($c['label']) ?></option>
                <?php endforeach; ?>
            </select>
            <label style="display:flex;align-items:center;gap:.3rem;font-weight:normal">
                <input type="checkbox" id="deal-filter-hide-expired" checked onchange="filterDeals()"> Masquer les expirés
            </label>
            <button class="btn btn-primary btn-sm" onclick="openNewDealModal()">+ Nouveau bon plan</button>
        </div>
    
<?php $__ph = ob_get_clean(); Ui::pageStart('Bons plans', '🏷️', '', $__ph); ?>
    <div id="deals-grid" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:1rem">
        <?php foreach ($deals as $d): ?>
        <?php
            $isExpired = $d['expires_at'] && $d['expires_at'] < $today;
            $cat = Deal::CATEGORIES[$d['category']] ?? Deal::CATEGORIES['autre'];
        ?>
        <div class="card deal-card" style="padding:1rem<?= $isExpired ? ';opacity:.55' : '' ?>" data-deal-id="<?= $d['id'] ?>" data-category="<?= htmlspecialchars($d['category']) ?>" data-expired="<?= $isExpired ? '1' : '0' ?>">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:.5rem">
                <div>
                    <span class="badge"><?= $cat['icon'] ?> <?= htmlspecialchars($cat['label']) ?></span>
                    <?php if ($isExpired): ?><span class="badge" style="color:var(--danger)">Expiré</span><?php endif; ?>
                </div>
                <div style="display:flex;gap:.3rem;flex-shrink:0">
                    <button class="btn-icon" title="Modifier" onclick='openEditDealModal(<?= json_encode($d) ?>)'>✏️</button>
                    <button class="btn-icon" title="Supprimer" onclick="deleteDeal(<?= $d['id'] ?>)">🗑</button>
                </div>
            </div>
            <h3 style="margin:.5rem 0 .25rem"><?= htmlspecialchars($d['title']) ?></h3>
            <?php if ($d['description']): ?>
                <p style="color:var(--text-muted);font-size:.85rem;white-space:pre-wrap"><?= htmlspecialchars($d['description']) ?></p>
            <?php endif; ?>
            <?php if ($d['discount'] || $d['promo_code']): ?>
            <div style="display:flex;gap:.4rem;flex-wrap:wrap;margin:.5rem 0">
                <?php if ($d['discount']): ?><span class="badge" style="background:var(--success);color:#fff"><?= htmlspecialchars($d['discount']) ?></span><?php endif; ?>
                <?php if ($d['promo_code']): ?><span class="badge" style="font-family:monospace">🎟️ <?= htmlspecialchars($d['promo_code']) ?></span><?php endif; ?>
            </div>
            <?php endif; ?>
            <?php if ($d['expires_at']): ?>
                <p style="font-size:.75rem;color:var(--text-muted);margin:.3rem 0">Valable jusqu'au <?= (new DateTime($d['expires_at']))->format('d/m/Y') ?></p>
            <?php endif; ?>
            <div style="display:flex;gap:.4rem;flex-wrap:wrap;margin-top:.4rem">
            <?php if ($d['url']): ?>
                <a href="<?= htmlspecialchars($d['url']) ?>" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">Voir l'offre ↗</a>
            <?php endif; ?>
            <?php if ($d['file_path']): ?>
                <a href="<?= BASE_URL ?>/deals/<?= $d['id'] ?>/file" target="_blank" rel="noopener" class="btn btn-secondary btn-sm"><?= str_starts_with($d['file_mime'], 'image/') ? '🖼️' : '📄' ?> Pièce jointe</a>
            <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php if (empty($deals)): ?>
        <p class="empty-state">Aucun bon plan enregistré. Ajoutez le premier avec le bouton ci-dessus.</p>
    <?php endif; ?>
<?php Ui::pageEnd(); ?>

<!-- Nouveau/modifier bon plan -->
<?php Ui::wizardStart('deal-modal', 'Nouveau bon plan', 'saveDeal()', ['icon' => '🏷️']); ?>
<input type="hidden" id="deal-id">
<?php Ui::wizardStep('Quel est le bon plan ?', 'Un titre clair, quelques détails et une catégorie.', 'Le bon plan'); ?>
<div class="form-group">
                <label for="deal-title">Titre</label>
                <input type="text" id="deal-title" placeholder="Réduction piscine municipale…" data-recap="Titre" required>
            </div>
<div class="form-group">
                <label for="deal-description">Description</label>
                <textarea id="deal-description" rows="3" data-recap="Description"></textarea>
            </div>
<div class="form-group">
                    <label for="deal-category">Catégorie</label>
                    <select id="deal-category" data-recap="Catégorie">
                        <?php foreach (Deal::CATEGORIES as $slug => $c): ?>
                            <option value="<?= $slug ?>"><?= $c['icon'] ?> <?= htmlspecialchars($c['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
<?php Ui::wizardStep('Quelle offre ?', 'Réduction, code promo et date limite.', 'Offre'); ?>
<div class="form-group">
                    <label for="deal-expires">Date de validité</label>
                    <input type="date" id="deal-expires" data-recap="Date de validité">
                </div>
<div class="form-group">
                    <label for="deal-discount">Réduction</label>
                    <input type="text" id="deal-discount" placeholder="-20%, 2 achetés = 1 offert…" data-recap="Réduction">
                </div>
<div class="form-group">
                    <label for="deal-promo-code">Code promo</label>
                    <input type="text" id="deal-promo-code" placeholder="ETE2026" data-recap="Code promo">
                </div>
<?php Ui::wizardStep('Où le trouver ?', 'Le lien et, si vous en avez une, une pièce jointe.', 'Lien'); ?>
<div class="form-group">
                <label for="deal-url">Lien</label>
                <input type="text" id="deal-url" placeholder="www.exemple.fr" data-recap="Lien">
            </div>
<div class="form-group">
                <label>Pièce jointe (image ou PDF)</label>
                <div id="deal-current-file" style="display:none;margin-bottom:.4rem;font-size:.85rem">
                    <a href="#" id="deal-current-file-link" target="_blank" rel="noopener">📎 Fichier actuel</a>
                    <label style="font-weight:normal;margin-left:.6rem"><input type="checkbox" id="deal-remove-file"> Supprimer</label>
                </div>
                <input type="file" id="deal-file" accept="image/*,application/pdf" data-recap="Pièce jointe (image ou PDF)">
            </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
