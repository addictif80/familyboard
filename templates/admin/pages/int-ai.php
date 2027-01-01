        <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:1rem">
            L'assistant peut créer/retirer des tâches, des articles de liste de courses et des
            événements calendrier, planifier des repas, créer ou importer des recettes (recherche
            web via Tavily, voir plus bas) et mettre à jour le stock frigo/congélo — toujours
            limité à ces actions, jamais d'accès libre à la base ni aux modules sensibles.
            N'apparaît dans une famille que si le module « Assistant IA » y est activé (réglages
            de la famille).
        </p>

        <form method="POST" action="<?= BASE_URL ?>/admin/ai-provider" class="card" style="padding:1.25rem;max-width:640px;margin-bottom:1rem"><?= \App\Core\Csrf::field() ?>
            <div class="form-group">
                <label>Fournisseur actif</label>
                <label class="radio-option">
                    <input type="radio" name="provider" value="ollama" <?= $aiProvider === 'ollama' ? 'checked' : '' ?>>
                    <span>Ollama auto-hébergé — aucune donnée famille envoyée à un tiers</span>
                </label>
                <label class="radio-option">
                    <input type="radio" name="provider" value="1min" <?= $aiProvider === '1min' ? 'checked' : '' ?>>
                    <span>1min.ai — service externe compatible OpenAI, sans serveur à héberger</span>
                </label>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Enregistrer le fournisseur</button>
        </form>

        <h3>Ollama (auto-hébergé)</h3>
        <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:1rem">
            Branche l'assistant sur votre propre serveur Ollama (<code>https://ollama.com</code>) :
            aucune donnée famille n'est envoyée à un service tiers.
        </p>
        <form method="POST" action="<?= BASE_URL ?>/admin/ollama" class="card" style="padding:1.25rem;max-width:640px;margin-bottom:1.5rem"><?= \App\Core\Csrf::field() ?>
            <div class="form-group">
                <label>URL du serveur Ollama</label>
                <input type="url" name="url" value="<?= htmlspecialchars($ollamaSettings['url'] ?? '') ?>" placeholder="http://localhost:11434">
            </div>
            <div class="form-group">
                <label>Modèle</label>
                <input type="text" name="model" value="<?= htmlspecialchars($ollamaSettings['model'] ?? '') ?>" placeholder="llama3.1">
                <small style="color:var(--text-muted)">Doit être un modèle installé sur le serveur (<code>ollama pull &lt;modèle&gt;</code>) supportant l'appel d'outils (llama3.1, qwen2.5, mistral-nemo…).</small>
            </div>
            <div style="display:flex;gap:.5rem;align-items:center">
                <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
                <?php if ($ollamaSettings): ?>
                <button type="button" class="btn btn-secondary btn-sm" data-on-click="testOllama()">🔌 Tester la connexion</button>
                <?php endif; ?>
            </div>
            <div id="ollama-test-result" style="margin-top:.75rem"></div>
        </form>

        <h3>1min.ai (service externe)</h3>
        <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:1rem">
            Clé API de votre compte <a href="https://1min.ai" target="_blank" rel="noopener">1min.ai</a>.
            Contrairement à Ollama, les messages de l'assistant sont envoyés à ce service tiers.
        </p>
        <form method="POST" action="<?= BASE_URL ?>/admin/onemin" class="card" style="padding:1.25rem;max-width:640px"><?= \App\Core\Csrf::field() ?>
            <div class="form-group">
                <label>Clé API 1min.ai</label>
                <input type="password" name="api_key" value="<?= htmlspecialchars($oneMinSettings['api_key'] ?? '') ?>" placeholder="sk-...">
            </div>
            <div class="form-group">
                <label>Modèle</label>
                <input type="text" name="model" value="<?= htmlspecialchars($oneMinSettings['model'] ?? '') ?>" placeholder="<?= \App\Models\OneMinAiSettings::DEFAULT_MODEL ?>">
                <small style="color:var(--text-muted)">Un modèle supportant l'appel d'outils (function calling), ex. gpt-4o-mini, gpt-4o.</small>
            </div>
            <div style="display:flex;gap:.5rem;align-items:center">
                <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
                <?php if ($oneMinSettings): ?>
                <button type="button" class="btn btn-secondary btn-sm" data-on-click="testOneMinAi()">🔌 Tester la connexion</button>
                <?php endif; ?>
            </div>
            <div id="onemin-test-result" style="margin-top:.75rem"></div>
        </form>

        <h3 style="margin-top:2rem">Recherche web pour l'assistant IA (Tavily)</h3>
        <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:1rem">
            Permet à l'assistant de chercher des recettes sur le web (et de les importer directement) à la
            demande d'une famille — compte gratuit sur <a href="https://tavily.com" target="_blank" rel="noopener">tavily.com</a>.
            Sans clé, l'assistant reste limité aux recettes déjà enregistrées dans la famille.
        </p>
        <form method="POST" action="<?= BASE_URL ?>/admin/tavily-key" class="card" style="padding:1.25rem;max-width:640px"><?= \App\Core\Csrf::field() ?>
            <div class="form-group">
                <label>Clé API Tavily</label>
                <?php if ($tavilyApiKey): ?>
                    <input type="text" value="•••••••••••••• <?= htmlspecialchars(substr($tavilyApiKey, -4)) ?>" disabled>
                    <input type="hidden" name="keep_existing" value="1">
                    <details style="margin-top:.4rem">
                        <summary style="cursor:pointer;font-size:.8rem;color:var(--text-muted)">Changer ou désactiver la clé</summary>
                        <input type="text" name="api_key" placeholder="Nouvelle clé (laisser vide pour désactiver)" autocomplete="off" style="margin-top:.5rem">
                    </details>
                <?php else: ?>
                    <input type="text" name="api_key" placeholder="tvly-..." autocomplete="off">
                <?php endif; ?>
            </div>
            <div style="display:flex;gap:.5rem;align-items:center">
                <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
                <?php if ($tavilyApiKey): ?>
                <button type="button" class="btn btn-secondary btn-sm" data-on-click="testTavilyKey()">🔌 Tester la clé</button>
                <?php endif; ?>
            </div>
            <div id="tavily-test-result" style="margin-top:.75rem"></div>
        </form>
