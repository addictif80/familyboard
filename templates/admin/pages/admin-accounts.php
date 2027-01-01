<?php
use App\Core\AdminAuth;
use App\Core\AdminUi;
$h = fn($v) => htmlspecialchars((string)$v);
$meId = AdminAuth::id();
?>
<?php if (!empty($adminNewCredentials)): ?>
<section class="card admin-section" style="border-color:var(--warning)">
    <h3>Identifiants à transmettre</h3>
    <p class="admin-page-sub">Affichés <strong>une seule fois</strong>. Transmettez-les par un canal sûr ; le mot de passe est temporaire et devra être changé à la première connexion.</p>
    <dl class="viz-facts" style="max-width:420px">
        <dt>Identifiant</dt><dd><code><?= $h($adminNewCredentials['username']) ?></code></dd>
        <dt>Mot de passe temporaire</dt><dd><code class="admin-secret"><?= $h($adminNewCredentials['password']) ?></code></dd>
    </dl>
</section>
<?php endif; ?>

<div class="viz-grid">
    <section class="card">
        <h3>Nouveau compte</h3>
        <form method="POST" action="<?= BASE_URL ?>/admin/accounts">
            <?= \App\Core\Csrf::field() ?>
            <div class="form-row">
                <div class="form-group"><label for="na-user">Identifiant</label><input type="text" id="na-user" name="username" required pattern="[A-Za-z0-9._-]{3,50}"></div>
                <div class="form-group"><label for="na-mail">E-mail</label><input type="email" id="na-mail" name="email"></div>
            </div>
            <div class="form-group"><label for="na-role">Rôle</label>
                <select id="na-role" name="role">
                    <?php foreach (AdminAuth::ROLES as $rk => $r): ?><option value="<?= $rk ?>"<?= $rk === 'support' ? ' selected' : '' ?>><?= $h($r['label']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Créer le compte</button>
        </form>
    </section>
    <section class="card">
        <h3>Rôles</h3>
        <dl class="viz-facts" style="grid-template-columns:auto 1fr">
            <?php foreach (AdminAuth::ROLES as $rk => $r): ?><dt><?= $h($r['label']) ?></dt><dd style="text-align:left;font-weight:400"><?= $h($r['desc']) ?></dd><?php endforeach; ?>
        </dl>
        <form method="POST" action="<?= BASE_URL ?>/admin/accounts/policy" style="margin-top:1rem">
            <?= \App\Core\Csrf::field() ?>
            <label style="display:flex;gap:.5rem;align-items:center"><input type="checkbox" name="require_2fa" value="1"<?= $adminRequire2fa ? ' checked' : '' ?>> Rendre la double authentification obligatoire pour tous les administrateurs</label>
            <small>Les comptes sans 2FA seront renvoyés vers « Mon compte » jusqu'à l'avoir activée. Facultatif : désactivé par défaut.</small>
            <div style="margin-top:.5rem"><button type="submit" class="btn btn-secondary btn-sm">Enregistrer</button></div>
        </form>
    </section>
</div>

<table class="admin-table" style="margin-top:1rem">
    <thead><tr><th>Compte</th><th>Rôle</th><th>2FA</th><th>Sessions</th><th>Dernière connexion</th><th>Statut</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($adminAccountsList as $a): $self = (int)$a['id'] === $meId; ?>
        <tr class="<?= (int)$a['active'] ? '' : 'row-muted' ?>">
            <td><strong><?= $h($a['username']) ?></strong><?= $self ? ' <span class="admin-badge">Vous</span>' : '' ?><br><small><?= $h($a['email']) ?></small></td>
            <td>
                <form method="POST" action="<?= BASE_URL ?>/admin/accounts/<?= (int)$a['id'] ?>/role" style="display:flex;gap:.3rem">
                    <?= \App\Core\Csrf::field() ?>
                    <select name="role" aria-label="Rôle de <?= $h($a['username']) ?>" data-on-change="fb.submitForm(this)">
                        <?php foreach (AdminAuth::ROLES as $rk => $r): ?><option value="<?= $rk ?>"<?= $a['role'] === $rk ? ' selected' : '' ?>><?= $h($r['label']) ?></option><?php endforeach; ?>
                    </select>
                    <noscript><button class="btn btn-secondary btn-sm">OK</button></noscript>
                </form>
            </td>
            <td><?= (int)$a['totp_enabled'] ? '<span class="admin-badge admin-badge-ok">Activée</span>' : '<span class="admin-badge">Non</span>' ?></td>
            <td><?= (int)$a['sessions'] ?></td>
            <td><?= $a['last_login_at'] ? \App\Core\DateHelper::fromUtc($a['last_login_at'], 'd/m/Y H:i') . '<br><small><code>' . $h($a['last_login_ip']) . '</code></small>' : '—' ?></td>
            <td>
                <?php if (!(int)$a['active']): ?><span class="admin-badge admin-badge-danger">Désactivé</span>
                <?php elseif ((int)$a['must_change_password']): ?><span class="admin-badge admin-badge-warn">Mot de passe à changer</span>
                <?php else: ?><span class="admin-badge admin-badge-ok">Actif</span><?php endif; ?>
            </td>
            <td>
                <div style="display:flex;gap:.3rem;flex-wrap:wrap">
                <?php
                $act = fn(string $path, string $label, string $confirm = '', string $cls = 'btn-secondary') =>
                    '<form method="POST" action="' . BASE_URL . '/admin/accounts/' . (int)$a['id'] . '/' . $path . '"' . ($confirm ? ' data-on-submit="" data-confirm=" . htmlspecialchars(json_encode($confirm), ENT_QUOTES) . "' : '') . '>'
                    . \App\Core\Csrf::field() . '<button class="btn ' . $cls . ' btn-sm">' . $label . '</button></form>';
                echo $act('reset-password', 'Réinitialiser le mot de passe', 'Générer un nouveau mot de passe temporaire et déconnecter ce compte ?');
                if ((int)$a['totp_enabled']) echo $act('reset-2fa', 'Retirer la 2FA', 'Retirer la double authentification de ce compte ?');
                if ((int)$a['sessions'] > ($self ? 1 : 0)) echo $act('revoke-sessions', 'Déconnecter', 'Déconnecter ' . ($self ? 'les autres sessions de ' : '') . 'ce compte ?');
                if (!$self) {
                    echo $act('toggle', (int)$a['active'] ? 'Désactiver' : 'Réactiver', (int)$a['active'] ? 'Désactiver ce compte et couper ses sessions ?' : '');
                    echo $act('delete', 'Supprimer', 'Supprimer définitivement ce compte ? Ses entrées du journal d\'audit sont conservées.', 'btn-danger');
                }
                ?>
                </div>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
