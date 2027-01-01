        <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:1rem">
            Le bandeau d'alertes (canicule, inondation, alerte climatique, catastrophe industrielle…) repose sur la
            catégorie « familyboard-alert » du blog <a href="https://leblogateur.fr" target="_blank" rel="noopener">leblogateur.fr</a>
            (un article dont le titre commence par <code>[categorie]</code>, ex. <code>[canicule]</code> ou
            <code>[inondation:Bordeaux]</code>, devient une alerte). En complément, renseignez ici une
            clé API Vigilance de Météo-France pour des alertes canicule/météo officielles, précises par
            département. Clé gratuite à créer sur
            <a href="https://portail-api.meteofrance.fr/" target="_blank" rel="noopener">portail-api.meteofrance.fr</a>
            (application « Vigilance », authentification « Clé API »).
        </p>
        <form method="POST" action="<?= BASE_URL ?>/admin/meteofrance-key" class="card" style="padding:1.25rem;max-width:640px"><?= \App\Core\Csrf::field() ?>
            <div class="form-group">
                <label>Clé API Vigilance Météo-France</label>
                <?php if ($meteoFranceApiKey): ?>
                    <input type="text" value="•••••••••••••• <?= htmlspecialchars(substr($meteoFranceApiKey, -4)) ?>" disabled>
                    <input type="hidden" name="keep_existing" value="1">
                    <details style="margin-top:.4rem">
                        <summary style="cursor:pointer;font-size:.8rem;color:var(--text-muted)">Changer ou désactiver la clé</summary>
                        <input type="text" name="api_key" placeholder="Nouvelle clé (laisser vide pour désactiver)" autocomplete="off" style="margin-top:.5rem">
                    </details>
                <?php else: ?>
                    <input type="text" name="api_key" placeholder="Laisser vide pour désactiver ce complément" autocomplete="off">
                <?php endif; ?>
            </div>
            <div style="display:flex;gap:.5rem;align-items:center">
                <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
                <?php if ($meteoFranceApiKey): ?>
                <button type="button" class="btn btn-secondary btn-sm" data-on-click="testMeteoFranceKey()">🔌 Tester la clé</button>
                <?php endif; ?>
            </div>
            <div id="meteofrance-test-result" style="margin-top:.75rem"></div>
        </form>
