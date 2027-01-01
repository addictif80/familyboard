        <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:1rem">
            Message personnalisé affiché en fenêtre modale à chaque visite du tableau de bord
            (fermable, mais réapparaît à la visite suivante), indépendamment de la connexion,
            tant que les conditions choisies restent vérifiées (ou ne le sont plus, avec
            l'opérateur « n'est pas »).
        </p>

        <div class="card" style="padding:1.25rem;max-width:760px;margin-bottom:1.5rem">
            <h3 style="margin-top:0"><?= $editingAdminModal ? 'Modifier la modale' : 'Nouvelle modale' ?></h3>
            <form method="POST" action="<?= BASE_URL ?>/admin/modals<?= $editingAdminModal ? '/' . $editingAdminModal['id'] : '' ?>" id="admin-modal-form" data-on-submit="return prepareAdminModalForm()"><?= \App\Core\Csrf::field() ?>
                <div class="form-row">
                    <div class="form-group flex-2">
                        <label>Titre</label>
                        <input type="text" name="title" required value="<?= htmlspecialchars($editingAdminModal['title'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Icône <span style="color:var(--text-muted);font-size:.8rem">(emoji, optionnel)</span></label>
                        <input type="text" name="icon" maxlength="20" value="<?= htmlspecialchars($editingAdminModal['icon'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Couleur d'accent</label>
                        <input type="text" name="accent_color" placeholder="#6c5ce7" maxlength="20" value="<?= htmlspecialchars($editingAdminModal['accent_color'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label>Contenu</label>
                    <div class="post-quill-wrap">
                        <div id="admin-modal-quill-editor"><?= $editingAdminModal['content'] ?? '' ?></div>
                    </div>
                    <textarea name="content" id="admin-modal-content" style="display:none"></textarea>
                </div>

                <div class="form-row">
                    <div class="form-group flex-2">
                        <label>Bouton — libellé <span style="color:var(--text-muted);font-size:.8rem">(optionnel)</span></label>
                        <input type="text" name="button_label" maxlength="100" value="<?= htmlspecialchars($editingAdminModal['button_label'] ?? '') ?>">
                    </div>
                    <div class="form-group flex-2">
                        <label>Bouton — lien</label>
                        <input type="text" name="button_url" maxlength="500" value="<?= htmlspecialchars($editingAdminModal['button_url'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Active à partir du</label>
                        <input type="datetime-local" name="starts_at" value="<?= ($editingAdminModal['starts_at'] ?? null) ? htmlspecialchars(str_replace(' ', 'T', substr($editingAdminModal['starts_at'], 0, 16))) : '' ?>">
                    </div>
                    <div class="form-group">
                        <label>Active jusqu'au</label>
                        <input type="datetime-local" name="ends_at" value="<?= ($editingAdminModal['ends_at'] ?? null) ? htmlspecialchars(str_replace(' ', 'T', substr($editingAdminModal['ends_at'], 0, 16))) : '' ?>">
                    </div>
                    <div class="form-group">
                        <label><input type="checkbox" name="is_active" value="1" <?= !empty($editingAdminModal['is_active']) ? 'checked' : '' ?>> Modale active</label>
                    </div>
                </div>

                <div class="form-group">
                    <label>
                        <input type="checkbox" name="is_blocking" value="1" id="admin-modal-is-blocking" data-on-change="toggleAdminModalLogoutOption()" <?= !empty($editingAdminModal['is_blocking']) ? 'checked' : '' ?>>
                        Modale bloquante <span style="color:var(--text-muted);font-size:.8rem">(pas de bouton de fermeture, réaffichée sur toute page tant que les conditions tiennent)</span>
                    </label>
                    <label id="admin-modal-logout-option" style="margin-top:.3rem;<?= empty($editingAdminModal['is_blocking']) ? 'display:none' : '' ?>">
                        <input type="checkbox" name="show_logout_button" value="1" <?= ($editingAdminModal ? !empty($editingAdminModal['show_logout_button']) : true) ? 'checked' : '' ?>>
                        Afficher un bouton de déconnexion dans la modale <span style="color:var(--text-muted);font-size:.8rem">(recommandé — échappatoire en cas de condition mal réglée)</span>
                    </label>
                </div>

                <div class="form-group">
                    <label>Familles ciblées <span style="color:var(--text-muted);font-size:.8rem">(aucune sélection = toutes les familles)</span></label>
                    <select name="target_family_ids[]" multiple size="6" style="width:100%">
                        <?php $targetIds = $editingAdminModal && $editingAdminModal['target_family_ids'] ? json_decode($editingAdminModal['target_family_ids'], true) : []; ?>
                        <?php foreach ($families as $f): ?>
                            <option value="<?= (int)$f['id'] ?>" <?= in_array((int)$f['id'], (array)$targetIds, true) ? 'selected' : '' ?>><?= htmlspecialchars($f['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Conditions d'affichage</label>
                    <label class="radio-option">
                        <input type="radio" name="match_mode" value="all" <?= ($editingAdminModal['match_mode'] ?? 'all') === 'all' ? 'checked' : '' ?>>
                        <span>Toutes les conditions doivent être vraies (ET)</span>
                    </label>
                    <label class="radio-option">
                        <input type="radio" name="match_mode" value="any" <?= ($editingAdminModal['match_mode'] ?? 'all') === 'any' ? 'checked' : '' ?>>
                        <span>Au moins une condition vraie suffit (OU)</span>
                    </label>
                    <div id="admin-modal-conditions" style="margin-top:.5rem;display:flex;flex-direction:column;gap:.4rem">
                        <?php foreach ($editingAdminModalConditions as $c): ?>
                        <div class="admin-modal-condition-row" style="display:flex;gap:.4rem;align-items:center">
                            <select name="condition_type[]">
                                <?php foreach (\App\Models\AdminModal::CONDITION_TYPES as $slug => $label): ?>
                                    <option value="<?= $slug ?>" <?= $c['type'] === $slug ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <select name="condition_operator[]" style="width:120px">
                                <option value="is" <?= $c['operator'] === 'is' ? 'selected' : '' ?>>est</option>
                                <option value="is_not" <?= $c['operator'] === 'is_not' ? 'selected' : '' ?>>n'est pas</option>
                            </select>
                            <input type="text" name="condition_value[]" placeholder="valeur (voir aide)" value="<?= htmlspecialchars($c['value'] ?? '') ?>">
                            <button type="button" class="btn btn-secondary btn-sm" data-on-click="fb.remove(this.parentNode)">✕</button>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="btn btn-secondary btn-sm" style="margin-top:.5rem" data-on-click="addAdminModalConditionRow()">+ Ajouter une condition</button>
                    <small style="color:var(--text-muted);display:block;margin-top:.4rem">
                        Rôle : <code>admin</code>, <code>member</code>, <code>coparent</code> ou <code>ado</code> (note : un co-parent ne voit jamais ces modales, affichées uniquement dans l'application principale). Abonnement : <code>none</code>, <code>trialing</code>, <code>active</code>, <code>past_due</code> ou <code>canceled</code>.
                        Nextcloud connecté : laisser la valeur vide. Module activé : le slug du module (ex. <code>budget</code>). Réglage applicatif : <code>cle=valeur_attendue</code>.
                    </small>
                </div>

                <div style="display:flex;gap:.5rem">
                    <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
                    <?php if ($editingAdminModal): ?>
                        <a href="<?= \App\Core\AdminPages::legacyUrl('modals') ?>" class="btn btn-secondary btn-sm">Annuler</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <h3>Modales (<?= count($adminModals) ?>)</h3>
        <table class="admin-table">
            <thead><tr><th>Titre</th><th>Statut</th><th>Fenêtre</th><th>Familles</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($adminModals as $m): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($m['title']) ?></strong></td>
                    <td><?= $m['is_active'] ? '✅ Active' : '⏸️ Inactive' ?><?= $m['is_blocking'] ? ' · 🔒 Bloquante' : '' ?></td>
                    <td>
                        <?php if ($m['starts_at'] || $m['ends_at']): ?>
                            <?= $m['starts_at'] ? \App\Core\DateHelper::fromUtc($m['starts_at'], 'd/m/Y H:i') : '…' ?>
                            →
                            <?= $m['ends_at'] ? \App\Core\DateHelper::fromUtc($m['ends_at'], 'd/m/Y H:i') : '…' ?>
                        <?php else: ?>
                            <span style="color:var(--text-muted)">Sans limite</span>
                        <?php endif; ?>
                    </td>
                    <td><?= $m['target_family_ids'] ? count(json_decode($m['target_family_ids'], true) ?: []) . ' famille(s)' : 'Toutes' ?></td>
                    <td style="display:flex;gap:.3rem;flex-wrap:wrap">
                        <a href="<?= \App\Core\AdminPages::legacyUrl('modals') ?>?edit=<?= $m['id'] ?>" class="btn btn-secondary btn-sm">✏️</a>
                        <form method="POST" action="<?= BASE_URL ?>/admin/modals/<?= $m['id'] ?>/toggle"><?= \App\Core\Csrf::field() ?>
                            <button type="submit" class="btn btn-secondary btn-sm"><?= $m['is_active'] ? 'Désactiver' : 'Activer' ?></button>
                        </form>
                        <form method="POST" action="<?= BASE_URL ?>/admin/modals/<?= $m['id'] ?>/delete" data-on-submit="" data-confirm="Supprimer cette modale ?"><?= \App\Core\Csrf::field() ?>
                            <button type="submit" class="btn btn-danger btn-sm">🗑️</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$adminModals): ?>
                <tr><td colspan="5" style="color:var(--text-muted)">Aucune modale configurée.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>

        <script nonce="<?= \App\Core\Csp::nonce() ?>">
        (function () {
            var editor;
            document.addEventListener('DOMContentLoaded', function () {
                if (typeof Quill === 'undefined') return;
                editor = new Quill('#admin-modal-quill-editor', {
                    theme: 'snow',
                    placeholder: 'Message affiché dans la modale…',
                    modules: { toolbar: [['bold', 'italic', 'underline'], [{ list: 'ordered' }, { list: 'bullet' }], ['link'], ['clean']] },
                });
            });

            window.toggleAdminModalLogoutOption = function () {
                document.getElementById('admin-modal-logout-option').style.display =
                    document.getElementById('admin-modal-is-blocking').checked ? 'block' : 'none';
            };

            window.addAdminModalConditionRow = function () {
                var wrap = document.getElementById('admin-modal-conditions');
                var row = document.createElement('div');
                row.className = 'admin-modal-condition-row';
                row.style.cssText = 'display:flex;gap:.4rem;align-items:center';
                var typeOptions = <?= json_encode(\App\Models\AdminModal::CONDITION_TYPES) ?>;
                var typeHtml = '';
                for (var slug in typeOptions) { typeHtml += '<option value="' + slug + '">' + typeOptions[slug] + '</option>'; }
                row.innerHTML =
                    '<select name="condition_type[]">' + typeHtml + '</select>' +
                    '<select name="condition_operator[]" style="width:120px"><option value="is">est</option><option value="is_not">n\'est pas</option></select>' +
                    '<input type="text" name="condition_value[]" placeholder="valeur (voir aide)">' +
                    '<button type="button" class="btn btn-secondary btn-sm" data-on-click="fb.remove(this.parentNode)">✕</button>';
                wrap.appendChild(row);
            };

            window.prepareAdminModalForm = function () {
                if (editor) document.getElementById('admin-modal-content').value = editor.root.innerHTML;
                if (!editor || editor.getText().trim() === '') {
                    alert('Le contenu de la modale est requis.');
                    return false;
                }
                return true;
            };
        })();
        </script>
