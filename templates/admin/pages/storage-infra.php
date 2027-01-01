        <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:1rem">
            Les comptes des membres dépendent toujours du Serveur LDAP Synology (identité) ;
            le stockage perso et familial peut ensuite être poussé vers Synology et/ou
            Nextcloud au choix — les deux peuvent être actifs en même temps (Nextcloud
            reconnaît le même compte via sa propre configuration LDAP côté NAS, FamilyBoard ne
            fait que lui pousser le quota en plus). Mots de passe chiffrés en base, jamais
            journalisés en clair. Tant que rien n'est activé ci-dessous, rien n'est
            provisionné : la comptabilité applicative (quota, consommation) continue de
            fonctionner indépendamment.
        </p>
        <form method="POST" action="<?= BASE_URL ?>/admin/storage/infra" class="card" style="padding:1.25rem;max-width:640px"><?= \App\Core\Csrf::field() ?>
            <div class="form-group">
                <label><input type="checkbox" name="storage_ldap_enabled" value="1" <?= $storageLdapEnabled ? 'checked' : '' ?>> Activer les comptes LDAP (Serveur LDAP Synology)</label>
            </div>
            <div class="form-group">
                <label>Groupe LDAP (posixGroup) des membres FamilyBoard</label>
                <input type="text" name="storage_ldap_group" value="<?= htmlspecialchars($storageLdapGroup) ?>" placeholder="familyboard">
            </div>
            <div class="form-group">
                <label>Backend(s) de quota de stockage</label>
                <label style="font-weight:normal;display:block"><input type="checkbox" name="storage_quota_backends[]" value="synology" <?= in_array('synology', $storageQuotaBackends, true) ? 'checked' : '' ?>> Synology (quota DSM par dossier partagé)</label>
                <label style="font-weight:normal;display:block"><input type="checkbox" name="storage_quota_backends[]" value="nextcloud" <?= in_array('nextcloud', $storageQuotaBackends, true) ? 'checked' : '' ?>> Nextcloud (quota via l'API OCS)</label>
            </div>

            <h4 style="margin-top:0">LDAP</h4>
            <div class="form-group">
                <label>Hôte (ex. ldaps://ldap.example.com:636)</label>
                <input type="text" name="ldap_host" value="<?= htmlspecialchars($storageSettings['ldap_host'] ?? '') ?>" autocomplete="off">
            </div>
            <div class="form-group">
                <label>DN de connexion (bind DN)</label>
                <input type="text" name="ldap_bind_dn" value="<?= htmlspecialchars($storageSettings['ldap_bind_dn'] ?? '') ?>" autocomplete="off">
            </div>
            <div class="form-group">
                <label>Mot de passe</label>
                <?php if (!empty($storageSettings['ldap_bind_password'])): ?>
                    <input type="text" value="•••••••••••••• (enregistré)" disabled>
                    <details style="margin-top:.4rem">
                        <summary style="cursor:pointer;font-size:.8rem;color:var(--text-muted)">Changer le mot de passe</summary>
                        <input type="password" name="ldap_bind_password" placeholder="Nouveau mot de passe" autocomplete="new-password" style="margin-top:.5rem">
                    </details>
                <?php else: ?>
                    <input type="password" name="ldap_bind_password" autocomplete="new-password">
                <?php endif; ?>
            </div>
            <div class="form-group">
                <label>DN de base</label>
                <input type="text" name="ldap_base_dn" value="<?= htmlspecialchars($storageSettings['ldap_base_dn'] ?? '') ?>" autocomplete="off" placeholder="dc=example,dc=com">
                <small style="color:var(--text-muted)">La détection d'un compte/groupe déjà existant cherche dans tout l'arbre sous ce DN — inutile de connaître le conteneur exact pour ça.</small>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Conteneur de création des comptes (optionnel)</label>
                    <input type="text" name="storage_ldap_people_dn" value="<?= htmlspecialchars($storageLdapPeopleDn) ?>" autocomplete="off" placeholder="cn=users,dc=example,dc=com (vide = DN de base)">
                </div>
                <div class="form-group">
                    <label>Conteneur de création des groupes (optionnel)</label>
                    <input type="text" name="storage_ldap_groups_dn" value="<?= htmlspecialchars($storageLdapGroupsDn) ?>" autocomplete="off" placeholder="cn=group,dc=example,dc=com (vide = DN de base)">
                </div>
            </div>
            <p style="color:var(--text-muted);font-size:.8rem;margin-top:-.5rem">
                À renseigner seulement si une <strong>création</strong> de compte échoue parce que le serveur exige un conteneur dédié (ex. le Serveur LDAP Synology place ses comptes sous "cn=users,&lt;DN de base&gt;"). Sans effet sur la détection d'un compte déjà existant.
            </p>
            <?php if (!empty($storageSettings['ldap_host'])): ?>
            <div style="margin-bottom:1rem">
                <button type="button" class="btn btn-secondary btn-sm" data-on-click="testStorageConnection('ldap')">🔌 Tester la connexion LDAP</button>
                <div id="storage-ldap-test-result" style="margin-top:.5rem"></div>
            </div>
            <div style="margin-bottom:1rem;padding:.75rem;border:1px solid var(--border);border-radius:6px">
                <label style="display:block;margin-bottom:.4rem">Tester un compte (recherche un uid existant, sans son mot de passe)</label>
                <div style="display:flex;gap:.5rem">
                    <input type="text" id="storage-ldap-account-username" placeholder="ex. camille" style="flex:1">
                    <button type="button" class="btn btn-secondary btn-sm" data-on-click="testStorageLdapAccount()">🔎 Tester</button>
                </div>
                <div id="storage-ldap-account-test-result" style="margin-top:.5rem"></div>
            </div>
            <?php endif; ?>

            <h4>Synology (quotas)</h4>
            <div class="form-group">
                <label>URL du DSM (ex. https://nas.example.com:5001)</label>
                <input type="text" name="synology_url" value="<?= htmlspecialchars($storageSettings['synology_url'] ?? '') ?>" autocomplete="off">
            </div>
            <div class="form-group">
                <label>Nom d'utilisateur</label>
                <input type="text" name="synology_username" value="<?= htmlspecialchars($storageSettings['synology_username'] ?? '') ?>" autocomplete="off">
            </div>
            <div class="form-group">
                <label>Mot de passe</label>
                <?php if (!empty($storageSettings['synology_password'])): ?>
                    <input type="text" value="•••••••••••••• (enregistré)" disabled>
                    <details style="margin-top:.4rem">
                        <summary style="cursor:pointer;font-size:.8rem;color:var(--text-muted)">Changer le mot de passe</summary>
                        <input type="password" name="synology_password" placeholder="Nouveau mot de passe" autocomplete="new-password" style="margin-top:.5rem">
                    </details>
                <?php else: ?>
                    <input type="password" name="synology_password" autocomplete="new-password">
                <?php endif; ?>
            </div>
            <div class="form-group">
                <label>Dossier partagé (quotas par membre)</label>
                <input type="text" name="synology_shared_folder" value="<?= htmlspecialchars($storageSettings['synology_shared_folder'] ?? '') ?>" autocomplete="off">
            </div>
            <?php if (!empty($storageSettings['synology_url'])): ?>
            <div style="margin-bottom:1rem">
                <button type="button" class="btn btn-secondary btn-sm" data-on-click="testStorageConnection('synology')">🔌 Tester la connexion Synology</button>
                <div id="storage-synology-test-result" style="margin-top:.5rem"></div>
            </div>
            <?php endif; ?>

            <h4>Nextcloud (quotas)</h4>
            <div class="form-group">
                <label>URL de l'instance (ex. https://cloud.example.com)</label>
                <input type="text" name="nextcloud_url" value="<?= htmlspecialchars($storageSettings['nextcloud_url'] ?? '') ?>" autocomplete="off">
            </div>
            <div class="form-group">
                <label>Utilisateur administrateur</label>
                <input type="text" name="nextcloud_admin_user" value="<?= htmlspecialchars($storageSettings['nextcloud_admin_user'] ?? '') ?>" autocomplete="off">
            </div>
            <div class="form-group">
                <label>Mot de passe</label>
                <small style="color:var(--text-muted);display:block;margin-bottom:.3rem">
                    Le <strong>vrai</strong> mot de passe du compte, PAS un mot de passe d'application : Nextcloud exige
                    une confirmation de mot de passe récente pour créer/gérer les groupes et les Group Folders
                    familiaux, confirmation qu'un mot de passe d'application ne peut jamais fournir (toutes ces
                    actions échoueraient silencieusement avec "Password confirmation is required").
                </small>
                <?php if (!empty($storageSettings['nextcloud_admin_password'])): ?>
                    <input type="text" value="•••••••••••••• (enregistré)" disabled>
                    <details style="margin-top:.4rem">
                        <summary style="cursor:pointer;font-size:.8rem;color:var(--text-muted)">Changer le mot de passe</summary>
                        <input type="password" name="nextcloud_admin_password" placeholder="Nouveau mot de passe" autocomplete="new-password" style="margin-top:.5rem">
                    </details>
                <?php else: ?>
                    <input type="password" name="nextcloud_admin_password" autocomplete="new-password">
                <?php endif; ?>
            </div>
            <div class="form-group">
                <label><input type="checkbox" name="nextcloud_calendar_sync_enabled" value="1" <?= $nextcloudCalendarSyncEnabled ? 'checked' : '' ?>> Synchroniser le calendrier (événements, garde alternée, congés) vers Nextcloud, à sens unique</label>
                <small style="color:var(--text-muted)">Pousse vers un calendrier "familyboard" dédié, possédé par le membre lui-même (jamais le compte technique ci-dessus) — jamais l'inverse, aucune écriture depuis Nextcloud ne revient dans FamilyBoard. Nécessite les comptes LDAP activés ci-dessus, et que chaque membre ait connecté son espace de stockage (réglages personnels) — sans quoi il est simplement ignoré jusqu'à ce qu'il le fasse.</small>
            </div>
            <div class="form-group">
                <label><input type="checkbox" name="nextcloud_contacts_sync_enabled" value="1" <?= $nextcloudContactsSyncEnabled ? 'checked' : '' ?>> Synchroniser les contacts vers Nextcloud, à sens unique</label>
                <small style="color:var(--text-muted)">Pousse vers un carnet d'adresses "familyboard" unique par famille, partagé entre tous ses membres — possédé par le fondateur de la famille une fois qu'il a connecté son espace de stockage (jamais le compte technique ci-dessus). Tant que le fondateur n'a pas connecté son espace, toute la famille est simplement ignorée.</small>
            </div>
            <?php if (!empty($storageSettings['nextcloud_url'])): ?>
            <div style="margin-bottom:1rem;display:flex;gap:.5rem;flex-wrap:wrap">
                <button type="button" class="btn btn-secondary btn-sm" data-on-click="testStorageConnection('nextcloud')">🔌 Tester la connexion Nextcloud (OCS)</button>
                <button type="button" class="btn btn-secondary btn-sm" data-on-click="testStorageConnection('nextcloud-caldav')">🔌 Tester l'accès calendrier (CalDAV)</button>
                <button type="button" class="btn btn-secondary btn-sm" data-on-click="testStorageConnection('nextcloud-carddav')">🔌 Tester l'accès contacts (CardDAV)</button>
            </div>
            <div id="storage-nextcloud-test-result" style="margin-bottom:.5rem"></div>
            <div id="storage-nextcloud-caldav-test-result" style="margin-bottom:.5rem"></div>
            <div id="storage-nextcloud-carddav-test-result" style="margin-bottom:1rem"></div>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
        </form>
