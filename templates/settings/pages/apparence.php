<!-- Thème -->
<div class="card settings-section" id="theme">
    <h3>🎨 Thème</h3>
    <p class="set-intro">Clair, sombre, ou celui de votre appareil. Le choix est enregistré sur votre compte : vous le retrouvez sur tous vos appareils.</p>
    <div class="theme-choices" role="group" aria-label="Thème">
        <?php foreach (['auto' => ['🖥️', 'Automatique'], 'light' => ['☀️', 'Clair'], 'dark' => ['🌙', 'Sombre']] as $tk => [$ti, $tl]): ?>
        <button type="button" class="theme-choice<?= $userTheme === $tk ? ' active' : '' ?>" aria-pressed="<?= $userTheme === $tk ? 'true' : 'false' ?>"
                onclick="this.parentNode.querySelectorAll('.theme-choice').forEach(b => { b.classList.remove('active'); b.setAttribute('aria-pressed', 'false'); }); this.classList.add('active'); this.setAttribute('aria-pressed', 'true'); setAccountTheme('<?= $tk ?>')">
            <span aria-hidden="true"><?= $ti ?></span><?= $tl ?>
        </button>
        <?php endforeach; ?>
    </div>
</div>

<?php if (!$isCoparentSettings): ?>
    <!-- Installer l'application (PWA) -->
    <div class="card settings-section" id="pwa-install-section">
        <h3>📲 Installer l'application</h3>
        <p class="set-intro">
            FamilyBoard s'installe directement depuis votre navigateur, comme une vraie application
            (icône sur l'écran d'accueil, plein écran, notifications) — sans passer par un store.
        </p>
        <p id="pwa-install-status" class="alert alert-success" style="display:none">✅ Application installée sur cet appareil.</p>
        <button type="button" class="btn btn-primary" id="pwa-install-btn-settings" onclick="installPWA()" style="display:none">📲 Installer l'application</button>

        <div class="set-mt">
            <details>
                <summary style="cursor:pointer;font-weight:600;font-size:.9rem"> Instructions pour iPhone / iPad (Safari)</summary>
                <ol style="font-size:.85rem;color:var(--text-muted);margin:.6rem 0 0 1.1rem;padding:0">
                    <li>Ouvrez FamilyBoard dans <strong>Safari</strong> (obligatoire, pas Chrome sur iOS).</li>
                    <li>Appuyez sur le bouton <strong>Partager</strong> (carré avec une flèche vers le haut).</li>
                    <li>Choisissez <strong>« Sur l'écran d'accueil »</strong>, puis « Ajouter ».</li>
                    <li>Ouvrez FamilyBoard depuis cette nouvelle icône (pas depuis Safari) et activez les notifications ci-dessous.</li>
                </ol>
            </details>
            <details style="margin-top:.5rem">
                <summary style="cursor:pointer;font-weight:600;font-size:.9rem"> Instructions pour Android (Chrome)</summary>
                <ol style="font-size:.85rem;color:var(--text-muted);margin:.6rem 0 0 1.1rem;padding:0">
                    <li>Ouvrez FamilyBoard dans <strong>Chrome</strong>.</li>
                    <li>Appuyez sur le bouton <strong>« Installer l'application »</strong> ci-dessus, ou sur le menu ⋮ puis <strong>« Installer l'application »</strong>.</li>
                    <li>Ouvrez FamilyBoard depuis l'icône ajoutée et activez les notifications ci-dessous.</li>
                </ol>
            </details>
        </div>
    </div>

    <!-- Favoris du menu (et barre du bas sur mobile) -->
    <div class="card settings-section" id="favorites">
        <h3>⭐ Favoris du menu</h3>
        <p class="set-intro">
            Ajoutez un module à vos favoris avec l'étoile ☆ qui apparaît à droite de son nom dans le menu.
            Ils s'affichent en haut du menu, et les <strong>3 premiers</strong> forment la barre du bas sur mobile
            et dans l'application installée. Réordonnez-les ici : le premier de la liste est le plus à gauche.
        </p>
        <?php if ($navFavorites): ?>
        <ul class="device-list" data-fav-list>
            <?php foreach ($navFavorites as $i => $fav): ?>
            <li class="device-item" data-slug="<?= htmlspecialchars($fav['slug']) ?>">
                <span class="device-icon" aria-hidden="true"><?= $fav['icon'] ?></span>
                <div class="device-main">
                    <strong><?= htmlspecialchars($fav['label']) ?></strong>
                    <?php if ($i < 3): ?><div class="device-meta">Dans la barre du bas</div><?php endif; ?>
                </div>
                <button type="button" class="btn btn-secondary btn-sm" onclick="moveFavorite('<?= htmlspecialchars($fav['slug']) ?>', -1)" aria-label="Monter <?= htmlspecialchars($fav['label']) ?>" <?= $i === 0 ? 'disabled' : '' ?>>↑</button>
                <button type="button" class="btn btn-secondary btn-sm" onclick="moveFavorite('<?= htmlspecialchars($fav['slug']) ?>', 1)" aria-label="Descendre <?= htmlspecialchars($fav['label']) ?>" <?= $i === count($navFavorites) - 1 ? 'disabled' : '' ?>>↓</button>
                <button type="button" class="btn btn-secondary btn-sm" onclick="removeFavorite('<?= htmlspecialchars($fav['slug']) ?>')" aria-label="Retirer <?= htmlspecialchars($fav['label']) ?> des favoris">✕</button>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php else: ?>
        <p class="set-note">Aucun favori pour le moment : la barre du bas affiche une sélection par défaut (calendrier, tâches, mur…) tant que vous n'en choisissez pas.</p>
        <?php endif; ?>
    </div>

    <?php if (!$isCoparentSettings): ?>
    <!-- Raccourcis clavier -->
    <div class="card settings-section" id="shortcuts">
        <h3>⌨️ Raccourcis clavier</h3>
        <p class="set-intro">
            Sur ordinateur : <kbd>Ctrl</kbd> <kbd>K</kbd> ou <kbd>/</kbd> pour rechercher, <kbd>n</kbd> pour créer, <kbd>g</kbd> puis une lettre
            pour aller à un module (<kbd>g</kbd> <kbd>c</kbd> : calendrier, <kbd>g</kbd> <kbd>t</kbd> : tâches…) et <kbd>?</kbd> pour voir la liste complète.
        </p>
        <label class="consent-row" style="border:0;padding:0">
            <input type="checkbox" id="shortcuts-toggle" <?= $navShortcuts ? 'checked' : '' ?> onchange="saveShortcuts(this.checked)">
            <span>Activer les raccourcis à une touche
                <small>À désactiver si vous utilisez un lecteur d'écran, une commande vocale ou si vous tapez souvent des touches par erreur. <kbd>Ctrl</kbd> <kbd>K</kbd> reste disponible.</small></span>
        </label>
    </div>
    <?php endif; ?>

    <!-- Synchronisation du calendrier avec le téléphone -->
    <div class="card settings-section" id="calendar-sync-section">
        <h3>📅 Synchroniser le calendrier avec mon mobile</h3>
        <p class="set-intro">
            Abonnez l'application Calendrier de votre téléphone (Google Agenda, Calendrier iPhone,
            Outlook...) au calendrier global FamilyBoard : événements, garde alternée, congés et
            calendriers externes déjà synchronisés. Votre téléphone se tient à jour tout seul,
            sans rien faire de plus ici.
            <?php if (($user['role'] ?? '') === 'coparent'): ?>
                Vous ne verrez que les événements de garde des plannings auxquels vous avez accès.
            <?php endif; ?>
        </p>
        <button type="button" class="btn btn-primary" id="calendar-sync-btn" onclick="showCalendarSync()" style="white-space:normal;height:auto">
            📱 Synchroniser le calendrier avec mon mobile
        </button>
        <div id="calendar-sync-result" style="display:none;margin-top:1rem">
            <div style="display:flex;gap:1rem;flex-wrap:wrap;align-items:flex-start">
                <div id="calendar-sync-qr" style="background:#fff;padding:.5rem;border-radius:8px"></div>
                <div style="flex:1;min-width:220px">
                    <label>Lien d'abonnement</label>
                    <div style="display:flex;gap:.4rem">
                        <input type="text" id="calendar-sync-url" readonly style="flex:1">
                        <button type="button" class="btn btn-secondary btn-sm" onclick="copyCalendarSyncUrl()">Copier</button>
                    </div>
                    <small class="form-hint">
                        Sur iPhone : Réglages → Calendrier → Comptes → Ajouter un compte → Autre →
                        Calendrier à abonnement, puis collez ce lien. Sur Android/Google Agenda :
                        sur ordinateur, agenda Google → Autres agendas → À partir de l'URL.
                    </small>
                    <button type="button" class="btn-text" style="margin-top:.5rem;color:var(--danger)" onclick="regenerateCalendarSync()">
                        🔄 Régénérer le lien (téléphone perdu/revendu)
                    </button>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>
