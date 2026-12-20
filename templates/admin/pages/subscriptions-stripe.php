        <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:1rem">
            Créez les produits/prix côté Stripe puis reliez-les à chaque palier ci-dessous. L'URL de
            webhook à configurer sur Stripe est <code><?= BASE_URL ?>/stripe/webhook</code>.
        </p>
        <form method="POST" action="<?= BASE_URL ?>/admin/subscriptions/stripe" class="card" style="padding:1.25rem;max-width:640px"><?= \App\Core\Csrf::field() ?>
            <div class="form-group">
                <label>Clé publique (pk_...)</label>
                <input type="text" name="stripe_publishable_key" value="<?= htmlspecialchars($stripePublishableKey) ?>" autocomplete="off">
            </div>
            <div class="form-group">
                <label>Clé secrète (sk_...)</label>
                <?php if ($stripeSecretKey): ?>
                    <input type="text" value="•••••••••••••• <?= htmlspecialchars(substr($stripeSecretKey, -4)) ?>" disabled>
                    <input type="hidden" name="keep_existing_secret" value="1">
                    <details style="margin-top:.4rem">
                        <summary style="cursor:pointer;font-size:.8rem;color:var(--text-muted)">Changer ou désactiver la clé</summary>
                        <input type="text" name="stripe_secret_key" placeholder="Nouvelle clé secrète" autocomplete="off" style="margin-top:.5rem">
                    </details>
                <?php else: ?>
                    <input type="text" name="stripe_secret_key" placeholder="sk_live_… ou sk_test_…" autocomplete="off">
                <?php endif; ?>
            </div>
            <div class="form-group">
                <label>Secret de signature du webhook (whsec_...)</label>
                <?php if ($stripeWebhookSecret): ?>
                    <input type="text" value="•••••••••••••• <?= htmlspecialchars(substr($stripeWebhookSecret, -4)) ?>" disabled>
                    <input type="hidden" name="keep_existing_webhook" value="1">
                    <details style="margin-top:.4rem">
                        <summary style="cursor:pointer;font-size:.8rem;color:var(--text-muted)">Changer ou désactiver le secret</summary>
                        <input type="text" name="stripe_webhook_secret" placeholder="Nouveau secret" autocomplete="off" style="margin-top:.5rem">
                    </details>
                <?php else: ?>
                    <input type="text" name="stripe_webhook_secret" placeholder="whsec_…" autocomplete="off">
                <?php endif; ?>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
        </form>
