        <?php $subsByFamily = []; foreach ($familySubscriptions ?? [] as $fs) { $subsByFamily[$fs['family_id']] = $fs; } ?>
        <h2>Familles (<?= count($families) ?>)</h2>
        <table class="admin-table">
            <thead><tr><th>#</th><th>Nom</th><th>Membres</th><th>Créé le</th><th>Abonnement</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($families as $f): ?>
            <?php $fs = $subsByFamily[$f['id']] ?? null; ?>
            <tr>
                <td><?= $f['id'] ?></td>
                <td><strong><?= htmlspecialchars($f['name']) ?></strong></td>
                <td><?= $f['member_count'] ?></td>
                <td><?= \App\Core\DateHelper::fromUtc($f['created_at'], 'd/m/Y') ?></td>
                <td>
                    <?php if ($fs): ?>
                        <span class="badge"><?= htmlspecialchars($fs['plan_name'] ?? '—') ?> · <?= htmlspecialchars($fs['status']) ?><?= $fs['manual'] ? ' (manuel)' : '' ?></span>
                    <?php else: ?>
                        <span style="color:var(--text-muted);font-size:.8rem">Gratuit</span>
                    <?php endif; ?>
                </td>
                <td style="display:flex;gap:.3rem;flex-wrap:wrap;align-items:center">
                    <a href="<?= BASE_URL ?>/admin?tab=users&family=<?= $f['id'] ?>" class="btn btn-secondary btn-sm">Voir membres</a>
                    <form method="POST" action="<?= BASE_URL ?>/admin/families/<?= $f['id'] ?>/storage-unlimited">
                        <?= \App\Core\Csrf::field() ?>
                        <input type="hidden" name="enabled" value="<?= $f['storage_quota_unlimited'] ? '0' : '1' ?>">
                        <button class="btn btn-secondary btn-sm" title="Quota familial partagé (stockage)">
                            <?= $f['storage_quota_unlimited'] ? '♾️ Stockage illimité (désactiver)' : '♾️ Stockage illimité' ?>
                        </button>
                    </form>
                    <?php if ($fs && $fs['manual']): ?>
                    <form method="POST" action="<?= BASE_URL ?>/admin/families/<?= $f['id'] ?>/subscription/revoke"><?= \App\Core\Csrf::field() ?>
                        <button type="submit" class="btn btn-danger btn-sm">Retirer le palier manuel</button>
                    </form>
                    <?php else: ?>
                    <form method="POST" action="<?= BASE_URL ?>/admin/families/<?= $f['id'] ?>/subscription/grant" style="display:flex;gap:.3rem;align-items:center"><?= \App\Core\Csrf::field() ?>
                        <select name="plan_id" style="min-width:170px">
                            <?php foreach ($plans as $p): ?><option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?> (<?= htmlspecialchars($p['code']) ?>)</option><?php endforeach; ?>
                        </select>
                        <input type="date" name="until" title="Valable jusqu'au (vide = sans limite)" style="max-width:140px">
                        <button type="submit" class="btn btn-secondary btn-sm">Offrir ce palier</button>
                    </form>
                    <?php endif; ?>
                    <?php if (!$fs || $fs['status'] !== 'trialing' || ($fs['trial_ends_at'] ?? null) <= date('Y-m-d H:i:s')): ?>
                    <form method="POST" action="<?= BASE_URL ?>/admin/families/<?= $f['id'] ?>/subscription/restart-trial" style="display:flex;gap:.3rem;align-items:center"><?= \App\Core\Csrf::field() ?>
                        <input type="number" name="days" value="<?= (int)(\App\Models\AppSetting::get('sub_trial_days') ?? '14') ?>" min="1" style="width:60px" title="Durée en jours">
                        <button type="submit" class="btn btn-secondary btn-sm" title="Repasse la famille en période d'essai premium">🔄 Relancer un essai</button>
                    </form>
                    <?php endif; ?>
                    <?php if ($fs && !empty($fs['stripe_customer_id'])): ?>
                    <button type="button" class="btn btn-secondary btn-sm" onclick="openChargesModal(<?= $f['id'] ?>, <?= htmlspecialchars(json_encode($f['name'])) ?>)">💳 Paiements</button>
                    <?php endif; ?>
                    <button type="button" class="btn btn-secondary btn-sm" onclick='openFreeTierModal(<?= htmlspecialchars(json_encode([
                        "id" => $f['id'], "name" => $f['name'],
                        "extra_modules" => array_values(array_filter(explode(",", $f["free_tier_extra_modules"] ?? ""))),
                        "family_storage_gb" => $f["free_tier_family_storage_gb"],
                        "personal_storage_gb" => $f["free_tier_personal_storage_gb"],
                    ])) ?>)'>⚙️ Offre gratuite</button>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <!-- Paiements & remboursements (Stripe en direct, rien stocké en base) -->
        <div class="modal-overlay" id="charges-modal" style="display:none">
            <div class="modal">
                <div class="modal-header">
                    <h3 id="charges-modal-title">Paiements</h3>
                    <button onclick="closeModal('charges-modal')">✕</button>
                </div>
                <div class="modal-body">
                    <div id="charges-list"><p class="empty-state">Chargement…</p></div>
                </div>
            </div>
        </div>

        <!-- Offre gratuite personnalisée (modules + stockage spécifiques à une famille) -->
        <div class="modal-overlay" id="free-tier-modal" style="display:none">
            <div class="modal">
                <div class="modal-header">
                    <h3 id="free-tier-modal-title">Offre gratuite</h3>
                    <button onclick="closeModal('free-tier-modal')">✕</button>
                </div>
                <div class="modal-body">
                    <form id="free-tier-form" method="POST">
                        <?= \App\Core\Csrf::field() ?>
                        <div class="form-group">
                            <label>Modules autorisés en plus (liste globale déjà incluse d'office)</label>
                            <div id="free-tier-modules" style="max-height:220px;overflow:auto;display:flex;flex-direction:column;gap:.2rem">
                                <?php foreach (\App\Models\Family::MODULES as $slug => $mod): ?>
                                    <label style="font-weight:normal"><input type="checkbox" class="free-tier-module-cb" name="free_tier_modules[]" value="<?= $slug ?>"> <?= $mod['icon'] ?> <?= htmlspecialchars($mod['label']) ?></label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Stockage familial (Go)</label>
                                <input type="number" id="free-tier-family-storage" name="free_tier_family_storage_gb" min="0" placeholder="Réglage global">
                            </div>
                            <div class="form-group">
                                <label>Stockage perso par membre (Go)</label>
                                <input type="number" id="free-tier-personal-storage" name="free_tier_personal_storage_gb" min="0" placeholder="Réglage global">
                            </div>
                        </div>
                        <small class="form-hint">Laisser vide pour suivre le réglage global "offre gratuite" (onglet Stockage).</small>
                    </form>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-secondary" onclick="closeModal('free-tier-modal')">Annuler</button>
                    <button class="btn btn-primary" onclick="saveFreeTierOverrides()">Enregistrer</button>
                </div>
            </div>
        </div>

