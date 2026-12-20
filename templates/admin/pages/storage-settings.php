        <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:1rem">
            Tant que la facturation du stockage est désactivée, aucun quota n'est restreint —
            activer ce réglage ne verrouille jamais rétroactivement un membre déjà en place sans
            action explicite ici. L'espace perso payant est séparé de l'espace familial partagé
            ci-dessous et vit sur le compte Stripe du payeur, jamais sur la famille.
        </p>
        <form method="POST" action="<?= BASE_URL ?>/admin/storage/settings" class="card" style="padding:1.25rem;max-width:640px"><?= \App\Core\Csrf::field() ?>
            <div class="form-group">
                <label><input type="checkbox" name="storage_billing_enabled" value="1" <?= $storageBillingEnabled ? 'checked' : '' ?>> Activer la facturation du stockage perso</label>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Quota gratuit par membre (Go)</label>
                    <input type="number" name="storage_free_quota_gb" min="0" value="<?= $storageFreeQuotaGb ?>">
                </div>
                <div class="form-group">
                    <label>Quota familial partagé (Go)</label>
                    <input type="number" name="storage_family_quota_gb" min="0" value="<?= $storageFamilyQuotaGb ?>">
                    <label style="font-size:.78rem;display:flex;align-items:center;gap:.3rem;margin-top:.3rem">
                        <input type="checkbox" name="storage_family_quota_unlimited" value="1" <?= $storageFamilyQuotaUnlimited ? 'checked' : '' ?>> Illimité (ignore la valeur ci-dessus)
                    </label>
                </div>
                <div class="form-group">
                    <label>Plafond d'add-ons par membre (Go)</label>
                    <input type="number" name="storage_member_addon_cap_gb" min="0" value="<?= $storageMemberAddonCapGb ?>">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Quota perso — offre gratuite (Go)</label>
                    <input type="number" name="storage_personal_quota_free_gb" min="0" value="<?= $storagePersonalQuotaFreeGb ?>">
                    <small style="color:var(--text-muted)">Appliqué à la place du quota gratuit ci-dessus dès qu'une famille n'est plus en essai/abonnement premium (voir le modèle d'abonnement, onglet Abonnements).</small>
                </div>
                <div class="form-group">
                    <label>Quota familial — offre gratuite (Go)</label>
                    <input type="number" name="storage_family_quota_free_gb" min="0" value="<?= $storageFamilyQuotaFreeGb ?>">
                    <small style="color:var(--text-muted)">Idem, à la place du quota familial ci-dessus.</small>
                </div>
            </div>
            <div class="form-group">
                <label><input type="checkbox" name="storage_nextcloud_files_enabled" value="1" <?= $storageNextcloudFilesEnabled ? 'checked' : '' ?>> Stocker les documents des modules sur Nextcloud (espace familial partagé, Group Folders) au lieu du disque FamilyBoard</label>
                <small style="color:var(--text-muted)">Chaque famille obtient son propre dossier Nextcloud partagé en lecture/écriture à tous ses membres, avec un quota natif indépendant (le réglage « Quota familial partagé » ci-dessus). Nécessite l'app <strong>Group Folders</strong> activée côté serveur Nextcloud. Les documents déjà existants ne sont pas déplacés automatiquement — voir « Migration vers Nextcloud » ci-dessous.</small>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Délai de grâce après impayé (jours)</label>
                    <input type="number" name="storage_grace_days" min="0" max="180" value="<?= $storageGraceDays ?>">
                </div>
                <div class="form-group">
                    <label>Seuil d'alerte capacité vendue/disponible (%)</label>
                    <input type="number" name="storage_capacity_alert_threshold_pct" min="1" max="100" value="<?= $storageCapacityThresholdPct ?>">
                </div>
            </div>
            <div class="form-group">
                <label>Modules exclus du quota familial (cosmétique/avatars)</label>
                <input type="text" name="storage_quota_excluded_modules" value="<?= htmlspecialchars($storageExcludedModules) ?>" placeholder="avatar">
                <small style="color:var(--text-muted)">Liste de slugs de module séparés par des virgules (ex. <code>avatar</code>). Ces fichiers restent comptés dans le détail par module mais jamais dans le quota.</small>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
        </form>
