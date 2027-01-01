<?php
/** Automatisations : webhooks sortants signés (admin de famille). Variables : $webhookEndpoints, $webhookSecretOnce, $webhookPremium. Voir docs/WEBHOOKS.md. */
use App\Core\Csrf;
use App\Core\Webhooks;
$statusLabel = ['pending' => 'En attente', 'sent' => 'Envoyé', 'failed' => 'Échec'];
?>
    <div class="card settings-section">
        <h3>⚡ Webhooks sortants</h3>
        <p class="set-muted">
            FamilyBoard envoie un message signé à l'adresse de votre choix (n8n, Home Assistant, Zapier, un script…) quand un événement choisi se produit.
            Seuls des titres, des dates et des identifiants sont transmis. Les modules santé, journal parental, position et garde partagée n'émettent aucun événement.
            <strong>Les titres que vous saisissez (calendrier, tâches, courses, documents) partent tels quels</strong> : évitez d'y mettre une information sensible si vous utilisez un service tiers.
            Documentation : <code>docs/WEBHOOKS.md</code> (signature, exemples de vérification).
        </p>
        <?php if (!$webhookPremium): ?>
            <p class="set-muted-sm"><strong>Fonction Premium.</strong> Les points d'accès existants sont conservés mais aucun envoi n'a lieu hors abonnement.
                <a href="<?= BASE_URL ?>/settings/offre">Voir l'offre</a></p>
        <?php endif; ?>
    </div>

    <?php if (!empty($webhookSecretOnce)): ?>
    <div class="card settings-section" style="border-left:4px solid var(--warning,#E67E22)" id="webhook-secret-once">
        <h4 style="margin-top:0">🔑 Secret de signature (affiché une seule fois)</h4>
        <p><code style="user-select:all;word-break:break-all"><?= htmlspecialchars($webhookSecretOnce['secret']) ?></code></p>
        <p class="set-muted-sm">Conservez-le dans votre outil d'automatisation. FamilyBoard ne peut plus le réafficher ; en cas de perte, régénérez-en un.</p>
    </div>
    <?php endif; ?>

    <?php foreach ($webhookEndpoints as $ep): ?>
    <div class="card settings-section webhook-endpoint" data-endpoint="<?= (int)$ep['id'] ?>">
        <div class="u-row-sm" style="justify-content:space-between;flex-wrap:wrap;gap:.5rem">
            <div>
                <strong><?= htmlspecialchars($ep['label']) ?></strong>
                <?php if ((int)$ep['is_active']): ?><span class="badge badge-ok">Actif</span>
                <?php else: ?><span class="badge badge-warn">En pause</span><?php endif; ?>
                <br><small class="set-muted" style="word-break:break-all"><?= htmlspecialchars($ep['url']) ?></small>
                <?php if (!empty($ep['disabled_reason'])): ?><br><small class="amount-expense"><?= htmlspecialchars($ep['disabled_reason']) ?></small><?php endif; ?>
            </div>
            <div class="u-row-sm" style="flex-wrap:wrap;gap:.35rem">
                <form method="POST" action="<?= BASE_URL ?>/settings/webhooks/<?= (int)$ep['id'] ?>/test"><?= Csrf::field() ?><button class="btn btn-secondary btn-sm">Tester</button></form>
                <form method="POST" action="<?= BASE_URL ?>/settings/webhooks/<?= (int)$ep['id'] ?>/toggle"><?= Csrf::field() ?><button class="btn btn-secondary btn-sm"><?= (int)$ep['is_active'] ? 'Mettre en pause' : 'Réactiver' ?></button></form>
                <form method="POST" action="<?= BASE_URL ?>/settings/webhooks/<?= (int)$ep['id'] ?>/secret" data-on-submit="" data-confirm="Générer un nouveau secret ? L&#39;ancien cessera de fonctionner."><?= Csrf::field() ?><button class="btn btn-secondary btn-sm">Nouveau secret</button></form>
                <form method="POST" action="<?= BASE_URL ?>/settings/webhooks/<?= (int)$ep['id'] ?>/delete" data-on-submit="" data-confirm="Supprimer ce point d&#39;accès et son journal ?"><?= Csrf::field() ?><button class="btn btn-danger btn-sm">Supprimer</button></form>
            </div>
        </div>
        <p class="set-muted-sm" style="margin:.5rem 0">Événements :
            <?= htmlspecialchars(implode(' · ', array_map(fn($k) => Webhooks::EVENTS[$k], $ep['event_keys']))) ?></p>
        <?php if ($ep['deliveries']): ?>
        <div class="table-scroll"><table class="admin-table">
            <thead><tr><th>Date (UTC)</th><th>Événement</th><th>État</th><th>Réponse</th></tr></thead>
            <tbody>
            <?php foreach ($ep['deliveries'] as $d): ?>
                <tr>
                    <td><?= htmlspecialchars(substr((string)$d['created_at'], 0, 16)) ?></td>
                    <td><code><?= htmlspecialchars($d['event']) ?></code></td>
                    <td><?= htmlspecialchars($statusLabel[$d['status']] ?? $d['status']) ?><?= (int)$d['attempts'] > 1 ? ' (' . (int)$d['attempts'] . ' essais)' : '' ?></td>
                    <td><small><?= $d['response_code'] ? 'HTTP ' . (int)$d['response_code'] : '' ?> <?= htmlspecialchars((string)($d['error'] ?? '')) ?></small></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php else: ?>
            <p class="set-muted-sm">Aucun envoi pour l'instant.</p>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>

    <?php if (count($webhookEndpoints) < Webhooks::MAX_ENDPOINTS_PER_FAMILY): ?>
    <div class="card settings-section">
        <h4 style="margin-top:0">Ajouter un point d'accès</h4>
        <form method="POST" action="<?= BASE_URL ?>/settings/webhooks">
            <?= Csrf::field() ?>
            <div class="form-group"><label>Nom</label><input type="text" name="label" maxlength="100" required placeholder="Ex. Home Assistant"></div>
            <div class="form-group"><label>Adresse (https uniquement)</label><input type="url" name="url" maxlength="500" required placeholder="https://exemple.fr/hooks/familyboard"></div>
            <fieldset style="border:0;padding:0;margin:0 0 1rem">
                <legend style="font-weight:600;margin-bottom:.4rem">Événements à envoyer</legend>
                <?php foreach (Webhooks::EVENTS as $key => $label): ?>
                    <label style="display:flex;gap:.5rem;align-items:center;margin-bottom:.25rem"><input type="checkbox" name="events[]" value="<?= $key ?>"> <span><?= htmlspecialchars($label) ?> <code><?= $key ?></code></span></label>
                <?php endforeach; ?>
            </fieldset>
            <button class="btn btn-primary" <?= $webhookPremium ? '' : 'disabled' ?>>Créer le point d'accès</button>
        </form>
    </div>
    <?php else: ?>
        <p class="set-muted-sm">Limite de <?= Webhooks::MAX_ENDPOINTS_PER_FAMILY ?> points d'accès atteinte.</p>
    <?php endif; ?>
