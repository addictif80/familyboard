        <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:1rem">
            Donne à chaque famille deux boîtes sur votre serveur <strong>abmailserver</strong> : le courrier de la famille
            (lu dans son webmail, sans mot de passe : FamilyBoard connecte les membres par un jeton signé valable 60 secondes)
            et une adresse de <em>scan</em> dont les pièces jointes sont rangées dans Documents (OCR).
            <strong>Désactivé par défaut</strong> : activez-le d'abord côté abmailserver (Console → Réglages → « Intégration FamilyBoard »),
            créez-y un jeton <code>familyboard:read</code> + <code>familyboard:write</code> et générez le secret partagé.
        </p>
        <form method="POST" action="<?= BASE_URL ?>/admin/abmailserver" class="card" style="padding:1.25rem;max-width:640px"><?= \App\Core\Csrf::field() ?>
            <div class="form-group">
                <label><input type="checkbox" name="enabled" value="1" <?= !empty($abmailEnabled) ? 'checked' : '' ?>> Activer la messagerie des familles</label>
            </div>
            <div class="form-group">
                <label>URL d'abmailserver (HTTPS)</label>
                <input type="url" name="url" value="<?= htmlspecialchars($abmailUrl ?? '') ?>" placeholder="https://mail.votredomaine.fr">
            </div>
            <div class="form-group">
                <label>Jeton d'API (<code>abm_…</code>)</label>
                <?php if (!empty($abmailTokenSet)): ?>
                    <input type="text" value="•••••••••••••• enregistré" disabled>
                    <details style="margin-top:.4rem"><summary style="cursor:pointer;font-size:.8rem;color:var(--text-muted)">Remplacer le jeton</summary>
                        <input type="text" name="api_token" placeholder="Nouveau jeton" autocomplete="off" style="margin-top:.5rem"></details>
                <?php else: ?>
                    <input type="text" name="api_token" placeholder="abm_…" autocomplete="off">
                <?php endif; ?>
            </div>
            <div class="form-group">
                <label>Secret partagé (connexion unique et signature des scans)</label>
                <?php if (!empty($abmailSecretSet)): ?>
                    <input type="text" value="•••••••••••••• enregistré" disabled>
                    <details style="margin-top:.4rem"><summary style="cursor:pointer;font-size:.8rem;color:var(--text-muted)">Remplacer le secret</summary>
                        <input type="text" name="secret" placeholder="Nouveau secret (à mettre à jour aussi dans abmailserver)" autocomplete="off" style="margin-top:.5rem"></details>
                <?php else: ?>
                    <input type="text" name="secret" placeholder="Secret généré dans la console d'abmailserver" autocomplete="off">
                <?php endif; ?>
            </div>
            <p style="color:var(--text-muted);font-size:.8rem">
                Adresse de réception des scans à communiquer à abmailserver :
                <code><?= htmlspecialchars((isset($_SERVER['HTTP_HOST']) ? 'https://' . $_SERVER['HTTP_HOST'] : '') . BASE_URL) ?>/api/mail-scan/ingest</code>
            </p>
            <div style="display:flex;gap:.5rem;align-items:center">
                <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
                <?php if (!empty($abmailTokenSet)): ?>
                <button type="button" class="btn btn-secondary btn-sm" onclick="testAbmail()">🔌 Tester la connexion</button>
                <?php endif; ?>
            </div>
            <div id="abmail-test-result" style="margin-top:.75rem"></div>
        </form>
