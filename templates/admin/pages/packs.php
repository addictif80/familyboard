<?php /** Packs thématiques (variables : $packsList, $packModules, $stripePublishableKey, $stripeSecretKey). */ ?>
<div class="card" style="padding:1.25rem;margin-bottom:1rem">
    <p style="margin-top:0">Un <strong>pack</strong> débloque une liste de modules pour une famille, sans passer en Premium (Premium reste « tout inclus »). Un pack ne donne <strong>jamais</strong> le reste de Premium (stockage, webhooks…).
    Il n'est proposé aux familles que s'il est <strong>actif</strong>, a <strong>au moins un module</strong> et un <strong>prix</strong> ; la facturation doit être activée et Stripe configuré. Désactiver un pack ne retire rien aux familles qui l'ont déjà.</p>
    <p class="u-muted" style="font-size:.85rem;margin-bottom:0">Les prix sont à décider avec vos coûts réels (voir docs/MONETISATION.md) : aucun prix n'est préenregistré.</p>
</div>
<table class="admin-table" style="margin-bottom:1rem">
    <thead><tr><th>Pack</th><th>Modules</th><th>Prix / mois</th><th>Stripe</th><th>Familles</th><th>Actif</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($packsList as $pk): ?>
        <tr>
            <td><strong><?= htmlspecialchars($pk['name']) ?></strong><br><small class="u-muted"><?= htmlspecialchars($pk['code']) ?></small></td>
            <td style="font-size:.85rem"><?= htmlspecialchars(implode(', ', array_map(fn($m) => $packModules[$m]['label'] ?? $m, $pk['module_list']))) ?: '—' ?></td>
            <td><?= (int)$pk['price_monthly_cents'] > 0 ? number_format($pk['price_monthly_cents'] / 100, 2, ',', ' ') . ' €' : '<span class="u-muted">à définir</span>' ?></td>
            <td style="font-size:.75rem" class="u-muted"><?= $pk['stripe_price_id_monthly'] ? htmlspecialchars($pk['stripe_price_id_monthly']) : '—' ?></td>
            <td><?= (int)$pk['subscribers'] ?></td>
            <td><?= \App\Models\Pack::isSellable($pk) ? '✅ proposé' : ($pk['active'] ? '⚠️ incomplet' : '⛔') ?></td>
            <td style="display:flex;gap:.3rem">
                <button type="button" class="btn btn-secondary btn-sm" data-pack="<?= htmlspecialchars(json_encode(['id' => $pk['id'], 'code' => $pk['code'], 'name' => $pk['name'], 'description' => $pk['description'], 'modules' => $pk['module_list'], 'price' => $pk['price_monthly_cents'] / 100, 'sort' => $pk['sort_order'], 'active' => (int)$pk['active']]), ENT_QUOTES) ?>">Modifier</button>
                <?php if ($pk['active']): ?>
                <form method="POST" action="<?= BASE_URL ?>/admin/packs/<?= (int)$pk['id'] ?>/deactivate"><?= \App\Core\Csrf::field() ?>
                    <button type="submit" class="btn btn-danger btn-sm">Désactiver</button>
                </form>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<button type="button" class="btn btn-primary btn-sm" id="pack-new">+ Nouveau pack</button>
<form method="POST" action="<?= BASE_URL ?>/admin/packs" id="pack-form" class="card" style="padding:1.25rem;max-width:720px;margin-top:1rem"><?= \App\Core\Csrf::field() ?>
    <input type="hidden" name="id" id="pack-id">
    <div class="form-row">
        <div class="form-group"><label for="pack-code">Code (identifiant technique)</label><input type="text" name="code" id="pack-code" placeholder="pack_garde"></div>
        <div class="form-group"><label for="pack-name">Nom affiché</label><input type="text" name="name" id="pack-name" maxlength="100"></div>
        <div class="form-group"><label for="pack-price">Prix mensuel (€)</label><input type="text" name="price_monthly" id="pack-price" placeholder="2.99"></div>
        <div class="form-group"><label for="pack-sort">Ordre</label><input type="number" name="sort_order" id="pack-sort" value="0"></div>
    </div>
    <div class="form-group"><label for="pack-desc">Description courte</label><input type="text" name="description" id="pack-desc" maxlength="255"></div>
    <fieldset style="border:0;padding:0;margin:0 0 1rem"><legend style="font-weight:600">Modules inclus</legend>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:.35rem">
        <?php foreach ($packModules as $slug => $meta): ?>
            <label><input type="checkbox" name="modules[]" value="<?= htmlspecialchars($slug) ?>"> <?= $meta['icon'] ?> <?= htmlspecialchars($meta['label']) ?></label>
        <?php endforeach; ?>
        </div>
    </fieldset>
    <?php if ($stripePublishableKey || $stripeSecretKey): ?><p class="u-muted" style="font-size:.8rem">Le Produit et le Prix Stripe sont créés ou mis à jour à l'enregistrement.</p><?php endif; ?>
    <div class="form-group"><label><input type="checkbox" name="active" id="pack-active" value="1"> Actif (proposé aux familles)</label></div>
    <button type="submit" class="btn btn-primary btn-sm">Enregistrer le pack</button>
</form>
<script nonce="<?= \App\Core\Csp::nonce() ?>">
(function () {
    const f = document.getElementById('pack-form');
    const set = p => {
        f.querySelector('#pack-id').value = p.id || '';
        const code = f.querySelector('#pack-code'); code.value = p.code || ''; code.disabled = !!p.id;
        f.querySelector('#pack-name').value = p.name || '';
        f.querySelector('#pack-desc').value = p.description || '';
        f.querySelector('#pack-price').value = p.price ? Number(p.price).toFixed(2) : '';
        f.querySelector('#pack-sort').value = p.sort || 0;
        f.querySelector('#pack-active').checked = !!p.active;
        f.querySelectorAll('input[name="modules[]"]').forEach(c => { c.checked = (p.modules || []).includes(c.value); });
    };
    document.getElementById('pack-new').addEventListener('click', () => { set({}); f.scrollIntoView({ behavior: 'smooth' }); });
    document.querySelectorAll('[data-pack]').forEach(b => b.addEventListener('click', () => { set(JSON.parse(b.dataset.pack)); f.scrollIntoView({ behavior: 'smooth' }); }));
})();
</script>
