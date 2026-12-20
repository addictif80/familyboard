<?php
$adminShell = ['title' => 'Mon profil', 'desc' => 'Identifiants de connexion de l\'administrateur', 'active' => null,
               'crumbs' => [['Mon compte', null], ['Profil', null]]];
require BASE_PATH . '/templates/admin/shell_start.php';
?>

        <?php $error = $_GET['error'] ?? ''; $msg = $_GET['msg'] ?? ''; ?>
        <?php if ($msg === 'saved'): ?>
            <div class="alert alert-success" style="margin-bottom:1rem">Profil mis à jour avec succès.</div>
        <?php elseif ($error === 'wrong_password'): ?>
            <div class="alert alert-danger" style="margin-bottom:1rem">Mot de passe actuel incorrect.</div>
        <?php elseif ($error === 'password_mismatch'): ?>
            <div class="alert alert-danger" style="margin-bottom:1rem">Les nouveaux mots de passe ne correspondent pas.</div>
        <?php elseif ($error === 'password_short'): ?>
            <div class="alert alert-danger" style="margin-bottom:1rem">Le nouveau mot de passe doit contenir au moins 8 caractères.</div>
        <?php elseif ($error === 'invalid_email'): ?>
            <div class="alert alert-danger" style="margin-bottom:1rem">Adresse email invalide.</div>
        <?php endif; ?>

        <div class="card" style="max-width:480px">
            <div class="card-header">
                <h3>Informations de connexion</h3>
            </div>
            <div style="padding:1.25rem">
                <form method="POST" action="<?= BASE_URL ?>/admin/profile"><?= \App\Core\Csrf::field() ?>

                    <div class="form-group">
                        <label>Nom d'utilisateur actuel</label>
                        <input type="text" value="<?= htmlspecialchars($adminUsername) ?>" disabled
                               style="background:var(--bg);color:var(--text-muted);cursor:not-allowed">
                    </div>

                    <div class="form-group">
                        <label>Nouveau nom d'utilisateur <span style="color:var(--text-muted);font-size:.8rem">(laisser vide pour ne pas changer)</span></label>
                        <input type="text" name="username" autocomplete="username"
                               placeholder="<?= htmlspecialchars($adminUsername) ?>">
                    </div>

                    <div class="form-group">
                        <label>Email de l'administrateur</label>
                        <input type="email" name="email" autocomplete="email" value="<?= htmlspecialchars($adminEmail) ?>"
                               placeholder="admin@exemple.com">
                        <span style="color:var(--text-muted);font-size:.8rem">Utilisé pour être notifié par email à l'ouverture d'un nouveau ticket de support.</span>
                    </div>

                    <hr style="margin:1.25rem 0;border:none;border-top:1px solid var(--border)">

                    <div class="form-group">
                        <label>Mot de passe actuel *</label>
                        <input type="password" name="current_password" required autocomplete="current-password">
                    </div>

                    <div class="form-group">
                        <label>Nouveau mot de passe <span style="color:var(--text-muted);font-size:.8rem">(laisser vide pour ne pas changer)</span></label>
                        <input type="password" name="new_password" autocomplete="new-password" minlength="8"
                               placeholder="8 caractères minimum">
                    </div>

                    <div class="form-group">
                        <label>Confirmer le nouveau mot de passe</label>
                        <input type="password" name="confirm_password" autocomplete="new-password"
                               placeholder="Répétez le nouveau mot de passe">
                    </div>

                    <button type="submit" class="btn btn-primary" style="width:100%">💾 Enregistrer</button>
                </form>
            </div>
        </div>

        <div class="card" style="max-width:480px;margin-top:1rem">
            <div class="card-header"><h3>Informations</h3></div>
            <div style="padding:1rem;font-size:.875rem;color:var(--text-muted);line-height:1.6">
                <p>Les identifiants modifiés ici sont stockés en base de données et ont priorité sur les constantes définies dans <code>config.local.php</code>.</p>
                <p style="margin-top:.5rem">Pour revenir aux identifiants de configuration, supprimez les entrées <code>admin_username</code> et <code>admin_password_hash</code> de la table <code>app_settings</code>.</p>
            </div>
        </div>
<?php require BASE_PATH . '/templates/admin/shell_end.php'; ?>
