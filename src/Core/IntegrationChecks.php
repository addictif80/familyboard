<?php
namespace App\Core;

use App\Models\AppSetting;
use App\Models\SmtpSettings;
use App\Models\VaultwardenSettings;

/**
 * Centre de connectivité : un test réel par intégration (appel du service, pas seulement « les
 * réglages sont remplis »), résultat mémorisé dans integration_checks. Les tests réutilisent les
 * méthodes testConnection() des services — les mêmes que les boutons « Tester » de chaque page.
 * Un test n'est lancé que si l'intégration est configurée : inutile de marquer « échec » un service
 * que personne n'utilise.
 */
class IntegrationChecks
{
    /** Résultats plus vieux que ça sont signalés « à retester » (le cron les rafraîchit chaque jour). */
    public const STALE_AFTER_HOURS = 48;

    /** @return array<string,array{label:string,page:string,desc:string}> */
    public static function definitions(): array
    {
        return [
            'smtp'       => ['label' => 'E-mail (SMTP)', 'page' => 'integrations/smtp', 'desc' => 'Envoi des e-mails de la plateforme'],
            'stripe'     => ['label' => 'Stripe', 'page' => 'integrations/stripe', 'desc' => 'Paiements et abonnements'],
            'ldap'       => ['label' => 'LDAP', 'page' => 'integrations/stockage-infra', 'desc' => 'Annuaire des comptes'],
            'synology'   => ['label' => 'Synology', 'page' => 'integrations/stockage-infra', 'desc' => 'Quotas de stockage'],
            'nextcloud'  => ['label' => 'Nextcloud (API)', 'page' => 'integrations/stockage-infra', 'desc' => 'Dossiers et quotas Nextcloud'],
            'caldav'     => ['label' => 'Nextcloud (calendrier)', 'page' => 'integrations/stockage-infra', 'desc' => 'Synchronisation CalDAV'],
            'carddav'    => ['label' => 'Nextcloud (contacts)', 'page' => 'integrations/stockage-infra', 'desc' => 'Synchronisation CardDAV'],
            'meteofrance'=> ['label' => 'Météo-France Vigilance', 'page' => 'integrations/meteo-france', 'desc' => 'Alertes météo'],
            'vaultwarden'=> ['label' => 'Vaultwarden', 'page' => 'integrations/vaultwarden', 'desc' => 'Coffre-fort de mots de passe'],
            'ollama'     => ['label' => 'Ollama', 'page' => 'integrations/ia', 'desc' => 'IA auto-hébergée'],
            'onemin'     => ['label' => '1min.ai', 'page' => 'integrations/ia', 'desc' => 'IA externe'],
            'tavily'     => ['label' => 'Tavily', 'page' => 'integrations/ia', 'desc' => 'Recherche web de l\'assistant'],
            'github'     => ['label' => 'GitHub', 'page' => 'integrations/github', 'desc' => 'Correctifs proposés par l\'IA'],
        ];
    }

    /** L'intégration est-elle réglée (donc testable) ? */
    public static function configured(string $key): bool
    {
        $backends = array_filter(array_map('trim', explode(',', AppSetting::get('storage_quota_backends', '') ?: '')));
        return match ($key) {
            'smtp'        => SmtpSettings::get() !== null,
            'stripe'      => StripeGateway::isConfigured(),
            'ldap'        => StorageProvisionerFactory::ldapEnabled(),
            'synology'    => in_array('synology', $backends, true),
            'nextcloud'   => in_array('nextcloud', $backends, true) || FileStore::nextcloudFilesEnabled(),
            'caldav'      => NextcloudCalendarSync::isEnabled(),
            'carddav'     => NextcloudContactSync::isEnabled(),
            'meteofrance' => (string)AppSetting::get('meteofrance_api_key') !== '',
            'vaultwarden' => VaultwardenSettings::get() !== null,
            'ollama'      => \App\Models\OllamaSettings::get() !== null,
            'onemin'      => \App\Models\OneMinAiSettings::get() !== null,
            'tavily'      => (string)AppSetting::get('tavily_api_key') !== '',
            'github'      => GitHubPublisher::isConfigured(),
            default       => false,
        };
    }

    /** Exécute le test brut d'une intégration (peut lever une exception). */
    private static function test(string $key): array
    {
        switch ($key) {
            case 'smtp':
                return Mail::testConnection(SmtpSettings::get() ?? []);
            case 'stripe':
                $client = StripeGateway::client();
                if (!$client) return ['ok' => false, 'error' => 'Clé secrète absente.'];
                $client->balance->retrieve();   // lecture seule : échoue si la clé est invalide ou révoquée
                $mode = str_starts_with((string)AppSetting::get('stripe_secret_key'), 'sk_test_') ? 'mode TEST' : 'mode live';
                return ['ok' => true, 'message' => "Clé valide ($mode)."];
            case 'ldap':        return LdapService::testConnection();
            case 'synology':    return SynologyService::testConnection();
            case 'nextcloud':   return NextcloudService::testConnection();
            case 'caldav':      return NextcloudCalDavClient::testConnection();
            case 'carddav':     return NextcloudCardDavClient::testConnection();
            case 'meteofrance':
                return OfficialAlertFeed::fetchVigilanceData((string)AppSetting::get('meteofrance_api_key')) !== null
                    ? ['ok' => true] : ['ok' => false, 'error' => "Échec de l'appel à l'API Vigilance — clé invalide, expirée, ou service injoignable."];
            case 'vaultwarden': return Vaultwarden::testConnection();
            case 'ollama':      return Ollama::testConnection();
            case 'onemin':      return OneMinAi::testConnection();
            case 'tavily':      return TavilySearch::testConnection();
            case 'github':      return GitHubPublisher::testConnection();
        }
        return ['ok' => false, 'error' => 'Intégration inconnue.'];
    }

    /** Teste une intégration, mémorise le résultat et le retourne. */
    public static function runOne(string $key, string $by): array
    {
        $t0 = microtime(true);
        try {
            $r = self::test($key);
            $ok = !empty($r['ok']);
            $detail = $ok ? (string)($r['message'] ?? 'Connexion réussie.') : (string)($r['error'] ?? 'Échec du test.');
        } catch (\Throwable $e) {
            $ok = false;
            $detail = $e->getMessage();
        }
        $row = ['ok' => $ok, 'detail' => mb_substr(trim($detail), 0, 500), 'duration_ms' => (int)round((microtime(true) - $t0) * 1000), 'checked_at' => gmdate('Y-m-d H:i:s'), 'checked_by' => $by];
        Database::execute(
            'INSERT INTO integration_checks (check_key, ok, detail, duration_ms, checked_at, checked_by) VALUES (?,?,?,?,?,?)
             ON DUPLICATE KEY UPDATE ok=VALUES(ok), detail=VALUES(detail), duration_ms=VALUES(duration_ms), checked_at=VALUES(checked_at), checked_by=VALUES(checked_by)',
            [$key, $ok ? 1 : 0, $row['detail'], $row['duration_ms'], $row['checked_at'], $by]
        );
        return $row;
    }

    /** Teste toutes les intégrations configurées. @return array<string,array> clé → résultat */
    public static function runAll(string $by): array
    {
        $out = [];
        foreach (array_keys(self::definitions()) as $key) {
            if (self::configured($key)) $out[$key] = self::runOne($key, $by);
        }
        return $out;
    }

    /** État de chaque intégration : configurée ?, dernier test, ancienneté. */
    public static function status(): array
    {
        $last = array_column(Database::fetchAll('SELECT * FROM integration_checks'), null, 'check_key');
        $out = [];
        foreach (self::definitions() as $key => $def) {
            $c = $last[$key] ?? null;
            $configured = self::configured($key);
            $age = $c ? time() - strtotime($c['checked_at'] . ' UTC') : null;
            $state = !$configured ? 'off' : ($c === null ? 'untested' : ((int)$c['ok'] ? ($age > self::STALE_AFTER_HOURS * 3600 ? 'stale' : 'ok') : 'fail'));
            $out[] = $def + ['key' => $key, 'configured' => $configured, 'state' => $state, 'last' => $c, 'age' => $age];
        }
        return $out;
    }

    /** Intégrations configurées dont le dernier test a échoué (pour le centre d'alertes). */
    public static function failing(): array
    {
        return array_values(array_filter(self::status(), fn($s) => $s['state'] === 'fail'));
    }
}
