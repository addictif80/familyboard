<?php
/** Mon compte : profil, mot de passe, double authentification, sessions. Variables : voir AccountController::showProfile(). */
use App\Core\AdminAuth;
use App\Core\AdminUi;

$adminShell = ['title' => 'Mon compte', 'desc' => $me['username'] . ' · ' . (AdminAuth::ROLES[$me['role']]['label'] ?? $me['role']),
               'active' => null, 'crumbs' => [['Mon compte', null], ['Profil et sécurité', null]]];
require BASE_PATH . '/templates/admin/shell_start.php';

$err = $_GET['error'] ?? '';
$h = fn($v) => htmlspecialchars((string)$v);
?>
<?php if ($err === 'must_change_password'): ?>
    <div class="admin-banner admin-banner-danger"><?= AdminUi::icon('alert', 16) ?> Votre mot de passe est temporaire : choisissez-en un nouveau pour accéder au reste de l'administration.</div>
<?php elseif ($err === 'two_factor_required'): ?>
    <div class="admin-banner admin-banner-danger"><?= AdminUi::icon('alert', 16) ?> La double authentification est obligatoire pour les administrateurs : activez-la ci-dessous pour continuer.</div>
<?php endif; ?>

<?php if ($newRecoveryCodes): ?>
<section class="card admin-section" style="border-color:var(--warning)">
    <h3>Codes de secours — à conserver maintenant</h3>
    <p class="admin-page-sub">Chaque code ne sert qu'une fois si vous perdez votre application d'authentification. Ils ne seront <strong>plus jamais affichés</strong> : copiez-les dans un gestionnaire de mots de passe.</p>
    <pre class="admin-codes"><?php foreach ($newRecoveryCodes as $c) echo $h($c), "\n"; ?></pre>
</section>
<?php endif; ?>

<div class="viz-grid">
    <section class="card">
        <h3>Informations</h3>
        <form method="POST" action="<?= BASE_URL ?>/admin/profile">
            <?= \App\Core\Csrf::field() ?>
            <div class="form-group"><label for="p-user">Identifiant</label><input type="text" id="p-user" name="username" value="<?= $h($me['username']) ?>" pattern="[A-Za-z0-9._-]{3,50}" required></div>
            <div class="form-group"><label for="p-mail">E-mail du compte</label><input type="email" id="p-mail" name="email" value="<?= $h($me['email']) ?>"></div>
            <?php if ($contactEmail !== null): ?>
            <div class="form-group"><label for="p-contact">E-mail de contact de la plateforme</label>
                <input type="email" id="p-contact" name="contact_email" value="<?= $h($contactEmail) ?>">
                <small>Reçoit les notifications de tickets ; cité dans les mentions légales et le rapport URSSAF.</small></div>
            <?php endif; ?>
            <div class="form-group"><label for="p-cur">Mot de passe actuel</label><input type="password" id="p-cur" name="current_password" required autocomplete="current-password"></div>
            <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
        </form>
    </section>

    <section class="card">
        <h3>Mot de passe</h3>
        <form method="POST" action="<?= BASE_URL ?>/admin/profile/password">
            <?= \App\Core\Csrf::field() ?>
            <div class="form-group"><label for="pw-cur">Mot de passe actuel</label><input type="password" id="pw-cur" name="current_password" required autocomplete="current-password"></div>
            <div class="form-group"><label for="pw-new">Nouveau mot de passe</label><input type="password" id="pw-new" name="new_password" required minlength="<?= AdminAuth::MIN_PASSWORD_LENGTH ?>" autocomplete="new-password"><small><?= AdminAuth::MIN_PASSWORD_LENGTH ?> caractères minimum, avec au moins une lettre et un chiffre.</small></div>
            <div class="form-group"><label for="pw-conf">Confirmer</label><input type="password" id="pw-conf" name="confirm_password" required autocomplete="new-password"></div>
            <button type="submit" class="btn btn-primary btn-sm">Changer le mot de passe</button>
            <p class="viz-note">Les autres sessions ouvertes avec ce compte seront déconnectées.</p>
        </form>
    </section>
</div>

<section class="card admin-section" id="two-factor" style="margin-top:1rem">
    <h3>Double authentification (TOTP)
        <span class="admin-badge <?= (int)$me['totp_enabled'] ? 'admin-badge-ok' : '' ?>"><?= (int)$me['totp_enabled'] ? 'Activée' : 'Désactivée' ?></span>
        <?php if ($twoFactorRequired): ?><span class="admin-badge admin-badge-warn">Obligatoire</span><?php endif; ?>
    </h3>
    <?php if ((int)$me['totp_enabled']): ?>
        <p class="admin-page-sub">Un code de votre application d'authentification est demandé à chaque connexion. Codes de secours restants : <strong><?= $recoveryLeft ?></strong>.</p>
        <div style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:flex-end">
            <form method="POST" action="<?= BASE_URL ?>/admin/profile/2fa/recovery" style="display:flex;gap:.5rem;align-items:flex-end">
                <?= \App\Core\Csrf::field() ?>
                <div class="form-group" style="margin:0"><label>Mot de passe</label><input type="password" name="current_password" required autocomplete="current-password"></div>
                <button type="submit" class="btn btn-secondary btn-sm">Régénérer les codes de secours</button>
            </form>
            <?php if (!$twoFactorRequired): ?>
            <form method="POST" action="<?= BASE_URL ?>/admin/profile/2fa/disable" style="display:flex;gap:.5rem;align-items:flex-end" data-on-submit="" data-confirm="Désactiver la double authentification de ce compte ?">
                <?= \App\Core\Csrf::field() ?>
                <div class="form-group" style="margin:0"><label>Mot de passe</label><input type="password" name="current_password" required autocomplete="current-password"></div>
                <button type="submit" class="btn btn-danger btn-sm">Désactiver</button>
            </form>
            <?php endif; ?>
        </div>
    <?php elseif ($totpSetup): ?>
        <p class="admin-page-sub">1. Ajoutez ce compte dans votre application d'authentification (saisie manuelle de la clé, ou lien <code>otpauth://</code>). 2. Saisissez le code à 6 chiffres qu'elle affiche.</p>
        <dl class="viz-facts" style="max-width:640px;margin-bottom:1rem">
            <dt>Clé secrète</dt><dd><code class="admin-secret"><?= $h(trim(chunk_split($totpSetup, 4, ' '))) ?></code></dd>
            <dt>Lien d'enrôlement</dt><dd><a href="<?= $h($totpUri) ?>">Ouvrir dans l'application</a></dd>
        </dl>
        <form method="POST" action="<?= BASE_URL ?>/admin/profile/2fa/enable" style="display:flex;gap:.5rem;align-items:flex-end;flex-wrap:wrap">
            <?= \App\Core\Csrf::field() ?>
            <div class="form-group" style="margin:0"><label for="tf-code">Code à 6 chiffres</label><input type="text" id="tf-code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" required></div>
            <button type="submit" class="btn btn-primary btn-sm">Activer</button>
        </form>
        <form method="POST" action="<?= BASE_URL ?>/admin/profile/2fa/cancel" style="margin-top:.5rem"><?= \App\Core\Csrf::field() ?><button type="submit" class="btn btn-secondary btn-sm">Annuler</button></form>
    <?php else: ?>
        <p class="admin-page-sub">Facultative : ajoute un code temporaire à votre mot de passe. Recommandée pour un compte qui peut modifier des réglages ou des données clients.</p>
        <form method="POST" action="<?= BASE_URL ?>/admin/profile/2fa/start"><?= \App\Core\Csrf::field() ?><button type="submit" class="btn btn-primary btn-sm">Activer la double authentification</button></form>
    <?php endif; ?>
</section>

<section class="card admin-section" id="sessions" style="margin-top:1rem">
    <h3>Sessions ouvertes</h3>
    <table class="admin-table">
        <thead><tr><th>Appareil</th><th>IP</th><th>Ouverte</th><th>Dernière activité</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($sessions as $s): $isCur = (int)$s['id'] === $currentSessionId; ?>
            <tr>
                <td><?= $h(mb_strimwidth($s['user_agent'] ?: 'inconnu', 0, 70, '…')) ?><?= $isCur ? ' <span class="admin-badge admin-badge-ok">Cette session</span>' : '' ?></td>
                <td><code><?= $h($s['ip']) ?></code></td>
                <td><?= \App\Core\DateHelper::fromUtc($s['created_at'], 'd/m/Y H:i') ?></td>
                <td><?= \App\Core\DateHelper::fromUtc($s['last_seen_at'], 'd/m/Y H:i') ?></td>
                <td><?php if (!$isCur): ?>
                    <form method="POST" action="<?= BASE_URL ?>/admin/profile/sessions/<?= (int)$s['id'] ?>/revoke"><?= \App\Core\Csrf::field() ?><button class="btn btn-secondary btn-sm">Déconnecter</button></form>
                <?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if (count($sessions) > 1): ?>
    <form method="POST" action="<?= BASE_URL ?>/admin/profile/sessions/revoke-others" style="margin-top:.75rem"><?= \App\Core\Csrf::field() ?><button class="btn btn-danger btn-sm">Déconnecter toutes les autres sessions</button></form>
    <?php endif; ?>
    <p class="viz-note">Une session inactive plus de <?= AdminAuth::IDLE_TIMEOUT_HOURS ?> h est fermée automatiquement.</p>
</section>
<?php require BASE_PATH . '/templates/admin/shell_end.php'; ?>
