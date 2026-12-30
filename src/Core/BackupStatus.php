<?php
namespace App\Core;

/**
 * État des sauvegardes, écrit par scripts/backup.sh et scripts/restore-drill.sh dans storage/backup_status.json et affiché
 * dans /admin (Configuration, alertes). Sans ce contrôle, une sauvegarde qui échoue en silence ne se voit qu'au jour où l'on
 * en a besoin.
 *
 * evaluate() est pur (aucun accès disque ni base) pour être testé : tests/BackupStatusTest.php.
 */
class BackupStatus
{
    public const OK = 'ok';
    public const WARN = 'warn';
    public const FAIL = 'fail';

    /** Au-delà de ces durées sans sauvegarde réussie : avertissement, puis échec. */
    public const STALE_WARN_HOURS = 30;
    public const STALE_FAIL_HOURS = 72;
    /** Au-delà : l'exercice de restauration est jugé trop ancien. */
    public const DRILL_STALE_DAYS = 40;

    public static function path(): string
    {
        return BASE_PATH . '/storage/backup_status.json';
    }

    /** Contenu du fichier d'état, ou null s'il n'existe pas (aucune sauvegarde jamais faite) ou est illisible. */
    public static function read(?string $path = null): ?array
    {
        $path ??= self::path();
        if (!is_file($path)) return null;
        $data = json_decode((string)@file_get_contents($path), true);
        return is_array($data) ? $data : null;
    }

    /**
     * @return list<array{label:string,status:string,detail:string,fix:?string}>
     */
    public static function evaluate(?array $s, ?int $now = null): array
    {
        $now ??= time();
        $rows = [];
        $add = function (string $label, string $status, string $detail, ?string $fix = null) use (&$rows) {
            $rows[] = ['label' => $label, 'status' => $status, 'detail' => $detail, 'fix' => $fix];
        };
        $fixInstall = 'Installer la sauvegarde : voir docs/SAUVEGARDE.md (scripts/backup.sh + cron).';

        if ($s === null || empty($s['last_success_at'])) {
            $detail = $s === null ? 'Aucune sauvegarde n\'a jamais été enregistrée sur ce serveur.'
                : 'Aucune sauvegarde réussie. Dernière tentative : ' . ($s['last_attempt_at'] ?? '?') . (!empty($s['error']) ? ' (' . $s['error'] . ')' : '') . '.';
            $add('Dernière sauvegarde', self::FAIL, $detail, $fixInstall);
        } else {
            $age = $now - (int)strtotime((string)$s['last_success_at']);
            $hours = (int)floor($age / 3600);
            $when = 'il y a ' . ($hours < 48 ? $hours . ' h' : (int)floor($hours / 24) . ' j') . ' (' . $s['last_success_at'] . ')';
            $status = $hours > self::STALE_FAIL_HOURS ? self::FAIL : ($hours > self::STALE_WARN_HOURS ? self::WARN : self::OK);
            $add('Dernière sauvegarde réussie', $status, ucfirst($when), $status === self::OK ? null : 'Vérifier la tâche planifiée (cron) et le journal de scripts/backup.sh.');

            // Dernière tentative en échec, plus récente que le dernier succès
            if (isset($s['last_ok']) && $s['last_ok'] === false && strtotime((string)($s['last_attempt_at'] ?? '')) > strtotime((string)$s['last_success_at'])) {
                $bad = array_filter($s['components'] ?? [], fn ($c) => ($c['status'] ?? '') === 'echec');
                $names = implode(' ; ', array_map(fn ($c) => ($c['name'] ?? '?') . ' : ' . ($c['detail'] ?? ''), $bad));
                $add('Dernière tentative', self::FAIL, 'En échec (' . ($s['last_attempt_at'] ?? '?') . ') ' . ($names !== '' ? '— ' . $names : ''), 'Corriger puis relancer scripts/backup.sh.');
            }
        }

        if ($s !== null) {
            // La clé de chiffrement applicative est-elle dans la sauvegarde ?
            $keyOk = ($s['key_source'] ?? 'none') !== 'none';
            $add('Clé de chiffrement sauvegardée', $keyOk ? self::OK : self::FAIL,
                $keyOk ? 'Source « ' . $s['key_source'] . ' », empreinte ' . ($s['key_fingerprint'] ?? '?') . '.' : 'Aucune clé trouvée : mot de passe LDAP et secrets 2FA illisibles après une restauration.',
                $keyOk ? null : 'Définir APP_ENCRYPTION_KEY (config.local.php) puis relancer la sauvegarde.');

            $off = $s['offsite'] ?? 'ignore';
            $add('Copie hors site', $off === 'ok' ? self::OK : ($off === 'echec' ? self::FAIL : self::WARN),
                $off === 'ok' ? 'Dernière copie réussie.' : ($off === 'echec' ? 'La commande de copie a échoué.' : 'Non configurée : les sauvegardes restent sur ce serveur.'),
                $off === 'ok' ? null : 'Renseigner OFFSITE_CMD dans /etc/familyboard/backup.env (voir docs/SAUVEGARDE.md).');

            if (empty($s['encrypted'])) {
                $add('Chiffrement des sauvegardes', self::FAIL, 'Les sauvegardes ne sont PAS chiffrées.', 'Définir BACKUP_PASSPHRASE_FILE et retirer BACKUP_ALLOW_PLAINTEXT.');
            }

            // Exercice de restauration
            if (empty($s['last_drill_at'])) {
                $add('Exercice de restauration', self::WARN, 'Jamais effectué : une sauvegarde non testée n\'est pas une garantie.', 'Lancer scripts/restore-drill.sh puis le planifier chaque mois.');
            } elseif (($s['last_drill_ok'] ?? false) !== true) {
                $add('Exercice de restauration', self::FAIL, 'Le dernier exercice a ÉCHOUÉ (' . $s['last_drill_at'] . ') : ' . ($s['last_drill_detail'] ?? ''), 'Corriger avant d\'avoir besoin de restaurer.');
            } else {
                $days = (int)floor(($now - (int)strtotime((string)$s['last_drill_at'])) / 86400);
                $add('Exercice de restauration', $days > self::DRILL_STALE_DAYS ? self::WARN : self::OK,
                    'Réussi il y a ' . $days . ' j (' . $s['last_drill_at'] . ').', $days > self::DRILL_STALE_DAYS ? 'Relancer scripts/restore-drill.sh (mensuel).' : null);
            }
        }
        return $rows;
    }
}
