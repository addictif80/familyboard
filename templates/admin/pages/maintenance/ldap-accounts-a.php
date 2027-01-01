        <div class="card" style="padding:1rem;margin-bottom:1rem">
            <h3 style="margin-top:0">Migration LDAP</h3>
            <p style="color:var(--text-muted);font-size:.85rem">
                <?= $legacyLdapUserCount ?> compte(s) sans identité LDAP (créés avant cette intégration).
                Leur mot de passe FamilyBoard actuel est irrécupérable (hash) : la migration leur envoie un
                e-mail de réinitialisation et invalide leurs sessions en cours — la connexion suivante
                provisionnera leur compte LDAP/Nextcloud avec le nouveau mot de passe choisi.
            </p>
            <form method="POST" action="<?= BASE_URL ?>/admin/users/migrate-ldap" data-on-submit="return confirm('Envoyer un e-mail de réinitialisation à <?= $legacyLdapUserCount ?> compte(s) et déconnecter leurs sessions en cours ?')">
                <?= \App\Core\Csrf::field() ?>
                <button type="submit" class="btn btn-secondary btn-sm" <?= $legacyLdapUserCount ? '' : 'disabled' ?>>📧 Migrer les comptes restants vers LDAP</button>
            </form>
            <?php if ($ldapMigrationReport): ?>
            <p style="margin-top:.75rem;font-size:.85rem">
                <strong><?= count($ldapMigrationReport['sent']) ?></strong> e-mail(s) envoyé(s).
                <?php if ($ldapMigrationReport['failed']): ?>
                <br><span style="color:var(--danger,#c53030)"><?= count($ldapMigrationReport['failed']) ?> échec(s) :</span>
                <ul>
                    <?php foreach ($ldapMigrationReport['failed'] as $f): ?><li><?= htmlspecialchars($f) ?></li><?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </p>
            <?php endif; ?>

            <form method="POST" action="<?= BASE_URL ?>/admin/users/resync-ldap-roles" style="margin-top:.75rem">
                <?= \App\Core\Csrf::field() ?>
                <button type="submit" class="btn btn-secondary btn-sm">🔄 Resynchroniser les rôles LDAP</button>
            </form>
            <?php if ($ldapRoleResyncReport): ?>
            <p style="margin-top:.75rem;font-size:.85rem">
                <strong><?= $ldapRoleResyncReport['count'] ?></strong> compte(s) resynchronisé(s).
                <?php if ($ldapRoleResyncReport['errors']): ?>
                <br><span style="color:var(--danger,#c53030)"><?= count($ldapRoleResyncReport['errors']) ?> échec(s) :</span>
                <ul>
                    <?php foreach ($ldapRoleResyncReport['errors'] as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </p>
            <?php endif; ?>

            <form method="POST" action="<?= BASE_URL ?>/admin/users/audit-ldap" style="margin-top:.75rem">
                <?= \App\Core\Csrf::field() ?>
                <button type="submit" class="btn btn-secondary btn-sm">🔍 Vérifier la cohérence LDAP</button>
            </form>
            <?php if ($ldapMoveReport): ?>
            <p style="margin-top:.75rem;font-size:.85rem">
                <?php if ($ldapMoveReport['ok']): ?>
                ✅ Compte « <?= htmlspecialchars($ldapMoveReport['username']) ?> » déplacé vers le bon conteneur.
                <?php else: ?>
                <span style="color:var(--danger,#c53030)">❌ Échec du déplacement de « <?= htmlspecialchars($ldapMoveReport['username']) ?> » : <?= htmlspecialchars($ldapMoveReport['error'] ?: 'erreur inconnue') ?></span>
                <?php endif; ?>
            </p>
            <?php endif; ?>
            <?php if ($ldapAuditReport): ?>
            <p style="margin-top:.75rem;font-size:.85rem">
                <?= $ldapAuditReport['checked'] ?> compte(s) vérifié(s).
                <?php if ($ldapAuditReport['issues']): ?>
                <br><span style="color:var(--danger,#c53030)"><?= count($ldapAuditReport['issues']) ?> écart(s) :</span>
                <ul>
                    <?php foreach ($ldapAuditReport['issues'] as $issue): ?><li><?= htmlspecialchars($issue) ?></li><?php endforeach; ?>
                </ul>
                <?php else: ?>
                <br>✅ Aucun écart constaté.
                <?php endif; ?>
                <?php if (!empty($ldapAuditReport['misplaced'])): ?>
                <table class="admin-table" style="margin-top:.6rem">
                    <thead><tr><th>Membre</th><th>DN actuel</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($ldapAuditReport['misplaced'] as $m): ?>
                        <tr>
                            <td><?= htmlspecialchars($m['label']) ?></td>
                            <td style="font-family:monospace;font-size:.78rem"><?= htmlspecialchars($m['dn']) ?></td>
                            <td>
                                <form method="POST" action="<?= BASE_URL ?>/admin/users/move-ldap-account" data-on-submit="return confirm('Déplacer le compte LDAP de <?= htmlspecialchars(addslashes($m['label'])) ?> vers le bon conteneur ?')">
                                    <?= \App\Core\Csrf::field() ?>
                                    <input type="hidden" name="username" value="<?= htmlspecialchars($m['username']) ?>">
                                    <button type="submit" class="btn btn-secondary btn-sm">📍 Déplacer</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </p>
            <?php endif; ?>

            <form method="POST" action="<?= BASE_URL ?>/admin/users/resync-nextcloud-visibility" style="margin-top:.75rem">
                <?= \App\Core\Csrf::field() ?>
                <button type="submit" class="btn btn-secondary btn-sm">👁️ Resynchroniser la visibilité Nextcloud (familles amies)</button>
            </form>
            <p style="margin-top:.4rem;font-size:.8rem;color:var(--text-muted)">
                Recrée/repeuple le groupe Nextcloud dédié à chaque paire de familles déjà amies — à lancer une fois après
                activation du réglage « Restreindre le partage aux membres du groupe » côté Nextcloud, ou si une amitié
                acceptée avant la mise en place de cette isolation ne s'est jamais vue attribuer son groupe.
            </p>
            <?php if ($nextcloudVisibilityResyncReport): ?>
            <p style="margin-top:.75rem;font-size:.85rem">
                <strong><?= $nextcloudVisibilityResyncReport['count'] ?></strong> paire(s) de familles resynchronisée(s).
                <?php if ($nextcloudVisibilityResyncReport['errors']): ?>
                <br><span style="color:var(--danger,#c53030)"><?= count($nextcloudVisibilityResyncReport['errors']) ?> échec(s) :</span>
                <ul>
                    <?php foreach ($nextcloudVisibilityResyncReport['errors'] as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </p>
            <?php endif; ?>
        </div>
