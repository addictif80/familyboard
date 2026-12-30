<?php
namespace App\Core;

use App\Models\AppSetting;
use App\Models\FamilySubscription;
use App\Models\SmtpSettings;

/**
 * Vérification de configuration de la plateforme (Plateforme › Vérification) : réglages manquants ou
 * dangereux, regroupés par thème, chacun avec un statut (ok / à surveiller / à corriger), le constat
 * et la marche à suivre. Lecture seule, sans appel réseau (les tests de services sont dans le centre
 * de connectivité).
 */
class ConfigCheck
{
    public const OK = 'ok';
    public const WARN = 'warn';
    public const FAIL = 'fail';

    /** @return list<array{group:string,label:string,status:string,detail:string,fix:?string,url:?string}> */
    public static function run(): array
    {
        $rows = [];
        $add = function (string $group, string $label, string $status, string $detail, ?string $fix = null, ?string $page = null) use (&$rows) {
            $rows[] = ['group' => $group, 'label' => $label, 'status' => $status, 'detail' => $detail, 'fix' => $fix, 'url' => $page ? AdminPages::url($page) : null];
        };

        // ── Serveur ──
        $add('Serveur', 'Version de PHP', version_compare(PHP_VERSION, '8.1.0', '>=') ? self::OK : self::FAIL, 'PHP ' . PHP_VERSION, version_compare(PHP_VERSION, '8.1.0', '>=') ? null : 'Passer à PHP 8.1 ou supérieur.');
        $need = ['pdo_mysql' => 'base de données', 'mbstring' => 'textes', 'curl' => 'appels externes', 'openssl' => 'chiffrement', 'zip' => 'exports de données'];
        $missing = array_keys(array_filter($need, fn($why, $ext) => !extension_loaded($ext), ARRAY_FILTER_USE_BOTH));
        $add('Serveur', 'Extensions PHP requises', $missing ? self::FAIL : self::OK, $missing ? 'Manquantes : ' . implode(', ', $missing) : 'Toutes présentes (' . implode(', ', array_keys($need)) . ')', $missing ? 'Installer les extensions PHP manquantes.' : null);
        if (StorageProvisionerFactory::ldapEnabled() && !extension_loaded('ldap')) {
            $add('Serveur', 'Extension LDAP', self::FAIL, "L'intégration LDAP est activée mais l'extension PHP « ldap » est absente.", 'Installer php-ldap.');
        }
        $app = APP_DEBUG;
        $add('Serveur', 'Mode debug', $app ? self::FAIL : self::OK, $app ? 'APP_DEBUG est actif : les messages d\'erreur détaillés (requêtes SQL, chemins) sont renvoyés au navigateur.' : 'Désactivé', $app ? 'Retirer APP_DEBUG=1 de l\'environnement.' : null);
        $pinned = Url::configured();
        $https = Url::isHttps() || ($pinned !== null && str_starts_with($pinned, 'https://'));
        $add('Serveur', 'HTTPS', $https ? self::OK : self::WARN, $https ? 'Connexion sécurisée détectée.' : 'Cette requête n\'est pas en HTTPS (et APP_URL n\'indique pas https).', $https ? null : 'Servir l\'application en HTTPS uniquement.');
        // Sans APP_URL, les liens des e-mails (réinitialisation de mot de passe, invitations) reprennent l'hôte choisi par le visiteur.
        $add('Serveur', 'APP_URL (adresse publique)', $pinned !== null ? self::OK : self::WARN,
            $pinned !== null ? 'Adresse publique fixée : ' . $pinned . ' (utilisée pour tous les liens des e-mails et des partages).'
                : 'Non définie : les liens des e-mails sont construits avec l\'en-tête Host envoyé par le visiteur, qui peut être falsifié pour détourner un lien de réinitialisation de mot de passe.',
            $pinned !== null ? null : 'Définir APP_URL (ex. https://board.example) dans config.local.php ou l\'environnement.');
        foreach (['storage' => BASE_PATH . '/storage', 'uploads' => BASE_PATH . '/public/uploads'] as $name => $dir) {
            if (!is_dir($dir)) { $add('Serveur', "Dossier $name", self::WARN, 'Dossier absent : ' . basename($dir), null); continue; }
            $add('Serveur', "Dossier $name", is_writable($dir) ? self::OK : self::FAIL, is_writable($dir) ? 'Accessible en écriture' : 'Non accessible en écriture : les envois de fichiers échoueront.', is_writable($dir) ? null : "Donner les droits d'écriture à l'utilisateur du serveur web sur $name/.");
        }
        $total = @disk_total_space(BASE_PATH); $free = @disk_free_space(BASE_PATH);
        if ($total) {
            $freePct = $free / $total * 100;
            $add('Serveur', 'Espace disque', $freePct < 10 ? self::FAIL : ($freePct < 20 ? self::WARN : self::OK), round($freePct) . ' % libre (' . PlatformHealth::formatBytes((int)$free) . ' sur ' . PlatformHealth::formatBytes((int)$total) . ')', $freePct < 20 ? 'Libérer de l\'espace ou agrandir le volume.' : null, 'statistiques/stockage');
        }

        // ── Réseau : IP réelle des visiteurs derrière le reverse proxy ──
        $d = ClientIp::diagnostic();
        $hasFwd = $d['forwarded_for'] !== '' || $d['real_ip'] !== '';
        if ($d['remote_addr'] === '') {
            $add('Réseau', 'Adresse IP des visiteurs', self::OK, 'Non évaluable en ligne de commande.');
        } elseif ($hasFwd && !$d['remote_trusted']) {
            $add('Réseau', 'Adresse IP des visiteurs', self::FAIL,
                "Des en-têtes de transfert arrivent (X-Forwarded-For : {$d['forwarded_for']}) mais la connexion vient de {$d['remote_addr']}, qui n'est pas un proxy de confiance : ils sont ignorés et tous les visiteurs apparaissent avec la même adresse (verrouillage de connexion, blocage d'IP et appareils connectés faussés).",
                "Ajouter l'IP de nginx proxy manager à TRUSTED_PROXIES (ex. TRUSTED_PROXIES=\"{$d['remote_addr']}\").");
        } elseif (!$hasFwd && $d['remote_trusted'] && $d['remote_addr'] !== '127.0.0.1' && $d['remote_addr'] !== '::1') {
            $add('Réseau', 'Adresse IP des visiteurs', self::WARN,
                "La connexion vient du proxy {$d['remote_addr']} sans X-Forwarded-For ni X-Real-IP : l'IP réelle ne peut pas être connue.",
                'Dans nginx proxy manager, laisser les en-têtes de transfert activés (défaut) pour cet hôte.');
        } else {
            $add('Réseau', 'Adresse IP des visiteurs', self::OK,
                'Votre IP vue par l\'application : ' . ($d['resolved'] ?: '—') . ' (connexion TCP : ' . $d['remote_addr'] . ($d['remote_trusted'] ? ', proxy de confiance' : ', accès direct') . ').');
        }
        $geoDb = GeoIp::dbPath();
        $add('Réseau', 'Lieu des connexions (GeoIP)', $geoDb ? self::OK : self::WARN,
            $geoDb ? 'Base locale : ' . basename($geoDb) . ' (mise à jour le ' . date('d/m/Y', (int)filemtime($geoDb)) . ').'
                   : "Aucune base GeoLite2 : les appareils connectés des utilisateurs s'affichent sans lieu (IP et appareil seulement).",
            $geoDb ? null : 'Facultatif : déposer GeoLite2-City.mmdb (compte MaxMind gratuit) dans storage/geoip/, ou faire poser des en-têtes X-Geo-Country / X-Geo-City par le proxy.');

        // ── Sécurité ──
        $key = defined('APP_ENCRYPTION_KEY') && APP_ENCRYPTION_KEY !== '';
        $add('Sécurité', 'Clé de chiffrement (APP_KEY)', $key ? self::OK : self::WARN, $key ? 'Définie dans l\'environnement.' : 'Non définie : une clé est générée dans storage/app_key.bin. Si ce dossier est supprimé, les secrets 2FA et mots de passe d\'intégrations déjà chiffrés deviennent illisibles.', $key ? null : 'Définir APP_KEY (config.local.php ou variable d\'environnement) et sauvegarder la clé.');
        // Secrets enregistrés dans /admin (jetons, mots de passe, clés d'API) : chiffrés au repos par AppSetting.
        try { $plain = \App\Models\AppSetting::plaintextSecrets(); } catch (\Throwable) { $plain = []; }
        $add('Sécurité', 'Secrets chiffrés au repos', $plain ? self::WARN : self::OK,
            $plain ? count($plain) . ' secret(s) encore en clair dans la base : ' . implode(', ', $plain) . '. Une sauvegarde ou un export de la base les exposerait.'
                   : 'Tous les secrets enregistrés (jetons, mots de passe, clés d\'API) sont chiffrés dans la base.',
            $plain ? 'Lancer php tools/encrypt-secrets.php --run (ils sont aussi chiffrés à leur prochaine lecture).' : null);
        $accounts = Database::fetchAll('SELECT role, totp_enabled, must_change_password, active FROM admin_accounts WHERE active = 1');
        $supers = count(array_filter($accounts, fn($a) => $a['role'] === 'super'));
        $add('Sécurité', 'Super-administrateurs', $supers >= 2 ? self::OK : self::WARN, $supers . ' compte(s) super actif(s)' . ($supers < 2 ? ' : un seul point d\'accès si ce compte est verrouillé ou perdu.' : ''), $supers < 2 ? 'Créer un second compte super (ou garder l\'outil tools/reset-admin-credentials.php sous la main).' : null, 'securite/comptes-admin');
        $noTfa = count(array_filter($accounts, fn($a) => !(int)$a['totp_enabled']));
        $add('Sécurité', 'Double authentification des administrateurs', $noTfa === 0 ? self::OK : self::WARN, $noTfa === 0 ? 'Activée sur tous les comptes.' : "$noTfa compte(s) administrateur(s) sans 2FA.", $noTfa ? 'Activer la 2FA dans Mon compte, ou la rendre obligatoire.' : null, 'securite/comptes-admin');
        $pwd = count(array_filter($accounts, fn($a) => (int)$a['must_change_password']));
        if ($pwd) $add('Sécurité', 'Mots de passe temporaires', self::WARN, "$pwd compte(s) n'ont pas encore remplacé leur mot de passe temporaire.", null, 'securite/comptes-admin');
        $add('Sécurité', 'Double authentification des utilisateurs', AppSetting::get('require_2fa_all') === '1' ? self::OK : self::WARN, AppSetting::get('require_2fa_all') === '1' ? 'Obligatoire pour tous.' : 'Facultative pour les utilisateurs.', null, 'securite/double-authentification');

        // ── E-mail ──
        $smtp = SmtpSettings::get();
        $add('E-mail', 'SMTP', $smtp ? self::OK : self::FAIL, $smtp ? 'Serveur ' . $smtp['host'] . ' configuré.' : 'Aucun serveur SMTP : aucun e-mail (rappels, réinitialisations de mot de passe, factures) ne part.', $smtp ? null : 'Renseigner le SMTP.', 'integrations/smtp');
        $contact = (string)AppSetting::get('admin_email');
        $add('E-mail', 'E-mail de contact de la plateforme', $contact !== '' ? self::OK : self::WARN, $contact !== '' ? $contact : 'Non renseignée : pas de notification de ticket, mentions légales incomplètes.', $contact !== '' ? null : 'Renseigner dans Mon compte.', 'securite/comptes-admin');

        // ── Facturation ──
        $billing = FamilySubscription::billingEnabled();
        $sk = (string)AppSetting::get('stripe_secret_key');
        if ($billing) {
            $add('Facturation', 'Clé Stripe', $sk !== '' ? (str_starts_with($sk, 'sk_test_') ? self::WARN : self::OK) : self::FAIL,
                $sk === '' ? 'La facturation est activée mais aucune clé secrète Stripe n\'est enregistrée.' : (str_starts_with($sk, 'sk_test_') ? 'Clé de TEST : aucun paiement réel ne sera encaissé.' : 'Clé live enregistrée.'),
                $sk === '' || str_starts_with($sk, 'sk_test_') ? 'Enregistrer la clé live.' : null, 'integrations/stripe');
            $wh = (string)AppSetting::get('stripe_webhook_secret');
            $add('Facturation', 'Webhook Stripe', $wh !== '' ? self::OK : self::FAIL, $wh !== '' ? 'Secret de signature enregistré.' : 'Sans secret de webhook, les paiements et résiliations ne sont pas synchronisés.', $wh !== '' ? null : 'Renseigner le secret du webhook (endpoint /stripe/webhook).', 'integrations/stripe');
            $plans = (int)(Database::fetch('SELECT COUNT(*) c FROM plans WHERE active = 1')['c'] ?? 0);
            $add('Facturation', 'Plans actifs', $plans > 0 ? self::OK : self::FAIL, $plans . ' plan(s) actif(s)', $plans ? null : 'Créer au moins un plan.', 'facturation/plans');
        } else {
            $add('Facturation', 'Facturation', self::OK, 'Désactivée (tout le monde a accès à toutes les fonctions).');
        }

        // ── Tâches planifiées et données ──
        $cron = PlatformHealth::cronStatus();
        $add('Plateforme', 'Cron', $cron['stale'] ? self::FAIL : self::OK, $cron['last_run'] ? 'Dernier passage il y a ' . $cron['minutes_ago'] . ' min' : 'Jamais exécuté', $cron['stale'] ? 'Vérifier la crontab : * * * * * php cron.php' : null, 'plateforme/taches-planifiees');
        $mig = PlatformHealth::migrationStatus();
        $add('Plateforme', 'Migrations SQL', empty($mig['pending']) ? self::OK : self::FAIL, empty($mig['pending']) ? $mig['applied'] . ' / ' . $mig['total'] . ' appliquées' : count($mig['pending']) . ' non appliquée(s) : ' . implode(', ', array_map(fn ($f) => $f . (isset($mig['failed'][$f]) ? ' — ' . mb_substr($mig['failed'][$f]['error'], 0, 120) : ''), array_slice($mig['pending'], 0, 3))), empty($mig['pending']) ? null : 'Corriger le script concerné puis lancer php tools/migrate.php --run.', 'plateforme/sante');
        $failing = count(IntegrationChecks::failing());
        $add('Plateforme', 'Intégrations', $failing ? self::FAIL : self::OK, $failing ? "$failing intégration(s) en échec au dernier test." : 'Aucun échec connu.', $failing ? 'Ouvrir le centre de connectivité.' : null, 'integrations/apercu');
        // ── Sauvegardes (scripts/backup.sh, état dans storage/backup_status.json) ──
        foreach (BackupStatus::evaluate(BackupStatus::read()) as $b) {
            $add('Sauvegardes', $b['label'], $b['status'] === BackupStatus::OK ? self::OK : ($b['status'] === BackupStatus::WARN ? self::WARN : self::FAIL), $b['detail'], $b['fix']);
        }
        $maint = MaintenanceMode::state();
        $add('Plateforme', 'Mode maintenance', $maint ? self::WARN : self::OK, $maint ? 'ACTIF depuis ' . $maint['since'] . ' UTC : les visiteurs voient la page de maintenance.' : 'Inactif', $maint ? 'Le désactiver une fois l\'opération terminée.' : null, 'plateforme/mode-maintenance');

        return $rows;
    }

    public static function counts(array $rows): array
    {
        $c = [self::OK => 0, self::WARN => 0, self::FAIL => 0];
        foreach ($rows as $r) $c[$r['status']]++;
        return $c;
    }
}
