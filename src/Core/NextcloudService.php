<?php
namespace App\Core;

use App\Models\StorageSettings;

/**
 * Client minimal pour l'API OCS Provisioning de Nextcloud (authentification Basic) — utilisé
 * pour appliquer un quota par utilisateur, et (voir NextcloudGroupFolderService) pour créer et
 * gérer les groupes/Group Folders famille.
 *
 * Le mot de passe du compte admin DOIT être son vrai mot de passe de connexion, PAS un mot de
 * passe d'application : Nextcloud exige une "confirmation de mot de passe" récente (session
 * `last-password-confirm`) pour toute action sensible (ajouter un utilisateur à un groupe, créer
 * un Group Folder, lui assigner un groupe, déléguer sa gestion — voir
 * #[PasswordConfirmationRequired] côté Nextcloud, provisioning_api et groupfolders) — et cette
 * confirmation n'est JAMAIS posée par une connexion via mot de passe d'application
 * (OC\User\Session::tryBasicAuthLogin ne l'enregistre que pour une connexion par le vrai mot de
 * passe). Avec un mot de passe d'application, ces appels échouent silencieusement (capturés en
 * best-effort ailleurs, voir StorageProvisioningRunner) avec "Password confirmation is required"
 * — vérifié en conditions réelles (instance de test dédiée) : le Group Folder d'une famille n'est
 * alors JAMAIS créé. Voir self::request() qui détecte ce cas précis et retourne un message
 * explicite plutôt que l'erreur générique.
 *
 * Le compte Nextcloud lui-même n'est jamais créé par FamilyBoard : si Nextcloud est configuré
 * (côté NAS, hors de cette appli) pour s'authentifier contre le même Serveur LDAP Synology (voir
 * LdapService), le compte apparaît de lui-même à la première authentification/action réelle
 * contre Nextcloud — jamais à la simple création du compte LDAP côté FamilyBoard. setUserQuota()
 * échoue proprement (et rejouable, voir ProvisioningJob) tant que ce n'est pas encore le cas :
 * une pré-création locale a été tentée ici par le passé, mais si elle s'exécutait avant cette
 * première résolution côté Nextcloud, elle posait un compte LOCAL sous le même uid — et quand
 * Nextcloud résolvait ensuite le vrai compte LDAP, il le renommait avec un suffixe numérique
 * pour éviter la collision, laissant le compte local orphelin recevoir silencieusement toutes
 * les actions de FamilyBoard à la place du vrai compte (observé en conditions réelles).
 */
class NextcloudService
{
    private const TIMEOUT = 15;

    private static function request(string $method, string $path, array $params = []): array
    {
        $settings = StorageSettings::get();
        if (!$settings['nextcloud_url'] || !$settings['nextcloud_admin_user']) {
            return ['ok' => false, 'status' => 0, 'error' => 'Nextcloud non configuré.'];
        }

        $url = rtrim($settings['nextcloud_url'], '/') . '/ocs/v1.php' . $path;
        $ch = curl_init();
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_USERPWD        => $settings['nextcloud_admin_user'] . ':' . $settings['nextcloud_admin_password'],
            CURLOPT_HTTPHEADER     => ['OCS-APIRequest: true', 'Accept: application/json'],
            CURLOPT_USERAGENT      => 'FamilyBoard/1.0',
            // Certains reverse-proxies devant Nextcloud renvoient un en-tête "Upgrade: h2"
            // invalide une fois la connexion négociée en HTTP/2 via ALPN (l'en-tête Upgrade
            // n'existe qu'en HTTP/1.1) — curl rejette alors la réponse ("Invalid HTTP header
            // field... name: [upgrade], value: [h2]"). Forcer HTTP/1.1 évite cette négociation.
            CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
            // Une connexion persistante réutilisée à travers un reverse-proxy mal configuré peut
            // désynchroniser requête/réponse (la réponse d'un appel précédent "fuit" dans le
            // suivant) — observé en conditions réelles. Force une connexion neuve à chaque appel.
            CURLOPT_FORBID_REUSE   => true,
            CURLOPT_FRESH_CONNECT  => true,
        ];
        if ($method !== 'GET' && !empty($params)) {
            $opts[CURLOPT_POSTFIELDS] = http_build_query($params);
        } elseif (!empty($params)) {
            $url .= '?' . http_build_query($params);
        }
        $url .= (str_contains($url, '?') ? '&' : '?') . 'format=json';
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt_array($ch, $opts);

        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            return ['ok' => false, 'status' => 0, 'error' => 'Connexion impossible : ' . $curlError];
        }
        $body = json_decode($response, true);
        $statuscode = (int)($body['ocs']['meta']['statuscode'] ?? 0);
        $ok = $status >= 200 && $status < 300 && in_array($statuscode, [100, 200], true);
        // "message" existe parfois mais vide (ex. un rejet par une politique de mot de passe
        // sans message dédié) — ?? ne couvre que la clé absente/null, jamais une chaîne vide.
        $message = trim($body['ocs']['meta']['message'] ?? '');
        // Cas précis et fréquent (voir docblock de classe) : le mot de passe admin configuré est
        // un mot de passe d'application plutôt que le vrai mot de passe du compte — Nextcloud le
        // refuse pour toute action sensible avec ce message exact, quel que soit l'appel. Un
        // message explicite ici évite qu'un admin cherche la cause ailleurs (droits, réseau...).
        if (!$ok && ($status === 403 || $statuscode === 403) && stripos($message, 'password confirmation') !== false) {
            $message = 'Mot de passe de confirmation requis par Nextcloud : le mot de passe '
                . "administrateur configuré est probablement un mot de passe d'application. "
                . 'Utilisez le vrai mot de passe du compte (Nextcloud ne confirme jamais un mot '
                . 'de passe d\'application pour les actions sensibles — création/gestion de '
                . 'groupes et de Group Folders).';
        }
        return [
            'ok'     => $ok,
            'status' => $status,
            'data'   => $body['ocs']['data'] ?? null,
            'error'  => $ok ? '' : ($message !== '' ? $message : "Erreur API Nextcloud (HTTP $status, code OCS $statuscode)."),
        ];
    }

    public static function testConnection(): array
    {
        $settings = StorageSettings::get();
        if (!$settings['nextcloud_url'] || !$settings['nextcloud_admin_user']) {
            return ['ok' => false, 'error' => 'URL et identifiants administrateur Nextcloud requis.'];
        }
        // Vérifie que le compte admin est valide ET a les droits d'administration des quotas.
        $r = self::request('GET', '/cloud/users/' . rawurlencode($settings['nextcloud_admin_user']));
        if (!$r['ok']) {
            return ['ok' => false, 'error' => $r['error'] ?: 'Connexion refusée — vérifiez URL/utilisateur/mot de passe.'];
        }
        return ['ok' => true, 'error' => ''];
    }

    private static function userExists(string $username): bool
    {
        $r = self::request('GET', '/cloud/users/' . rawurlencode($username));
        return $r['ok'];
    }

    /** Recherche un compte par uid, en vue du diagnostic admin ("tester un compte"). */
    public static function findUser(string $username): array
    {
        $r = self::request('GET', '/cloud/users/' . rawurlencode($username));
        return $r;
    }

    /**
     * S'assure que le compte technique (admin) affiche "FamilyBoard" plutôt que son nom de
     * compte brut — vérifié contre une instance réelle : pour un calendrier ou un Group Folder
     * partagé, Nextcloud affiche toujours "(<nom affiché du propriétaire>)" au destinataire du
     * partage (comportement natif, non contournable), donc un compte technique sans nom
     * affiché expose directement son identifiant brut (ex. "admin") à chaque membre de chaque
     * famille. Idempotent (ne réapplique rien si déjà correct) et appelé en best-effort depuis
     * NextcloudGroupFolderService::ensureFamilyFolder() — jamais bloquant pour le provisioning.
     */
    public static function ensureTechnicalAccountDisplayName(string $displayName = 'FamilyBoard'): void
    {
        $settings = StorageSettings::get();
        if (!$settings['nextcloud_url'] || !$settings['nextcloud_admin_user']) return;

        $current = self::findUser($settings['nextcloud_admin_user']);
        if (!$current['ok'] || ($current['data']['displayname'] ?? '') === $displayName) return;

        self::request('PUT', '/cloud/users/' . rawurlencode($settings['nextcloud_admin_user']), [
            'key'   => 'display',
            'value' => $displayName,
        ]);
    }

    /** Affecte un nom affiché lisible à un groupe (sans toucher à son identifiant technique,
     *  immuable) — endpoint ajouté par Nextcloud 25 (fonctionnalité "noms de groupe affichés"),
     *  best-effort : une instance plus ancienne renvoie un statut d'échec, ignoré silencieusement
     *  par l'appelant (voir NextcloudGroupFolderService::ensureGroupDisplayName), purement
     *  cosmétique pour l'admin parcourant Nextcloud, jamais bloquant pour le provisioning. */
    public static function setGroupDisplayName(string $groupId, string $displayName): void
    {
        self::request('PUT', '/cloud/groups/' . rawurlencode($groupId), [
            'key'   => 'displayname',
            'value' => $displayName,
        ]);
    }

    private static function groupExists(string $groupId): bool
    {
        $r = self::request('GET', '/cloud/groups/' . rawurlencode($groupId));
        return $r['ok'];
    }

    /** Crée le groupe Nextcloud s'il n'existe pas déjà (idempotent) — voir
     *  App\Core\NextcloudGroupFolderService, qui rattache ce groupe à l'espace familial partagé
     *  (Group Folder) d'une famille FamilyBoard. */
    public static function ensureGroup(string $groupId, ?string &$error = null): bool
    {
        if (self::groupExists($groupId)) return true;
        $r = self::request('POST', '/cloud/groups', ['groupid' => $groupId]);
        if (!$r['ok']) $error = $r['error'] ?? 'Erreur Nextcloud inconnue.';
        return $r['ok'];
    }

    /** Supprime un groupe Nextcloud — best-effort (RGPD, famille supprimée), sans effet si déjà
     *  absent. */
    public static function deleteGroup(string $groupId): bool
    {
        $r = self::request('DELETE', '/cloud/groups/' . rawurlencode($groupId));
        return $r['ok'] || $r['status'] === 404;
    }

    /** Ajoute un compte à un groupe — idempotent (ajouter un membre déjà présent est sans effet
     *  néfaste côté Nextcloud). Utilisé à la fois pour les membres de la famille et pour le
     *  compte technique admin lui-même (qui doit être membre du groupe pour que le Group Folder
     *  se monte dans son propre espace DAV, voir NextcloudGroupFolderService). */
    public static function addUserToGroup(string $username, string $groupId, ?string &$error = null): bool
    {
        $r = self::request('POST', '/cloud/users/' . rawurlencode($username) . '/groups', ['groupid' => $groupId]);
        if (!$r['ok']) $error = $r['error'] ?? 'Erreur Nextcloud inconnue.';
        return $r['ok'];
    }

    /** Retire un compte d'un groupe — idempotent (retirer un membre déjà absent n'est pas une
     *  erreur à faire remonter). Utilisé pour retirer un membre des groupes de délégation
     *  d'administration (family_N_admins / familyboard_admins) lorsqu'il n'est plus admin de sa
     *  famille — voir NextcloudGroupFolderService::ensureAdminDelegationGroups(). */
    public static function removeUserFromGroup(string $username, string $groupId): bool
    {
        $r = self::request('DELETE', '/cloud/users/' . rawurlencode($username) . '/groups', ['groupid' => $groupId]);
        return $r['ok'] || $r['status'] === 404;
    }

    /** Membres actuels d'un groupe Nextcloud (liste d'identifiants) — utilisé pour réconcilier un
     *  groupe de visibilité (voir NextcloudVisibilityService) contre la liste désirée, sans faire
     *  d'hypothèse sur son contenu précédent. Tableau vide si le groupe n'existe pas. */
    public static function getGroupMembers(string $groupId): array
    {
        $r = self::request('GET', '/cloud/groups/' . rawurlencode($groupId));
        if (!$r['ok']) return [];
        return $r['data']['users'] ?? [];
    }


    /** $unlimited : envoie la valeur spéciale "none" (quota illimité natif Nextcloud) et ignore
     *  $quotaGb. $error est renseigné avec le motif exact en cas d'échec, pour remonter jusqu'au
     *  panneau admin sans consulter les journaux serveur. */
    public static function setUserQuota(string $username, int $quotaGb, bool $unlimited, ?string &$error = null): bool
    {
        if (!self::userExists($username)) {
            // Autrefois pré-provisionné ici via POST /cloud/users — retiré : si ce job tourne
            // avant que Nextcloud ait lui-même résolu le compte LDAP (ce qui n'arrive qu'à la
            // toute première authentification/action de ce membre contre Nextcloud, pas
            // immédiatement à la création du compte LDAP côté FamilyBoard), cette pré-création
            // posait un compte LOCAL sous le même uid — et quand Nextcloud résolvait ensuite le
          // vrai compte LDAP, il le renommait avec un suffixe numérique pour éviter la
            // collision (observé en conditions réelles : "adrien" local orphelin + désactivé,
            // "adrien_3771" LDAP réel jamais synchronisé car toutes les actions de FamilyBoard
            // continuaient de cibler "adrien"). Le job échoue donc proprement ici tant que
            // Nextcloud n'a pas résolu le compte lui-même, et sera rejoué (voir
            // StorageProvisioningRunner, file rejouable) jusqu'à ce qu'il existe réellement.
            $error = "Compte Nextcloud \"$username\" pas encore résolu côté serveur (LDAP) — nouvelle tentative au prochain passage.";
            return false;
        }
        // L'endpoint est PUT /cloud/users/{userId} avec key=quota dans le corps — PAS
        // /cloud/users/{userId}/quota (ce chemin matche en réalité la route OCS
        // editUserMultiValue, qui ne permet de modifier que l'e-mail, pas le quota, et
        // renvoie un statuscode 103 sans message exploitable — vérifié contre le code
        // source réel de provisioning_api/UsersController).
        $r = self::request('PUT', '/cloud/users/' . rawurlencode($username), [
            'key'   => 'quota',
            'value' => $unlimited ? 'none' : ($quotaGb . ' GB'),
        ]);
        if (!$r['ok']) $error = $r['error'] ?? 'Erreur Nextcloud inconnue.';
        return $r['ok'];
    }

    /** Désactive le compte (ne le supprime pas — conserve ses fichiers pour une éventuelle
     *  réintégration, cohérent avec le reste de l'appli qui ne supprime jamais de contenu
     *  familial à l'insu de l'admin). */
    public static function disableUser(string $username): void
    {
        self::request('PUT', '/cloud/users/' . rawurlencode($username) . '/disable');
    }

    /**
     * Authentifie une requête OCS avec les identifiants RÉELS d'un membre (jamais ceux du compte
     * admin) pour obtenir un mot de passe d'application Nextcloud — à stocker chiffré (voir
     * users.nextcloud_app_password) et réutiliser ensuite pour agir dans Nextcloud avec
     * l'identité propre de ce membre plutôt qu'avec le compte technique partagé.
     *
     * Effet de bord important : cet appel authentifie réellement le compte contre le backend
     * LDAP de Nextcloud, exactement comme une connexion normale — ce qui déclenche la résolution
     * tardive du compte LDAP côté Nextcloud (voir docblock de classe) sans jamais avoir besoin
     * d'ouvrir l'interface Nextcloud elle-même.
     *
     * $plainPassword n'est jamais journalisé ni conservé au-delà de cet appel.
     */
    public static function mintAppPassword(string $username, string $plainPassword, ?string &$error = null): ?string
    {
        $settings = StorageSettings::get();
        if (!$settings['nextcloud_url']) {
            $error = 'Nextcloud non configuré.';
            return null;
        }

        $url = rtrim($settings['nextcloud_url'], '/') . '/ocs/v2.php/core/getapppassword?format=json';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
            CURLOPT_USERPWD        => $username . ':' . $plainPassword,
            CURLOPT_HTTPHEADER     => ['OCS-APIRequest: true', 'Accept: application/json'],
            CURLOPT_USERAGENT      => 'FamilyBoard/1.0',
            CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
            CURLOPT_FORBID_REUSE   => true,
            CURLOPT_FRESH_CONNECT  => true,
        ]);
        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            $error = 'Connexion impossible : ' . $curlError;
            return null;
        }
        $body = json_decode($response, true);
        $statuscode = (int)($body['ocs']['meta']['statuscode'] ?? 0);
        if ($status < 200 || $status >= 300 || !in_array($statuscode, [100, 200], true)) {
            $message = trim($body['ocs']['meta']['message'] ?? '');
            $error = $message !== '' ? $message : "Erreur API Nextcloud (HTTP $status, code OCS $statuscode).";
            return null;
        }
        $appPassword = $body['ocs']['data']['apppassword'] ?? null;
        if (!$appPassword) {
            $error = 'Réponse Nextcloud inattendue (champ apppassword absent).';
            return null;
        }
        return $appPassword;
    }
}
