<?php
use App\Core\AdminAuth;
use App\Core\AdminCharts as C;
use App\Core\AdminPages;
$h = fn($v) => htmlspecialchars((string)$v);
if (!$sheet): ?>
    <div class="admin-empty"><strong>Famille introuvable</strong><p><a href="<?= AdminPages::url('clients/familles') ?>">Retour à la liste des familles</a></p></div>
<?php return; endif;
$f = $sheet['family']; $fid = (int)$f['id']; $sub = $sheet['sub']; $st = $sheet['storage'];
$plans = $plans ?? [];
$canBilling = AdminAuth::can('billing'); $canWrite = AdminAuth::can('clients.write'); $canGdpr = AdminAuth::can('gdpr');
$pct = (!$st['unlimited'] && $st['quota_gb'] > 0) ? min(999, round($st['used'] / ($st['quota_gb'] * 1073741824) * 100)) : 0;
$offer = $sub ? (($sub['plan_name'] ?? '—') . ' · ' . $sub['status'] . ($sub['manual'] ? ' (manuel)' : '')) : 'Gratuit';
$statusBadge = fn($s) => ['active' => 'admin-badge-ok', 'trialing' => 'admin-badge-ok', 'past_due' => 'admin-badge-danger', 'canceled' => 'admin-badge-warn'][$s] ?? '';
?>
<div class="viz-toolbar">
    <a class="btn btn-secondary btn-sm" href="<?= AdminPages::url('clients/familles') ?>">← Toutes les familles</a>
    <span class="viz-range">Famille #<?= $fid ?> · créée le <?= \App\Core\DateHelper::fromUtc($f['created_at'], 'd/m/Y') ?> · fuseau <?= $h($f['timezone'] ?? 'Europe/Paris') ?></span>
    <?php if ($canGdpr): ?>
    <form method="POST" action="<?= BASE_URL ?>/admin/families/<?= $fid ?>/export" class="viz-export" data-on-submit="" data-confirm="Générer l&#39;archive complète des données de cette famille (RGPD) ? L&#39;opération est inscrite au journal d&#39;audit.">
        <?= \App\Core\Csrf::field() ?><button class="btn btn-secondary btn-sm">Exporter les données (RGPD)</button>
    </form>
    <?php endif; ?>
</div>
<h2 style="margin:0 0 .75rem"><?= $h($f['name']) ?></h2>

<?= C::kpiGrid([
    ['label' => 'Membres', 'value' => count($sheet['members']), 'fmt' => 'int', 'delta' => null, 'prev' => 0, 'up_good' => true, 'hint' => $sheet['activity']['users'] . ' actif(s) sur 30 jours'],
    ['label' => 'Jours d\'activité (30 j)', 'value' => $sheet['activity']['days'], 'fmt' => 'int', 'delta' => null, 'prev' => 0, 'up_good' => true, 'hint' => 'Collecte depuis la mise en place des statistiques'],
    ['label' => 'Offre', 'value' => $offer, 'fmt' => 'text', 'delta' => null, 'prev' => 0, 'up_good' => true, 'hint' => $sub && $sub['status'] === 'trialing' && $sub['trial_ends_at'] ? 'Essai jusqu\'au ' . date('d/m/Y', strtotime($sub['trial_ends_at'])) : ($sub && $sub['current_period_end'] ? 'Période jusqu\'au ' . date('d/m/Y', strtotime($sub['current_period_end'])) : null)],
    ['label' => 'Stockage', 'value' => $st['used'], 'fmt' => 'bytes', 'delta' => null, 'prev' => 0, 'up_good' => true, 'hint' => $st['unlimited'] ? 'Quota illimité' : $pct . ' % de ' . $st['quota_gb'] . ' Go'],
]) ?>

<section class="admin-section">
    <h3>Membres <a href="<?= AdminPages::url('clients/utilisateurs') ?>?family=<?= $fid ?>" style="font-size:.78rem;font-weight:500">Gérer (blocage, suppression, impersonation) →</a></h3>
    <table class="admin-table">
        <thead><tr><th>Nom</th><th>E-mail</th><th>Rôle</th><th>2FA</th><th>Dernière connexion</th><th>Statut</th></tr></thead>
        <tbody>
        <?php foreach ($sheet['members'] as $m): ?>
            <tr class="<?= $m['blocked_at'] ? 'row-blocked' : '' ?>">
                <td><?= $h($m['name']) ?></td><td><?= $h($m['email']) ?></td><td><?= $h($m['role']) ?></td>
                <td><?= $m['two_factor_method'] ? '<span class="admin-badge admin-badge-ok">' . $h($m['two_factor_method']) . '</span>' : '<span class="viz-hint">—</span>' ?></td>
                <td><?= $m['last_login_at'] ? \App\Core\DateHelper::fromUtc($m['last_login_at'], 'd/m/Y H:i') : '<span class="viz-hint">jamais</span>' ?></td>
                <td><?= $m['blocked_at'] ? '<span class="admin-badge admin-badge-danger">Bloqué</span>' : '<span class="admin-badge admin-badge-ok">Actif</span>' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>

<div class="viz-grid">
<section class="card">
    <h3>Abonnement et offre</h3>
    <?php if ($sub): ?>
    <dl class="viz-facts" style="margin-bottom:1rem">
        <dt>Plan</dt><dd><?= $h($sub['plan_name'] ?? '—') ?><?= $sub['billing_interval'] ? ' · ' . ($sub['billing_interval'] === 'yearly' ? 'annuel' : 'mensuel') : '' ?></dd>
        <dt>Statut</dt><dd><span class="admin-badge <?= $statusBadge($sub['status']) ?>"><?= $h($sub['status']) ?></span><?= $sub['manual'] ? ' <span class="admin-badge">Offert à la main</span>' : '' ?></dd>
        <?php if ($sub['trial_ends_at']): ?><dt>Fin d'essai</dt><dd><?= date('d/m/Y H:i', strtotime($sub['trial_ends_at'])) ?></dd><?php endif; ?>
        <?php if ($sub['current_period_end']): ?><dt>Fin de période</dt><dd><?= date('d/m/Y', strtotime($sub['current_period_end'])) ?></dd><?php endif; ?>
        <?php if ($sub['grace_ends_at']): ?><dt>Délai de grâce jusqu'au</dt><dd><?= date('d/m/Y', strtotime($sub['grace_ends_at'])) ?></dd><?php endif; ?>
    </dl>
    <?php else: ?><p class="admin-page-sub">Offre gratuite (aucun abonnement).</p><?php endif; ?>

    <div style="display:flex;flex-direction:column;gap:.5rem;align-items:flex-start">
    <?php if ($canBilling): ?>
        <?php if ($sub && $sub['manual']): ?>
        <form method="POST" action="<?= BASE_URL ?>/admin/families/<?= $fid ?>/subscription/revoke"><?= \App\Core\Csrf::field() ?><button class="btn btn-danger btn-sm">Retirer le palier manuel</button></form>
        <?php else: ?>
        <form method="POST" action="<?= BASE_URL ?>/admin/families/<?= $fid ?>/subscription/grant" style="display:flex;gap:.3rem;flex-wrap:wrap;align-items:center"><?= \App\Core\Csrf::field() ?>
            <select name="plan_id" aria-label="Plan">
                <?php foreach ($plans as $p): ?><option value="<?= (int)$p['id'] ?>"><?= $h($p['name']) ?> (<?= $h($p['code']) ?>)</option><?php endforeach; ?>
            </select>
            <input type="date" name="until" title="Valable jusqu'au (vide = sans limite)" style="max-width:150px">
            <button class="btn btn-secondary btn-sm">Offrir ce palier</button>
        </form>
        <?php endif; ?>
        <?php if (!$sub || $sub['status'] !== 'trialing' || ($sub['trial_ends_at'] ?? '') <= date('Y-m-d H:i:s')): ?>
        <form method="POST" action="<?= BASE_URL ?>/admin/families/<?= $fid ?>/subscription/restart-trial" style="display:flex;gap:.3rem;align-items:center"><?= \App\Core\Csrf::field() ?>
            <input type="number" name="days" value="<?= (int)(\App\Models\AppSetting::get('sub_trial_days') ?? '14') ?>" min="1" style="width:70px" title="Durée en jours">
            <button class="btn btn-secondary btn-sm">Relancer un essai</button>
        </form>
        <?php endif; ?>
        <?php if ($sub && !empty($sub['stripe_customer_id'])): ?>
        <button type="button" class="btn btn-secondary btn-sm" data-on-click="openChargesModal(<?= $fid ?>, <?= $h(json_encode($f['name'])) ?>)">Paiements et remboursements</button>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($canWrite): ?>
        <form method="POST" action="<?= BASE_URL ?>/admin/families/<?= $fid ?>/storage-unlimited"><?= \App\Core\Csrf::field() ?>
            <input type="hidden" name="enabled" value="<?= $f['storage_quota_unlimited'] ? '0' : '1' ?>">
            <button class="btn btn-secondary btn-sm"><?= $f['storage_quota_unlimited'] ? 'Stockage illimité : désactiver' : 'Stockage illimité' ?></button>
        </form>
        <button type="button" class="btn btn-secondary btn-sm" data-on-click="openFreeTierModal(JSON.parse(this.dataset.family))" data-family="<?= $h(json_encode([
            "id" => $fid, "name" => $f['name'],
            "extra_modules" => array_values(array_filter(explode(",", $f["free_tier_extra_modules"] ?? ""))),
            "family_storage_gb" => $f["free_tier_family_storage_gb"] ?? null,
            "personal_storage_gb" => $f["free_tier_personal_storage_gb"] ?? null,
        ])) ?>">Offre gratuite personnalisée</button>
    <?php endif; ?>
    <?php if (!$canBilling && !$canWrite): ?><p class="viz-note">Lecture seule pour votre rôle.</p><?php endif; ?>
    </div>
</section>

<section class="card">
    <h3>Stockage</h3>
    <?= C::hbars('fs-mod', 'Volume par module', array_map(fn($b) => [$b['module'], (int)$b['total_bytes']], $st['by_module']), 'bytes', 1, 'Aucun fichier enregistré.') ?>
</section>
</div>

<div class="viz-grid">
<section class="card">
    <h3>Tickets de support</h3>
    <table class="admin-table"><tbody>
    <?php foreach ($sheet['tickets'] as $t): ?>
        <tr><td><a href="<?= BASE_URL ?>/admin/tickets/<?= (int)$t['id'] ?>">#<?= (int)$t['id'] ?> <?= $h(mb_strimwidth($t['subject'], 0, 50, '…')) ?></a></td>
            <td><span class="admin-badge <?= $t['status'] === 'closed' ? 'admin-badge-ok' : 'admin-badge-warn' ?>"><?= $h($t['status']) ?></span></td>
            <td><?= \App\Core\DateHelper::fromUtc($t['created_at'], 'd/m/Y') ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$sheet['tickets']): ?><tr><td class="empty-state">Aucun ticket.</td></tr><?php endif; ?>
    </tbody></table>
</section>
<section class="card">
    <h3>Derniers e-mails envoyés</h3>
    <table class="admin-table"><tbody>
    <?php foreach ($sheet['emails'] as $m): ?>
        <tr><td><?= $h(mb_strimwidth($m['subject'], 0, 46, '…')) ?></td>
            <td><span class="admin-badge <?= $m['status'] === 'sent' ? 'admin-badge-ok' : 'admin-badge-danger' ?>"><?= $m['status'] === 'sent' ? 'Envoyé' : 'Échec' ?></span></td>
            <td><?= \App\Core\DateHelper::fromUtc($m['created_at'], 'd/m H:i') ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$sheet['emails']): ?><tr><td class="empty-state">Aucun e-mail.</td></tr><?php endif; ?>
    </tbody></table>
</section>
</div>

<?php if ($sheet['gdpr']): ?>
<section class="admin-section"><h3>Demandes RGPD</h3>
    <table class="admin-table"><tbody>
    <?php foreach ($sheet['gdpr'] as $g): ?>
        <tr><td><?= date('d/m/Y', strtotime($g['received_at'])) ?></td><td><?= $h($g['type']) ?></td><td><?= $h($g['requester']) ?></td>
            <td><?= $g['handled_at'] ? '<span class="admin-badge admin-badge-ok">Traitée</span>' : '<span class="admin-badge admin-badge-warn">En attente — échéance ' . date('d/m/Y', strtotime($g['due_at'])) . '</span>' ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
</section>
<?php endif; ?>

<?php if (AdminAuth::can('audit')): ?>
<section class="admin-section"><h3>Actions administrateur sur cette famille</h3>
    <table class="admin-table"><tbody>
    <?php foreach ($sheet['audit'] as $a): ?>
        <tr class="<?= $a['result'] !== 'ok' ? 'row-blocked' : '' ?>"><td style="white-space:nowrap"><?= \App\Core\DateHelper::fromUtc($a['created_at'], 'd/m/Y H:i') ?></td><td><?= $h($a['admin_username']) ?></td><td><?= $h($a['summary']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$sheet['audit']): ?><tr><td class="empty-state">Aucune action enregistrée.</td></tr><?php endif; ?>
    </tbody></table>
    <p class="viz-note">Les actions sur un utilisateur précis (blocage…) sont rattachées à l'utilisateur : voir le <a href="<?= AdminPages::url('securite/journal-audit') ?>">journal d'audit</a>.</p>
</section>
<?php endif; ?>

<?php if (AdminAuth::can('audit')): ?>
<section class="admin-section"><h3>Activité des membres dans l'appli</h3>
    <table class="admin-table"><tbody>
    <?php foreach ($sheet['userActivity'] as $a): ?>
        <tr class="<?= $a['result'] !== 'ok' ? 'row-blocked' : '' ?>"><td style="white-space:nowrap"><?= \App\Core\DateHelper::fromUtc($a['created_at'], 'd/m/Y H:i') ?></td><td><?= $h($a['user_name']) ?></td><td><?= $h($a['summary']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$sheet['userActivity']): ?><tr><td class="empty-state">Aucune action enregistrée.</td></tr><?php endif; ?>
    </tbody></table>
    <p class="viz-note">Diagnostic support : voir le <a href="<?= AdminPages::url('securite/journal-activite') ?>?family=<?= $fid ?>">journal d'activité complet de cette famille</a> (filtrable par membre).</p>
</section>
<?php endif; ?>

<?php require BASE_PATH . '/templates/admin/components/family-modals.php'; ?>
