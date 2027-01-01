        <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:1rem">
            Transfère les documents déjà enregistrés sur le disque FamilyBoard vers le Group
            Folder Nextcloud de leur famille (créé automatiquement si besoin) — le fichier local
            n'est supprimé qu'après confirmation que le contenu est bien arrivé intact sur
            Nextcloud, jamais avant. Rejouable : un fichier déjà migré n'est plus repris par un
            nouveau passage. Nécessite « Stocker les documents des modules sur Nextcloud » activé
            dans Plateforme › Réglages du stockage. Lancez d'abord la simulation.
        </p>
        <div style="display:flex;gap:.6rem;margin-bottom:1.25rem">
            <form method="POST" action="<?= BASE_URL ?>/admin/storage/nextcloud-file-migration"><?= \App\Core\Csrf::field() ?>
                <button type="submit" class="btn btn-secondary btn-sm">▶️ Lancer en simulation</button>
            </form>
            <form method="POST" action="<?= BASE_URL ?>/admin/storage/nextcloud-file-migration" data-on-submit="" data-confirm="Transférer réellement les documents vers Nextcloud ? Chaque fichier local n&#39;est supprimé qu&#39;après confirmation du transfert, jamais avant."><?= \App\Core\Csrf::field() ?>
                <input type="hidden" name="apply" value="1">
                <button type="submit" class="btn btn-primary btn-sm">✅ Appliquer</button>
            </form>
        </div>

        <?php if ($nextcloudFileMigrationReport): ?>
        <div class="card" style="padding:1.25rem">
            <h4 style="margin-top:0"><?= $nextcloudFileMigrationReport['apply'] ? 'Rapport — appliqué' : 'Rapport — simulation' ?></h4>
            <ul style="margin:0 0 1rem;padding-left:1.2rem;font-size:.9rem">
                <li>Fichiers migrés : <?= $nextcloudFileMigrationReport['stats']['migrated'] ?></li>
                <li>Introuvables sur disque (ignorés) : <?= $nextcloudFileMigrationReport['stats']['skipped_missing'] ?></li>
                <li>Échecs : <?= $nextcloudFileMigrationReport['stats']['failed'] ?></li>
                <li>Volume total : <?= number_format($nextcloudFileMigrationReport['stats']['bytes'] / 1024 / 1024, 1, ',', ' ') ?> Mo</li>
            </ul>

            <?php if (!empty($nextcloudFileMigrationReport['failures'])): ?>
            <p style="font-weight:600;margin-bottom:.3rem;color:var(--danger)">Échecs :</p>
            <ul style="margin:0 0 1rem;padding-left:1.2rem;font-size:.9rem">
                <?php foreach ($nextcloudFileMigrationReport['failures'] as $f): ?>
                    <li style="color:var(--danger)"><?= htmlspecialchars($f) ?></li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>

            <details>
                <summary style="cursor:pointer;color:var(--text-muted);font-size:.85rem">Journal détaillé</summary>
                <pre style="font-size:.75rem;white-space:pre-wrap;max-height:300px;overflow-y:auto;background:var(--bg);padding:.75rem;border-radius:6px;margin-top:.5rem"><?= htmlspecialchars(implode("\n", $nextcloudFileMigrationReport['log'])) ?></pre>
            </details>
        </div>
        <?php endif; ?>

        <hr style="margin:1.5rem 0;border-color:var(--border)">
        <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:1rem">
            Corrige, sur le Group Folder lui-même, les fichiers déjà migrés vers Nextcloud avant
            l'introduction d'un nom de fichier et de dossier de module lisibles (upload ou
            migration antérieure à ces correctifs) — ils portent sinon un nom aléatoire et/ou se
            trouvent dans un dossier nommé en anglais (ex. "warranties" au lieu de "garanties"),
            visible tel quel par les membres de la famille dans leur client Nextcloud. Un ancien
            dossier de module devenu vide après déplacement de tout son contenu est supprimé.
            Rejouable : un fichier déjà conforme n'est pas retraité.
            <strong>Ne renommez/déplacez jamais ces fichiers manuellement depuis l'interface
            Nextcloud</strong> : FamilyBoard chercherait ensuite le fichier à son ancien
            emplacement et le perdrait (404) — passez toujours par ce bouton, qui met à jour la
            base en même temps que l'emplacement réel.
        </p>
        <div style="display:flex;gap:.6rem;margin-bottom:1.25rem">
            <form method="POST" action="<?= BASE_URL ?>/admin/storage/nextcloud-file-rename"><?= \App\Core\Csrf::field() ?>
                <button type="submit" class="btn btn-secondary btn-sm">▶️ Lancer en simulation</button>
            </form>
            <form method="POST" action="<?= BASE_URL ?>/admin/storage/nextcloud-file-rename" data-on-submit="" data-confirm="Renommer réellement ces fichiers sur Nextcloud ?"><?= \App\Core\Csrf::field() ?>
                <input type="hidden" name="apply" value="1">
                <button type="submit" class="btn btn-primary btn-sm">✅ Appliquer</button>
            </form>
        </div>

        <?php if ($nextcloudFileRenameReport): ?>
        <div class="card" style="padding:1.25rem">
            <h4 style="margin-top:0"><?= $nextcloudFileRenameReport['apply'] ? 'Rapport — appliqué' : 'Rapport — simulation' ?></h4>
            <ul style="margin:0 0 1rem;padding-left:1.2rem;font-size:.9rem">
                <li>Fichiers déplacés/renommés : <?= $nextcloudFileRenameReport['stats']['renamed'] ?></li>
                <li>Déjà conformes (ignorés) : <?= $nextcloudFileRenameReport['stats']['already_ok'] ?></li>
                <li>Anciens dossiers vidés supprimés : <?= $nextcloudFileRenameReport['stats']['folders_cleaned'] ?></li>
                <li>Échecs : <?= $nextcloudFileRenameReport['stats']['failed'] ?></li>
            </ul>

            <?php if (!empty($nextcloudFileRenameReport['failures'])): ?>
            <p style="font-weight:600;margin-bottom:.3rem;color:var(--danger)">Échecs :</p>
            <ul style="margin:0 0 1rem;padding-left:1.2rem;font-size:.9rem">
                <?php foreach ($nextcloudFileRenameReport['failures'] as $f): ?>
                    <li style="color:var(--danger)"><?= htmlspecialchars($f) ?></li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>

            <details>
                <summary style="cursor:pointer;color:var(--text-muted);font-size:.85rem">Journal détaillé</summary>
                <pre style="font-size:.75rem;white-space:pre-wrap;max-height:300px;overflow-y:auto;background:var(--bg);padding:.75rem;border-radius:6px;margin-top:.5rem"><?= htmlspecialchars(implode("\n", $nextcloudFileRenameReport['log'])) ?></pre>
            </details>
        </div>
        <?php endif; ?>

        <hr style="margin:1.5rem 0;border-color:var(--border)">
        <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:1rem">
            Rattrape immédiatement les membres déjà provisionnés LDAP mais jamais ajoutés au
            groupe Nextcloud de leur famille (ex. provisionnés avant l'activation du backend
            fichiers) — sans effet destructif, sans attendre qu'un document soit enregistré.
        </p>
        <form method="POST" action="<?= BASE_URL ?>/admin/storage/nextcloud-group-resync"><?= \App\Core\Csrf::field() ?>
            <button type="submit" class="btn btn-secondary btn-sm">🔄 Resynchroniser les groupes Nextcloud</button>
        </form>
        <?php if ($nextcloudGroupResyncReport): ?>
        <div class="card" style="padding:1.25rem;margin-top:1rem">
            <p style="margin:0">Familles traitées : <?= $nextcloudGroupResyncReport['count'] ?></p>
            <?php if (!empty($nextcloudGroupResyncReport['errors'])): ?>
            <p style="font-weight:600;margin:.75rem 0 .3rem;color:var(--danger)">Échecs :</p>
            <ul style="margin:0;padding-left:1.2rem;font-size:.9rem">
                <?php foreach ($nextcloudGroupResyncReport['errors'] as $e): ?>
                    <li style="color:var(--danger)"><?= htmlspecialchars($e) ?></li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </div>
        <?php endif; ?>
