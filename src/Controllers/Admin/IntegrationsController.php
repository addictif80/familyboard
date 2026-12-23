<?php
namespace App\Controllers\Admin;

use App\Core\Database;
use App\Core\Mail;
use App\Core\Session;
use App\Models\AbhdHighlight;
use App\Models\AccountDeletion;
use App\Models\PortalLink;
use App\Models\RoadmapItem;
use App\Models\AppSetting;
use App\Models\EmailContent;
use App\Models\LegalContent;
use App\Core\OfficialAlertFeed;
use App\Models\ImpersonationLog;
use App\Models\NameDay;
use App\Models\Notification;
use App\Models\SmtpSettings;
use App\Models\SupportTicket;
use App\Models\User;
use App\Core\EmailLayout;
use App\Core\Vaultwarden;
use App\Models\VaultwardenSettings;
use App\Core\StripeGateway;
use App\Models\Plan;
use App\Models\FamilySubscription;
use App\Models\StorageProduct;
use App\Models\StorageSettings;


class IntegrationsController extends AdminBaseController
{
    protected string $perm = 'integrations';

    public function updateSmtp(array $params): void
    {
        $this->requireSuperAdmin();
        // Le mot de passe n'est jamais réaffiché dans le formulaire (il ne doit pas apparaître en
        // clair dans le code source de la page) — champ vide = conserver le mot de passe actuel.
        $password = $_POST['smtp_pass'] ?? '';
        if ($password === '') {
            $password = SmtpSettings::get()['password'] ?? '';
        }
        SmtpSettings::save([
            'host'       => $_POST['smtp_host'] ?? '',
            'port'       => (int)($_POST['smtp_port'] ?? 587),
            'username'   => $_POST['smtp_user'] ?? '',
            'password'   => $password,
            'from_email' => $_POST['smtp_from_email'] ?? '',
            'from_name'  => $_POST['smtp_from_name'] ?? '',
            'encryption' => $_POST['smtp_encryption'] ?? 'tls',
        ]);
        $this->redirect('/admin?tab=smtp&msg=smtp_saved');
    }

    public function testSmtp(array $params): void
    {
        $this->requireSuperAdmin();
        $this->json(function () {
            $settings = SmtpSettings::get();
            if (!$settings) {
                return ['ok' => false, 'error' => 'Aucune configuration SMTP enregistrée.', 'steps' => []];
            }
            return Mail::testConnection($settings);
        });
    }

    public function sendTestEmail(array $params): void
    {
        $this->requireSuperAdmin();
        $this->json(function () {
            $settings = SmtpSettings::get();
            if (!$settings) {
                return ['ok' => false, 'error' => 'Aucune configuration SMTP enregistrée.', 'steps' => []];
            }
            $to = trim($this->jsonInput()['email'] ?? '');
            if (!$to || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
                return ['ok' => false, 'error' => 'Adresse email de test invalide.', 'steps' => []];
            }
            return Mail::sendTest($settings, $to, $to);
        });
    }

    public function updateMeteoFranceKey(array $params): void
    {
        $this->requireSuperAdmin();
        $newKey = trim($_POST['api_key'] ?? '');
        // Le champ vide + keep_existing=1 signifie "le panneau de modification n'a pas été
        // ouvert", pas "désactiver la clé" — sinon recharger la page suffirait à l'effacer.
        if ($newKey === '' && !empty($_POST['keep_existing'])) {
            $this->redirect('/admin/integrations/meteo-france?msg=meteofrance_saved');
            return;
        }
        AppSetting::set('meteofrance_api_key', $newKey);
        $this->redirect('/admin/integrations/meteo-france?msg=meteofrance_saved');
    }

    public function testMeteoFranceKey(array $params): void
    {
        $this->requireSuperAdmin();
        $this->json(function () {
            $apiKey = AppSetting::get('meteofrance_api_key');
            if (!$apiKey) {
                return ['ok' => false, 'error' => 'Aucune clé API enregistrée.'];
            }
            $data = OfficialAlertFeed::fetchVigilanceData($apiKey);
            if ($data === null) {
                return ['ok' => false, 'error' => "Échec de l'appel à l'API Vigilance — clé invalide, expirée, ou service injoignable."];
            }
            return ['ok' => true];
        });
    }

    public function updateTavilyKey(array $params): void
    {
        $this->requireSuperAdmin();
        $newKey = trim($_POST['api_key'] ?? '');
        if ($newKey === '' && !empty($_POST['keep_existing'])) {
            $this->redirect('/admin/integrations/ia?msg=tavily_saved');
            return;
        }
        AppSetting::set('tavily_api_key', $newKey);
        $this->redirect('/admin/integrations/ia?msg=tavily_saved');
    }

    public function testTavilyKey(array $params): void
    {
        $this->requireSuperAdmin();
        $this->json(fn() => \App\Core\TavilySearch::testConnection());
    }

    public function updateVaultwardenSettings(array $params): void
    {
        $this->requireSuperAdmin();
        $url = trim($_POST['url'] ?? '');
        $newToken = trim($_POST['admin_token'] ?? '');
        // Comme pour la clé Météo-France : champ jeton vide + keep_existing=1 veut dire "panneau
        // non ouvert", pas "effacer le jeton" — sinon recharger la page suffirait à le vider.
        if ($newToken === '' && !empty($_POST['keep_existing'])) {
            $existing = VaultwardenSettings::get();
            $newToken = $existing['token'] ?? '';
        }
        if ($url && $newToken) {
            VaultwardenSettings::save($url, $newToken);
        } else {
            AppSetting::set('vaultwarden_url', '');
            AppSetting::set('vaultwarden_admin_token', '');
        }
        $this->redirect('/admin/integrations/vaultwarden?msg=vaultwarden_saved');
    }

    public function testVaultwardenConnection(array $params): void
    {
        $this->requireSuperAdmin();
        $this->json(fn() => Vaultwarden::testConnection());
    }

    public function updateAbmailSettings(array $params): void
    {
        $this->requireSuperAdmin();
        $url = trim($_POST['url'] ?? '');
        $token = trim($_POST['api_token'] ?? '');
        $secret = trim($_POST['secret'] ?? '');
        $enabled = !empty($_POST['enabled']);
        // Un champ vide = « panneau non rouvert » : on conserve la valeur enregistrée.
        \App\Models\AbmailSettings::save($enabled, $url, $token !== '' ? $token : null, $secret !== '' ? $secret : null);
        if ($enabled && !str_starts_with($url, 'https://')) {
            $this->redirect('/admin/integrations/abmailserver?msg=abmail_saved&warn=https');
        }
        $this->redirect('/admin/integrations/abmailserver?msg=abmail_saved');
    }

    public function testAbmailConnection(array $params): void
    {
        $this->requireSuperAdmin();
        $this->json(function () {
            // Famille volontairement inexistante : seule la réponse du serveur nous intéresse.
            $r = \App\Core\Abmail::request('GET', '/families/test-connexion-fb');
            if ($r['error']) return ['ok' => false, 'error' => $r['error']];
            if (in_array($r['status'], [401, 403], true)) return ['ok' => false, 'error' => 'Jeton refusé par abmailserver (droits familyboard:read requis).'];
            if ($r['status'] === 404) return ['ok' => true, 'note' => 'Serveur joignable, jeton accepté. (Si les créations échouent : vérifier que « Intégration FamilyBoard » est activée dans la console d\'abmailserver.)'];
            if ($r['status'] === 200) return ['ok' => true];
            return ['ok' => false, 'error' => 'Réponse inattendue (HTTP ' . $r['status'] . ').'];
        });
    }

    public function updateOllamaSettings(array $params): void
    {
        $this->requireSuperAdmin();
        $url = trim($_POST['url'] ?? '');
        $model = trim($_POST['model'] ?? '');
        if ($url && $model) {
            \App\Models\OllamaSettings::save($url, $model);
        } else {
            AppSetting::set('ollama_url', '');
            AppSetting::set('ollama_model', '');
        }
        $this->redirect('/admin/integrations/ia?msg=ollama_saved');
    }

    public function testOllamaConnection(array $params): void
    {
        $this->requireSuperAdmin();
        $this->json(fn() => \App\Core\Ollama::testConnection());
    }

    public function updateAiProvider(array $params): void
    {
        $this->requireSuperAdmin();
        \App\Core\AiProvider::set(trim($_POST['provider'] ?? ''));
        $this->redirect('/admin/integrations/ia?msg=ollama_saved');
    }

    public function updateOneMinSettings(array $params): void
    {
        $this->requireSuperAdmin();
        $apiKey = trim($_POST['api_key'] ?? '');
        $model = trim($_POST['model'] ?? '');
        if ($apiKey) {
            \App\Models\OneMinAiSettings::save($apiKey, $model);
        } else {
            AppSetting::set('onemin_api_key', '');
            AppSetting::set('onemin_model', '');
        }
        $this->redirect('/admin/integrations/ia?msg=ollama_saved');
    }

    public function testOneMinConnection(array $params): void
    {
        $this->requireSuperAdmin();
        $this->json(fn() => \App\Core\OneMinAi::testConnection());
    }

    /** Champ mot de passe laissé vide = ne pas changer le jeton existant (évite de le vider par
     *  erreur en rouvrant le formulaire, puisqu'il n'est jamais réaffiché en clair). */
    public function updateGithubSettings(array $params): void
    {
        $this->requireSuperAdmin();
        $token = trim($_POST['github_pat'] ?? '');
        if ($token !== '') AppSetting::set('github_pat', $token);
        $this->redirect('/admin/integrations/github?msg=ollama_saved');
    }

    public function testGithubConnection(array $params): void
    {
        $this->requireSuperAdmin();
        $this->json(fn() => \App\Core\GitHubPublisher::testConnection());
    }

    /** Identifiants LDAP/Synology pour le provisioning (Phase 4) — mots de passe chiffrés via
     *  App\Core\Crypto (StorageSettings::save), jamais en clair en base. Champ mot de passe vide
     *  = non modifié (même convention que Vaultwarden : panneau non rouvert). */
    public function updateStorageInfraSettings(array $params): void
    {
        $this->requireSuperAdmin();
        StorageSettings::save([
            'ldap_host' => $_POST['ldap_host'] ?? '',
            'ldap_bind_dn' => $_POST['ldap_bind_dn'] ?? '',
            'ldap_base_dn' => $_POST['ldap_base_dn'] ?? '',
            'ldap_bind_password' => $_POST['ldap_bind_password'] ?? '',
            'synology_url' => $_POST['synology_url'] ?? '',
            'synology_username' => $_POST['synology_username'] ?? '',
            'synology_password' => $_POST['synology_password'] ?? '',
            'synology_shared_folder' => $_POST['synology_shared_folder'] ?? '',
            'nextcloud_url' => $_POST['nextcloud_url'] ?? '',
            'nextcloud_admin_user' => $_POST['nextcloud_admin_user'] ?? '',
            'nextcloud_admin_password' => $_POST['nextcloud_admin_password'] ?? '',
        ]);
        AppSetting::set('storage_ldap_group', trim($_POST['storage_ldap_group'] ?? '') ?: 'familyboard');
        AppSetting::set('storage_ldap_people_dn', trim($_POST['storage_ldap_people_dn'] ?? ''));
        AppSetting::set('storage_ldap_groups_dn', trim($_POST['storage_ldap_groups_dn'] ?? ''));
        AppSetting::set('storage_ldap_enabled', !empty($_POST['storage_ldap_enabled']) ? '1' : '0');
        // Les comptes dépendent toujours du Serveur LDAP Synology ; le(s) backend(s) de quota
        // (Synology et/ou Nextcloud) sont indépendants et peuvent être actifs simultanément.
        $quotaBackends = array_values(array_intersect(
            (array)($_POST['storage_quota_backends'] ?? []),
            ['synology', 'nextcloud']
        ));
        AppSetting::set('storage_quota_backends', implode(',', $quotaBackends));
        AppSetting::set('nextcloud_calendar_sync_enabled', !empty($_POST['nextcloud_calendar_sync_enabled']) ? '1' : '0');
        AppSetting::set('nextcloud_contacts_sync_enabled', !empty($_POST['nextcloud_contacts_sync_enabled']) ? '1' : '0');
        $this->redirect('/admin/integrations/stockage-infra?msg=storage_infra_saved');
    }

    public function testStorageLdapConnection(array $params): void
    {
        $this->requireSuperAdmin();
        $this->json(fn() => \App\Core\LdapService::testConnection());
    }

    /** Diagnostic "tester un compte" : recherche un uid LDAP donné et rapporte s'il existe —
     *  vérifie bind + recherche + groupe de bout en bout sans dépendre du mot de passe de ce
     *  compte, comme demandé explicitement pour valider le provisioning avant mise en prod. */
    public function testStorageLdapAccount(array $params): void
    {
        $this->requireSuperAdmin();
        $username = trim($_POST['username'] ?? '');
        $this->json(fn() => $username !== ''
            ? \App\Core\LdapService::lookupUser($username)
            : ['ok' => false, 'found' => false, 'error' => 'Nom de compte requis.']);
    }

    public function testStorageNextcloudConnection(array $params): void
    {
        $this->requireSuperAdmin();
        $this->json(fn() => \App\Core\NextcloudService::testConnection());
    }

    /** Teste l'accès DAV (calendrier), distinct de l'API OCS ci-dessus — les deux protocoles
     *  peuvent échouer indépendamment (ex. app Calendrier Nextcloud désactivée). */
    public function testStorageNextcloudCalDavConnection(array $params): void
    {
        $this->requireSuperAdmin();
        $this->json(fn() => \App\Core\NextcloudCalDavClient::testConnection());
    }

    /** Teste l'accès DAV (contacts), distinct de l'API OCS et du CalDAV ci-dessus. */
    public function testStorageNextcloudCardDavConnection(array $params): void
    {
        $this->requireSuperAdmin();
        $this->json(fn() => \App\Core\NextcloudCardDavClient::testConnection());
    }

    public function testStorageSynologyConnection(array $params): void
    {
        $this->requireSuperAdmin();
        $this->json(fn() => \App\Core\SynologyService::testConnection());
    }

    /** Centre de connectivité : lance le test réel d'une intégration (voir App\Core\IntegrationChecks). */
    public function runCheck(array $params): void
    {
        $this->requireSuperAdmin();
        $key = (string)($params['key'] ?? '');
        $this->json(function () use ($key) {
            if (!isset(\App\Core\IntegrationChecks::definitions()[$key])) {
                http_response_code(404);
                return ['ok' => false, 'detail' => 'Intégration inconnue.'];
            }
            if (!\App\Core\IntegrationChecks::configured($key)) {
                return ['ok' => false, 'detail' => "Non configurée : rien à tester.", 'not_configured' => true];
            }
            return \App\Core\IntegrationChecks::runOne($key, \App\Core\AdminAuth::username());
        });
    }
}
