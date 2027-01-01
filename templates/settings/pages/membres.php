    <!-- Members -->
    <div class="card settings-section">
        <h3>Membres de la famille</h3>
        <div class="members-list">
            <?php foreach ($members as $member): ?>
                <div class="member-item">
                    <?= \App\Core\Avatar::html($member['avatar'] ?? null, $member['color'], $member['name']) ?>
                    <div class="member-info">
                        <strong><?= htmlspecialchars($member['name']) ?></strong>
                        <small>
                            <?= htmlspecialchars($member['email']) ?> ·
                            <?php if (!empty($member['is_founder'])): ?>
                                👑 Admin fondateur
                            <?php elseif ($member['role'] === 'admin'): ?>
                                👑 Admin
                            <?php elseif ($member['role'] === 'coparent'): ?>
                                🔒 Co-parent (accès restreint)
                                <?php if (!empty($coparentChildren[$member['id']])): ?>
                                    — <?= htmlspecialchars(implode(', ', $coparentChildren[$member['id']])) ?>
                                <?php endif; ?>
                            <?php elseif ($member['role'] === 'ado'): ?>
                                🧒 Ado (accès restreint)
                            <?php else: ?>
                                Membre
                            <?php endif; ?>
                        </small>
                    </div>
                    <?php $founderProtected = !empty($member['is_founder']) && empty($user['is_founder']); ?>
                    <?php if ($member['id'] !== $user['id'] && $user['role'] === 'admin'): ?>
                        <div class="member-item-actions">
                        <?php if ($member['role'] === 'member'): ?>
                            <form method="POST" action="<?= BASE_URL ?>/settings/member/<?= $member['id'] ?>/promote" data-on-submit="return confirmSubmit(this,'Promouvoir <?= htmlspecialchars(addslashes($member['name'])) ?> administrateur ?')"><?= \App\Core\Csrf::field() ?>
                                <button type="submit" class="btn btn-secondary btn-sm">👑 Promouvoir admin</button>
                            </form>
                            <form method="POST" action="<?= BASE_URL ?>/settings/member/<?= $member['id'] ?>/set-ado" data-on-submit="return confirmSubmit(this,'Activer l\'accès « ado » pour <?= htmlspecialchars(addslashes($member['name'])) ?> ? Le budget, le coffre-fort et les dossiers de litige ne seront plus accessibles pour ce compte.')"><?= \App\Core\Csrf::field() ?>
                                <button type="submit" class="btn btn-secondary btn-sm">🧒 Passer en ado</button>
                            </form>
                        <?php elseif ($member['role'] === 'ado'): ?>
                            <form method="POST" action="<?= BASE_URL ?>/settings/member/<?= $member['id'] ?>/unset-ado" data-on-submit="return confirmSubmit(this,'Rétablir l\'accès complet pour <?= htmlspecialchars(addslashes($member['name'])) ?> ?')"><?= \App\Core\Csrf::field() ?>
                                <button type="submit" class="btn btn-secondary btn-sm">Rétablir l'accès complet</button>
                            </form>
                        <?php elseif ($member['role'] === 'admin' && !$founderProtected): ?>
                            <form method="POST" action="<?= BASE_URL ?>/settings/member/<?= $member['id'] ?>/demote" data-on-submit="return confirmSubmit(this,'Rétrograder <?= htmlspecialchars(addslashes($member['name'])) ?> au rôle de membre ?')"><?= \App\Core\Csrf::field() ?>
                                <button type="submit" class="btn btn-secondary btn-sm">Rétrograder</button>
                            </form>
                        <?php endif; ?>
                        <?php if (!$founderProtected): ?>
                            <?php $removeConfirm = $member['role'] === 'coparent'
                                ? "Retirer l'accès de {$member['name']} à la garde partagée ? Son compte sera supprimé : il ne pourra plus consulter le planning, le journal parental ni les documents liés à la garde partagée."
                                : "Retirer {$member['name']} de la famille ?"; ?>
                            <form method="POST" action="<?= BASE_URL ?>/settings/member/<?= $member['id'] ?>/remove" data-on-submit="return confirmSubmit(this,'<?= htmlspecialchars(addslashes($removeConfirm), ENT_QUOTES) ?>')"><?= \App\Core\Csrf::field() ?>
                                <button type="submit" class="btn btn-danger btn-sm"><?= $member['role'] === 'coparent' ? '🔒 Retirer l\'accès' : 'Retirer' ?></button>
                            </form>
                        <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Family admin: send notification -->
    <?php if ($user['role'] === 'admin'): ?>
    <div class="card settings-section">
        <h3>📣 Envoyer une notification</h3>
        <p class="set-intro">
            Envoyez une notification (push + dans l'application) aux membres de votre famille.
        </p>
        <form id="family-notify-form" data-on-submit="sendFamilyNotification(event)">
            <div class="form-group">
                <label>Titre</label>
                <input type="text" id="notify-title" maxlength="150" required>
            </div>
            <div class="form-group">
                <label>Message</label>
                <textarea id="notify-message" rows="3" maxlength="2000" required></textarea>
            </div>
            <?php if (!empty($coparentsForNotify)): ?>
            <label style="display:flex;align-items:flex-start;gap:.55rem;margin-bottom:1rem;cursor:pointer;font-size:.85rem">
                <input type="checkbox" id="notify-include-coparent" style="width:16px;height:16px;margin-top:.15rem;flex:none">
                <span>
                    Inclure le co-parent (<?= htmlspecialchars(implode(', ', array_column($coparentsForNotify, 'name'))) ?>) —
                    dans ce cas, cet envoi sera journalisé de façon <strong>immuable</strong> dans le journal d'activité de la garde partagée.
                </span>
            </label>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary">Envoyer</button>
        </form>
        <div id="family-notify-result" style="margin-top:.75rem"></div>
    </div>
    <?php endif; ?>

<?php if ($user['role'] === 'admin'): ?>
    <div class="card settings-section">
        <div style="margin-top:1.25rem;padding-top:1.25rem;border-top:1px solid var(--border)">
            <h4 style="margin-bottom:.75rem">✉️ Inviter par email</h4>
            <div class="form-row" style="align-items:flex-end">
                <div class="form-group flex-2" style="margin-bottom:0">
                    <label>Adresse email de la personne à inviter</label>
                    <input type="email" id="invite-email" placeholder="prenom@exemple.fr">
                </div>
                <button class="btn btn-primary set-nowrap" data-on-click="sendInvitation()">
                    Envoyer l'invitation
                </button>
            </div>
            <small style="color:var(--text-muted);display:block;margin-top:.4rem">
                Un lien valide 7 jours sera envoyé par email. Requiert la configuration SMTP.
            </small>
        </div>
    </div>
<?php endif; ?>
