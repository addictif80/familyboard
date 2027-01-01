<!-- Mot de passe -->
<div class="card settings-section" id="password">
    <h3>🔑 Mot de passe</h3>
    <form method="POST" action="<?= BASE_URL ?>/settings/password"><?= \App\Core\Csrf::field() ?>
        <div class="form-group">
            <label for="pw-current">Mot de passe actuel</label>
            <input type="password" id="pw-current" name="current_password" required autocomplete="current-password">
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="pw-new">Nouveau mot de passe</label>
                <input type="password" id="pw-new" name="new_password" required minlength="<?= (int)$passwordMinLength ?>" autocomplete="new-password">
            </div>
            <div class="form-group">
                <label for="pw-confirm">Confirmer</label>
                <input type="password" id="pw-confirm" name="confirm_password" required minlength="<?= (int)$passwordMinLength ?>" autocomplete="new-password">
            </div>
        </div>
        <small class="set-note"><?= (int)$passwordMinLength ?> caractères minimum. Vos autres appareils seront déconnectés après le changement.</small>
        <div class="set-actions"><button type="submit" class="btn btn-primary">Changer le mot de passe</button></div>
    </form>
</div>

    <!-- Authentification à deux facteurs -->
    <div class="card settings-section">
        <h3>🔐 Double authentification</h3>
        <p class="set-intro">
            Ajoutez une deuxième étape à la connexion : un code généré par une application
            d'authentification (recommandé), ou par défaut un code envoyé par email si vous n'en
            utilisez pas.
        </p>

        <div id="tfa-status-none" style="display:<?= $twoFactorMethod === null ? 'block' : 'none' ?>">
            <div style="display:flex;gap:.5rem;flex-wrap:wrap">
                <button type="button" class="btn btn-primary" data-on-click="startTfaTotpSetup()">📱 Utiliser une application</button>
                <button type="button" class="btn btn-secondary" data-on-click="enableTfaEmail()">✉️ Utiliser mon email</button>
            </div>
        </div>

        <div id="tfa-status-totp" style="display:<?= $twoFactorMethod === 'totp' ? 'block' : 'none' ?>">
            <p class="alert alert-success" style="margin-bottom:.75rem">Activée via une application d'authentification.</p>
            <button type="button" class="btn btn-danger btn-sm" data-on-click="openTfaDisableModal()">Désactiver la double authentification</button>
        </div>

        <div id="tfa-status-email" style="display:<?= $twoFactorMethod === 'email' ? 'block' : 'none' ?>">
            <p class="alert alert-success" style="margin-bottom:.75rem">Activée par code envoyé à votre email.</p>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap">
                <button type="button" class="btn btn-secondary btn-sm" data-on-click="startTfaTotpSetup()">📱 Passer à une application</button>
                <button type="button" class="btn btn-danger btn-sm" data-on-click="openTfaDisableModal()">Désactiver</button>
            </div>
        </div>

        <!-- Enrôlement TOTP : clé affichée pour saisie manuelle dans l'application -->
        <div id="tfa-totp-setup" style="display:none;margin-top:1rem;padding-top:1rem;border-top:1px solid var(--border)">
            <p style="font-size:.85rem">
                Scannez ce QR code avec votre application d'authentification (Google Authenticator, Authy,
                Ente Auth...), ou ajoutez le compte manuellement avec la clé affichée en dessous.
            </p>
            <div id="tfa-totp-qrcode" style="display:flex;justify-content:center;margin:.75rem 0"></div>
            <p style="font-family:monospace;font-size:1.05rem;letter-spacing:2px;background:var(--card-bg-alt);padding:.6rem;border-radius:8px;word-break:break-all;text-align:center" id="tfa-totp-secret"></p>
            <div class="form-group">
                <label>Code affiché par l'application</label>
                <input type="text" id="tfa-totp-code" inputmode="numeric" maxlength="6" placeholder="123456" style="letter-spacing:3px">
            </div>
            <div style="display:flex;gap:.5rem">
                <button type="button" class="btn btn-primary" data-on-click="confirmTfaTotpSetup()">Confirmer et activer</button>
                <button type="button" class="btn btn-secondary" data-on-click="cancelTfaTotpSetup()">Annuler</button>
            </div>
        </div>

        <p id="tfa-message" style="font-size:.8rem;margin-top:.5rem"></p>
    </div>

<!-- Appareils connectés -->
<div class="card settings-section" id="devices">
    <h3>💻 Appareils connectés</h3>
    <p class="set-intro">
        Les navigateurs et applications actuellement connectés à votre compte. Le lieu est approximatif : il est déduit de
        l'adresse IP et correspond souvent à votre fournisseur d'accès plutôt qu'à votre position exacte.
        Si vous ne reconnaissez pas un appareil, déconnectez-le puis changez votre mot de passe.
    </p>
    <ul class="device-list">
        <?php foreach ($devices as $d):
            $label = (string)$d['device_label'];
            $icon = preg_match('/iPhone|Android|iPad/', $label) ? '📱' : '💻';
        ?>
        <li class="device-item">
            <span class="device-icon" aria-hidden="true"><?= $icon ?></span>
            <div class="device-main">
                <strong><?= htmlspecialchars($label) ?> <?php if (!empty($d['is_current'])): ?><span class="badge-here">Cet appareil</span><?php endif; ?></strong>
                <div class="device-meta">
                    <?= htmlspecialchars($d['location_label'] ?: 'Lieu inconnu') ?> · IP <?= htmlspecialchars((string)($d['last_ip'] ?: $d['ip'])) ?><br>
                    Dernière activité : <?= \App\Core\DateHelper::fromUtc($d['last_seen_at'], 'd/m/Y H:i') ?> · connecté depuis le <?= \App\Core\DateHelper::fromUtc($d['created_at'], 'd/m/Y') ?>
                </div>
            </div>
            <?php if (empty($d['is_current'])): ?>
            <form method="POST" action="<?= BASE_URL ?>/settings/devices/<?= htmlspecialchars($d['device_id']) ?>/revoke"><?= \App\Core\Csrf::field() ?>
                <button type="submit" class="btn btn-secondary btn-sm">Déconnecter</button>
            </form>
            <?php endif; ?>
        </li>
        <?php endforeach; ?>
        <?php if (!$devices): ?><li class="device-item"><span class="device-meta">Aucun appareil enregistré pour le moment.</span></li><?php endif; ?>
    </ul>
    <div class="set-actions">
        <?php if (count($devices) > 1): ?>
        <form method="POST" action="<?= BASE_URL ?>/settings/devices/revoke-others"><?= \App\Core\Csrf::field() ?>
            <button type="submit" class="btn btn-secondary btn-sm" data-on-click="" data-confirm="Déconnecter tous les autres appareils ?">Déconnecter tous les autres appareils</button>
        </form>
        <?php endif; ?>
        <button type="button" class="btn btn-secondary btn-sm" data-on-click="confirmLogoutAllDevices()">🔌 Tout déconnecter, y compris celui-ci</button>
    </div>
    <form method="POST" action="<?= BASE_URL ?>/settings/security/alerts" class="set-divider"><?= \App\Core\Csrf::field() ?>
        <label class="consent-row" style="border:0;padding:0">
            <input type="checkbox" name="new_device_alert" value="1" <?= $newDeviceAlert ? 'checked' : '' ?>>
            <span>M'envoyer un e-mail quand mon compte est utilisé depuis un nouvel appareil
                <small>Facultatif. Recommandé si vous partagez un ordinateur ou voulez être prévenu d'un accès inattendu.</small></span>
        </label>
        <div class="set-actions"><button type="submit" class="btn btn-secondary btn-sm">Enregistrer</button></div>
    </form>
</div>

<!-- Activité récente -->
<div class="card settings-section" id="activity">
    <h3>🕘 Activité récente</h3>
    <p class="set-intro">Les 25 derniers événements de sécurité de votre compte (conservés 12 mois).</p>
    <?php if ($securityEvents): ?>
    <div style="overflow-x:auto">
    <table class="event-table">
        <thead><tr><th>Date</th><th>Événement</th><th>Appareil</th><th>Lieu</th></tr></thead>
        <tbody>
        <?php foreach ($securityEvents as $e): ?>
            <tr>
                <td class="set-nowrap"><?= \App\Core\DateHelper::fromUtc($e['created_at'], 'd/m/Y H:i') ?></td>
                <td class="<?= $e['type'] === 'login_failed' ? 'event-bad' : '' ?>"><?= htmlspecialchars(\App\Core\UserSecurityLog::TYPES[$e['type']] ?? $e['type']) ?><?= $e['details'] !== '' ? '<br><small>' . htmlspecialchars($e['details']) . '</small>' : '' ?></td>
                <td><?= htmlspecialchars($e['device_label']) ?></td>
                <td><?= htmlspecialchars($e['location_label']) ?><br><small><?= htmlspecialchars((string)$e['ip']) ?></small></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php else: ?><p class="set-note">Aucune activité enregistrée pour le moment.</p><?php endif; ?>
</div>

<?php if (!empty($vaultwardenEnabled)): ?>
    <div class="card settings-section">
        <h3>🔐 Coffre-fort de mots de passe</h3>
        <p class="set-intro">
            Un coffre-fort chiffré pour vos mots de passe, hébergé séparément de FamilyBoard.
        </p>
        <a href="<?= BASE_URL ?>/vault-passwords" class="btn btn-primary">🔐 Accéder à mon coffre-fort</a>
    </div>
    <?php endif; ?>

<!-- Disable 2FA modal -->
<div class="modal-overlay" id="tfa-disable-modal" style="display:none">
    <div class="modal">
        <div class="modal-header">
            <h3>Désactiver la double authentification</h3>
            <button data-on-click="closeModal('tfa-disable-modal')">✕</button>
        </div>
        <div class="modal-body">
            <p>Confirmez votre mot de passe pour désactiver la double authentification.</p>
            <div class="form-group">
                <label>Mot de passe</label>
                <input type="password" id="tfa-disable-password" autocomplete="current-password">
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" data-on-click="closeModal('tfa-disable-modal')">Annuler</button>
            <button class="btn btn-danger" data-on-click="confirmTfaDisable()">Désactiver</button>
        </div>
    </div>
</div>
