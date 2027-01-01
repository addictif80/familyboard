<!-- Utilisation du plan -->
<div class="card settings-section" id="usage">
    <h3>📊 Votre utilisation</h3>
    <div class="usage-grid">
        <?php
        $u = $subUsage;
        $memPct = !empty($u['member_limit']) ? min(100, round($u['members'] / $u['member_limit'] * 100)) : null;
        $stPct = (!$u['storage_unlimited'] && $u['storage_quota_gb'] > 0) ? min(100, round($u['storage_used'] / ($u['storage_quota_gb'] * 1073741824) * 100)) : null;
        $barClass = fn($p) => $p >= 100 ? ' full' : ($p >= 85 ? ' warn' : '');
        ?>
        <div class="usage-item">
            <div class="usage-label">Membres</div>
            <div class="usage-value"><?= (int)$u['members'] ?><?= !empty($u['member_limit']) ? ' / ' . (int)$u['member_limit'] : ' <small>(illimité)</small>' ?></div>
            <?php if ($memPct !== null): ?><div class="usage-bar<?= $barClass($memPct) ?>" role="img" aria-label="<?= $memPct ?> % des membres autorisés"><span style="width:<?= $memPct ?>%"></span></div><?php endif; ?>
        </div>
        <div class="usage-item">
            <div class="usage-label">Stockage partagé de la famille</div>
            <div class="usage-value"><?= htmlspecialchars(\App\Core\PlatformHealth::formatBytes((int)$u['storage_used'])) ?><?= $u['storage_unlimited'] ? ' <small>(illimité)</small>' : ' / ' . (int)$u['storage_quota_gb'] . ' Go' ?></div>
            <?php if ($stPct !== null): ?><div class="usage-bar<?= $barClass($stPct) ?>" role="img" aria-label="<?= $stPct ?> % du quota"><span style="width:<?= $stPct ?>%"></span></div><?php endif; ?>
        </div>
    </div>
</div>

<?php if (!empty($packsOffer) || !empty($packsOwned)):
    $isAdminUser = ((\App\Core\Session::user()['role'] ?? '') === 'admin');
    $ownedIds = array_map(fn($r) => (int)$r['pack_id'], $packsOwned);
    $modLabel = fn($m) => (\App\Models\Family::MODULES[$m]['icon'] ?? '') . ' ' . (\App\Models\Family::MODULES[$m]['label'] ?? $m);
?>
<!-- Packs thématiques -->
<div class="card settings-section" id="packs">
    <h3>🧩 Packs thématiques</h3>
    <p class="set-note">Pas besoin de tout Premium ? Ajoutez seulement les modules dont vous avez besoin. Un pack ne donne que ses modules ; il se résilie à tout moment.</p>
    <?php if (!empty($_GET['pack_success'])): ?><p class="alert alert-success">Merci ! Le pack s'active dès la confirmation du paiement (quelques secondes).</p><?php endif; ?>
    <?php foreach ($packsOwned as $o): ?>
        <div class="pack-row done">
            <div><strong>✅ <?= htmlspecialchars($o['pack_name']) ?></strong>
                <?= $o['status'] === 'past_due' ? ' <span class="u-muted">— paiement en attente, accès maintenu le temps de régulariser</span>' : '' ?><br>
                <span style="font-size:.85rem"><?= htmlspecialchars(implode(', ', array_map($modLabel, \App\Models\Pack::modulesOf($o)))) ?></span></div>
            <?php if ($isAdminUser): ?>
            <form method="POST" action="<?= BASE_URL ?>/api/packs/portal"><?= \App\Core\Csrf::field() ?><button class="btn btn-secondary btn-sm" type="submit">Gérer / résilier</button></form>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    <?php foreach ($packsOffer as $pk): if (in_array((int)$pk['id'], $ownedIds, true)) continue; ?>
        <div class="pack-row">
            <div><strong><?= htmlspecialchars($pk['name']) ?></strong> — <?= number_format($pk['price_monthly_cents'] / 100, 2, ',', ' ') ?> €/mois<br>
                <?php if (!empty($pk['description'])): ?><span style="font-size:.85rem"><?= htmlspecialchars($pk['description']) ?></span><br><?php endif; ?>
                <span class="u-muted" style="font-size:.8rem"><?= htmlspecialchars(implode(', ', array_map($modLabel, \App\Models\Pack::modulesOf($pk)))) ?></span></div>
            <?php if ($isAdminUser): ?>
            <form method="POST" action="<?= BASE_URL ?>/api/packs/<?= (int)$pk['id'] ?>/checkout"><?= \App\Core\Csrf::field() ?><button class="btn btn-primary btn-sm" type="submit">Choisir</button></form>
            <?php else: ?><span class="u-muted" style="font-size:.8rem">Demandez à l'administrateur</span><?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (!empty($subSubscription['stripe_customer_id'])): ?>
<!-- Factures (lues en direct chez Stripe) -->
<div class="card settings-section" id="invoices">
    <h3>🧾 Factures</h3>
    <div id="invoices-list" class="set-note">Chargement…</div>
</div>
<script nonce="<?= \App\Core\Csp::nonce() ?>">
(async function () {
    const box = document.getElementById('invoices-list');
    try {
        const r = await apiFetch(BASE_URL + '/api/subscription/invoices');
        if (r.error) { box.textContent = 'Impossible de charger les factures pour le moment.'; return; }
        if (!r.invoices || !r.invoices.length) { box.textContent = 'Aucune facture pour le moment.'; return; }
        const labels = { paid: 'Payée', open: 'À payer', void: 'Annulée', uncollectible: 'Impayée', draft: 'Brouillon' };
        const table = document.createElement('table'); table.className = 'event-table';
        table.innerHTML = '<thead><tr><th>Date</th><th>N°</th><th>Montant</th><th>Statut</th><th></th></tr></thead>';
        const tb = document.createElement('tbody');
        r.invoices.forEach(i => {
            const tr = document.createElement('tr');
            [i.date, i.number, i.amount, labels[i.status] || i.status].forEach(t => { const td = document.createElement('td'); td.textContent = t; tr.appendChild(td); });
            const td = document.createElement('td');
            [['Voir', i.url], ['PDF', i.pdf]].forEach(([l, u]) => {
                if (!u || !/^https:\/\//.test(u)) return;
                const a = document.createElement('a'); a.href = u; a.target = '_blank'; a.rel = 'noopener'; a.textContent = l; a.style.marginRight = '.6rem'; td.appendChild(a);
            });
            tr.appendChild(td); tb.appendChild(tr);
        });
        table.appendChild(tb); box.textContent = ''; box.className = ''; box.appendChild(table);
    } catch (e) { box.textContent = 'Impossible de charger les factures pour le moment.'; }
})();
</script>
<?php endif; ?>

        <?php
        $subStatus = $subSubscription['status'] ?? 'none';
        $subStatusLabels = [
            'none'      => ['label' => 'Offre Gratuite', 'class' => ''],
            'trialing'  => ['label' => 'Essai gratuit en cours', 'class' => 'badge-success'],
            'active'    => ['label' => 'Abonné·e', 'class' => 'badge-success'],
            'past_due'  => ['label' => 'Paiement en échec', 'class' => 'badge-danger'],
            'canceled'  => ['label' => 'Abonnement résilié', 'class' => 'badge-danger'],
        ];
        $subStatusInfo = $subStatusLabels[$subStatus] ?? $subStatusLabels['none'];
        $subUpsell = trim($_GET['upsell'] ?? '');
        ?>
        <?php if (!empty($_GET['new']) && $subStatus !== 'trialing' && $subStatus !== 'active'): ?>
        <div class="card settings-section" style="border-left:4px solid var(--success)">
            <h3 style="margin-top:0">🎉 Bienvenue sur FamilyBoard !</h3>
            <p style="margin:0">Démarrez votre essai gratuit de <?= $subTrialDays ?> jours : accès complet à tous les modules, sans engagement. Une carte bancaire est enregistrée pour démarrer l'essai, mais <strong>n'est débitée qu'à la fin de celui-ci</strong>, et seulement si vous ne l'avez pas résilié avant.</p>
        </div>
        <?php endif; ?>
        <?php if ($subUpsell): ?>
        <div class="card settings-section" style="border-left:4px solid var(--primary)">
            <p style="margin:0">🔒 Le module que vous venez d'ouvrir fait partie de l'offre <strong>Premium</strong>. Abonnez-vous pour en profiter, ainsi que de tous les autres modules avancés.</p>
        </div>
        <?php endif; ?>
        <?php if (!$subBillingEnabled): ?>
        <div class="card settings-section">
            <p>La facturation n'est pas encore activée sur cette instance — tous les modules sont accessibles librement pour le moment.</p>
        </div>
        <?php else: ?>

        <div class="card settings-section">
            <h3>💳 Abonnement</h3>
            <p>
                <strong>Statut actuel : </strong>
                <span class="badge <?= $subStatusInfo['class'] ?>"><?= $subStatusInfo['label'] ?></span>
                <?php if ($subSubscription && $subSubscription['plan_name']): ?>
                    <span class="badge"><?= htmlspecialchars($subSubscription['plan_name']) ?> — <?= $subSubscription['member_limit'] ? $subSubscription['member_limit'] . ' membres max' : 'membres illimités' ?></span>
                <?php endif; ?>
            </p>
            <?php if ($subStatus === 'trialing' && !empty($subSubscription['trial_ends_at'])): ?>
                <p class="set-muted-sm">Votre essai se termine le <?= (new DateTime($subSubscription['trial_ends_at']))->format('d/m/Y') ?>. Une carte enregistrée sera débitée à cette date, sauf résiliation avant.</p>
            <?php elseif ($subStatus === 'active' && !empty($subSubscription['current_period_end'])): ?>
                <p class="set-muted-sm">Prochain renouvellement le <?= (new DateTime($subSubscription['current_period_end']))->format('d/m/Y') ?>.</p>
            <?php elseif (in_array($subStatus, ['past_due', 'canceled'], true)): ?>
                <p style="color:var(--danger);font-size:.85rem">
                    Les modules Premium sont actuellement bloqués pour toute la famille (paiement en échec ou abonnement résilié).
                    <?php if (!empty($subSubscription['data_purged_at'])): ?>
                        Les données de ces modules ont été définitivement supprimées le <?= (new DateTime($subSubscription['data_purged_at']))->format('d/m/Y') ?>, faute de réabonnement dans le délai imparti.
                    <?php elseif (!empty($subSubscription['grace_ends_at'])): ?>
                        Vos données de ces modules sont conservées jusqu'au <?= (new DateTime($subSubscription['grace_ends_at']))->format('d/m/Y') ?> — réabonnez-vous avant cette date pour les retrouver telles quelles. Passé ce délai, elles seront supprimées définitivement.
                    <?php endif; ?>
                </p>
            <?php endif; ?>
            <?php if ($subSubscription && !empty($subSubscription['stripe_customer_id'])): ?>
            <form method="POST" action="<?= BASE_URL ?>/api/subscription/portal">
                <button type="submit" class="btn btn-secondary btn-sm">Gérer mon abonnement (Stripe)</button>
            </form>
            <?php endif; ?>
        </div>

        <?php if (!$subStripeConfigured): ?>
        <div class="card settings-section"><p>La facturation est activée mais pas encore configurée par l'administrateur système. Revenez bientôt.</p></div>
        <?php else: ?>
        <div class="card settings-section">
            <h3>Paliers disponibles</h3>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:1rem;margin-top:.75rem">
                <?php foreach ($subPlans as $p): ?>
                    <?php
                    $subMonthly = $p['price_monthly_cents'] / 100;
                    $subYearly  = $p['price_yearly_cents'] / 100;
                    $subIsCurrent = $subSubscription && (int)($subSubscription['plan_id'] ?? 0) === (int)$p['id'] && in_array($subStatus, ['trialing', 'active'], true);
                    ?>
                    <div class="card" style="display:flex;flex-direction:column;gap:.6rem;<?= $subIsCurrent ? 'border:2px solid var(--primary)' : '' ?>">
                        <strong><?= htmlspecialchars($p['name']) ?></strong>
                        <span class="set-muted-sm"><?= $p['member_limit'] ? "Jusqu'à {$p['member_limit']} membres" : 'Membres illimités' ?></span>
                        <div><strong style="font-size:1.3rem"><?= number_format($subMonthly, 2, ',', ' ') ?> €</strong> <span class="set-muted-xs">/ mois</span></div>
                        <span class="set-muted-xs"><?= number_format($subYearly, 2, ',', ' ') ?> € / an<?= $subAnnualDiscount > 0 ? " (-{$subAnnualDiscount}%)" : '' ?></span>
                        <?php if ($subMemberCount > 0 && $p['member_limit'] && $subMemberCount > $p['member_limit']): ?>
                            <span style="color:var(--danger);font-size:.75rem">Votre famille compte déjà <?= $subMemberCount ?> membres.</span>
                        <?php endif; ?>
                        <form method="POST" action="<?= BASE_URL ?>/api/subscription/checkout" style="margin-top:auto">
                            <input type="hidden" name="plan_id" value="<?= $p['id'] ?>">
                            <input type="hidden" name="interval" value="monthly">
                            <button type="submit" class="btn <?= $subIsCurrent ? 'btn-secondary' : 'btn-primary' ?> btn-sm" style="width:100%"><?= $subIsCurrent ? 'Palier actuel' : 'S\'abonner (mensuel)' ?></button>
                        </form>
                        <form method="POST" action="<?= BASE_URL ?>/api/subscription/checkout">
                            <input type="hidden" name="plan_id" value="<?= $p['id'] ?>">
                            <input type="hidden" name="interval" value="yearly">
                            <button type="submit" class="btn btn-secondary btn-sm" style="width:100%">S'abonner (annuel)</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php if (!$subHasUsedTrial): ?>
            <p style="color:var(--text-muted);font-size:.85rem;margin-top:1rem">✨ Essai gratuit de <?= $subTrialDays ?> jours sur le premier abonnement, résiliable à tout moment.</p>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php endif; ?>

<?php if ($referralEnabled && $user['role'] === 'admin'): ?>
    <!-- Parrainage -->
    <div class="card settings-section">
        <h3>🤝 Parrainez une famille</h3>
        <p class="set-intro">
            Partagez votre lien : les familles qui s'inscrivent avec ce lien vous font gagner une
            récompense, si l'équipe FamilyBoard en a configuré une.
        </p>
        <div style="display:flex;gap:.6rem;flex-wrap:wrap;align-items:center">
            <input type="text" id="referral-link" readonly value="" style="flex:1;min-width:220px">
            <button type="button" class="btn btn-secondary" data-on-click="copyReferralLink()">🔗 Copier le lien</button>
        </div>
        <script nonce="<?= \App\Core\Csp::nonce() ?>">
        document.getElementById('referral-link').value = window.location.origin + <?= json_encode(BASE_URL) ?> + '/register?ref=' + <?= json_encode($referralCode) ?>;
        function copyReferralLink() {
            const input = document.getElementById('referral-link');
            navigator.clipboard.writeText(input.value).then(() => Dialog.toast('Lien copié.', 'success'));
        }
        </script>
        <?php if (!empty($referrals)): ?>
        <table class="admin-table set-mt">
            <thead><tr><th>Famille parrainée</th><th>Date</th><th>Récompense</th></tr></thead>
            <tbody>
            <?php foreach ($referrals as $r): ?>
                <tr>
                    <td><?= htmlspecialchars($r['referred_family_name']) ?></td>
                    <td><?= \App\Core\DateHelper::fromUtc($r['created_at'], 'd/m/Y') ?></td>
                    <td>
                        <?php if ($r['reward_granted_at']): ?>
                            ✅ Offerte (<?= (int)$r['reward_days'] ?> j)
                        <?php elseif ((int)$r['reward_days'] > 0): ?>
                            ⏳ Due dès votre abonnement payant actif
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?>
            <p style="color:var(--text-muted);font-size:.85rem;margin-top:1rem">Aucune famille parrainée pour le moment.</p>
        <?php endif; ?>
    </div>
<?php endif; ?>
