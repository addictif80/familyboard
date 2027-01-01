    <?php if ($isCoparentSettings): ?>
    <div class="card settings-section">
        <p style="margin:0">
            <a href="<?= BASE_URL ?>/coparent/welcome" class="btn btn-secondary btn-sm">🔒 Revoir ce que permet mon accès « Garde partagée »</a>
        </p>
    </div>
    <?php endif; ?>

    <!-- Profile -->
    <div class="card settings-section">
        <h3>👤 Mon profil</h3>
        <form method="POST" action="<?= BASE_URL ?>/settings/profile" enctype="multipart/form-data"><?= \App\Core\Csrf::field() ?>
            <div class="profile-preview">
                <div class="user-avatar-lg" style="background:<?= htmlspecialchars($user['color']) ?>" id="avatar-preview">
                    <?php if ($user['avatar']): ?>
                        <img src="<?= BASE_URL . htmlspecialchars($user['avatar']) ?>" alt="">
                    <?php else: ?>
                        <?= mb_substr($user['name'], 0, 1) ?>
                    <?php endif; ?>
                </div>
                <label class="btn btn-secondary btn-sm" for="avatar-upload">
                    Changer l'avatar
                    <input type="file" id="avatar-upload" name="avatar" accept="image/*" style="display:none" data-on-change="previewAvatar(this)">
                </label>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Nom</label>
                    <input type="text" name="name" value="<?= htmlspecialchars($user['name']) ?>" required>
                </div>
                <div class="form-group">
                    <label>Couleur</label>
                    <input type="color" name="color" value="<?= htmlspecialchars($user['color']) ?>">
                </div>
            </div>
            <div class="form-group">
                <label>Email</label>
                <input type="email" value="<?= htmlspecialchars($user['email']) ?>" readonly class="input-readonly">
            </div>
            <div class="form-group">
                <label>🎂 Date de naissance (optionnel)</label>
                <input type="date" name="birthday" value="<?= htmlspecialchars($user['birthday'] ?? '') ?>">
                <small class="set-muted">Permet à votre famille de voir un rappel avant votre anniversaire.</small>
            </div>
            <div class="form-group">
                <label>📞 Téléphone (optionnel)</label>
                <input type="tel" name="phone" value="<?= htmlspecialchars($user['phone'] ?? '') ?>" placeholder="06 12 34 56 78">
                <small class="set-muted">Affiché à une baby-sitter pendant un accès actif — nulle part ailleurs.</small>
            </div>
            <button type="submit" class="btn btn-primary">Enregistrer</button>
        </form>
    </div>

<div class="card settings-section">
    <h3>🔑 Connexion</h3>
    <p class="set-intro">Votre adresse e-mail (<strong><?= htmlspecialchars($user['email']) ?></strong>) sert d'identifiant de connexion.</p>
    <a href="<?= BASE_URL ?>/settings/securite" class="btn btn-secondary btn-sm" style="white-space:normal;height:auto;text-align:left">Mot de passe, double authentification, appareils connectés →</a>
</div>
