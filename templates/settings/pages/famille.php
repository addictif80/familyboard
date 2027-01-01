    <div class="card settings-section">
        <h3>👨‍👩‍👧 Famille : <?= htmlspecialchars($family['name']) ?></h3>
        <p style="margin-top:-.5rem">
            <a href="<?= BASE_URL ?>/onboarding" class="btn btn-secondary btn-sm">🚀 Relancer le configurateur familial</a>
        </p>
        <form method="POST" action="<?= BASE_URL ?>/settings/family"><?= \App\Core\Csrf::field() ?>
            <div class="form-row">
                <div class="form-group flex-1">
                    <label>Nom de la famille</label>
                    <input type="text" name="family_name" value="<?= htmlspecialchars($family['name']) ?>" required>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group flex-1">
                    <label>🏠 Adresse postale du foyer</label>
                    <input type="text" name="sender_address" value="<?= htmlspecialchars($family['sender_address'] ?? '') ?>" placeholder="12 rue des Lilas">
                </div>
                <div class="form-group flex-1">
                    <label>Code postal et ville</label>
                    <input type="text" name="sender_postal_city" value="<?= htmlspecialchars($family['sender_postal_city'] ?? '') ?>" placeholder="75000 Paris">
                </div>
            </div>
            <small style="color:var(--text-muted);display:block;margin:-.5rem 0 1rem">Utilisée comme adresse d'expéditeur sur les courriers générés (module Courriers).</small>
            <div class="form-group">
                <label>🌍 Fuseau horaire</label>
                <select name="timezone">
                    <?php foreach (\App\Core\DateHelper::timezoneList() as $group => $zones): ?>
                        <optgroup label="<?= htmlspecialchars($group) ?>">
                            <?php foreach ($zones as $tz => $label): ?>
                                <option value="<?= $tz ?>" <?= ($family['timezone'] ?? 'Europe/Paris') === $tz ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($label) ?>
                                    (<?= (new \DateTime('now', new \DateTimeZone($tz)))->format('P') ?>)
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
                <small class="set-muted">
                    Heure actuelle dans ce fuseau : <strong><?= (new \DateTime('now', new \DateTimeZone($family['timezone'] ?? 'Europe/Paris')))->format('H:i') ?></strong>
                </small>
            </div>
            <div class="form-group">
                <label>📺 Ville pour la météo</label>
                <div class="city-autocomplete" id="city-ac-wrap">
                    <input type="text" name="weather_city" id="city-ac-input" autocomplete="off"
                           value="<?= htmlspecialchars($family['weather_city'] ?? '') ?>"
                           placeholder="Tapez une ville…">
                    <ul class="city-ac-dropdown" id="city-ac-list" style="display:none"></ul>
                </div>
                <small class="set-muted">Affiché dans le bandeau du tableau de bord.</small>
            </div>
            <div class="form-group">
                <label>🎓 Zone scolaire (vacances scolaires sur le calendrier)</label>
                <?php
                    $currentZone = $family['school_zone'] ?? '';
                    // Suggest a zone from weather_city if none set
                    $suggestedZone = '';
                    if (!$currentZone && !empty($family['weather_city'])) {
                        $suggestedZone = \App\Models\SchoolHoliday::detectZone($family['weather_city']);
                    }
                ?>
                <select name="school_zone">
                    <option value="">— Désactivé —</option>
                    <option value="A" <?= $currentZone === 'A' ? 'selected' : '' ?>>Zone A</option>
                    <option value="B" <?= $currentZone === 'B' ? 'selected' : '' ?>>Zone B</option>
                    <option value="C" <?= $currentZone === 'C' ? 'selected' : '' ?>>Zone C</option>
                    <option value="Corse" <?= $currentZone === 'Corse' ? 'selected' : '' ?>>Corse</option>
                </select>
                <small class="set-muted">
                    <?php if ($suggestedZone): ?>
                        Zone détectée d'après votre ville : <strong><?= $suggestedZone === 'Corse' ? 'Corse' : 'Zone ' . htmlspecialchars($suggestedZone) ?></strong>.
                    <?php endif; ?>
                    Zone A : Lyon, Bordeaux, Grenoble… · Zone B : Marseille, Nantes, Lille… · Zone C : Paris, Toulouse, Montpellier… · Corse : Ajaccio, Bastia…
                </small>
            </div>
            <div class="form-group">
                <label>🔄 Synchronisation automatique des calendriers CalDAV</label>
                <?php $currentInterval = (int)($family['caldav_sync_interval'] ?? 0); ?>
                <select name="caldav_sync_interval">
                    <option value="0"    <?= $currentInterval === 0    ? 'selected' : '' ?>>— Désactivée —</option>
                    <option value="15"   <?= $currentInterval === 15   ? 'selected' : '' ?>>Toutes les 15 minutes</option>
                    <option value="30"   <?= $currentInterval === 30   ? 'selected' : '' ?>>Toutes les 30 minutes</option>
                    <option value="60"   <?= $currentInterval === 60   ? 'selected' : '' ?>>Toutes les heures</option>
                    <option value="120"  <?= $currentInterval === 120  ? 'selected' : '' ?>>Toutes les 2 heures</option>
                    <option value="360"  <?= $currentInterval === 360  ? 'selected' : '' ?>>Toutes les 6 heures</option>
                    <option value="720"  <?= $currentInterval === 720  ? 'selected' : '' ?>>Toutes les 12 heures</option>
                    <option value="1440" <?= $currentInterval === 1440 ? 'selected' : '' ?>>Une fois par jour</option>
                </select>
                <small class="set-muted">
                    Fréquence à laquelle le cron synchronise automatiquement tous les calendriers CalDAV de la famille.<br>
                    Nécessite que le script <code>cron.php</code> soit planifié (ex. toutes les minutes : <code>* * * * * php /chemin/familyboard/cron.php</code>).
                </small>
            </div>
            <button type="submit" class="btn btn-primary">Enregistrer</button>
        </form>
        <div class="invite-section set-mt">
            <strong>Code d'invitation :</strong>
            <code class="invite-code"><?= htmlspecialchars($family['invite_code']) ?></code>
            <button data-on-click="copyCode('<?= htmlspecialchars($family['invite_code']) ?>')" class="btn btn-secondary btn-sm">📋 Copier</button>
            <form method="POST" action="<?= BASE_URL ?>/settings/family/code" style="display:inline"><?= \App\Core\Csrf::field() ?>
                <button type="submit" class="btn btn-secondary btn-sm" data-on-click="return confirmSubmit(this.closest('form'),&quot;Régénérer le code ? L\'ancien ne fonctionnera plus.&quot;)">🔄 Régénérer</button>
            </form>
        </div>
    </div>

    <!-- Domicile (pour les minuteurs) -->
    <div class="card settings-section">
        <h3>🏠 Domicile</h3>
        <p class="set-intro">
            Utilisé uniquement pour l'alerte différée des minuteurs : si un minuteur se termine et
            que personne n'est géolocalisé chez vous, une notification push est envoyée à la place
            de sonner dans le vide, et l'alarme se déclenche dès le retour de quelqu'un. Repose sur
            le suivi de position de chaque membre (réglable individuellement dans « Mon profil »).
        </p>
        <?php if (!empty($family['home_lat'])): ?>
            <p>✅ Domicile configuré (rayon : <?= (int)($family['home_radius_m'] ?? 150) ?> m).</p>
        <?php else: ?>
            <p class="set-muted">Non configuré — l'alerte différée est inactive, les minuteurs sonnent normalement.</p>
        <?php endif; ?>
        <button type="button" class="btn btn-primary btn-sm" data-on-click="setHomeLocation()">📍 Utiliser ma position actuelle</button>
        <?php if (!empty($family['home_lat'])): ?>
        <form method="POST" action="<?= BASE_URL ?>/settings/home-location/clear" style="display:inline"><?= \App\Core\Csrf::field() ?>
            <button type="submit" class="btn btn-secondary btn-sm">Effacer</button>
        </form>
        <?php endif; ?>
        <p id="home-location-status" style="font-size:.82rem;margin-top:.5rem"></p>
    </div>

    <!-- Enfants de la famille (admin only) : registre central réutilisé par les modules Suivi
         scolaire, Suivi nounou, Garde alternée et Bébé — un enfant n'est créé qu'une fois. -->
    <div class="card settings-section">
        <h3>🧒 Enfants de la famille</h3>
        <p class="set-intro">
            Créez chaque enfant ici une seule fois : il devient ensuite disponible dans les modules Suivi scolaire, Suivi nounou, Garde alternée et Bébé, sans avoir à ressaisir son nom.
        </p>
        <div id="family-children-list">
            <?php foreach ($familyChildren as $c): ?>
            <div class="member-item" data-child-id="<?= $c['id'] ?>">
                <div class="member-info">
                    <span class="list-dot" style="background:<?= htmlspecialchars($c['color']) ?>"></span>
                    <strong><?= htmlspecialchars($c['name']) ?></strong>
                    <?php if ($c['birth_date']): ?><small>né(e) le <?= (new DateTime($c['birth_date']))->format('d/m/Y') ?></small><?php endif; ?>
                </div>
                <div>
                    <button class="btn-icon" title="Modifier" data-on-click='openEditFamilyChildForm(<?= json_encode($c) ?>)'>✏️</button>
                    <button class="btn-icon" title="Supprimer" data-on-click="deleteFamilyChild(<?= $c['id'] ?>)">🗑</button>
                </div>
            </div>
            <?php endforeach; ?>
            <?php if (empty($familyChildren)): ?>
                <p class="empty-state">Aucun enfant enregistré.</p>
            <?php endif; ?>
        </div>
        <hr>
        <input type="hidden" id="family-child-id">
        <div class="form-row">
            <div class="form-group flex-2">
                <label>Nom</label>
                <input type="text" id="family-child-name">
            </div>
            <div class="form-group">
                <label>Date de naissance</label>
                <input type="date" id="family-child-birthdate">
            </div>
            <div class="form-group">
                <label>Couleur</label>
                <input type="color" id="family-child-color" value="#4A90D9">
            </div>
        </div>
        <div style="display:flex;gap:.5rem">
            <button class="btn btn-secondary btn-sm" id="family-child-form-cancel" style="display:none" data-on-click="resetFamilyChildForm()">Annuler</button>
            <button class="btn btn-primary btn-sm" data-on-click="saveFamilyChild()">Ajouter</button>
        </div>
    </div>
