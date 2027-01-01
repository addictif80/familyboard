        <?php $storageStripeLinked = (bool)($stripePublishableKey || $stripeSecretKey); ?>
        <table class="admin-table" style="margin-bottom:1rem">
            <thead><tr><th>Code</th><th>Nom</th><th>Portée</th><th>Volume</th><th>Prix / mois</th><?php if ($storageStripeLinked): ?><th>Prix Stripe</th><?php endif; ?><th>Actif</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($storageProducts as $sp): ?>
                <tr>
                    <td><?= htmlspecialchars($sp['code']) ?></td>
                    <td><?= htmlspecialchars($sp['name']) ?></td>
                    <td><?= $sp['scope'] === 'family' ? '👪 Famille' : '👤 Membre' ?></td>
                    <td><?= $sp['quota_gb'] >= 1024 ? number_format($sp['quota_gb'] / 1024, 1, ',', ' ') . ' To' : $sp['quota_gb'] . ' Go' ?></td>
                    <td><?= number_format($sp['price_monthly_cents'] / 100, 2, ',', ' ') ?> €</td>
                    <?php if ($storageStripeLinked): ?>
                    <td style="font-size:.75rem;color:var(--text-muted)"><?= htmlspecialchars($sp['stripe_price_id_monthly'] ?? '—') ?></td>
                    <?php endif; ?>
                    <td><?= $sp['active'] ? '✅' : '⛔' ?></td>
                    <td style="display:flex;gap:.3rem">
                        <button type="button" class="btn btn-secondary btn-sm" data-on-click="editStorageProduct(<?= htmlspecialchars(json_encode($sp), ENT_QUOTES) ?>)">Modifier</button>
                        <?php if ($sp['active']): ?>
                        <form method="POST" action="<?= BASE_URL ?>/admin/storage/products/<?= $sp['id'] ?>/deactivate" data-on-submit="" data-confirm="Désactiver ce palier ? Il ne sera plus proposé aux nouvelles souscriptions."><?= \App\Core\Csrf::field() ?>
                            <button type="submit" class="btn btn-danger btn-sm">Désactiver</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if (!$storageStripeLinked): ?>
        <p style="color:var(--text-muted);font-size:.8rem;margin:-.5rem 0 1rem">La colonne de prix Stripe apparaîtra une fois une clé renseignée dans l'page « Abonnements → Clés Stripe ».</p>
        <?php endif; ?>
        <button type="button" class="btn btn-primary btn-sm" style="align-self:flex-start" data-on-click="newStorageProduct()">+ Nouveau palier</button>

        <form method="POST" action="<?= BASE_URL ?>/admin/storage/products" id="storage-product-form" class="card" style="padding:1.25rem;max-width:640px;margin-top:1rem"><?= \App\Core\Csrf::field() ?>
            <input type="hidden" name="id" id="storage-product-id">
            <div class="form-row">
                <div class="form-group">
                    <label>Code (identifiant technique)</label>
                    <input type="text" name="code" id="storage-product-code" placeholder="storage_100gb">
                </div>
                <div class="form-group">
                    <label>Nom affiché</label>
                    <input type="text" name="name" id="storage-product-name" value="+100 Go">
                </div>
                <div class="form-group">
                    <label>Volume (Go)</label>
                    <input type="number" name="quota_gb" id="storage-product-quota" min="1" value="100">
                </div>
                <div class="form-group">
                    <label>Portée</label>
                    <select name="scope" id="storage-product-scope">
                        <option value="member">👤 Stockage perso (membre)</option>
                        <option value="family">👪 Stockage familial partagé</option>
                    </select>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Prix mensuel (€)</label>
                    <input type="text" name="price_monthly" id="storage-product-price" placeholder="1.99">
                </div>
                <div class="form-group">
                    <label>Ordre d'affichage</label>
                    <input type="number" name="sort_order" id="storage-product-sort-order" value="0">
                </div>
            </div>
            <?php if ($storageStripeLinked): ?>
            <p style="color:var(--text-muted);font-size:.8rem">Le Produit et le Prix Stripe sont créés/mis à jour automatiquement à l'enregistrement — rien à faire côté Stripe.</p>
            <?php endif; ?>
            <div class="form-group">
                <label><input type="checkbox" name="active" id="storage-product-active" value="1" checked> Actif (proposé aux membres)</label>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Enregistrer le palier</button>
        </form>
        <script nonce="<?= \App\Core\Csp::nonce() ?>">
        function newStorageProduct() {
            document.getElementById('storage-product-id').value = '';
            document.getElementById('storage-product-code').value = '';
            document.getElementById('storage-product-code').disabled = false;
            document.getElementById('storage-product-name').value = '+100 Go';
            document.getElementById('storage-product-quota').value = '100';
            document.getElementById('storage-product-scope').value = 'member';
            document.getElementById('storage-product-price').value = '';
            document.getElementById('storage-product-sort-order').value = '0';
            document.getElementById('storage-product-active').checked = true;
        }
        function editStorageProduct(p) {
            document.getElementById('storage-product-id').value = p.id;
            document.getElementById('storage-product-code').value = p.code;
            document.getElementById('storage-product-code').disabled = true;
            document.getElementById('storage-product-name').value = p.name;
            document.getElementById('storage-product-quota').value = p.quota_gb;
            document.getElementById('storage-product-scope').value = p.scope || 'member';
            document.getElementById('storage-product-price').value = (p.price_monthly_cents / 100).toFixed(2);
            document.getElementById('storage-product-sort-order').value = p.sort_order;
            document.getElementById('storage-product-active').checked = !!(p.active * 1);
            document.getElementById('storage-product-form').scrollIntoView({ behavior: 'smooth' });
        }
        </script>
