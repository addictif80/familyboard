<?php
namespace App\Controllers;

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


class AdminController extends Admin\AdminBaseController
{
    // ── Connexion ───────────────────────────────────────────────

    public function showLogin(array $params): void
    {
        if (\App\Core\AdminAuth::check()) {
            header('Location: ' . \App\Core\AdminPages::url(\App\Core\AdminPages::DEFAULT_PAGE));
            exit;
        }
        require BASE_PATH . '/templates/admin/login.php';
    }

    /** Verrouillage par IP ET par identifiant (un attaquant distribué garde sinon un budget illimité sur un compte). */
    private function loginLocked(string $scope, string $ip, string $username): bool
    {
        return \App\Models\LoginAttempt::isLocked($scope, $ip)
            || \App\Models\LoginAttempt::isLocked($scope, \App\Models\LoginAttempt::accountKey($username));
    }

    private function loginFailed(string $scope, string $ip, string $username, string $why): void
    {
        \App\Models\LoginAttempt::record($scope, $ip);
        \App\Models\LoginAttempt::record($scope, \App\Models\LoginAttempt::accountKey($username));
        \App\Core\AdminAudit::record($scope === 'admin' ? 'login.failed' : 'login.2fa_failed', $why, 'admin_account', null, ['username' => mb_substr($username, 0, 100)], 'failed', []);
    }

    public function login(array $params): void
    {
        $ip = \App\Core\ClientIp::resolve() ?? 'unknown';
        $user = trim($_POST['username'] ?? '');
        $pass = $_POST['password'] ?? '';

        if ($this->loginLocked('admin', $ip, $user)) {
            \App\Core\AdminAudit::record('login.locked', 'Connexion refusée : trop de tentatives', 'admin_account', null, ['username' => mb_substr($user, 0, 100)], 'denied', []);
            $_SESSION['admin_error'] = 'Trop de tentatives. Réessayez dans ' . \App\Models\LoginAttempt::minutesUntilUnlock() . ' minutes.';
            header('Location: ' . BASE_URL . '/admin/login');
            exit;
        }

        $account = \App\Core\AdminAuth::verifyPassword($user, $pass);
        if ($account === null) {
            $this->loginFailed('admin', $ip, $user, 'Identifiants incorrects');
            $_SESSION['admin_error'] = 'Identifiants incorrects.';
            header('Location: ' . BASE_URL . '/admin/login');
            exit;
        }

        if ((int)$account['totp_enabled'] === 1) {
            session_regenerate_id(true);
            $_SESSION['admin_2fa_pending'] = (int)$account['id'];
            $_SESSION['admin_2fa_since'] = time();
            header('Location: ' . BASE_URL . '/admin/login/2fa');
            exit;
        }
        $this->completeLogin($account, $ip, $user);
    }

    private function completeLogin(array $account, string $ip, string $typedUser): void
    {
        \App\Core\AdminAuth::startSession($account);
        \App\Models\LoginAttempt::clear('admin', $ip);
        \App\Models\LoginAttempt::clear('admin', \App\Models\LoginAttempt::accountKey($typedUser));
        \App\Models\LoginAttempt::clear('admin2fa', $ip);
        \App\Core\AdminAudit::record('login.ok', 'Connexion', 'admin_account', (string)$account['id'], [], 'ok', $account);
        header('Location: ' . \App\Core\AdminPages::url(\App\Core\AdminPages::DEFAULT_PAGE));
        exit;
    }

    /** Compte en attente de son 2e facteur (mot de passe déjà validé il y a moins de 5 minutes). */
    private function pendingTwoFactorAccount(): ?array
    {
        $id = (int)($_SESSION['admin_2fa_pending'] ?? 0);
        if (!$id || (int)($_SESSION['admin_2fa_since'] ?? 0) < time() - 300) return null;
        return Database::fetch('SELECT * FROM admin_accounts WHERE id = ? AND active = 1 AND totp_enabled = 1', [$id]);
    }

    public function showTwoFactor(array $params): void
    {
        if ($this->pendingTwoFactorAccount() === null) {
            header('Location: ' . BASE_URL . '/admin/login');
            exit;
        }
        require BASE_PATH . '/templates/admin/login_2fa.php';
    }

    public function verifyTwoFactor(array $params): void
    {
        $account = $this->pendingTwoFactorAccount();
        if ($account === null) {
            $_SESSION['admin_error'] = 'Session de connexion expirée, recommencez.';
            header('Location: ' . BASE_URL . '/admin/login');
            exit;
        }
        $ip = \App\Core\ClientIp::resolve() ?? 'unknown';
        if ($this->loginLocked('admin2fa', $ip, $account['username'])) {
            $_SESSION['admin_error'] = 'Trop de tentatives. Réessayez dans ' . \App\Models\LoginAttempt::minutesUntilUnlock() . ' minutes.';
            unset($_SESSION['admin_2fa_pending']);
            header('Location: ' . BASE_URL . '/admin/login');
            exit;
        }
        if (!\App\Core\AdminAuth::verifySecondFactor($account, (string)($_POST['code'] ?? ''))) {
            $this->loginFailed('admin2fa', $ip, $account['username'], 'Code de double authentification incorrect');
            $_SESSION['admin_error'] = 'Code incorrect.';
            header('Location: ' . BASE_URL . '/admin/login/2fa');
            exit;
        }
        $this->completeLogin($account, $ip, $account['username']);
    }

    public function logout(array $params): void
    {
        // Déconnexion = POST avec jeton CSRF (un lien ou une image d'un autre site ne doit pas déconnecter l'administrateur) ; en GET
        // (ancien favori) ou avec un jeton périmé : page de confirmation.
        if (\App\Core\AdminAuth::check() && (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !\App\Core\Csrf::verify())) {
            $adminShell = ['title' => 'Déconnexion', 'desc' => '', 'active' => null, 'crumbs' => [['Administration', null], ['Déconnexion', null]]];
            require BASE_PATH . '/templates/admin/logout_confirm.php';
            return;
        }
        if (\App\Core\AdminAuth::check()) {
            \App\Core\AdminAudit::record('logout', 'Déconnexion', 'admin_account', (string)\App\Core\AdminAuth::id());
        }
        \App\Core\AdminAuth::endSession();
        header('Location: ' . BASE_URL . '/admin/login');
        exit;
    }

    /** /admin : anciennes URL ?tab=…&sub=… redirigées vers la nouvelle arborescence (les signets
     *  et les liens externes continuent de fonctionner), sinon page d'accueil par défaut. */
    public function index(array $params): void
    {
        $this->requireSuperAdmin();
        $query = $_GET;
        $tab = (string)($query['tab'] ?? '');
        $target = $tab !== '' ? \App\Core\AdminPages::fromLegacy($tab, (string)($query['sub'] ?? '')) : null;
        $id = $target ?? \App\Core\AdminPages::DEFAULT_PAGE;
        unset($query['tab']);
        if ($id !== 'communication/historique') unset($query['sub']);
        $this->redirect('/admin/' . $id . ($query ? '?' . http_build_query($query) : ''));
    }

    /** /admin/<section>/<page> : page du registre (voir App\Core\AdminPages). */
    public function page(array $params): void
    {
        $this->requireSuperAdmin();
        $adminPage = \App\Core\AdminPages::find(($params['section'] ?? '') . '/' . ($params['page'] ?? ''));
        if ($adminPage === null) {
            http_response_code(404);
            require BASE_PATH . '/templates/404.php';
            return;
        }
        $perm = \App\Core\AdminPages::permFor($adminPage);
        if (!\App\Core\AdminAuth::can($perm)) {
            \App\Core\AdminAudit::record('page.denied', 'Accès refusé à la page « ' . $adminPage['title'] . ' »', 'page', $adminPage['id'], [], 'denied');
            $this->forbidden($perm);
        }
        $pageData = \App\Core\AdminPageData::forPage($adminPage);
        if (($_GET['export'] ?? '') === 'csv' && !empty($adminPage['csv'])) {
            if (isset($pageData['statsData']['csv'])) {
                $this->exportCsv($pageData['statsData']['csv'], $pageData['statsPeriod']['key']);
                return;
            }
            if (isset($pageData['auditCsv'])) {
                \App\Core\AdminAudit::record('export.audit', "Export CSV du journal d'audit", 'page', $adminPage['id'], \App\Core\AdminAudit::redact($_GET));
                $this->exportCsv($pageData['auditCsv'], 'audit');
                return;
            }
            if (isset($pageData['uaCsv'])) {
                \App\Core\AdminAudit::record('export.user_activity', "Export CSV du journal d'activité des membres", 'page', $adminPage['id'], \App\Core\AdminAudit::redact($_GET));
                $this->exportCsv($pageData['uaCsv'], 'activite');
                return;
            }
        }
        extract($pageData, EXTR_SKIP);
        require BASE_PATH . '/templates/admin/page.php';
    }

    /** Export CSV d'une page de statistiques (UTF-8 avec BOM, séparateur « ; » : ouvre bien dans Excel FR). */
    private function exportCsv(array $csv, string $period): void
    {
        $name = preg_replace('/[^a-z0-9_-]/', '', strtolower($csv['name'])) . '_' . $period . '_' . gmdate('Ymd') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        // Neutralise l'injection de formule (=, +, -, @) dans les cellules texte ouvertes par un tableur.
        $safe = fn($v) => is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false ? "'" . $v : $v;
        fputcsv($out, $csv['header'], ';');
        foreach ($csv['rows'] as $row) fputcsv($out, array_map($safe, $row), ';');
        fclose($out);
    }

    /** Recherche globale de la palette (Ctrl+K) : familles, utilisateurs, tickets. */
    public function search(array $params): void
    {
        $this->requireSuperAdmin();
        header('Content-Type: application/json');
        $q = trim((string)($_GET['q'] ?? ''));
        if (mb_strlen($q) < 2) { echo json_encode(['groups' => []]); return; }
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $groups = [];

        $fams = \App\Core\AdminAuth::can('clients.read') ? Database::fetchAll('SELECT id, name FROM families WHERE name LIKE ? ORDER BY name LIMIT 6', [$like]) : [];
        $groups[] = ['label' => 'Familles', 'items' => array_map(fn($f) => [
            't' => $f['name'], 's' => 'Famille #' . $f['id'],
            'u' => \App\Core\AdminPages::url('clients/utilisateurs') . '?family=' . (int)$f['id'],
        ], $fams)];

        $users = !\App\Core\AdminAuth::can('clients.read') ? [] : Database::fetchAll(
            'SELECT u.id, u.family_id, u.name, u.email, f.name AS family_name FROM users u JOIN families f ON f.id = u.family_id
             WHERE u.name LIKE ? OR u.email LIKE ? ORDER BY u.name LIMIT 6', [$like, $like]);
        $groups[] = ['label' => 'Utilisateurs', 'items' => array_map(fn($u) => [
            't' => $u['name'] . ' — ' . $u['email'], 's' => $u['family_name'],
            'u' => \App\Core\AdminPages::url('clients/utilisateurs') . '?family=' . (int)$u['family_id'],
        ], $users)];

        $tickets = !\App\Core\AdminAuth::can('support') ? [] : Database::fetchAll(
            'SELECT id, subject, status FROM support_tickets WHERE subject LIKE ?' . (ctype_digit($q) ? ' OR id = ' . (int)$q : '') . ' ORDER BY id DESC LIMIT 6', [$like]);
        $groups[] = ['label' => 'Tickets', 'items' => array_map(fn($t) => [
            't' => '#' . $t['id'] . ' ' . $t['subject'], 's' => $t['status'], 'u' => BASE_URL . '/admin/tickets/' . (int)$t['id'],
        ], $tickets)];

        echo json_encode(['groups' => $groups], JSON_UNESCAPED_UNICODE);
    }
}
