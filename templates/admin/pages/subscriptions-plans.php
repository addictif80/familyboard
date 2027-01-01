        <?php $subStripeLinked = (bool)($stripePublishableKey || $stripeSecretKey); ?>
        <table class="admin-table" style="margin-bottom:1rem">
            <thead><tr><th>Code</th><th>Nom</th><th>Membres max</th><th>Prix / mois</th><th>Prix / an</th><?php if ($subStripeLinked): ?><th>Prix Stripe (mensuel)</th><th>Prix Stripe (annuel)</th><?php endif; ?><th>Actif</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($plans as $p): ?>
                <tr>
                    <td><?= htmlspecialchars($p['code']) ?></td>
                    <td><?= htmlspecialchars($p['name']) ?></td>
                    <td><?= $p['member_limit'] ?: 'Illimité' ?></td>
                    <td><?= number_format($p['price_monthly_cents'] / 100, 2, ',', ' ') ?> €</td>
                    <td><?= number_format($p['price_yearly_cents'] / 100, 2, ',', ' ') ?> €</td>
                    <?php if ($subStripeLinked): ?>
                    <td style="font-size:.75rem;color:var(--text-muted)"><?= htmlspecialchars($p['stripe_price_id_monthly'] ?? '—') ?></td>
                    <td style="font-size:.75rem;color:var(--text-muted)"><?= htmlspecialchars($p['stripe_price_id_yearly'] ?? '—') ?></td>
                    <?php endif; ?>
                    <td><?= $p['active'] ? '✅' : '⛔' ?></td>
                    <td style="display:flex;gap:.3rem">
                        <button type="button" class="btn btn-secondary btn-sm" data-on-click="editPlan(<?= htmlspecialchars(json_encode($p), ENT_QUOTES) ?>)">Modifier</button>
                        <?php if ($p['active']): ?>
                        <form method="POST" action="<?= BASE_URL ?>/admin/plans/<?= $p['id'] ?>/deactivate" data-on-submit="" data-confirm="Désactiver ce palier ? Il ne sera plus proposé aux nouvelles souscriptions."><?= \App\Core\Csrf::field() ?>
                            <button type="submit" class="btn btn-danger btn-sm">Désactiver</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if (!$subStripeLinked): ?>
        <p style="color:var(--text-muted);font-size:.8rem;margin:-.5rem 0 1rem">Les colonnes de prix Stripe apparaîtront une fois une clé renseignée dans l'Intégrations › Stripe.</p>
        <?php endif; ?>
        <button type="button" class="btn btn-primary btn-sm" style="align-self:flex-start" data-on-click="newPlan()">+ Nouveau palier</button>

        <form method="POST" action="<?= BASE_URL ?>/admin/plans" id="plan-form" class="card" style="padding:1.25rem;max-width:640px;margin-top:1rem"><?= \App\Core\Csrf::field() ?>
            <input type="hidden" name="id" id="plan-id">
            <div class="form-row">
                <div class="form-group">
                    <label>Code (identifiant technique)</label>
                    <input type="text" name="code" id="plan-code" placeholder="premium_4">
                </div>
                <div class="form-group">
                    <label>Nom affiché</label>
                    <input type="text" name="name" id="plan-name" value="Premium">
                </div>
                <div class="form-group">
                    <label>Membres max (vide = illimité)</label>
                    <input type="number" name="member_limit" id="plan-member-limit" min="1">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Prix mensuel (€)</label>
                    <input type="text" name="price_monthly" id="plan-price-monthly" placeholder="4.99">
                </div>
                <div class="form-group">
                    <label>Prix annuel (€)</label>
                    <input type="text" name="price_yearly" id="plan-price-yearly" placeholder="47.90">
                </div>
                <div class="form-group">
                    <label>Ordre d'affichage</label>
                    <input type="number" name="sort_order" id="plan-sort-order" value="0">
                </div>
            </div>
            <?php if ($subStripeLinked): ?>
            <p style="color:var(--text-muted);font-size:.8rem">Le Produit et les Prix Stripe sont créés/mis à jour automatiquement à l'enregistrement — rien à faire côté Stripe.</p>
            <?php endif; ?>
            <div class="form-group">
                <label><input type="checkbox" name="active" id="plan-active" value="1" checked> Actif (proposé aux familles)</label>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Enregistrer le palier</button>
        </form>
        <script nonce="<?= \App\Core\Csp::nonce() ?>">
        function newPlan() {
            document.getElementById('plan-id').value = '';
            document.getElementById('plan-code').value = '';
            document.getElementById('plan-code').disabled = false;
            document.getElementById('plan-name').value = 'Premium';
            document.getElementById('plan-member-limit').value = '';
            document.getElementById('plan-price-monthly').value = '';
            document.getElementById('plan-price-yearly').value = '';
            document.getElementById('plan-sort-order').value = '0';
            document.getElementById('plan-active').checked = true;
        }
        function editPlan(p) {
            document.getElementById('plan-id').value = p.id;
            document.getElementById('plan-code').value = p.code;
            document.getElementById('plan-code').disabled = true;
            document.getElementById('plan-name').value = p.name;
            document.getElementById('plan-member-limit').value = p.member_limit || '';
            document.getElementById('plan-price-monthly').value = (p.price_monthly_cents / 100).toFixed(2);
            document.getElementById('plan-price-yearly').value = (p.price_yearly_cents / 100).toFixed(2);
            document.getElementById('plan-sort-order').value = p.sort_order;
            document.getElementById('plan-active').checked = !!(p.active * 1);
            document.getElementById('plan-form').scrollIntoView({ behavior: 'smooth' });
        }
        </script>
