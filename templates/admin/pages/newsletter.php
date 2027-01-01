        <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:1rem">
            Liste d'abonnés alimentée par le formulaire public de la landing page et par la case
            « Recevoir la newsletter » des paramètres de compte. L'envoi d'une campagne utilise le
            même système d'e-mail que le reste de l'application (réglages SMTP) ; chaque e-mail
            contient un lien de désinscription individuel.
        </p>

        <div class="admin-stats-grid" style="margin-bottom:1.5rem">
            <div class="admin-stat-card"><div class="admin-stat-label">Abonnés actifs</div><div class="stat-val"><?= $newsletterStats['subscribed'] ?></div></div>
            <div class="admin-stat-card"><div class="admin-stat-label">Désinscrits</div><div class="stat-val"><?= $newsletterStats['unsubscribed'] ?></div></div>
        </div>

        <div class="card" style="padding:1.25rem;max-width:720px;margin-bottom:1.5rem">
            <h3 style="margin-top:0"><?= $newsletterEditingDraft ? 'Modifier le brouillon' : 'Nouvelle campagne' ?></h3>
            <form method="POST" action="<?= BASE_URL ?>/admin/newsletter/draft" id="newsletter-form" data-on-submit="return prepareNewsletterForm()"><?= \App\Core\Csrf::field() ?>
                <?php if ($newsletterEditingDraft): ?>
                    <input type="hidden" name="campaign_id" value="<?= $newsletterEditingDraft['id'] ?>">
                <?php endif; ?>
                <div class="form-group">
                    <label>Sujet</label>
                    <input type="text" name="subject" maxlength="255" required value="<?= htmlspecialchars($newsletterEditingDraft['subject'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label>Contenu</label>
                    <div class="post-quill-wrap">
                        <div id="newsletter-quill-editor"><?= $newsletterEditingDraft['body_html'] ?? '' ?></div>
                    </div>
                    <textarea name="body_html" id="newsletter-body-html" style="display:none"></textarea>
                </div>
                <button type="submit" class="btn btn-primary btn-sm">💾 Enregistrer le brouillon</button>
            </form>
        </div>

        <h3>Campagnes</h3>
        <table class="admin-table">
            <thead><tr><th>Sujet</th><th>Statut</th><th>Destinataires</th><th>Date</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($newsletterCampaigns as $c): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($c['subject']) ?></strong></td>
                    <td><?= $c['status'] === 'sent' ? '✅ Envoyée' : '📝 Brouillon' ?></td>
                    <td><?= $c['status'] === 'sent' ? (int)$c['recipient_count'] : '—' ?></td>
                    <td><?= $c['sent_at'] ? \App\Core\DateHelper::fromUtc($c['sent_at'], 'd/m/Y H:i') : \App\Core\DateHelper::fromUtc($c['created_at'], 'd/m/Y') ?></td>
                    <td style="display:flex;gap:.3rem;flex-wrap:wrap">
                        <?php if ($c['status'] === 'draft'): ?>
                            <a href="<?= \App\Core\AdminPages::legacyUrl('newsletter') ?>?edit=<?= $c['id'] ?>" class="btn btn-secondary btn-sm">✏️</a>
                            <form method="POST" action="<?= BASE_URL ?>/admin/newsletter/<?= $c['id'] ?>/send" data-on-submit="return confirm('Envoyer cette campagne à <?= $newsletterStats['subscribed'] ?> abonné(s) ? Cette action est irréversible.')"><?= \App\Core\Csrf::field() ?>
                                <button type="submit" class="btn btn-primary btn-sm">📤 Envoyer</button>
                            </form>
                            <form method="POST" action="<?= BASE_URL ?>/admin/newsletter/<?= $c['id'] ?>/delete" data-on-submit="" data-confirm="Supprimer ce brouillon ?"><?= \App\Core\Csrf::field() ?>
                                <button type="submit" class="btn btn-danger btn-sm">🗑</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($newsletterCampaigns)): ?>
                <tr><td colspan="5" class="empty-state">Aucune campagne.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>

        <h3 style="margin-top:2rem">Abonnés (<?= count($newsletterSubscribers) ?>)</h3>
        <table class="admin-table">
            <thead><tr><th>Email</th><th>Nom</th><th>Source</th><th>Statut</th><th>Depuis</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($newsletterSubscribers as $s): ?>
                <tr>
                    <td><?= htmlspecialchars($s['email']) ?></td>
                    <td><?= htmlspecialchars($s['name'] ?? '—') ?></td>
                    <td><?= $s['source'] === 'account' ? '👤 Compte' : '🌐 Public' ?></td>
                    <td><?= $s['status'] === 'subscribed' ? '✅ Abonné' : '❌ Désinscrit' ?></td>
                    <td><?= \App\Core\DateHelper::fromUtc($s['subscribed_at'], 'd/m/Y') ?></td>
                    <td>
                        <form method="POST" action="<?= BASE_URL ?>/admin/newsletter/subscribers/<?= $s['id'] ?>/delete" data-on-submit="" data-confirm="Supprimer définitivement cet abonné ?"><?= \App\Core\Csrf::field() ?>
                            <button type="submit" class="btn btn-danger btn-sm">🗑</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($newsletterSubscribers)): ?>
                <tr><td colspan="6" class="empty-state">Aucun abonné.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>

        <script nonce="<?= \App\Core\Csp::nonce() ?>">
        (function () {
            var editor;
            document.addEventListener('DOMContentLoaded', function () {
                if (typeof Quill === 'undefined') return;
                editor = new Quill('#newsletter-quill-editor', {
                    theme: 'snow',
                    placeholder: 'Contenu de la newsletter…',
                    modules: { toolbar: [['bold', 'italic', 'underline'], [{ list: 'ordered' }, { list: 'bullet' }], ['link'], ['clean']] },
                });
            });
            window.prepareNewsletterForm = function () {
                if (editor) document.getElementById('newsletter-body-html').value = editor.root.innerHTML;
                if (!editor || editor.getText().trim() === '') {
                    alert('Le contenu est requis.');
                    return false;
                }
                return true;
            };
        })();
        </script>
