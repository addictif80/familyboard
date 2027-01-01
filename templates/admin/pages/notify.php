        <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:1rem">
            Envoie une notification (push + dans l'application) à <strong>tous les utilisateurs</strong> ou à une sélection
            précise, toutes familles confondues. Le clic sur la notification (depuis la cloche du site ou le push du
            navigateur) ouvre une page dédiée affichant le titre, la date et le contenu détaillé.
        </p>
        <form method="POST" action="<?= BASE_URL ?>/admin/notifications/send" class="card" style="padding:1.25rem;max-width:640px" id="system-notify-form" data-on-submit="return prepareSystemNotifyForm()"><?= \App\Core\Csrf::field() ?>
            <div class="form-group">
                <label>Destinataires</label>
                <label class="radio-option">
                    <input type="radio" name="recipients" value="all" checked data-on-change="toggleSystemNotifyRecipients()">
                    <span>Tous les utilisateurs</span>
                </label>
                <label class="radio-option">
                    <input type="radio" name="recipients" value="specific" data-on-change="toggleSystemNotifyRecipients()">
                    <span>Utilisateurs spécifiques</span>
                </label>
            </div>
            <div class="form-group" id="system-notify-recipient-picker" style="display:none">
                <label>Rechercher (nom, email ou famille)</label>
                <input type="text" id="system-notify-user-search" placeholder="Tapez pour filtrer…" data-on-input="filterSystemNotifyUsers(this.value)">
                <div id="system-notify-user-list" style="max-height:220px;overflow-y:auto;border:1px solid var(--border);border-radius:8px;padding:.5rem;margin-top:.5rem">
                    <?php foreach ($users as $u): ?>
                    <label class="radio-option system-notify-user-row" data-search="<?= htmlspecialchars(mb_strtolower($u['name'] . ' ' . $u['email'] . ' ' . $u['family_name'])) ?>">
                        <input type="checkbox" name="user_ids[]" value="<?= (int)$u['id'] ?>">
                        <span><?= htmlspecialchars($u['name']) ?> <small style="color:var(--text-muted)"><?= htmlspecialchars($u['email']) ?> · <?= htmlspecialchars($u['family_name']) ?></small></span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <small id="system-notify-user-count" style="color:var(--text-muted)">0 destinataire(s) sélectionné(s)</small>
            </div>
            <div class="form-group">
                <label>Titre</label>
                <input type="text" name="title" maxlength="150" required>
            </div>
            <div class="form-group">
                <label>Texte court <span style="color:var(--text-muted);font-size:.8rem">(aperçu affiché dans la cloche de notifications et le push)</span></label>
                <input type="text" name="short_text" maxlength="300" required>
            </div>
            <div class="form-group">
                <label>Contenu détaillé</label>
                <div class="post-quill-wrap">
                    <div id="system-notify-quill-editor"></div>
                </div>
                <textarea name="content" id="system-notify-content" style="display:none"></textarea>
            </div>
            <button type="submit" class="btn btn-primary" id="system-notify-submit-btn">Envoyer à tous les utilisateurs</button>
        </form>
        <script nonce="<?= \App\Core\Csp::nonce() ?>">
        (function () {
            var editor;
            document.addEventListener('DOMContentLoaded', function () {
                if (typeof Quill === 'undefined') return;
                editor = new Quill('#system-notify-quill-editor', {
                    theme: 'snow',
                    placeholder: 'Contenu détaillé de la notification…',
                    modules: { toolbar: [['bold', 'italic', 'underline'], [{ list: 'ordered' }, { list: 'bullet' }], ['link'], ['clean']] },
                });
                document.querySelectorAll('#system-notify-user-list input[type=checkbox]').forEach(function (cb) {
                    cb.addEventListener('change', updateSystemNotifyUserCount);
                });
            });

            window.toggleSystemNotifyRecipients = function () {
                var specific = document.querySelector('input[name="recipients"]:checked').value === 'specific';
                document.getElementById('system-notify-recipient-picker').style.display = specific ? 'block' : 'none';
                document.getElementById('system-notify-submit-btn').textContent = specific
                    ? 'Envoyer aux utilisateurs sélectionnés' : 'Envoyer à tous les utilisateurs';
            };

            window.filterSystemNotifyUsers = function (query) {
                query = query.trim().toLowerCase();
                document.querySelectorAll('.system-notify-user-row').forEach(function (row) {
                    row.style.display = row.dataset.search.includes(query) ? 'flex' : 'none';
                });
            };

            window.updateSystemNotifyUserCount = function () {
                var n = document.querySelectorAll('#system-notify-user-list input[type=checkbox]:checked').length;
                document.getElementById('system-notify-user-count').textContent = n + ' destinataire(s) sélectionné(s)';
            };

            window.prepareSystemNotifyForm = function () {
                if (editor) document.getElementById('system-notify-content').value = editor.root.innerHTML;
                if (!editor || editor.getText().trim() === '') {
                    alert('Le contenu détaillé est requis.');
                    return false;
                }
                var specific = document.querySelector('input[name="recipients"]:checked').value === 'specific';
                if (specific) {
                    var n = document.querySelectorAll('#system-notify-user-list input[type=checkbox]:checked').length;
                    if (n === 0) {
                        alert('Sélectionnez au moins un destinataire.');
                        return false;
                    }
                    return confirm('Envoyer cette notification à ' + n + ' utilisateur(s) sélectionné(s) ?');
                }
                return confirm('Envoyer cette notification à tous les utilisateurs de toutes les familles ?');
            };
        })();
        </script>
