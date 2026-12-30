<?php
namespace App\Core;

/**
 * Journal d'audit de /admin : qui a fait quoi, quand, depuis quelle IP.
 *
 * Deux sources d'entrées :
 *  - automatique : toute requête POST vers /admin (AdminBaseController::requireSuperAdmin), avec les
 *    champs du formulaire après masquage des secrets (mots de passe, clés d'API, jetons, codes) ;
 *  - explicite : connexions (réussies, échouées, verrouillées), 2FA, gestion des comptes, impersonation,
 *    exports de données — AdminAudit::record().
 * Ce qui n'est PAS enregistré : l'ancienne valeur d'un réglage (on garde les champs envoyés, pas un
 * différentiel avant/après).
 * Écriture seule : aucune route ne modifie ni ne supprime une entrée ; purge automatique à 24 mois (cron).
 */
class AdminAudit
{
    public const RETENTION_MONTHS = 24;
    private const SECRET_KEY = '/pass|secret|token|key|csrf|code|authorization|credential|hash/i';

    /** Libellé lisible des actions les plus courantes (sinon : nom de la méthode). */
    private const LABELS = [
        'blockUser' => 'Blocage d\'un utilisateur', 'unblockUser' => 'Déblocage d\'un utilisateur',
        'deleteUserAccount' => 'Suppression d\'un compte', 'purgeDeletedUser' => 'Purge définitive d\'un compte supprimé',
        'resendDeletedUserReport' => 'Renvoi du rapport de suppression', 'impersonate' => 'Impersonation d\'un utilisateur',
        'setUserStorageUnlimited' => 'Stockage illimité (membre)', 'setUserNextcloudUsername' => 'Identifiant Nextcloud d\'un membre',
        'setFamilyStorageUnlimited' => 'Stockage illimité (famille)', 'updateFamilyFreeTierOverrides' => 'Offre gratuite d\'une famille',
        'grantManualSubscription' => 'Attribution manuelle d\'un abonnement', 'revokeManualSubscription' => 'Retrait d\'un abonnement manuel',
        'restartFamilyTrial' => 'Relance d\'un essai', 'refundCharge' => 'Remboursement',
        'savePlan' => 'Enregistrement d\'un plan', 'deactivatePlan' => 'Désactivation d\'un plan',
        'saveStorageProduct' => 'Enregistrement d\'un palier de stockage', 'deactivateStorageProduct' => 'Désactivation d\'un palier de stockage',
        'updateSubscriptionSettings' => 'Réglages de facturation', 'updateStripeSettings' => 'Clés Stripe',
        'updateUrssafSettings' => 'Réglages du rapport URSSAF', 'sendUrssafReportNow' => 'Envoi du rapport URSSAF',
        'updateReferralSettings' => 'Réglages du parrainage', 'updateSmtp' => 'Configuration SMTP', 'testSmtp' => 'Test SMTP',
        'sendTestEmail' => 'E-mail de test', 'updateMeteoFranceKey' => 'Clé Météo-France', 'updateTavilyKey' => 'Clé Tavily',
        'updateVaultwardenSettings' => 'Réglages Vaultwarden', 'updateOllamaSettings' => 'Réglages Ollama',
        'updateAiProvider' => 'Fournisseur d\'IA', 'updateOneMinSettings' => 'Réglages 1min.ai', 'updateGithubSettings' => 'Réglages GitHub',
        'updateStorageInfraSettings' => 'Connexions LDAP / Synology / Nextcloud', 'updateStorageSettings' => 'Réglages du stockage',
        'updateTwoFactorPolicy' => 'Politique 2FA des utilisateurs', 'addIp' => 'Blocage d\'une IP', 'deleteIp' => 'Déblocage d\'une IP',
        'platformUpdate' => 'Mise à jour de la plateforme', 'runStorageBackfill' => 'Rattrapage des fichiers',
        'runNextcloudFileMigration' => 'Migration des fichiers vers Nextcloud', 'runNextcloudFileRename' => 'Renommage des fichiers Nextcloud',
        'resyncNextcloudGroups' => 'Resynchronisation des groupes Nextcloud', 'migrateLegacyUsersToLdap' => 'Migration des comptes vers LDAP',
        'resyncLdapRoles' => 'Resynchronisation des rôles LDAP', 'auditLdapConsistency' => 'Vérification de cohérence LDAP',
        'runUserActivityBackfill' => 'Reconstitution du journal d\'activité des membres',
        'sendSystemNotification' => 'Envoi d\'une notification système', 'createAnnouncement' => 'Création d\'une annonce',
        'updateAnnouncement' => 'Modification d\'une annonce', 'publishAnnouncement' => 'Publication d\'une annonce',
        'deleteAnnouncement' => 'Suppression d\'une annonce', 'sendNewsletterCampaign' => 'Envoi d\'une newsletter',
        'replyTicket' => 'Réponse à un ticket', 'closeTicket' => 'Clôture d\'un ticket', 'reopenTicket' => 'Réouverture d\'un ticket',
        'publishTicketFix' => 'Publication d\'un correctif IA', 'updateLegalContent' => 'Modification d\'un texte légal',
        'updateProfile' => 'Modification du profil administrateur', 'exportFamilyData' => 'Export RGPD d\'une famille',
        'updateMaintenanceMode' => 'Mode maintenance', 'updateSeasonTheme' => 'Thème de saison', 'runCheck' => 'Test d\'une intégration',
    ];

    /** @param array|null $actor remplace le compte courant (connexion, bootstrap : pas encore de session) */
    public static function record(string $action, string $summary, ?string $targetType = null, ?string $targetId = null, array $details = [], string $result = 'ok', ?array $actor = null): void
    {
        try {
            $acc = $actor ?? AdminAuth::current();
            $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
            Database::execute(
                'INSERT INTO admin_audit_log (admin_id, admin_username, role, action, summary, method, path, target_type, target_id, details, result, ip, user_agent)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [
                    $acc['id'] ?? null, mb_substr((string)($acc['username'] ?? ''), 0, 100), (string)($acc['role'] ?? ''),
                    mb_substr($action, 0, 100), mb_substr($summary, 0, 500), mb_substr((string)($_SERVER['REQUEST_METHOD'] ?? ''), 0, 8),
                    mb_substr($path, 0, 300), $targetType, $targetId !== null ? mb_substr($targetId, 0, 40) : null,
                    $details ? mb_substr(json_encode($details, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), 0, 4000) : null,
                    $result, ClientIp::resolve(), AdminAuth::userAgent(),
                ]
            );
        } catch (\Throwable $e) {
            // Un journal en panne ne doit pas bloquer l'administration, mais ça se voit dans les logs serveur.
            error_log('AdminAudit::record failed: ' . $e->getMessage());
        }
    }

    /** Entrée automatique d'une requête POST (voir AdminBaseController). */
    public static function recordRequest(string $method, string $result = 'ok'): void
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
        $targetType = null; $targetId = null;
        // /admin/<ressource>/<id>/… : ressource et identifiant numérique éventuel.
        if (preg_match('#^(?:.*?)/admin/([a-z-]+)(?:/(\d+))?#', $path, $m)) {
            $targetType = $m[1]; $targetId = $m[2] ?? null;
        }
        $label = self::LABELS[$method] ?? ucfirst(trim(preg_replace('/(?<!^)[A-Z]/', ' $0', $method)));
        self::record($method, $label . ($result === 'denied' ? ' — REFUSÉ (permission insuffisante)' : ''), $targetType, $targetId, self::redact($_POST), $result);
    }

    /** Masque les valeurs sensibles et borne la taille des champs enregistrés. */
    public static function redact(array $params): array
    {
        $out = [];
        foreach (array_slice($params, 0, 40, true) as $k => $v) {
            if (preg_match(self::SECRET_KEY, (string)$k)) {
                $out[$k] = ($v === '' || $v === null) ? '' : '••• (valeur masquée)';
            } elseif (is_array($v)) {
                $out[$k] = self::redact($v);
            } else {
                $s = (string)$v;
                $out[$k] = mb_strlen($s) > 200 ? mb_substr($s, 0, 200) . '…' : $s;
            }
        }
        return $out;
    }

    /** @return array{0:string,1:array} clause WHERE et paramètres pour les filtres de la page. */
    private static function where(array $f): array
    {
        $w = ['1=1']; $a = [];
        if (!empty($f['admin_id'])) { $w[] = 'admin_id = ?'; $a[] = (int)$f['admin_id']; }
        if (!empty($f['result']) && in_array($f['result'], ['ok', 'denied', 'failed'], true)) { $w[] = 'result = ?'; $a[] = $f['result']; }
        if (!empty($f['q'])) {
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $w[] = '(action LIKE ? OR summary LIKE ? OR details LIKE ? OR target_id = ? OR path LIKE ?)';
            array_push($a, $like, $like, $like, $f['q'], $like);
        }
        if (!empty($f['from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['from'])) { $w[] = 'created_at >= ?'; $a[] = $f['from'] . ' 00:00:00'; }
        if (!empty($f['to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['to'])) { $w[] = 'created_at < ? + INTERVAL 1 DAY'; $a[] = $f['to']; }
        return [implode(' AND ', $w), $a];
    }

    public static function search(array $filters, int $limit, int $offset): array
    {
        [$w, $a] = self::where($filters);
        return Database::fetchAll("SELECT * FROM admin_audit_log WHERE $w ORDER BY id DESC LIMIT " . (int)$limit . ' OFFSET ' . (int)$offset, $a);
    }

    public static function count(array $filters): int
    {
        [$w, $a] = self::where($filters);
        return (int)(Database::fetch("SELECT COUNT(*) c FROM admin_audit_log WHERE $w", $a)['c'] ?? 0);
    }

    public static function purgeOld(): int
    {
        return Database::execute('DELETE FROM admin_audit_log WHERE created_at < UTC_TIMESTAMP() - INTERVAL ? MONTH', [self::RETENTION_MONTHS])
            + Database::execute('DELETE FROM admin_sessions WHERE (revoked_at IS NOT NULL AND revoked_at < UTC_TIMESTAMP() - INTERVAL 90 DAY) OR last_seen_at < UTC_TIMESTAMP() - INTERVAL 90 DAY');
    }
}
