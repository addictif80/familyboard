<?php
namespace App\Controllers;

use App\Core\Session;
use App\Core\Totp;
use App\Models\AccountDeletion;
use App\Models\Custody;
use App\Models\CustodyActivityLog;
use App\Models\DataExport;
use App\Models\TwoFactorAuth;
use App\Models\User;
use App\Models\Family;
use App\Models\Notification;
use App\Models\EmailLog;
use App\Models\SitterLink;
use App\Models\KioskLink;
use App\Models\FamilyTimer;

class SettingsController extends BaseController
{
    public function index(array $params): void
    {
        // Accès autorisé au co-parent (allowCoparent=true) : lui aussi doit pouvoir gérer son
        // profil, sa double authentification, exporter ses données ou supprimer son compte —
        // seul l'onglet "Mon compte" lui est montré (voir $isCoparentSettings dans le template),
        // jamais les données de la famille (membres, modules, historique email...).
        $this->requireAuth(true);
        $user = Session::user();

        if ($user['role'] === 'coparent') {
            $family = null;
            $members = [];
            $coparentChildren = [];
            $emailLogs = [];
            $sitterLinks = [];
            $kioskLinks = [];
            $coparentsForNotify = [];
            $friendFamiliesAccepted = [];
            $friendFamiliesIncoming = [];
            $friendFamiliesOutgoing = [];
            $vaultwardenEnabled = false;
            $twoFactorMethod = TwoFactorAuth::getMethod($user['id']);
            $subPlans = [];
            $subSubscription = null;
            $subBillingEnabled = false;
            $subTrialDays = 0;
            $subAnnualDiscount = 0;
            $subHasUsedTrial = false;
            $subStripeConfigured = false;
            $subMemberCount = 0;
            $familyChildren = [];
            $referralEnabled = false;
            $referralCode = null;
            $referrals = [];
            $myTestimonials = [];
            $storageBillingEnabled = false;
            $storageNextcloudUrl = null;
            $isAdultForStorage = false;
            $storageFreeQuotaGb = 0;
            $myStorageAddonGb = 0;
            $myStorageUnlimited = false;
            $myStorageSubscriptions = [];
            $myStorageRequests = [];
            $storageMemberProducts = [];
            $pendingStorageRequests = [];
            $familyStorageProducts = [];
            $familyStorageSubscriptions = [];
            $familyStorageUsedBytes = 0;
            $familyStorageQuotaGb = 0;
            $familyStorageQuotaUnlimited = false;
            require BASE_PATH . '/templates/settings/index.php';
            return;
        }

        $family = Family::findById($user['family_id']);
        $members = User::getByFamily($user['family_id']);
        $coparentChildren = \App\Models\Custody::getChildNamesByUserIds(array_column($members, 'id'));
        $emailLogs = ($user['role'] === 'admin') ? EmailLog::getByFamily($user['family_id'], 30) : [];
        $sitterLinks = SitterLink::getByFamily($user['family_id']);
        $kioskLinks = ($user['role'] === 'admin') ? KioskLink::getByFamily($user['family_id']) : [];
        $coparentsForNotify = ($user['role'] === 'admin') ? Custody::getCoparentUsersForFamily($user['family_id']) : [];
        $twoFactorMethod = TwoFactorAuth::getMethod($user['id']);
        $friendFamiliesAccepted = \App\Models\FamilyFriend::getAcceptedFor((int)$user['family_id']);
        $friendFamiliesIncoming = \App\Models\FamilyFriend::getPendingIncoming((int)$user['family_id']);
        $friendFamiliesOutgoing = \App\Models\FamilyFriend::getPendingOutgoing((int)$user['family_id']);
        $vaultwardenEnabled = \App\Models\VaultwardenSettings::get() !== null;
        $familyTimers = ($user['role'] === 'admin') ? FamilyTimer::getByFamily($user['family_id']) : [];

        $subPlans           = \App\Models\Plan::getAll(true);
        $subSubscription    = \App\Models\FamilySubscription::getByFamily((int)$user['family_id']);
        $subBillingEnabled  = \App\Models\FamilySubscription::billingEnabled();
        $subTrialDays       = (int)(\App\Models\AppSetting::get('sub_trial_days') ?? '14');
        $subAnnualDiscount  = (int)(\App\Models\AppSetting::get('sub_annual_discount_pct') ?? '20');
        $subHasUsedTrial    = \App\Models\FamilySubscription::hasUsedTrial((int)$user['family_id']);
        $subStripeConfigured = \App\Core\StripeGateway::isConfigured();
        $subMemberCount     = count($members);
        $familyChildren     = \App\Models\FamilyChild::getByFamily((int)$user['family_id']);

        // ── Stockage (perso + familial), onglet "Stockage" ──────────────────
        $freshUser = User::findById((int)$user['id']);
        $storageBillingEnabled = \App\Core\StorageQuota::billingEnabled();
        $storageNextcloudUrl = !empty($freshUser['ldap_username']) ? (\App\Models\StorageSettings::get()['nextcloud_url'] ?: null) : null;
        $myNextcloudStorageConnected = User::hasNextcloudAppPassword((int)$user['id']);
        $isAdultForStorage = \App\Core\Majority::isAdult($freshUser['birthday'] ?? null);
        $storageFreeQuotaGb = \App\Core\StorageQuota::freeQuotaGb((int)$user['family_id']);
        $myStorageAddonGb = \App\Models\MemberStorageSubscription::totalAddonGbForBeneficiary((int)$user['id']);
        $myStorageUnlimited = \App\Core\StorageQuota::isMemberUnlimited((int)$user['id']);
        $myStorageSubscriptions = \App\Models\MemberStorageSubscription::getForBeneficiary((int)$user['id']);
        $myStorageRequests = \App\Models\StorageRequest::getForBeneficiary((int)$user['id']);
        $storageMemberProducts = $storageBillingEnabled ? \App\Models\StorageProduct::getByScope('member') : [];
        // Visible à tout adulte de la famille (pas seulement l'admin) — n'importe quel adulte
        // peut approuver + régler la demande d'un mineur.
        $pendingStorageRequests = $isAdultForStorage ? \App\Models\StorageRequest::getPendingForFamily((int)$user['family_id']) : [];
        // Stockage familial partagé : réservé à l'admin de la famille (achat/gestion), comme le
        // reste des réglages familiaux (modules, abonnement de base...).
        $familyStorageProducts = ($user['role'] === 'admin' && $storageBillingEnabled) ? \App\Models\StorageProduct::getByScope('family') : [];
        $familyStorageSubscriptions = ($user['role'] === 'admin') ? \App\Models\FamilyStorageSubscription::getForFamily((int)$user['family_id']) : [];
        $familyStorageUsedBytes = \App\Models\StoredFile::totalBytesForFamily((int)$user['family_id'], \App\Core\FileStore::excludedModules());
        $familyStorageQuotaGb = \App\Core\StorageQuota::familyQuotaGb((int)$user['family_id']);
        $familyStorageQuotaUnlimited = \App\Core\StorageQuota::familyQuotaUnlimited((int)$user['family_id']);

        $referralEnabled = (bool)(int)(\App\Models\AppSetting::get('referral_enabled') ?? '0');
        $referralCode = ($referralEnabled && $user['role'] === 'admin') ? Family::ensureReferralCode((int)$user['family_id']) : null;
        $referrals = ($referralEnabled && $user['role'] === 'admin') ? \App\Models\Referral::getByReferrer((int)$user['family_id']) : [];
        $myTestimonials = \App\Models\Testimonial::getByFamily((int)$user['family_id']);

        require BASE_PATH . '/templates/settings/index.php';
    }

    // ── Minuteurs de l'écran mural / kiosque ────────────────────────

    // ── Domicile (minuteurs) ─────────────────────────────────────

    public function updateHomeLocation(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            if ($user['role'] !== 'admin') {
                return ['success' => false, 'error' => 'Réservé à l\'administrateur de famille.'];
            }
            $data = $this->jsonInput();
            $lat = $data['lat'] ?? null;
            $lng = $data['lng'] ?? null;
            if ($lat === null || $lng === null) {
                return ['success' => false, 'error' => 'Position manquante.'];
            }
            \App\Core\Database::execute(
                'UPDATE families SET home_lat=?, home_lng=? WHERE id=?',
                [(float)$lat, (float)$lng, $user['family_id']]
            );
            return ['success' => true];
        });
    }

    public function clearHomeLocation(array $params): void
    {
        $this->requireAuth();
        $user = Session::user();
        if ($user['role'] === 'admin') {
            \App\Core\Database::execute(
                'UPDATE families SET home_lat=NULL, home_lng=NULL WHERE id=?',
                [$user['family_id']]
            );
        }
        header('Location: ' . BASE_URL . '/settings#tab-famille');
        exit;
    }

    public function createTimer(array $params): void
    {
        $this->requireAuth();
        $user = Session::user();
        if ($user['role'] === 'admin') {
            $label = trim($_POST['label'] ?? '');
            $minutes = (int)($_POST['duration_minutes'] ?? 0);
            if ($label && $minutes > 0 && $minutes <= 1440) {
                FamilyTimer::create($user['family_id'], $label, $minutes, !empty($_POST['show_on_wall']), (int)$user['id']);
            }
        }
        header('Location: ' . BASE_URL . '/settings#tab-acces');
        exit;
    }

    public function deleteTimer(array $params): void
    {
        $this->requireAuth();
        $user = Session::user();
        if ($user['role'] === 'admin') {
            FamilyTimer::delete((int)$params['id'], $user['family_id']);
        }
        header('Location: ' . BASE_URL . '/settings#tab-acces');
        exit;
    }

    // ── Coffre-fort de mots de passe (Vaultwarden) ──────────────────

    /** Déclenche l'invitation Vaultwarden pour ce compte — jamais pour un co-parent (accès
     *  restreint à la garde partagée, sans rapport avec le coffre-fort familial). */
    public function requestVaultInvite(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            if ($user['role'] === 'coparent') {
                return ['success' => false, 'error' => 'Non disponible pour ce type de compte.'];
            }
            $result = \App\Core\Vaultwarden::inviteUser($user['email']);
            if (!$result['ok']) {
                return ['success' => false, 'error' => $result['error']];
            }
            \App\Core\Database::execute('UPDATE users SET vault_invited_at=NOW() WHERE id=?', [$user['id']]);
            return ['success' => true, 'already_existed' => $result['already_existed'] ?? false];
        });
    }

    /** Déconnecte tous les appareils : révoque les jetons "se souvenir de moi" et invalide
     *  toute session déjà ouverte (y compris celle-ci — l'appelant doit rediriger vers /logout). */
    public function logoutAllDevices(array $params): void
    {
        $this->requireAuth(true);
        $this->json(function () {
            $user = Session::user();
            \App\Core\Database::execute('UPDATE users SET force_logout_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s'), $user['id']]);
            \App\Models\AuthToken::deleteForUser((int)$user['id']);
            return ['success' => true];
        });
    }

    // ── Authentification à deux facteurs ────────────────────────────

    /** Démarre l'enrôlement TOTP : génère un secret temporaire (non persisté tant que le code
     *  n'est pas confirmé) et le place en session le temps de la vérification. */
    public function startTwoFactorTotp(array $params): void
    {
        $this->requireAuth(true);
        $this->json(function () {
            $user = Session::user();
            $secret = Totp::generateSecret();
            Session::set('pending_totp_secret', $secret);
            return [
                'success' => true,
                'secret'  => $secret,
                'uri'     => Totp::provisioningUri($secret, $user['email']),
            ];
        });
    }

    public function confirmTwoFactorTotp(array $params): void
    {
        $this->requireAuth(true);
        $this->json(function () {
            $user = Session::user();
            $secret = Session::get('pending_totp_secret');
            $code = trim($this->jsonInput()['code'] ?? '');
            if (!$secret || !TwoFactorAuth::verifyTotpCode((int)$user['id'], $secret, $code)) {
                return ['success' => false, 'error' => 'Code invalide.'];
            }
            TwoFactorAuth::enableTotp((int)$user['id'], $secret);
            Session::delete('pending_totp_secret');
            return ['success' => true];
        });
    }

    public function enableTwoFactorEmail(array $params): void
    {
        $this->requireAuth(true);
        $this->json(function () {
            $user = Session::user();
            TwoFactorAuth::enableEmail((int)$user['id']);
            return ['success' => true];
        });
    }

    /** Désactiver la 2FA exige le mot de passe courant : ne pas laisser une session détournée
     *  (mais sans le mot de passe) désactiver la protection. */
    public function disableTwoFactor(array $params): void
    {
        $this->requireAuth(true);
        $this->json(function () {
            $user = Session::user();
            $password = $this->jsonInput()['password'] ?? '';
            if (!User::verify($user['email'], $password)) {
                return ['success' => false, 'error' => 'Mot de passe incorrect.'];
            }
            TwoFactorAuth::disable((int)$user['id']);
            return ['success' => true];
        });
    }

    public function updateProfile(array $params): void
    {
        $this->requireAuth(true);
        $user = Session::user();
        $name = trim($_POST['name'] ?? '');
        $color = $this->safeColor($_POST['color'] ?? null);
        $avatar = $this->uploadFamilyImage('avatar', 'avatar');
        // Un envoi d'avatar rejeté (format non supporté, fichier trop lourd…) ne doit pas passer
        // pour une mise à jour réussie — sans quoi rien ne prévient l'utilisateur que sa photo
        // n'a en réalité pas changé.
        $avatarError = $this->lastUploadError;

        $data = ['name' => $name ?: $user['name'], 'color' => $color];
        if ($avatar) {
            if ($user['avatar']) \App\Core\FileStore::deleteByRoute($user['avatar']);
            $data['avatar'] = $avatar;
        }
        $trackingEnabled = !empty($_POST['location_tracking_enabled']) ? 1 : 0;
        $data['location_tracking_enabled'] = $trackingEnabled;
        if (!empty($_POST['newsletter_opt_in'])) {
            \App\Models\Newsletter::subscribeAccount((int)$user['id'], $user['email'], $data['name']);
        } else {
            \App\Models\Newsletter::unsubscribeAccount((int)$user['id']);
        }
        // User::update() ignore un champ valant null (isset() sur $data) : une chaîne vide plutôt
        // que null permet de bien effacer le téléphone si le champ est vidé, pas seulement de le
        // renseigner.
        $data['phone'] = trim($_POST['phone'] ?? '');
        $birthday = trim($_POST['birthday'] ?? '');
        if ($birthday !== '') {
            $d = \DateTime::createFromFormat('Y-m-d', $birthday);
            $data['birthday'] = ($d && $d->format('Y-m-d') === $birthday && $d < new \DateTime()) ? $birthday : null;
        } else {
            $data['birthday'] = null;
        }
        User::update($user['id'], $data);
        if (!$trackingEnabled) {
            // Minimisation : une position n'a plus aucune utilité dès que le suivi est coupé.
            \App\Core\Database::execute(
                'UPDATE users SET last_lat=NULL, last_lng=NULL, last_location_at=NULL WHERE id=?',
                [$user['id']]
            );
        }

        $passwordError = null;
        $password = $_POST['password'] ?? '';
        if ($password) {
            // Le mot de passe actuel est exigé pour changer le mot de passe : sans ça, un
            // détournement de session (XSS, poste partagé laissé ouvert...) suffirait à
            // prendre le contrôle définitif du compte sans jamais connaître le mot de passe.
            $currentPassword = $_POST['current_password'] ?? '';
            if (!User::verify($user['email'], $currentPassword)) {
                $passwordError = 'Mot de passe actuel incorrect — le mot de passe n\'a pas été changé.';
            } elseif (strlen($password) < 8) {
                $passwordError = 'Le nouveau mot de passe doit faire au moins 8 caractères.';
            } else {
                User::updatePassword($user['id'], $password);
                // Invalide toutes les autres sessions/appareils ("se souvenir de moi" inclus) :
                // un attaquant qui avait un accès parallèle ne doit pas le conserver après que
                // la victime a changé son mot de passe. La session courante reste active en
                // avançant son propre login_at au-delà du nouveau force_logout_at.
                \App\Core\Database::execute('UPDATE users SET force_logout_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s'), $user['id']]);
                \App\Models\AuthToken::deleteForUser((int)$user['id']);
                Session::set('login_at', time());
            }
        }

        if ($avatarError) {
            Session::flash('error', 'Profil mis à jour, mais la photo n\'a pas pu être changée : ' . $avatarError);
        } elseif ($passwordError) {
            Session::flash('error', 'Profil mis à jour. ' . $passwordError);
        } else {
            Session::flash('success', 'Profil mis à jour.');
        }
        header('Location: ' . BASE_URL . '/settings');
        exit;
    }

    public function updateFamily(array $params): void
    {
        $this->requireAdmin();
        $user = Session::user();
        $name = trim($_POST['family_name'] ?? '');
        $tz   = $_POST['timezone'] ?? '';
        if (!$tz || !in_array($tz, \DateTimeZone::listIdentifiers())) $tz = null;
        if ($name) Family::update($user['family_id'], $name, [
            'timezone'             => $tz,
            'weather_city'         => trim($_POST['weather_city']         ?? ''),
            'school_zone'          => trim($_POST['school_zone']          ?? ''),
            'caldav_sync_interval' => trim($_POST['caldav_sync_interval'] ?? ''),
            'dark_mode_type'       => trim($_POST['dark_mode_type']       ?? 'off'),
            'dark_mode_start'      => trim($_POST['dark_mode_start']      ?? ''),
            'dark_mode_end'        => trim($_POST['dark_mode_end']        ?? ''),
            'sender_address'       => trim($_POST['sender_address']       ?? ''),
            'sender_postal_city'   => trim($_POST['sender_postal_city']   ?? ''),
        ]);
        Session::flash('success', 'Famille mise à jour.');
        header('Location: ' . BASE_URL . '/settings');
        exit;
    }

    public function regenerateCode(array $params): void
    {
        $this->requireAdmin();
        $user = Session::user();
        $code = Family::regenerateCode($user['family_id']);
        Session::flash('success', 'Nouveau code : ' . $code);
        header('Location: ' . BASE_URL . '/settings');
        exit;
    }

    public function updateModules(array $params): void
    {
        $this->requireAdmin();
        $user    = Session::user();
        $all     = array_keys(\App\Models\Family::MODULES);
        $enabled = $_POST['modules'] ?? [];
        $disabled = array_values(array_diff($all, $enabled));
        Family::setDisabledModules($user['family_id'], $disabled);
        Session::flash('success', 'Modules mis à jour.');
        header('Location: ' . BASE_URL . '/settings');
        exit;
    }

    /** Barre de navigation rapide (mobile/PWA) — préférence personnelle, pas un réglage
     *  d'administrateur familial : n'importe quel membre/admin choisit la sienne. */
    public function updateQuickNav(array $params): void
    {
        $this->requireAuth();
        $user = Session::user();
        $valid = array_keys(\App\Models\Family::MODULES);
        $selected = array_slice((array)($_POST['quick_nav'] ?? []), 0, 3);
        $slugs = array_values(array_intersect($selected, $valid));
        User::updateQuickNav((int)$user['id'], $slugs ?: null);
        Session::flash('success', 'Barre rapide mise à jour.');
        header('Location: ' . BASE_URL . '/settings');
        exit;
    }

    public function removeMember(array $params): void
    {
        $this->requireAdmin();
        $user = Session::user();
        $id = (int)$params['id'];
        if ($id !== $user['id']) {
            $member = User::findById($id);
            if ($member && $member['family_id'] === $user['family_id']) {
                // L'administrateur fondateur ne peut être retiré par personne d'autre que
                // lui-même (via la suppression de compte, qui gère déjà le transfert de rôle).
                if (!empty($member['is_founder']) && !$user['is_founder']) {
                    Session::flash('error', 'Seul l\'administrateur fondateur peut retirer son propre compte.');
                    header('Location: ' . BASE_URL . '/settings');
                    exit;
                }
                // Un co-parent retiré perd son accès à la garde partagée : journalisé dans le
                // journal d'activité (immuable) de chaque planning concerné, avant suppression
                // du compte — cohérent avec les autres actions liées à la garde partagée, voir
                // CustodyActivityLog. Sans effet si la journalisation n'est pas encore active
                // pour un planning (le co-parent ne s'y est jamais connecté).
                if ($member['role'] === 'coparent') {
                    foreach (Custody::getSchedulesForUser($id) as $schedule) {
                        CustodyActivityLog::record((int)$schedule['id'], (int)$user['id'], 'coparent_access_removed');
                    }
                }

                // Contenu préservé (jamais supprimé en cascade) et tracé dans deleted_users,
                // pour tout membre — voir AccountDeletion::deleteUser()/deleteCoparent().
                if ($member['role'] === 'coparent') {
                    AccountDeletion::deleteCoparent($id, 'family_admin');
                } else {
                    AccountDeletion::deleteUser($id, (int)$member['family_id'], 'family_admin');
                }
            }
        }
        header('Location: ' . BASE_URL . '/settings');
        exit;
    }

    /** Promeut un membre au rôle d'administrateur — n'importe quel admin peut le faire. */
    public function promoteMember(array $params): void
    {
        $this->requireAdmin();
        $user = Session::user();
        $id = (int)$params['id'];
        if ($id !== $user['id']) {
            $member = User::findById($id);
            if ($member && $member['family_id'] === $user['family_id'] && $member['role'] === 'member') {
                \App\Core\Database::execute("UPDATE users SET role='admin' WHERE id=?", [$id]);
                if (!empty($member['ldap_username'])) {
                    try {
                        \App\Core\LdapService::syncFamilyRole($member['ldap_username'], (int)$member['family_id'], true);
                    } catch (\Throwable $e) {
                        error_log('LdapService::syncFamilyRole failed on promote for user ' . $id . ': ' . $e->getMessage());
                    }
                    try {
                        \App\Core\NextcloudGroupFolderService::syncAdminDelegation((int)$member['family_id']);
                    } catch (\Throwable $e) {
                        error_log('NextcloudGroupFolderService::syncAdminDelegation failed on promote for user ' . $id . ': ' . $e->getMessage());
                    }
                }
                \App\Models\Notification::create(
                    $id, 'settings', 'Vous êtes maintenant administrateur',
                    $user['name'] . ' vous a promu administrateur de la famille.', BASE_URL . '/settings'
                );
            }
        }
        Session::flash('success', 'Membre promu administrateur.');
        header('Location: ' . BASE_URL . '/settings');
        exit;
    }

    /** Rétrograde un administrateur au rôle de membre — impossible sur l'administrateur
     *  fondateur, sauf par lui-même. */
    public function demoteMember(array $params): void
    {
        $this->requireAdmin();
        $user = Session::user();
        $id = (int)$params['id'];
        if ($id !== $user['id']) {
            $member = User::findById($id);
            if ($member && $member['family_id'] === $user['family_id'] && $member['role'] === 'admin') {
                if (!empty($member['is_founder']) && !$user['is_founder']) {
                    Session::flash('error', 'Seul l\'administrateur fondateur peut modifier son propre rôle.');
                    header('Location: ' . BASE_URL . '/settings');
                    exit;
                }
                \App\Core\Database::execute("UPDATE users SET role='member' WHERE id=?", [$id]);
                if (!empty($member['ldap_username'])) {
                    try {
                        \App\Core\LdapService::syncFamilyRole($member['ldap_username'], (int)$member['family_id'], false);
                    } catch (\Throwable $e) {
                        error_log('LdapService::syncFamilyRole failed on demote for user ' . $id . ': ' . $e->getMessage());
                    }
                    try {
                        \App\Core\NextcloudGroupFolderService::syncAdminDelegation((int)$member['family_id']);
                    } catch (\Throwable $e) {
                        error_log('NextcloudGroupFolderService::syncAdminDelegation failed on demote for user ' . $id . ': ' . $e->getMessage());
                    }
                }
                \App\Models\Notification::create(
                    $id, 'settings', 'Rôle administrateur retiré',
                    $user['name'] . ' vous a retiré le rôle d\'administrateur de la famille.', BASE_URL . '/settings'
                );
            }
        }
        Session::flash('success', 'Administrateur rétrogradé.');
        header('Location: ' . BASE_URL . '/settings');
        exit;
    }

    /** Bascule un membre vers le rôle "ado" : accès conservé aux modules du quotidien, mais
     *  automatiquement privé des modules financiers/juridiques/administratifs sensibles (voir
     *  Family::ADO_RESTRICTED_MODULES) — utile pour donner un accès autonome à un adolescent
     *  sans exposer le budget familial, le coffre-fort ou les dossiers de litige. */
    public function setAdo(array $params): void
    {
        $this->requireAdmin();
        $user = Session::user();
        $id = (int)$params['id'];
        if ($id !== $user['id']) {
            $member = User::findById($id);
            if ($member && $member['family_id'] === $user['family_id'] && $member['role'] === 'member') {
                \App\Core\Database::execute("UPDATE users SET role='ado' WHERE id=?", [$id]);
                \App\Models\Notification::create(
                    $id, 'settings', 'Type de compte modifié',
                    $user['name'] . ' a activé l\'accès « ado » sur votre compte : certains modules (budget, coffre-fort, litiges…) ne sont plus accessibles.', BASE_URL . '/settings'
                );
            }
        }
        Session::flash('success', 'Accès ado activé.');
        header('Location: ' . BASE_URL . '/settings');
        exit;
    }

    /** Rétablit un compte ado en membre à accès complet. */
    public function unsetAdo(array $params): void
    {
        $this->requireAdmin();
        $user = Session::user();
        $id = (int)$params['id'];
        if ($id !== $user['id']) {
            $member = User::findById($id);
            if ($member && $member['family_id'] === $user['family_id'] && $member['role'] === 'ado') {
                \App\Core\Database::execute("UPDATE users SET role='member' WHERE id=?", [$id]);
                \App\Models\Notification::create(
                    $id, 'settings', 'Type de compte modifié',
                    $user['name'] . ' a retiré la restriction « ado » de votre compte : accès complet rétabli.', BASE_URL . '/settings'
                );
            }
        }
        Session::flash('success', 'Accès complet rétabli.');
        header('Location: ' . BASE_URL . '/settings');
        exit;
    }

    /** Soumission d'un témoignage par un membre de la famille — toujours mis en attente de
     *  modération par un administrateur système avant toute publication (voir Testimonial). */
    public function submitTestimonial(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $data = $this->jsonInput();
            $authorName = trim($data['author_name'] ?? '') ?: $user['name'];
            $authorRole = trim($data['author_role'] ?? '') ?: null;
            $content = trim($data['content'] ?? '');
            $rating = (int)($data['rating'] ?? 0);
            $rating = ($rating >= 1 && $rating <= 5) ? $rating : null;
            if ($content === '' || mb_strlen($content) > 1000) {
                return ['success' => false, 'error' => 'Un témoignage (1000 caractères max) est requis.'];
            }
            \App\Models\Testimonial::submit((int)$user['family_id'], $authorName, $authorRole, $content, $rating);
            return ['success' => true];
        });
    }

    public function exportData(array $params): void
    {
        $this->requireAuth(true);
        $user = Session::user();
        $wholeFamily = ($_GET['scope'] ?? 'mine') === 'family';
        if ($wholeFamily && $user['role'] !== 'admin') {
            http_response_code(403);
            echo 'Réservé à l\'administrateur de la famille.';
            return;
        }

        $zipPath = DataExport::build((int)$user['id'], (int)$user['family_id'], $wholeFamily);
        $filename = ($wholeFamily ? 'famille' : 'mes-donnees') . '-' . date('Y-m-d') . '.zip';

        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($zipPath));
        readfile($zipPath);
        @unlink($zipPath);
        exit;
    }

    /** Nombre de membres de la famille autres que $excludeId. */
    private function otherMembersCount(int $familyId, int $excludeId): int
    {
        $row = \App\Core\Database::fetch(
            'SELECT COUNT(*) as n FROM users WHERE family_id=? AND id!=?',
            [$familyId, $excludeId]
        );
        return (int)($row['n'] ?? 0);
    }

    public function deleteAccount(array $params): void
    {
        $this->requireAuth(true);
        $this->json(function () {
            $user = Session::user();
            $familyId = (int)$user['family_id'];
            $data = $this->jsonInput();

            if ($user['role'] === 'admin' && $this->otherMembersCount($familyId, (int)$user['id']) > 0) {
                $action = $data['action'] ?? '';
                if ($action === 'transfer') {
                    $targetId = (int)($data['transfer_to_user_id'] ?? 0);
                    $target = User::findById($targetId);
                    if (!$target || $target['family_id'] !== $familyId || $targetId === (int)$user['id']) {
                        return ['success' => false, 'error' => 'Membre invalide.'];
                    }
                    AccountDeletion::transferAdminAndDelete((int)$user['id'], $targetId, $familyId);
                } elseif ($action === 'delete_family') {
                    AccountDeletion::deleteFamily($familyId);
                } else {
                    return ['success' => false, 'error' => 'Choisissez de transférer le rôle admin ou de supprimer la famille.'];
                }
            } else {
                // Membre non-admin, co-parent, ou admin seul dans sa famille : suppression directe
                // (dans ce dernier cas, la famille n'a plus personne d'autre à qui la confier).
                if ($user['role'] === 'admin') {
                    AccountDeletion::deleteFamily($familyId);
                } elseif ($user['role'] === 'coparent') {
                    AccountDeletion::deleteCoparent((int)$user['id']);
                } else {
                    AccountDeletion::deleteUser((int)$user['id'], $familyId);
                }
            }

            \App\Core\RememberMe::clear();
            Session::destroy();
            return ['success' => true, 'redirect' => BASE_URL . '/login'];
        });
    }

    public function getNotifications(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $notifications = Notification::getByUser($user['id'], 20);
            $unread = Notification::getUnreadCount($user['id']);
            return ['notifications' => $notifications, 'unread' => $unread];
        });
    }

    public function markNotificationRead(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            Notification::markRead((int)$params['id'], $user['id']);
            return ['success' => true];
        });
    }

    public function markAllNotificationsRead(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            Notification::markAllRead($user['id']);
            return ['success' => true];
        });
    }

    /**
     * Un admin de famille envoie une notification à ses membres. Si "inclure le co-parent"
     * est coché, les comptes ayant un accès garde partagée à cette famille (custody_access)
     * sont notifiés en plus, et l'envoi est journalisé dans le journal d'activité de la garde
     * partagée (immuable) pour chaque planning concerné.
     */
    public function sendNotification(array $params): void
    {
        $this->requireAdmin();
        $this->json(function () {
            $user = Session::user();
            $data = $this->jsonInput();
            $title = trim($data['title'] ?? '');
            $message = trim($data['message'] ?? '');
            $includeCoparent = !empty($data['include_coparent']);

            if (!$title || !$message) {
                return ['success' => false, 'error' => 'Titre et message requis.'];
            }
            if (mb_strlen($title) > 150 || mb_strlen($message) > 2000) {
                return ['success' => false, 'error' => 'Texte trop long.'];
            }

            $familyId = (int)$user['family_id'];

            $recipients = [];
            foreach (User::getByFamily($familyId) as $m) {
                if ((int)$m['id'] === (int)$user['id']) continue;
                if ($m['role'] === 'coparent' && !$includeCoparent) continue;
                $recipients[(int)$m['id']] = true;
            }

            $coparents = $includeCoparent ? Custody::getCoparentUsersForFamily($familyId) : [];
            foreach ($coparents as $cp) {
                if ((int)$cp['id'] !== (int)$user['id']) $recipients[(int)$cp['id']] = true;
            }

            foreach (array_keys($recipients) as $uid) {
                Notification::create($uid, 'family_admin', $title, $message, BASE_URL . '/');
            }

            if ($includeCoparent) {
                $scheduleIds = [];
                foreach ($coparents as $cp) {
                    foreach ($cp['schedule_ids'] as $sid) $scheduleIds[$sid] = true;
                }
                foreach (array_keys($scheduleIds) as $sid) {
                    CustodyActivityLog::record($sid, $user['id'], 'notification_sent', mb_strimwidth("$title — $message", 0, 150, '…'));
                }
            }

            return ['success' => true, 'count' => count($recipients)];
        });
    }

    /**
     * Connecte l'espace de stockage personnel du membre : obtient un mot de passe d'application
     * Nextcloud en s'authentifiant avec son identité réelle (voir
     * NextcloudService::mintAppPassword()), pour que les modules Documents/Albums/Calendrier/
     * Contacts agissent désormais avec SON compte plutôt qu'avec le compte admin partagé.
     * Redemande le mot de passe FamilyBoard courant (jamais stocké en clair au-delà de cet appel)
     * plutôt que de réutiliser une éventuelle session déjà ouverte, pour rester fiable même
     * longtemps après la connexion initiale.
     */
    public function connectNextcloudStorage(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $password = (string)($this->jsonInput()['password'] ?? '');
            if (!$password) return ['success' => false, 'error' => 'Mot de passe requis.'];

            $fresh = User::findById((int)$user['id']);
            if (!$fresh || !password_verify($password, $fresh['password'])) {
                return ['success' => false, 'error' => 'Mot de passe incorrect.'];
            }
            if (!$fresh['ldap_username']) {
                return ['success' => false, 'error' => "Votre espace de stockage n'est pas encore prêt — réessayez dans quelques minutes."];
            }

            $error = null;
            $appPassword = \App\Core\NextcloudService::mintAppPassword($fresh['ldap_username'], $password, $error);
            if (!$appPassword) {
                return ['success' => false, 'error' => $error ?: 'Connexion à Nextcloud refusée.'];
            }
            User::setNextcloudAppPassword((int)$user['id'], $appPassword);
            return ['success' => true];
        });
    }
}
