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

    <!-- Barre de navigation rapide (bas d'écran, mobile/PWA) -->
    <div class="card settings-section">
        <h3>📱 Barre rapide (mobile)</h3>
        <p class="set-intro">
            Sur mobile et dans l'application installée, une barre en bas d'écran donne un accès
            direct à l'accueil, jusqu'à 3 modules de votre choix, et le reste du menu (« Plus »).
            Choisissez vos 3 modules — ils resteront fixes tant que vous ne les changez pas
            vous-même.
        </p>
        <?php
        $_disabledModules = \App\Models\Family::getDisabledModules($family ?? []);
        $_availableQuick = array_values(array_filter(
            array_keys(\App\Models\Family::QUICK_NAV_ROUTES),
            fn($slug) => !in_array($slug, $_disabledModules, true)
        ));
        $_currentQuick = array_values(array_intersect(
            array_filter(explode(',', $user['quick_nav'] ?? '')),
            $_availableQuick
        ));
        if (!$_currentQuick) $_currentQuick = \App\Models\Family::defaultQuickNav($_availableQuick);
        ?>
        <form method="POST" action="<?= BASE_URL ?>/settings/quick-nav"><?= \App\Core\Csrf::field() ?>
            <div class="form-group" data-quick-nav-group data-max="3">
                <?php foreach ($_availableQuick as $_slug): $_meta = \App\Models\Family::MODULES[$_slug]; ?>
                <label class="radio-option">
                    <input type="checkbox" name="quick_nav[]" value="<?= htmlspecialchars($_slug) ?>"
                        <?= in_array($_slug, $_currentQuick, true) ? 'checked' : '' ?>>
                    <?= $_meta['icon'] ?> <?= htmlspecialchars($_meta['label']) ?>
                </label>
                <?php endforeach; ?>
            </div>
            <p style="font-size:.78rem;color:var(--text-muted);margin:.25rem 0 .75rem" data-quick-nav-hint>3 sélectionnés au maximum.</p>
            <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
        </form>
    </div>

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
        <button type="button" class="btn btn-primary" id="calendar-sync-btn" onclick="showCalendarSync()">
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
