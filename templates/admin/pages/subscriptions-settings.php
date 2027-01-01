        <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:1rem">
            Tant que la facturation est désactivée, tous les modules restent accessibles librement à
            toutes les familles, quel que soit leur abonnement — activer ce réglage ne verrouille
            jamais rétroactivement une famille sans que vous ne l'ayez décidé explicitement ici.
        </p>
        <form method="POST" action="<?= BASE_URL ?>/admin/subscriptions/settings" class="card" style="padding:1.25rem;max-width:640px"><?= \App\Core\Csrf::field() ?>
            <div class="form-group">
                <label><input type="checkbox" name="sub_billing_enabled" value="1" <?= $subBillingEnabled ? 'checked' : '' ?>> Activer la facturation (restreint les modules Premium aux abonnés)</label>
            </div>
            <div class="form-group">
                <label><input type="checkbox" name="sub_trial_no_card" value="1" <?= !empty($subTrialNoCard) ? 'checked' : '' ?>> Essai gratuit sans carte bancaire</label>
                <small class="form-hint">Décoché (défaut) : l'essai passe par Stripe et exige une carte. Coché : une nouvelle famille obtient l'accès Premium tout de suite, sans carte ; un seul essai par famille ; à la fin, elle choisit Premium ou l'offre Gratuite. Les essais Stripe déjà en cours ne changent pas.</small>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Durée de l'essai gratuit (jours)</label>
                    <input type="number" name="sub_trial_days" min="0" max="90" value="<?= $subTrialDays ?>">
                </div>
                <div class="form-group">
                    <label>Délai avant bascule en offre Gratuite après échec de renouvellement (jours)</label>
                    <input type="number" name="sub_renewal_grace_days" min="0" max="90" value="<?= $subRenewalGraceDays ?>">
                    <small class="form-hint">Accès Premium maintenu le temps de régulariser le paiement — jamais pour un essai qui se termine normalement (bascule toujours immédiate).</small>
                </div>
                <div class="form-group">
                    <label>Délai de rétention des données après bascule (jours)</label>
                    <input type="number" name="sub_grace_days" min="0" max="180" value="<?= $subGraceDays ?>">
                </div>
                <div class="form-group">
                    <label>Réduction annuelle (%)</label>
                    <input type="number" name="sub_annual_discount_pct" min="0" max="90" value="<?= $subAnnualDiscount ?>">
                </div>
            </div>
            <div class="form-group">
                <label>Modules toujours gratuits (socle de l'offre gratuite)</label>
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:.3rem;max-height:220px;overflow-y:auto;border:1px solid var(--border);border-radius:6px;padding:.6rem">
                    <?php foreach (\App\Models\Family::MODULES as $slug => $mod): ?>
                        <label style="font-weight:normal"><input type="checkbox" name="sub_free_modules[]" value="<?= $slug ?>" <?= in_array($slug, $subFreeModules, true) ? 'checked' : '' ?>> <?= $mod['icon'] ?> <?= htmlspecialchars($mod['label']) ?></label>
                    <?php endforeach; ?>
                </div>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
        </form>
