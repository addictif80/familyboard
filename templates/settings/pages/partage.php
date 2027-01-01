    <?php if ($user['role'] === 'admin'): ?>
    <div class="card settings-section" id="friends-card">
        <div id="friends" style="margin-top:1.25rem;padding-top:1.25rem;border-top:1px solid var(--border)">
            <h4 style="margin-bottom:.5rem">🤝 Familles amies</h4>
            <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:.75rem">
                Devenez amie avec une autre famille grâce à son code famille : une fois la demande acceptée,
                vous pourrez l'inviter directement à participer à vos événements de calendrier.
            </p>
            <div class="form-row" style="align-items:flex-end;margin-bottom:1rem">
                <div class="form-group flex-2" style="margin-bottom:0">
                    <label>Code famille à ajouter</label>
                    <input type="text" id="friend-code-input" placeholder="Ex. A1B2C3D4" style="text-transform:uppercase">
                </div>
                <button class="btn btn-primary set-nowrap" data-on-click="sendFriendRequest()">Envoyer la demande</button>
            </div>
            <div id="friend-requests-incoming">
                <?php foreach ($friendFamiliesIncoming as $fr): ?>
                <div class="card" style="padding:.75rem 1rem;margin-bottom:.5rem;display:flex;align-items:center;gap:.75rem;flex-wrap:wrap">
                    <span style="flex:1">Demande reçue de <strong><?= htmlspecialchars($fr['requester_family_name']) ?></strong></span>
                    <button class="btn btn-primary btn-sm" data-on-click="respondFriendRequest(<?= (int)$fr['id'] ?>, 'accept')">Accepter</button>
                    <button class="btn btn-secondary btn-sm" data-on-click="respondFriendRequest(<?= (int)$fr['id'] ?>, 'decline')">Refuser</button>
                </div>
                <?php endforeach; ?>
            </div>
            <div id="friend-requests-outgoing">
                <?php foreach ($friendFamiliesOutgoing as $fr): ?>
                <div class="card" style="padding:.75rem 1rem;margin-bottom:.5rem;color:var(--text-muted);font-size:.85rem">
                    Demande envoyée à <strong><?= htmlspecialchars($fr['target_family_name']) ?></strong> — en attente de réponse
                </div>
                <?php endforeach; ?>
            </div>
            <?php if (empty($friendFamiliesAccepted)): ?>
                <p class="empty-state" style="margin:0">Aucune famille amie pour l'instant.</p>
            <?php else: ?>
            <ul id="friend-families-list" style="list-style:none;padding:0;margin:0;display:flex;flex-direction:column;gap:.5rem">
                <?php foreach ($friendFamiliesAccepted as $ff): ?>
                <li class="card" style="padding:.6rem 1rem;display:flex;align-items:center;gap:.75rem">
                    <span style="flex:1"><?= htmlspecialchars($ff['family_name']) ?></span>
                    <button class="btn btn-secondary btn-sm" data-on-click="removeFriendFamily(<?= (int)$ff['id'] ?>, '<?= htmlspecialchars(addslashes($ff['family_name'])) ?>')">Retirer</button>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Sitter access -->
    <?php $_disabledModsForSitter = \App\Models\Family::getDisabledModules($family ?? []); ?>
    <?php if (!in_array('sitter', $_disabledModsForSitter)): ?>
    <div class="card settings-section">
        <h3>👶 Accès baby-sitter</h3>
        <p class="set-intro">
            Générez un lien temporaire donnant un accès limité en lecture seule (contacts des parents,
            numéros de secours, consignes, suivi bébé) — sans connexion, sans accès au reste des
            données familiales.
        </p>
        <div class="form-row">
            <div class="form-group flex-2">
                <label>Libellé</label>
                <input type="text" id="sitter-label" placeholder="Ex : Baby-sitter mardi soir">
            </div>
            <div class="form-group">
                <label>Valide pendant</label>
                <select id="sitter-hours">
                    <option value="6">6 heures</option>
                    <option value="12" selected>12 heures</option>
                    <option value="24">24 heures</option>
                    <option value="72">3 jours</option>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label>Consignes pour la baby-sitter (optionnel)</label>
            <textarea id="sitter-instructions" rows="3" placeholder="Ex : coucher à 20h, pas d'écran après le dîner…"></textarea>
        </div>
        <button type="button" class="btn btn-primary" data-on-click="createSitterLink()">+ Générer un lien</button>
        <div id="sitter-new-link" class="set-mt"></div>

        <div id="sitter-links-list" style="margin-top:1.25rem">
            <?php foreach ($sitterLinks as $link): ?>
                <?php /* expires_at is stored in UTC (matches SQL NOW()) — parse it as such, not as local time */ ?>
                <?php $active = !$link['revoked_at'] && strtotime($link['expires_at'] . ' UTC') > time(); ?>
                <div class="member-item" data-sitter-id="<?= $link['id'] ?>">
                    <div class="member-info">
                        <strong><?= htmlspecialchars($link['label']) ?></strong>
                        <small>
                            <?= $active ? '✅ Actif' : '⛔ ' . ($link['revoked_at'] ? 'Révoqué' : 'Expiré') ?>
                            · expire le <?= \App\Core\DateHelper::fromUtc($link['expires_at'], 'd/m/Y à H:i') ?>
                        </small>
                    </div>
                    <?php if ($active): ?>
                    <button class="btn btn-danger btn-sm" data-on-click="revokeSitterLink(<?= $link['id'] ?>)">Révoquer</button>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Kiosk access (écran mural) -->
    <?php $_disabledModsForKiosk = \App\Models\Family::getDisabledModules($family ?? []); ?>
    <?php if ($user['role'] === 'admin' && !in_array('kiosk', $_disabledModsForKiosk)): ?>
    <div class="card settings-section">
        <h3>🖥️ Écran mural (mode kiosque)</h3>
        <p class="set-intro">
            Générez un accès permanent pour une tablette dédiée (Android/iOS) affichée au mur : tâches et
            courses (avec ajout et coche), contacts, événements et repas, actualisés automatiquement.
            Quand un accès baby-sitter est actif, l'écran bascule sur un QR code au lieu d'afficher les
            données familiales.
        </p>
        <div class="form-row">
            <div class="form-group flex-2">
                <label>Libellé</label>
                <input type="text" id="kiosk-label" placeholder="Ex : Tablette cuisine">
            </div>
        </div>
        <button type="button" class="btn btn-primary" data-on-click="createKioskLink()">+ Générer un accès</button>
        <div id="kiosk-new-link" class="set-mt"></div>

        <div id="kiosk-links-list" style="margin-top:1.25rem">
            <?php if (empty($kioskLinks)): ?>
                <p class="set-muted-sm">Aucun accès kiosque créé.</p>
            <?php endif; ?>
            <?php foreach ($kioskLinks as $link): ?>
                <?php $active = !$link['revoked_at']; ?>
                <div class="member-item" data-kiosk-id="<?= $link['id'] ?>">
                    <div class="member-info">
                        <strong><?= htmlspecialchars($link['label']) ?></strong>
                        <small><?= $active ? '✅ Actif' : '⛔ Révoqué' ?> · créé le <?= \App\Core\DateHelper::fromUtc($link['created_at'], 'd/m/Y') ?></small>
                    </div>
                    <?php if ($active): ?>
                    <button class="btn btn-secondary btn-sm" data-on-click="showKioskLinkModal('<?= htmlspecialchars($link['token'], ENT_QUOTES) ?>', '<?= htmlspecialchars($link['short_code'], ENT_QUOTES) ?>', '<?= htmlspecialchars($link['label'], ENT_QUOTES) ?>')">🔗 Voir le lien</button>
                    <button class="btn btn-danger btn-sm" data-on-click="revokeKioskLink(<?= $link['id'] ?>)">Révoquer</button>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Kiosk link / QR modal -->
    <div class="modal-overlay" id="kiosk-link-modal" style="display:none">
        <div class="modal">
            <div class="modal-header">
                <h3 id="kiosk-link-modal-title">Écran mural</h3>
                <button data-on-click="closeModal('kiosk-link-modal')">✕</button>
            </div>
            <div class="modal-body" style="text-align:center">
                <div id="kiosk-qr-container" style="display:inline-block;margin-bottom:1rem"></div>
                <p style="word-break:break-all;font-size:.8rem" id="kiosk-qr-link"></p>
                <div style="display:flex;gap:.5rem;justify-content:center;margin-bottom:1.25rem">
                    <button type="button" class="btn btn-secondary btn-sm" id="kiosk-qr-copy-btn">📋 Copier le lien</button>
                    <a href="#" target="_blank" class="btn btn-secondary btn-sm" id="kiosk-qr-open-link">Ouvrir</a>
                </div>
                <hr style="margin:1rem 0;border-color:var(--border)">
                <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:.5rem">
                    Ou, sur une TV connectée : ouvrez <strong><?= htmlspecialchars(preg_replace('#^https?://#', '', \App\Core\Url::absolute('/tv'))) ?></strong>
                    et saisissez ce code :
                </p>
                <div id="kiosk-short-code" style="font-size:2rem;letter-spacing:.4rem;font-family:monospace;font-weight:700"></div>
            </div>
        </div>
    </div>

    <!-- Minuteurs de l'écran mural / kiosque -->
    <?php if ($user['role'] === 'admin'): ?>
    <div class="card settings-section">
        <h3>⏰ Minuteurs de l'écran mural</h3>
        <p class="set-intro">
            Créez des minuteurs prédéfinis (ex. « Machine à laver » — 40 min) que n'importe qui peut
            démarrer d'un bouton depuis l'écran mural ou le kiosque. Une alarme sonne à échéance,
            avec un bouton pour l'arrêter.
        </p>
        <form method="POST" action="<?= BASE_URL ?>/settings/timers" class="admin-inline-form"><?= \App\Core\Csrf::field() ?>
            <input type="text" name="label" placeholder="Ex : Machine à laver" required style="width:220px">
            <input type="number" name="duration_minutes" placeholder="Minutes" min="1" max="1440" required style="width:100px">
            <label style="display:flex;align-items:center;gap:.35rem;font-size:.85rem">
                <input type="checkbox" name="show_on_wall" value="1" checked> Afficher sur l'écran mural
            </label>
            <button type="submit" class="btn btn-primary btn-sm">Ajouter</button>
        </form>

        <div style="margin-top:1.25rem">
            <?php if (empty($familyTimers)): ?>
                <p class="set-muted-sm">Aucun minuteur créé.</p>
            <?php endif; ?>
            <?php foreach ($familyTimers as $t): ?>
            <div class="member-item">
                <div class="member-info">
                    <strong><?= htmlspecialchars($t['label']) ?></strong>
                    <small><?= (int)$t['duration_minutes'] ?> min · <?= $t['show_on_wall'] ? '✅ Affiché sur l\'écran mural' : '➖ Non affiché' ?></small>
                </div>
                <form method="POST" action="<?= BASE_URL ?>/settings/timers/<?= (int)$t['id'] ?>/delete"><?= \App\Core\Csrf::field() ?>
                    <button type="submit" class="btn btn-danger btn-sm">Supprimer</button>
                </form>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($user['role'] === 'admin'): ?>
<!-- Mode sombre programmé (écran mural / kiosque) -->
    <div class="card settings-section">
        <h3>🌙 Mode sombre — écran mural / kiosque</h3>
        <p class="set-intro">
            Bascule automatiquement l'écran mural et le kiosque en sombre, pour ne pas éblouir la
            pièce la nuit. Sans effet sur l'application normale (chacun garde son propre réglage
            clair/sombre).
        </p>
        <?php $darkType = $family['dark_mode_type'] ?? 'off'; ?>
        <form method="POST" action="<?= BASE_URL ?>/settings/family">
            <?= \App\Core\Csrf::field() ?>
            <input type="hidden" name="family_name" value="<?= htmlspecialchars($family['name']) ?>">
            <input type="hidden" name="timezone" value="<?= htmlspecialchars($family['timezone'] ?? 'Europe/Paris') ?>">
            <input type="hidden" name="weather_city" value="<?= htmlspecialchars($family['weather_city'] ?? '') ?>">
            <input type="hidden" name="school_zone" value="<?= htmlspecialchars($family['school_zone'] ?? '') ?>">
            <input type="hidden" name="caldav_sync_interval" value="<?= (int)($family['caldav_sync_interval'] ?? 0) ?>">
            <input type="hidden" name="sender_address" value="<?= htmlspecialchars($family['sender_address'] ?? '') ?>">
            <input type="hidden" name="sender_postal_city" value="<?= htmlspecialchars($family['sender_postal_city'] ?? '') ?>">
            <div class="form-group">
                <label><input type="radio" name="dark_mode_type" value="off" <?= $darkType === 'off' ? 'checked' : '' ?> data-on-change="toggleDarkModeFields()"> Désactivé</label><br>
                <label><input type="radio" name="dark_mode_type" value="fixed" <?= $darkType === 'fixed' ? 'checked' : '' ?> data-on-change="toggleDarkModeFields()"> Horaires fixes</label><br>
                <label>
                    <input type="radio" name="dark_mode_type" value="sunset" <?= $darkType === 'sunset' ? 'checked' : '' ?> data-on-change="toggleDarkModeFields()" <?= empty($family['home_lat']) ? 'disabled' : '' ?>>
                    Du coucher au lever du soleil
                    <?php if (empty($family['home_lat'])): ?><small class="set-muted">(configurez d'abord le Domicile ci-dessus)</small><?php endif; ?>
                </label>
            </div>
            <div class="form-row" id="dark-mode-fixed-fields" style="<?= $darkType === 'fixed' ? '' : 'display:none' ?>">
                <div class="form-group">
                    <label>Début</label>
                    <input type="time" name="dark_mode_start" value="<?= htmlspecialchars($family['dark_mode_start'] ?? '20:00') ?>">
                </div>
                <div class="form-group">
                    <label>Fin</label>
                    <input type="time" name="dark_mode_end" value="<?= htmlspecialchars($family['dark_mode_end'] ?? '07:00') ?>">
                </div>
            </div>
            <button type="submit" class="btn btn-primary btn-sm" style="margin-top:.5rem">Enregistrer</button>
        </form>
    </div>
    <script nonce="<?= \App\Core\Csp::nonce() ?>">
    function toggleDarkModeFields() {
        const isFixed = document.querySelector('input[name="dark_mode_type"]:checked')?.value === 'fixed';
        document.getElementById('dark-mode-fixed-fields').style.display = isFixed ? '' : 'none';
    }
    </script>
<?php endif; ?>
