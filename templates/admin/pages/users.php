        <?php $filterFamily = (int)($_GET['family'] ?? 0); ?>
        <?php if ($filterFamily): ?>
        <p class="admin-page-sub" style="margin:-.5rem 0 1rem">Filtré sur la famille #<?= $filterFamily ?> — <a href="<?= \App\Core\AdminPages::url('clients/utilisateurs') ?>">voir tous les utilisateurs</a></p>
        <?php endif; ?>

        <table class="admin-table">
            <thead><tr><th>#</th><th>Nom</th><th>Email</th><th>Famille</th><th>Rôle</th><th>Statut</th><th>Dernière connexion</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($users as $u): ?>
            <?php if ($filterFamily && $u['family_id'] !== $filterFamily) continue; ?>
            <tr class="<?= $u['blocked_at'] ? 'row-blocked' : '' ?>">
                <td><?= $u['id'] ?></td>
                <td><?= htmlspecialchars($u['name']) ?></td>
                <td><?= htmlspecialchars($u['email']) ?></td>
                <td><?= htmlspecialchars($u['family_name']) ?></td>
                <td><?= $u['role'] === 'admin' ? '👑' : '' ?> <?= $u['role'] ?></td>
                <td>
                    <?php if ($u['blocked_at']): ?>
                        <span class="badge badge-danger" title="<?= htmlspecialchars($u['blocked_reason'] ?? '') ?>">🚫 Bloqué</span>
                    <?php else: ?>
                        <span class="badge badge-ok">✅ Actif</span>
                    <?php endif; ?>
                    <?php if ($u['storage_quota_unlimited']): ?>
                        <span class="badge" title="Quota de stockage perso illimité (Go/Synology/Nextcloud)">♾️ Stockage illimité</span>
                    <?php endif; ?>
                    <?php if (!$u['ldap_username']): ?>
                        <span class="badge" title="Pas encore de compte LDAP provisionné (se fait à la prochaine connexion)">⏳ LDAP non provisionné</span>
                    <?php elseif ($u['nextcloud_storage_connected']): ?>
                        <span class="badge badge-ok" title="Mot de passe d'application Nextcloud enregistré — Documents/Albums/Calendrier/Contacts écrivent sous sa propre identité">☁️ Espace connecté</span>
                    <?php else: ?>
                        <span class="badge badge-danger" title="N'a pas encore cliqué sur « Connecter mon espace de stockage » (Documents/Albums/Calendrier/Contacts) — son compte n'est pas non plus encore résolu côté Nextcloud (quota, synchro calendrier/contacts ignorés)">☁️ Espace non connecté</span>
                    <?php endif; ?>
                    <?php if ($u['ldap_username']): ?>
                    <details style="margin-top:.3rem;font-size:.75rem">
                        <summary style="cursor:pointer;color:var(--text-muted)" title="À renseigner uniquement si Nextcloud répond « Principal with name <uid> not found » malgré un espace connecté — voir occ ldap:check-user et la table oc_ldap_user_mapping côté Nextcloud">
                            Nom Nextcloud<?= $u['nextcloud_username'] ? ' : ' . htmlspecialchars($u['nextcloud_username']) : '' ?>
                        </summary>
                        <form method="POST" action="<?= BASE_URL ?>/admin/users/<?= $u['id'] ?>/nextcloud-username" style="display:flex;gap:.3rem;margin-top:.3rem">
                            <?= \App\Core\Csrf::field() ?>
                            <input type="text" name="nextcloud_username" value="<?= htmlspecialchars($u['nextcloud_username'] ?? '') ?>" placeholder="<?= htmlspecialchars($u['ldap_username']) ?> (= uid LDAP, cas normal)" style="font-size:.78rem;padding:.2rem .4rem;border:1px solid var(--border);border-radius:4px;width:160px">
                            <button type="submit" class="btn btn-secondary btn-sm">OK</button>
                        </form>
                    </details>
                    <?php endif; ?>
                </td>
                <td style="white-space:nowrap">
                    <?= $u['last_login_at'] ? date('d/m/Y H:i', strtotime($u['last_login_at'])) : '<span style="color:var(--text-muted)">Jamais</span>' ?>
                </td>
                <td style="display:flex;gap:.4rem;flex-wrap:wrap">
                    <form method="POST" action="<?= BASE_URL ?>/admin/users/<?= $u['id'] ?>/storage-unlimited">
                        <?= \App\Core\Csrf::field() ?>
                        <input type="hidden" name="enabled" value="<?= $u['storage_quota_unlimited'] ? '0' : '1' ?>">
                        <button class="btn btn-secondary btn-sm" title="Quota de stockage perso (Go/Synology/Nextcloud)">
                            <?= $u['storage_quota_unlimited'] ? '♾️ Retirer l\'illimité' : '♾️ Rendre illimité' ?>
                        </button>
                    </form>
                    <?php if ($u['blocked_at']): ?>
                        <form method="POST" action="<?= BASE_URL ?>/admin/users/<?= $u['id'] ?>/unblock"><?= \App\Core\Csrf::field() ?>
                            <button class="btn btn-secondary btn-sm">Débloquer</button>
                        </form>
                    <?php else: ?>
                        <form method="POST" action="<?= BASE_URL ?>/admin/users/<?= $u['id'] ?>/block" style="display:flex;gap:.3rem"><?= \App\Core\Csrf::field() ?>
                            <input type="text" name="reason" placeholder="Raison (optionnel)" style="font-size:.78rem;padding:.2rem .4rem;border:1px solid var(--border);border-radius:4px;width:140px">
                            <button class="btn btn-danger btn-sm">Bloquer</button>
                        </form>
                        <form method="POST" action="<?= BASE_URL ?>/admin/users/<?= $u['id'] ?>/impersonate" data-on-submit="return confirm('Se connecter en tant que <?= htmlspecialchars(addslashes($u['name'])) ?> ? Cette action est journalisée.')"><?= \App\Core\Csrf::field() ?>
                            <button class="btn btn-secondary btn-sm" title="Se connecter en tant que cet utilisateur">🕵️ Impersoner</button>
                        </form>
                    <?php endif; ?>
                    <?php if ($u['role'] !== 'admin'): ?>
                        <form method="POST" action="<?= BASE_URL ?>/admin/users/<?= $u['id'] ?>/delete" style="display:flex;gap:.3rem;align-items:center;flex-wrap:wrap"
                              data-on-submit="return confirmUserDelete(this, '<?= htmlspecialchars(addslashes($u['name']), ENT_QUOTES) ?>')">
                            <?= \App\Core\Csrf::field() ?>
                            <input type="text" name="reason" placeholder="Motif (requis)" required style="font-size:.78rem;padding:.2rem .4rem;border:1px solid var(--border);border-radius:4px;width:140px">
                            <label style="display:flex;align-items:center;gap:.25rem;font-size:.72rem;color:var(--text-muted);white-space:nowrap" title="Supprime aussi le contenu normalement conservé (documents, événements, photos…), pas seulement le compte">
                                <input type="checkbox" name="purge_all" value="1"> Tout supprimer
                            </label>
                            <button class="btn btn-danger btn-sm">🗑️ Supprimer</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
