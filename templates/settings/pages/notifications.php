<!-- Préférences -->
<div class="card settings-section" id="preferences">
    <h3>🔔 Ce que vous souhaitez recevoir</h3>
    <p class="set-intro">
        Choisissez, pour chaque type de message, s'il vous parvient par notification push (sur vos appareils) et/ou par e-mail.
        Les messages de sécurité, de facturation et d'administration de votre famille ne peuvent pas être désactivés.
    </p>
    <form method="POST" action="<?= BASE_URL ?>/settings/notifications"><?= \App\Core\Csrf::field() ?>
        <?php foreach ($notifGroups as $groupName => $cats): ?>
        <div class="pref-group">
            <h4><?= htmlspecialchars($groupName) ?></h4>
            <div class="pref-row pref-head"><span></span><span>Push</span><span>E-mail</span></div>
            <?php foreach ($cats as $key => $c): ?>
            <div class="pref-row">
                <div class="pref-label">
                    <strong><?= htmlspecialchars($c['label']) ?></strong>
                    <small><?= htmlspecialchars($c['desc']) ?></small>
                    <?php if ($c['urgent'] && $key !== 'security_new_device'): ?><span class="pref-urgent">Envoyé même pendant les heures calmes</span><?php endif; ?>
                </div>
                <?php foreach (['push', 'email'] as $ch): ?>
                <div class="pref-cell">
                    <?php if ($key === 'security_new_device'): ?>
                        <?= $ch === 'email' ? '<a href="' . BASE_URL . '/settings/securite#devices">Gérer</a>' : '<span class="pref-na">—</span>' ?>
                    <?php elseif (in_array($ch, $c['channels'], true)): ?>
                        <input type="checkbox" name="prefs[<?= htmlspecialchars($key) ?>][<?= $ch ?>]" value="1" aria-label="<?= htmlspecialchars($c['label']) ?> par <?= $ch === 'push' ? 'notification push' : 'e-mail' ?>" <?= !empty($notifPrefs[$key][$ch]) ? 'checked' : '' ?>>
                    <?php else: ?><span class="pref-na" title="Ce canal n'est pas utilisé pour ce message">—</span><?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endforeach; ?>

        <div class="pref-group">
            <h4>Heures calmes</h4>
            <p class="set-intro">Pas de notification push entre ces deux heures (heure de votre famille), sauf les urgences : médicaments, minuteurs, alertes officielles. Laissez vide pour ne rien bloquer.</p>
            <div class="quiet-fields">
                <div class="form-group" style="margin:0"><label for="quiet-start">De</label><input type="time" id="quiet-start" name="quiet_start" value="<?= htmlspecialchars($quietStart) ?>"></div>
                <div class="form-group" style="margin:0"><label for="quiet-end">À</label><input type="time" id="quiet-end" name="quiet_end" value="<?= htmlspecialchars($quietEnd) ?>"></div>
            </div>
        </div>
        <div class="set-actions"><button type="submit" class="btn btn-primary">Enregistrer mes préférences</button></div>
    </form>
</div>

    <!-- Push notifications -->
    <!-- Canal ntfy / Gotify -->
    <div class="card settings-section" id="push-channel-section">
        <h3>📲 ntfy ou Gotify</h3>
        <p class="set-muted">
            Recevez aussi vos notifications dans l'application <strong>ntfy</strong> ou <strong>Gotify</strong> (serveur auto-hébergé ou ntfy.sh) : pratique sur iPhone sans
            application installée, ou si vous préférez un outil à vous. Seuls l'agenda, les tâches, les documents, les garanties, le budget, les projets, les alertes
            officielles et les minuteurs sont envoyés ; <strong>jamais</strong> les messages privés, le mur, le journal parental, la garde, la position ni les médicaments.
            Vos réglages « Push » ci-dessus (types désactivés, heures calmes) s'appliquent. Le texte des notifications est envoyé tel quel au serveur choisi :
            sur le service public ntfy.sh, un sujet est lisible par quiconque le connaît — utilisez un sujet long et imprévisible, ou un serveur à vous avec un jeton.
        </p>
        <?php if ($pushChannel): ?>
            <p>
                <span class="badge <?= (int)$pushChannel['is_active'] ? 'badge-ok' : 'badge-warn' ?>"><?= (int)$pushChannel['is_active'] ? 'Actif' : 'En pause' ?></span>
                <strong><?= $pushChannel['kind'] === 'gotify' ? 'Gotify' : 'ntfy' ?></strong> — <span class="set-muted" style="word-break:break-all"><?= htmlspecialchars($pushChannel['server_url']) ?><?= $pushChannel['topic'] ? '/' . htmlspecialchars($pushChannel['topic']) : '' ?></span>
                <?php if (!empty($pushChannel['disabled_reason'])): ?><br><small class="amount-expense"><?= htmlspecialchars($pushChannel['disabled_reason']) ?> — enregistrez à nouveau pour réactiver.</small><?php endif; ?>
            </p>
        <?php endif; ?>
        <form method="POST" action="<?= BASE_URL ?>/settings/notifications/channel"><?= \App\Core\Csrf::field() ?>
            <div class="form-group"><label>Service</label>
                <select name="kind"><option value="ntfy" <?= ($pushChannel['kind'] ?? 'ntfy') === 'ntfy' ? 'selected' : '' ?>>ntfy</option><option value="gotify" <?= ($pushChannel['kind'] ?? '') === 'gotify' ? 'selected' : '' ?>>Gotify</option></select></div>
            <div class="form-group"><label>Adresse du serveur (https)</label><input type="text" name="server_url" maxlength="300" required placeholder="https://ntfy.sh" value="<?= htmlspecialchars($pushChannel['server_url'] ?? '') ?>"></div>
            <div class="form-group"><label>Sujet (ntfy uniquement)</label><input type="text" name="topic" maxlength="64" placeholder="ex. familyboard-x7k2q9m4" value="<?= htmlspecialchars($pushChannel['topic'] ?? '') ?>"></div>
            <div class="form-group"><label>Jeton <?= $pushChannel && $pushChannel['has_token'] ? '(laissez vide pour conserver le jeton actuel)' : '(Gotify : obligatoire ; ntfy : facultatif)' ?></label><input type="password" name="token" maxlength="200" autocomplete="off"></div>
            <button class="btn btn-primary">Enregistrer</button>
        </form>
        <?php if ($pushChannel): ?>
        <div class="u-row-sm" style="margin-top:.75rem;gap:.4rem;flex-wrap:wrap">
            <form method="POST" action="<?= BASE_URL ?>/settings/notifications/channel/test"><?= \App\Core\Csrf::field() ?><button class="btn btn-secondary btn-sm">Envoyer un test</button></form>
            <form method="POST" action="<?= BASE_URL ?>/settings/notifications/channel/delete" data-on-submit="" data-confirm="Supprimer ce canal ?"><?= \App\Core\Csrf::field() ?><button class="btn btn-danger btn-sm">Supprimer</button></form>
        </div>
        <?php if ($pushChannelRecent): ?>
        <div class="table-scroll"><table class="admin-table" style="margin-top:.75rem"><thead><tr><th>Date (UTC)</th><th>Message</th><th>État</th></tr></thead><tbody>
            <?php foreach ($pushChannelRecent as $m): ?>
                <tr><td><?= htmlspecialchars(substr((string)$m['created_at'], 0, 16)) ?></td><td><?= htmlspecialchars(mb_substr($m['title'], 0, 50)) ?></td>
                    <td><?= ['pending' => 'En attente', 'sent' => 'Envoyé', 'failed' => 'Échec'][$m['status']] ?? $m['status'] ?><?= $m['error'] ? ' — <small>' . htmlspecialchars($m['error']) . '</small>' : '' ?></td></tr>
            <?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
        <?php endif; ?>
    </div>

    <div class="card settings-section" id="push-notifications-section">
        <h3>🔔 Notifications push</h3>
        <p class="set-intro">
            Recevez une notification directement sur cet appareil (ordinateur ou mobile) dès qu'un événement
            vous concerne, même quand l'application est fermée.
        </p>
        <button type="button" class="btn btn-primary" id="push-toggle-btn" data-on-click="togglePushNotifications()">
            Activer les notifications push
        </button>
        <p id="push-status" class="push-status" style="font-size:.8rem;margin-top:.5rem"></p>

    <?php if ($pushDevices): ?>
    <div class="set-divider">
        <strong>Appareils qui reçoivent les notifications push</strong>
        <ul class="device-list">
            <?php foreach ($pushDevices as $pd): ?>
            <li class="device-item" data-push-endpoint="<?= htmlspecialchars($pd['endpoint']) ?>">
                <span class="device-icon" aria-hidden="true">🔔</span>
                <div class="device-main">
                    <strong><?= htmlspecialchars(\App\Core\UserAgent::describe((string)$pd['user_agent'])) ?> <span class="badge-here" data-current-tag hidden>Cet appareil</span></strong>
                    <div class="device-meta">Activé le <?= \App\Core\DateHelper::fromUtc($pd['created_at'], 'd/m/Y') ?></div>
                </div>
                <form method="POST" action="<?= BASE_URL ?>/settings/push-devices/<?= (int)$pd['id'] ?>/delete"><?= \App\Core\Csrf::field() ?>
                    <button type="submit" class="btn btn-secondary btn-sm">Retirer</button>
                </form>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
    </div>

<?php if (!empty($emailLogs)): ?>
    <!-- Email logs -->
    <div class="card settings-section">
        <h3>📨 <?= ($emailLogsScope ?? 'family') === 'family' ? 'E-mails envoyés à la famille' : 'Mes e-mails récents' ?></h3>
        <div class="email-log-table">
            <table style="width:100%;font-size:.82rem;border-collapse:collapse">
                <thead>
                    <tr style="text-align:left;border-bottom:2px solid var(--border)">
                        <th style="padding:.4rem .6rem">Date</th>
                        <th style="padding:.4rem .6rem">À</th>
                        <th style="padding:.4rem .6rem">Sujet</th>
                        <th style="padding:.4rem .6rem">Type</th>
                        <th style="padding:.4rem .6rem">Statut</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($emailLogs as $log): ?>
                    <tr style="border-bottom:1px solid var(--border)">
                        <td style="padding:.4rem .6rem;color:var(--text-muted)"><?= \App\Core\DateHelper::fromUtc($log['created_at'], 'd/m H:i') ?></td>
                        <td style="padding:.4rem .6rem"><?= htmlspecialchars($log['to_email']) ?></td>
                        <td style="padding:.4rem .6rem"><?= htmlspecialchars(mb_substr($log['subject'], 0, 50)) ?><?= strlen($log['subject']) > 50 ? '…' : '' ?></td>
                        <td style="padding:.4rem .6rem"><span class="badge"><?= htmlspecialchars($log['type']) ?></span></td>
                        <td style="padding:.4rem .6rem">
                            <span style="color:<?= $log['status'] === 'sent' ? 'var(--success)' : 'var(--danger)' ?>">
                                <?= $log['status'] === 'sent' ? '✓ Envoyé' : '✗ Échec' ?>
                            </span>
                            <?php if ($log['status'] === 'failed' && $log['error_message']): ?>
                                <br><small style="color:var(--danger);font-size:.7rem" title="<?= htmlspecialchars($log['error_message']) ?>">
                                    <?= htmlspecialchars(mb_substr($log['error_message'], 0, 60)) ?><?= mb_strlen($log['error_message']) > 60 ? '…' : '' ?>
                                </small>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php endif; ?>
