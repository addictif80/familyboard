<?php /** Fenêtres « Paiements » et « Offre gratuite » d'une famille (admin.js : openChargesModal / openFreeTierModal). */ ?>
        <!-- Paiements & remboursements (Stripe en direct, rien stocké en base) -->
        <div class="modal-overlay" id="charges-modal" style="display:none">
            <div class="modal">
                <div class="modal-header">
                    <h3 id="charges-modal-title">Paiements</h3>
                    <button data-on-click="closeModal('charges-modal')">✕</button>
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
                    <button data-on-click="closeModal('free-tier-modal')">✕</button>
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
                        <small class="form-hint">Laisser vide pour suivre le réglage global "offre gratuite" (Plateforme › Réglages du stockage).</small>
                    </form>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-secondary" data-on-click="closeModal('free-tier-modal')">Annuler</button>
                    <button class="btn btn-primary" data-on-click="saveFreeTierOverrides()">Enregistrer</button>
                </div>
            </div>
        </div>
