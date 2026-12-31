<?php
declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/vendor/autoload.php';


// Autoloader
spl_autoload_register(function (string $class) {
    $prefix = 'App\\';
    $baseDir = __DIR__ . '/src/';
    if (!str_starts_with($class, $prefix)) return;
    $relative = substr($class, strlen($prefix));
    $file = $baseDir . str_replace('\\', '/', $relative) . '.php';
    if (file_exists($file)) require $file;
});

use App\Core\Session;
use App\Core\Router;
use App\Controllers\AuthController;
use App\Controllers\DeletedAccountController;
use App\Controllers\DashboardController;
use App\Controllers\LoyaltyCardController;
use App\Controllers\TourController;
use App\Controllers\LegalController;
use App\Controllers\NewsletterController;
use App\Controllers\HelpController;
use App\Controllers\SearchController;
use App\Controllers\CalendarController;
use App\Controllers\WallController;
use App\Controllers\FollowController;
use App\Controllers\DirectMessageController;
use App\Controllers\AlbumController;
use App\Controllers\TaskController;
use App\Controllers\ChatController;
use App\Controllers\BudgetController;
use App\Controllers\CustodyController;
use App\Controllers\ProjectController;
use App\Controllers\VaultwardenProxyController;
use App\Controllers\VaultPasswordsController;
use App\Controllers\FamilyChildController;
use App\Controllers\OnboardingController;
use App\Controllers\InvitationController;
use App\Controllers\CoparentController;
use App\Controllers\ContactController;
use App\Controllers\WishlistController;
use App\Controllers\WishlistChildAccessController;
use App\Controllers\PollController;
use App\Controllers\NoteController;
use App\Controllers\PortalLinkController;
use App\Controllers\HighlightController;
use App\Controllers\AdminController;
use App\Controllers\NextcloudInboxController;
use App\Controllers\MailScanController;
use App\Controllers\MailController;
use App\Controllers\ShareTargetController;
use App\Controllers\SupportController;
use App\Controllers\WarrantyController;
use App\Controllers\MedicalTreatmentController;
use App\Controllers\DocumentController;
use App\Controllers\FamilyWallController;
use App\Controllers\BabyController;
use App\Controllers\PushController;
use App\Controllers\LocationController;
use App\Controllers\EmergencyController;
use App\Controllers\CommLogController;
use App\Controllers\AnnouncementController;
use App\Controllers\MealController;
use App\Controllers\LetterController;
use App\Controllers\DisputeController;
use App\Controllers\SchoolController;
use App\Controllers\EmploymentController;
use App\Controllers\NannyController;
use App\Controllers\DealController;
use App\Controllers\HealthController;
use App\Controllers\HealthShareController;
use App\Controllers\VehicleController;
use App\Controllers\PetController;
use App\Controllers\MeterController;
use App\Controllers\AdminProcedureController;
use App\Controllers\LeaveRequestController;
use App\Controllers\TravelController;
use App\Controllers\VaultController;
use App\Controllers\VaultAccessController;
use App\Controllers\BirthListController;
use App\Controllers\BirthListAccessController;
use App\Controllers\AiAssistantController;
use App\Controllers\AnnualRecapController;
use App\Controllers\MigrationController;
use App\Controllers\CalendarFeedController;
use App\Controllers\StockController;
use App\Controllers\RecordController;
use App\Controllers\SubscriptionController;
use App\Controllers\MemberStorageController;
use App\Controllers\SitterController;
use App\Controllers\KioskController;
use App\Controllers\NotificationController;
use App\Controllers\AlertController;
use App\Controllers\ErrorReportController;
use App\Controllers\FriendController;
use App\Controllers\AdditionController;
use App\Controllers\FileController;

Session::start();

// En-têtes de sécurité de base, appliqués à toutes les réponses. La CSP autorise le JS/CSS
// inline ('unsafe-inline') car l'app en dépend massivement (onclick= dans les templates,
// <script> inline) — une réécriture complète vers des gestionnaires d'évènements externes
// sortirait du cadre de ce durcissement ; la CSP garde malgré tout de la valeur en bloquant le
// chargement de script/style/frame depuis un domaine non listé (utile si une XSS venait à
// injecter une balise <script src="https://evil.example/...">).
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; "
    . "script-src 'self' 'unsafe-inline'; "
    . "style-src 'self' 'unsafe-inline'; "
    . "font-src 'self'; "
    . "img-src 'self' data: blob:; "
    . "media-src 'self' blob:; "
    . "connect-src 'self' https://geocoding-api.open-meteo.com https://api.open-meteo.com https://nominatim.openstreetmap.org; "
    . "frame-src 'self' https://www.openstreetmap.org; "
    . "worker-src 'self'; "
    . "object-src 'none'; "
    . "base-uri 'self'; "
    . "form-action 'self'; "
    . "frame-ancestors 'self';");

// Global exception handler — ensures a clean HTTP response even on fatal
// errors, and automatically opens a support ticket in the affected user's
// name (continuous technical-error monitoring — see App\Core\ErrorReporter).
set_exception_handler(function (\Throwable $e) {
    if (!headers_sent()) {
        http_response_code(500);
    }
    \App\Core\ErrorReporter::report('server', $e->getMessage(), [
        'file' => $e->getFile(),
        'line' => $e->getLine(),
    ]);
    $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
        || (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'));
    // Le message complet (souvent des fragments de requête SQL, des chemins serveur...) est déjà
    // journalisé ci-dessus via ErrorReporter — inutile et risqué de le renvoyer au navigateur.
    $publicMessage = APP_DEBUG ? $e->getMessage() : 'Une erreur est survenue. L\'équipe technique a été prévenue.';
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['error' => $publicMessage]);
    } else {
        echo '<h1>Erreur interne</h1><p>' . htmlspecialchars($publicMessage) . '</p>';
    }
    exit;
});

// Catches the remaining fatal errors that PHP does not raise as a Throwable
// (memory exhaustion, max execution time, parse errors in included files…)
// so they too trigger a support ticket AND a clean response, instead of
// leaving the browser with PHP/the server's own bare error output — which
// is otherwise indistinguishable from the request never having reached the
// app at all (e.g. a body-size limit rejected upstream by the web server).
register_shutdown_function(function () {
    $error = error_get_last();
    if (!$error || !in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        return;
    }
    \App\Core\ErrorReporter::report('server', $error['message'], [
        'file' => $error['file'],
        'line' => $error['line'],
    ]);
    if (headers_sent()) return;
    http_response_code(500);
    $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
        || (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'));
    $publicMessage = APP_DEBUG ? $error['message'] : 'Une erreur est survenue. L\'équipe technique a été prévenue.';
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['error' => $publicMessage]);
    } else {
        echo '<h1>Erreur interne</h1><p>' . htmlspecialchars($publicMessage) . '</p>';
    }
});

// ── IP block check ────────────────────────────────────────────
// ClientIp::resolve() ne croit X-Forwarded-For / X-Real-IP que si la connexion vient d'un proxy de
// confiance (nginx proxy manager sur le Tailnet…) : derrière lui, REMOTE_ADDR vaut l'IP du proxy,
// donc bloquer REMOTE_ADDR ne bloquait personne d'utile (et bloquer l'IP du proxy bloquerait tout
// le monde). S'applique aussi à /admin : une IP bloquée doit l'être partout, sinon un attaquant
// bloqué continue de pouvoir marteler /admin/login.
try {
    $clientIp = \App\Core\ClientIp::resolve() ?? '';
    if ($clientIp) {
        $blockedIp = \App\Core\Database::fetch('SELECT reason FROM blocked_ips WHERE ip=? LIMIT 1', [$clientIp]);
        if ($blockedIp) {
            http_response_code(403);
            $reason = $blockedIp['reason'] ?? '';
            require BASE_PATH . '/templates/blocked.php';
            exit;
        }
    }
} catch (\Throwable) {}

// Auto-apply any pending SQL migrations
try {
    \App\Core\Database::autoMigrate(BASE_PATH . '/database');
} catch (\Throwable $e) {
    error_log('Migration error: ' . $e->getMessage());
}

// Restore a persistent login (PWA) from the remember-me cookie if the PHP
// session has expired or been cleared.
if (!Session::isLoggedIn()) {
    try {
        \App\Core\RememberMe::attempt();
    } catch (\Throwable $e) {
        error_log('RememberMe error: ' . $e->getMessage());
    }
}

// Apply family timezone as early as possible (graceful fallback if migration not yet applied)
$_appTz = 'Europe/Paris';
if (Session::isLoggedIn()) {
    try {
        $_appTz = \App\Models\Family::getTimezone(Session::user()['family_id']);
    } catch (\Throwable) { /* column may not exist yet */ }
}
date_default_timezone_set($_appTz);
define('APP_TIMEZONE', $_appTz);
unset($_appTz);

// Mode maintenance (voir App\Core\MaintenanceMode) : page 503 pour tous sauf /admin et les administrateurs connectés.
if (\App\Core\MaintenanceMode::blocksCurrentRequest()) {
    \App\Core\MaintenanceMode::respond();
}

$router = new Router();

// Auth
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->get('/register', [AuthController::class, 'showRegister']);
$router->post('/register', [AuthController::class, 'register']);
$router->get('/logout', [AuthController::class, 'logout']);   // page de confirmation seulement
$router->post('/logout', [AuthController::class, 'logout']);  // la déconnexion réelle : POST + jeton CSRF
$router->get('/login/2fa', [AuthController::class, 'showTwoFactor']);
$router->post('/login/2fa', [AuthController::class, 'verifyTwoFactor']);
$router->post('/login/2fa/resend', [AuthController::class, 'resendTwoFactorEmail']);
$router->get('/forgot-password', [AuthController::class, 'showForgotPassword']);
$router->post('/forgot-password', [AuthController::class, 'forgotPassword']);
$router->get('/reset-password/:token', [AuthController::class, 'showResetPassword']);
$router->post('/reset-password/:token', [AuthController::class, 'resetPassword']);
$router->get('/compte-supprime', [DeletedAccountController::class, 'showRequestForm']);
$router->post('/compte-supprime', [DeletedAccountController::class, 'submitRequest']);

// Pages publiques (accessibles sans compte)
$router->get('/confidentialite', [LegalController::class, 'privacy']);
$router->get('/cgu', [LegalController::class, 'terms']);
$router->get('/faq', [LegalController::class, 'faq']);
$router->post('/newsletter/subscribe', [NewsletterController::class, 'subscribe']);
$router->get('/newsletter/unsubscribe', [NewsletterController::class, 'unsubscribe']);

// Guide d'utilisation (réservé aux utilisateurs connectés)
$router->get('/aide', [HelpController::class, 'index']);
$router->get('/aide/:slug', [HelpController::class, 'chapter']);
$router->get('/api/help/search', [HelpController::class, 'search']);

// Recherche globale (contenu réel, pas seulement les pages/modules)
$router->get('/api/search', [SearchController::class, 'search']);

// Dashboard
$router->get('/', [DashboardController::class, 'index']);
$router->post('/api/dashboard/widgets', [DashboardController::class, 'saveWidgets']);
$router->post('/api/dashboard/quick-access', [DashboardController::class, 'saveQuickAccess']);
$router->post('/api/dashboard/weekly-digest/dismiss', [DashboardController::class, 'dismissWeeklyDigest']);
$router->post('/api/tour/seen', [TourController::class, 'markSeen']);

// Calendar
$router->get('/calendar', [CalendarController::class, 'index']);
$router->get('/api/calendar/events', [CalendarController::class, 'apiEvents']);
$router->post('/api/calendar/events', [CalendarController::class, 'create']);
$router->post('/api/calendar/events/:id', [CalendarController::class, 'update']);
$router->post('/api/calendar/events/:id/delete', [CalendarController::class, 'delete']);
$router->post('/api/calendar/import-ics', [CalendarController::class, 'importIcs']);
$router->post('/api/calendar/caldav', [CalendarController::class, 'addCalDAV']);
$router->post('/api/calendar/caldav/:id/sync', [CalendarController::class, 'syncCalDAV']);
$router->post('/api/calendar/caldav/:id/delete', [CalendarController::class, 'deleteCalDAV']);
$router->get('/api/calendar/friend-families', [CalendarController::class, 'apiFriendFamilies']);
$router->get('/api/calendar/share-invitations', [CalendarController::class, 'apiShareInvitations']);
$router->post('/api/calendar/share-invitations/:id/accept', [CalendarController::class, 'acceptShareInvitation']);
$router->post('/api/calendar/share-invitations/:id/decline', [CalendarController::class, 'declineShareInvitation']);
$router->post('/api/calendar/share-changes/:id/resolve', [CalendarController::class, 'resolveShareChange']);

// Familles amies
$router->get('/api/friends', [FriendController::class, 'list']);
$router->post('/api/friends/request', [FriendController::class, 'request']);
$router->post('/api/friends/:id/accept', [FriendController::class, 'accept']);
$router->post('/api/friends/:id/decline', [FriendController::class, 'decline']);
$router->post('/api/friends/:id/remove', [FriendController::class, 'remove']);

// Additions (partage de frais + cagnotte)
$router->get('/additions', [AdditionController::class, 'index']);
$router->post('/api/additions', [AdditionController::class, 'create']);
$router->post('/api/additions/:id/delete', [AdditionController::class, 'delete']);
$router->post('/api/additions/:id/participants', [AdditionController::class, 'inviteParticipant']);
$router->post('/api/additions/participants/:id/respond', [AdditionController::class, 'respond']);
$router->post('/api/additions/participants/:id/paid', [AdditionController::class, 'markParticipantPaid']);
$router->get('/letters', [LetterController::class, 'index']);
$router->post('/api/letters', [LetterController::class, 'create']);
$router->post('/api/letters/:id', [LetterController::class, 'update']);
$router->post('/api/letters/:id/delete', [LetterController::class, 'delete']);
$router->post('/api/letter-templates', [LetterController::class, 'createTemplate']);
$router->post('/api/letter-templates/:id/delete', [LetterController::class, 'deleteTemplate']);
$router->get('/disputes', [DisputeController::class, 'index']);
$router->post('/api/disputes', [DisputeController::class, 'create']);
$router->post('/api/disputes/:id', [DisputeController::class, 'update']);
$router->post('/api/disputes/:id/status', [DisputeController::class, 'setStatus']);
$router->post('/api/disputes/:id/delete', [DisputeController::class, 'delete']);
$router->post('/api/disputes/:id/documents', [DisputeController::class, 'uploadDocument']);
$router->post('/api/disputes/:id/documents/:docId/delete', [DisputeController::class, 'deleteDocument']);
$router->get('/disputes/:id/documents/:docId', [DisputeController::class, 'serveFile']);
$router->post('/api/disputes/:id/exchanges', [DisputeController::class, 'addExchange']);
$router->post('/api/disputes/:id/exchanges/:exchangeId/delete', [DisputeController::class, 'deleteExchange']);
$router->post('/api/disputes/:id/share', [DisputeController::class, 'share']);
$router->post('/api/disputes/:id/share/regenerate', [DisputeController::class, 'regenerateShare']);
$router->post('/api/disputes/:id/share/revoke', [DisputeController::class, 'revokeShare']);
$router->get('/share/dispute/:token', [DisputeController::class, 'publicView']);
$router->get('/share/dispute/:token/documents/:docId', [DisputeController::class, 'publicServeFile']);
$router->get('/school', [SchoolController::class, 'index']);
$router->post('/api/school/students', [SchoolController::class, 'createStudent']);
$router->post('/api/school/students/:id', [SchoolController::class, 'updateStudent']);
$router->post('/api/school/students/:id/delete', [SchoolController::class, 'deleteStudent']);
$router->post('/api/school/students/:id/subjects', [SchoolController::class, 'addSubject']);
$router->post('/api/school/students/:id/subjects/:subjectId/delete', [SchoolController::class, 'deleteSubject']);
$router->post('/api/school/students/:id/timetable', [SchoolController::class, 'addTimetableSlot']);
$router->post('/api/school/students/:id/timetable/:slotId/delete', [SchoolController::class, 'deleteTimetableSlot']);
$router->post('/api/school/students/:id/grades', [SchoolController::class, 'addGrade']);
$router->post('/api/school/students/:id/grades/:gradeId/delete', [SchoolController::class, 'deleteGrade']);
$router->post('/api/school/students/:id/absences', [SchoolController::class, 'addAbsence']);
$router->post('/api/school/students/:id/absences/:absenceId/justify', [SchoolController::class, 'toggleAbsenceJustified']);
$router->post('/api/school/students/:id/absences/:absenceId/delete', [SchoolController::class, 'deleteAbsence']);
$router->post('/api/school/students/:id/activities', [SchoolController::class, 'addActivity']);
$router->post('/api/school/students/:id/activities/:activityId/delete', [SchoolController::class, 'deleteActivity']);
$router->post('/api/school/students/:id/documents', [SchoolController::class, 'uploadDocument']);
$router->post('/api/school/students/:id/documents/:docId/delete', [SchoolController::class, 'deleteDocument']);
$router->get('/school/students/:id/documents/:docId', [SchoolController::class, 'serveFile']);
$router->post('/api/school/students/:id/links', [SchoolController::class, 'updateLinks']);
$router->post('/api/school/students/:id/documents/link', [SchoolController::class, 'updateLinkedDocuments']);

// ── Abonnement (Stripe Billing) ──────────────────────────────
$router->get('/abonnement', [SubscriptionController::class, 'index']);
$router->get('/abonnement/choix', [SubscriptionController::class, 'choice']);
$router->post('/abonnement/confirm-free', [SubscriptionController::class, 'confirmFree']);
$router->post('/api/subscription/checkout', [SubscriptionController::class, 'checkout']);
$router->post('/api/subscription/portal', [SubscriptionController::class, 'portal']);
$router->post('/stripe/webhook', [SubscriptionController::class, 'webhook']);
// Messagerie par famille : scans reçus d'abmailserver (signature HMAC, désactivé par défaut)
$router->post('/api/mail-scan/ingest', [MailScanController::class, 'ingest']);
$router->get('/messagerie', [MailController::class, 'index']);
$router->post('/messagerie/ouvrir', [MailController::class, 'open']);
$router->get('/api/mail/unread', [MailController::class, 'unread']);
$router->get('/api/mail/recent', [MailController::class, 'recent']);
$router->post('/api/mail/scan/:id/adopt', [MailController::class, 'adopt']);
$router->post('/api/mail/scan/:id/dismiss', [MailController::class, 'dismiss']);
$router->post('/api/storage/checkout', [MemberStorageController::class, 'checkout']);
$router->post('/api/storage/request', [MemberStorageController::class, 'requestStorage']);
$router->post('/api/storage/requests/:id/approve', [MemberStorageController::class, 'approveAndPay']);
$router->post('/api/storage/requests/:id/reject', [MemberStorageController::class, 'rejectRequest']);
$router->post('/api/storage/family/checkout', [MemberStorageController::class, 'familyCheckout']);
$router->post('/api/storage/portal', [MemberStorageController::class, 'portal']);

// ── Suivi salarié ─────────────────────────────────────────────
$router->get('/employment', [EmploymentController::class, 'index']);
$router->post('/api/employment/profiles', [EmploymentController::class, 'createProfile']);
$router->post('/api/employment/profiles/:id', [EmploymentController::class, 'updateProfile']);
$router->post('/api/employment/profiles/:id/delete', [EmploymentController::class, 'deleteProfile']);
$router->get('/api/employment/siren-lookup', [EmploymentController::class, 'sirenLookup']);
$router->post('/api/employment/profiles/:id/schedule', [EmploymentController::class, 'setSchedule']);
$router->post('/api/employment/profiles/:id/exceptions', [EmploymentController::class, 'addException']);
$router->post('/api/employment/profiles/:id/exceptions/:exceptionId/delete', [EmploymentController::class, 'deleteException']);
$router->post('/api/employment/profiles/:id/leave-adjustments', [EmploymentController::class, 'addLeaveAdjustment']);
$router->post('/api/employment/profiles/:id/leave-adjustments/:adjustmentId/delete', [EmploymentController::class, 'deleteLeaveAdjustment']);
$router->post('/api/employment/profiles/:id/primes', [EmploymentController::class, 'addPrime']);
$router->post('/api/employment/profiles/:id/primes/:primeId/delete', [EmploymentController::class, 'deletePrime']);
$router->post('/api/employment/profiles/:id/compute-payslip', [EmploymentController::class, 'computePayslip']);
$router->get('/employment/profiles/:id/payslip/:year/:month/pdf', [EmploymentController::class, 'payslipPdf']);
$router->post('/api/employment/profiles/:id/sick-leaves', [EmploymentController::class, 'addSickLeave']);
$router->post('/api/employment/profiles/:id/sick-leaves/:sickLeaveId', [EmploymentController::class, 'updateSickLeave']);
$router->post('/api/employment/profiles/:id/sick-leaves/:sickLeaveId/delete', [EmploymentController::class, 'deleteSickLeave']);
$router->post('/api/employment/profiles/:id/documents/link', [EmploymentController::class, 'updateLinkedDocuments']);

// ── Suivi nounou ──────────────────────────────────────────────
$router->get('/nanny', [NannyController::class, 'index']);
$router->post('/api/nanny/entries', [NannyController::class, 'addEntry']);
$router->post('/api/nanny/entries/:id', [NannyController::class, 'updateEntry']);
$router->post('/api/nanny/entries/:id/delete', [NannyController::class, 'deleteEntry']);
$router->get('/nanny/report/:year/:month/pdf', [NannyController::class, 'monthlyPdf']);
$router->get('/nanny/report/:year/pdf', [NannyController::class, 'annualPdf']);

// ── Bons plans ────────────────────────────────────────────────
$router->get('/deals', [DealController::class, 'index']);
$router->post('/api/deals', [DealController::class, 'create']);
$router->post('/api/deals/:id', [DealController::class, 'update']);
$router->post('/api/deals/:id/delete', [DealController::class, 'delete']);
$router->get('/deals/:id/file', [DealController::class, 'serveFile']);

// ── Santé ─────────────────────────────────────────────────────
$router->get('/health', [HealthController::class, 'index']);
$router->post('/api/health/entries', [HealthController::class, 'addEntry']);
$router->post('/api/health/entries/:id/delete', [HealthController::class, 'deleteEntry']);
$router->post('/api/health/growth', [HealthController::class, 'addGrowth']);
$router->post('/api/health/growth/:id/delete', [HealthController::class, 'deleteGrowth']);
$router->post('/api/health/doctors', [HealthController::class, 'addDoctor']);
$router->post('/api/health/doctors/:id', [HealthController::class, 'updateDoctor']);
$router->post('/api/health/doctors/:id/delete', [HealthController::class, 'deleteDoctor']);
$router->post('/api/health/share-links', [HealthController::class, 'createShareLink']);
$router->post('/api/health/share-links/:id/revoke', [HealthController::class, 'revokeShareLink']);
$router->get('/health-share/:token', [HealthShareController::class, 'view']);

// ── Véhicules ─────────────────────────────────────────────────
$router->get('/vehicles', [VehicleController::class, 'index']);
$router->post('/api/vehicles', [VehicleController::class, 'create']);
$router->post('/api/vehicles/:id', [VehicleController::class, 'update']);
$router->post('/api/vehicles/:id/delete', [VehicleController::class, 'delete']);
$router->post('/api/vehicles/:id/maintenance', [VehicleController::class, 'addMaintenance']);
$router->post('/api/vehicles/:id/maintenance/:maintenanceId/delete', [VehicleController::class, 'deleteMaintenance']);

// ── Animaux de compagnie ─────────────────────────────────────
$router->get('/pets', [PetController::class, 'index']);
$router->post('/api/pets', [PetController::class, 'create']);
$router->post('/api/pets/:id', [PetController::class, 'update']);
$router->post('/api/pets/:id/delete', [PetController::class, 'delete']);
$router->post('/api/pets/:id/care', [PetController::class, 'addCareEntry']);
$router->post('/api/pets/:id/care/:careId/delete', [PetController::class, 'deleteCareEntry']);

// ── Cartes de fidélité ────────────────────────────────────────
$router->get('/loyalty-cards', [LoyaltyCardController::class, 'index']);
$router->post('/api/loyalty-cards', [LoyaltyCardController::class, 'create']);
$router->post('/api/loyalty-cards/:id', [LoyaltyCardController::class, 'update']);
$router->post('/api/loyalty-cards/:id/delete', [LoyaltyCardController::class, 'delete']);

// ── Compteurs & consommation ─────────────────────────────────
$router->get('/meters', [MeterController::class, 'index']);
$router->post('/api/meters', [MeterController::class, 'create']);
$router->post('/api/meters/:id', [MeterController::class, 'update']);
$router->post('/api/meters/:id/delete', [MeterController::class, 'delete']);
$router->post('/api/meters/:id/readings', [MeterController::class, 'addReading']);
$router->post('/api/meters/:id/readings/:readingId/delete', [MeterController::class, 'deleteReading']);

// ── Démarches administratives ────────────────────────────────
$router->get('/admin-procedures', [AdminProcedureController::class, 'index']);
$router->post('/api/admin-procedures', [AdminProcedureController::class, 'create']);
$router->post('/api/admin-procedures/:id/done', [AdminProcedureController::class, 'toggleDone']);
$router->post('/api/admin-procedures/:id/delete', [AdminProcedureController::class, 'delete']);

// ── Congés familiaux ──────────────────────────────────────────
$router->get('/leave', [LeaveRequestController::class, 'index']);
$router->post('/api/leave', [LeaveRequestController::class, 'create']);
$router->post('/api/leave/:id/delete', [LeaveRequestController::class, 'delete']);

$router->get('/travels', [TravelController::class, 'index']);
$router->post('/api/travels', [TravelController::class, 'create']);
$router->post('/api/travels/:id', [TravelController::class, 'update']);
$router->post('/api/travels/:id/delete', [TravelController::class, 'delete']);
$router->post('/api/travels/:id/reservations', [TravelController::class, 'addReservation']);
$router->post('/api/travels/:id/reservations/:reservationId/delete', [TravelController::class, 'deleteReservation']);

$router->get('/vault', [VaultController::class, 'index']);
$router->post('/api/vault/entries', [VaultController::class, 'createEntry']);
$router->post('/api/vault/entries/:id', [VaultController::class, 'updateEntry']);
$router->post('/api/vault/entries/:id/delete', [VaultController::class, 'deleteEntry']);
$router->get('/api/vault/entries/:id/file', [VaultController::class, 'serveFile']);
$router->get('/api/vault/download-all', [VaultController::class, 'downloadAll']);
$router->post('/api/vault/trustees', [VaultController::class, 'createTrustee']);
$router->post('/api/vault/trustees/:id/delete', [VaultController::class, 'deleteTrustee']);
$router->post('/api/vault/trustees/:id/decide', [VaultController::class, 'decideTrustee']);
$router->post('/api/vault/trustees/:id/revoke', [VaultController::class, 'revokeTrustee']);
$router->get('/vault-access/:token', [VaultAccessController::class, 'view']);
$router->post('/vault-access/:token/request', [VaultAccessController::class, 'request']);
$router->get('/vault-access/:token/entries/:id/file', [VaultAccessController::class, 'serveFile']);
$router->get('/vault-access/:token/download-all', [VaultAccessController::class, 'downloadAll']);

$router->get('/api/birth-list', [BirthListController::class, 'get']);
$router->post('/api/birth-list/regenerate-link', [BirthListController::class, 'regenerateLink']);
$router->post('/api/birth-list/items', [BirthListController::class, 'createItem']);
$router->post('/api/birth-list/items/:id', [BirthListController::class, 'updateItem']);
$router->post('/api/birth-list/items/:id/delete', [BirthListController::class, 'deleteItem']);
$router->get('/liste-naissance/:token', [BirthListAccessController::class, 'view']);
$router->get('/liste-naissance/items/:itemId/image', [BirthListAccessController::class, 'serveImage']);
$router->post('/liste-naissance/:token/items/:itemId/reserve', [BirthListAccessController::class, 'reserve']);
$router->post('/liste-naissance/:token/items/:itemId/unreserve', [BirthListAccessController::class, 'unreserve']);
$router->get('/ai-assistant', [AiAssistantController::class, 'index']);
$router->get('/api/ai-assistant/messages', [AiAssistantController::class, 'getMessages']);
$router->post('/api/ai-assistant/message', [AiAssistantController::class, 'sendMessage']);
$router->get('/annual-recap', [AnnualRecapController::class, 'index']);
$router->get('/api/annual-recap/data', [AnnualRecapController::class, 'data']);
$router->get('/migration', [MigrationController::class, 'index']);
$router->get('/calendar-feed/:token', [CalendarFeedController::class, 'ics']);
$router->post('/api/calendar-feed/token', [CalendarFeedController::class, 'getToken']);
$router->post('/api/calendar-feed/regenerate', [CalendarFeedController::class, 'regenerate']);
$router->get('/stock', [StockController::class, 'index']);
$router->post('/api/stock/items', [StockController::class, 'create']);
$router->post('/api/stock/items/:id', [StockController::class, 'update']);
$router->post('/api/stock/items/:id/delete', [StockController::class, 'delete']);
$router->post('/api/stock/items/:id/adjust', [StockController::class, 'adjust']);
$router->get('/api/records/:type/:id/preview', [RecordController::class, 'preview']);

$router->post('/api/additions/:id/payments', [AdditionController::class, 'recordPayment']);
$router->post('/api/additions/:addition_id/payments/:id/delete', [AdditionController::class, 'deletePayment']);
$router->get('/additions/espace/:token', [AdditionController::class, 'guestSpace']);
$router->post('/additions/espace/:token/participants/:id/respond', [AdditionController::class, 'guestRespond']);
$router->get('/api/coparent/additions', [CoparentController::class, 'additionsList']);

// Wall
$router->get('/wall', [WallController::class, 'index']);
$router->post('/wall', [WallController::class, 'create']);
$router->post('/wall/:id/delete', [WallController::class, 'delete']);
$router->post('/api/wall/:id/update', [WallController::class, 'update']);
$router->post('/api/wall/:id/comment', [WallController::class, 'addComment']);
$router->post('/api/wall/:id/react', [WallController::class, 'toggleReaction']);
$router->get('/api/wall/more', [WallController::class, 'loadMore']);
$router->post('/wall/:id/approve', [WallController::class, 'approve']);
$router->post('/wall/:id/reject', [WallController::class, 'reject']);
$router->post('/api/wall/share-photo', [WallController::class, 'sharePhoto']);
$router->get('/api/wall/my-album-photos', [WallController::class, 'myAlbumPhotos']);

// Abonnements (mur familial "réseau social")
$router->post('/api/follow/request', [FollowController::class, 'request']);
$router->post('/api/follow/accept', [FollowController::class, 'accept']);
$router->post('/api/follow/remove', [FollowController::class, 'removeAsFollower']);
$router->post('/api/follow/remove-follower', [FollowController::class, 'removeFollower']);

// Messages privés (entre membres qui se suivent mutuellement)
$router->get('/messages', [DirectMessageController::class, 'inbox']);
$router->get('/messages/:userId', [DirectMessageController::class, 'thread']);
$router->post('/api/messages/:userId/send', [DirectMessageController::class, 'send']);
$router->get('/api/messages/:userId/poll', [DirectMessageController::class, 'poll']);

// Albums photo
$router->get('/albums', [AlbumController::class, 'index']);
$router->get('/albums/:id', [AlbumController::class, 'show']);
$router->post('/api/albums', [AlbumController::class, 'create']);
$router->post('/api/albums/:id', [AlbumController::class, 'update']);
$router->post('/api/albums/:id/delete', [AlbumController::class, 'delete']);
$router->post('/api/albums/:id/share', [AlbumController::class, 'share']);
$router->post('/api/albums/:id/wall-scope', [AlbumController::class, 'setWallScope']);
$router->post('/albums/:id/photos', [AlbumController::class, 'addPhoto']);
$router->post('/api/albums/photos/:id/delete', [AlbumController::class, 'deletePhoto']);
$router->post('/api/albums/:id/public-link', [AlbumController::class, 'publicLinkCreate']);
$router->post('/api/albums/:id/public-link/update', [AlbumController::class, 'publicLinkUpdate']);
$router->post('/api/albums/:id/public-link/revoke', [AlbumController::class, 'publicLinkRevoke']);
$router->get('/album/:token', [AlbumController::class, 'publicView']);
$router->get('/album/:token/photo/:photoId', [AlbumController::class, 'publicPhoto']);
$router->post('/album/:token/photos', [AlbumController::class, 'publicUpload']);

// Tasks
$router->get('/tasks', [TaskController::class, 'index']);
$router->post('/tasks/list', [TaskController::class, 'createList']);
$router->post('/tasks/list/:id/delete', [TaskController::class, 'deleteList']);
$router->post('/api/tasks/list/:id/link-event', [TaskController::class, 'linkEvent']);
$router->post('/api/tasks/list/:id/unlink-event', [TaskController::class, 'unlinkEvent']);
$router->post('/api/tasks/list/:id/task', [TaskController::class, 'createTask']);
$router->post('/api/tasks/list/:id/bulk-import', [TaskController::class, 'bulkImport']);
$router->post('/api/tasks/task/:id/toggle', [TaskController::class, 'toggleTask']);
$router->post('/api/tasks/task/:id/update', [TaskController::class, 'updateTask']);
$router->post('/api/tasks/task/:id/delete', [TaskController::class, 'deleteTask']);
$router->get('/tasks/list/:id/pdf', [TaskController::class, 'pdf']);
$router->post('/api/tasks/list/:id/share', [TaskController::class, 'shareList']);
$router->post('/api/tasks/list/:id/share/regenerate', [TaskController::class, 'regenerateShareLink']);
$router->post('/api/tasks/list/:id/share/revoke', [TaskController::class, 'revokeShareLink']);
$router->get('/share/list/:token', [TaskController::class, 'publicView']);
$router->get('/share/list/:token/data', [TaskController::class, 'publicData']);
$router->post('/share/list/:token/toggle/:taskId', [TaskController::class, 'publicToggle']);

// Chat
$router->get('/chat', [ChatController::class, 'index']);
$router->post('/api/chat/send', [ChatController::class, 'send']);
$router->get('/api/chat/poll', [ChatController::class, 'poll']);
$router->post('/api/chat/:id/delete', [ChatController::class, 'delete']);
$router->get('/api/chat/:id/audio', [ChatController::class, 'serveAudio']);

// Budget
$router->get('/budget', [BudgetController::class, 'index']);
$router->get('/api/budget/data', [BudgetController::class, 'apiData']);
$router->post('/api/budget/category', [BudgetController::class, 'createCategory']);
$router->post('/api/budget/category/:id/type', [BudgetController::class, 'updateCategoryType']);
$router->post('/api/budget/category/:id/delete', [BudgetController::class, 'deleteCategory']);
$router->post('/api/budget/transaction', [BudgetController::class, 'createTransaction']);
$router->post('/api/budget/transaction/:id', [BudgetController::class, 'updateTransaction']);
$router->post('/api/budget/transaction/:id/delete', [BudgetController::class, 'deleteTransaction']);
$router->post('/api/budget/goal', [BudgetController::class, 'createGoal']);
$router->post('/api/budget/goal/:id', [BudgetController::class, 'updateGoal']);
$router->post('/api/budget/goal/:id/delete', [BudgetController::class, 'deleteGoal']);
$router->post('/api/budget/recurring', [BudgetController::class, 'createRecurring']);
$router->post('/api/budget/recurring/:id', [BudgetController::class, 'updateRecurring']);
$router->post('/api/budget/recurring/:id/delete', [BudgetController::class, 'deleteRecurring']);
$router->get('/api/budget/chart', [BudgetController::class, 'chartData']);
$router->get('/api/budget/trend', [BudgetController::class, 'trendData']);
$router->get('/budget/report.pdf', [BudgetController::class, 'reportPdf']);
$router->post('/api/budget/account', [BudgetController::class, 'createAccount']);
$router->post('/api/budget/account/:id', [BudgetController::class, 'updateAccount']);
$router->post('/api/budget/account/:id/delete', [BudgetController::class, 'deleteAccount']);
$router->get('/api/budget/suggest-category', [BudgetController::class, 'suggestCategory']);

// Custody
$router->get('/custody', [CustodyController::class, 'index']);
$router->get('/api/custody/events', [CustodyController::class, 'apiEvents']);
$router->post('/api/custody/schedule', [CustodyController::class, 'createSchedule']);
$router->post('/api/custody/schedule/:id', [CustodyController::class, 'updateSchedule']);
$router->post('/api/custody/schedule/:id/delete', [CustodyController::class, 'deleteSchedule']);
$router->post('/api/custody/event', [CustodyController::class, 'createEvent']);
$router->post('/api/custody/event/:id', [CustodyController::class, 'updateEvent']);
$router->post('/api/custody/event/:id/delete', [CustodyController::class, 'deleteEvent']);
$router->post('/api/custody/proposal/apply', [CustodyController::class, 'applyProposal']);
$router->get('/api/custody/schedule/:id/vacation-list', [CustodyController::class, 'listVacationPeriods']);
$router->post('/api/custody/schedule/:id/vacation', [CustodyController::class, 'createVacationPeriod']);
$router->post('/api/custody/vacation/:id', [CustodyController::class, 'updateVacationPeriod']);
$router->post('/api/custody/vacation/:id/delete', [CustodyController::class, 'deleteVacationPeriod']);
$router->post('/api/custody/schedule/:id/invite-coparent', [CustodyController::class, 'inviteCoparent']);
$router->get('/api/custody/schedule/:id/access', [CustodyController::class, 'accessList']);
$router->post('/api/custody/schedule/:id/access/revoke', [CustodyController::class, 'revokeAccess']);
$router->get('/api/custody/schedule/:id/activity-log', [CustodyController::class, 'activityLog']);
$router->post('/api/custody/checklist', [CustodyController::class, 'addChecklistItem']);
$router->post('/api/custody/checklist/:id/delete', [CustodyController::class, 'deleteChecklistItem']);
$router->post('/api/custody/checklist/:id/toggle', [CustodyController::class, 'toggleChecklistItem']);

// Vue co-parent à accès restreint
$router->get('/coparent', [CoparentController::class, 'index']);
$router->get('/coparent/welcome', [CoparentController::class, 'welcome']);
$router->post('/api/coparent/welcome/dismiss', [CoparentController::class, 'dismissWelcome']);
$router->post('/api/coparent/create-family', [CoparentController::class, 'createFamily']);
$router->get('/api/coparent/custody-events', [CoparentController::class, 'apiCustodyEvents']);
$router->post('/api/coparent/custody-proposal', [CoparentController::class, 'proposeCustody']);
$router->get('/api/coparent/journal', [CoparentController::class, 'journal']);
$router->post('/api/coparent/journal', [CoparentController::class, 'journalSend']);
$router->get('/api/coparent/journal/:id/audio', [CoparentController::class, 'journalAudio']);
$router->get('/api/coparent/activity-log', [CoparentController::class, 'activityLog']);
$router->get('/api/coparent/documents', [CoparentController::class, 'documentsList']);
$router->post('/api/coparent/documents', [CoparentController::class, 'documentsUpload']);
$router->get('/api/coparent/health', [CoparentController::class, 'healthList']);
$router->get('/api/coparent/contacts', [CoparentController::class, 'contactsList']);
$router->get('/api/coparent/events', [CoparentController::class, 'eventsList']);
$router->post('/api/coparent/events', [CoparentController::class, 'eventsCreate']);
$router->get('/api/coparent/albums', [CoparentController::class, 'albumsList']);
$router->get('/api/coparent/albums/:id', [CoparentController::class, 'albumShow']);
$router->post('/api/coparent/albums/:id/photos', [CoparentController::class, 'albumPhotoUpload']);
$router->get('/api/coparent/links', [CoparentController::class, 'linksList']);
$router->post('/api/coparent/links', [CoparentController::class, 'linksPropose']);

// Portail de liens
$router->get('/links', [PortalLinkController::class, 'index']);
$router->post('/api/links', [PortalLinkController::class, 'create']);
$router->post('/api/links/:id', [PortalLinkController::class, 'update']);
$router->post('/api/links/:id/approve', [PortalLinkController::class, 'approve']);
$router->post('/api/links/:id/reject', [PortalLinkController::class, 'reject']);
$router->post('/api/links/:id/delete', [PortalLinkController::class, 'delete']);
$router->post('/api/links/:id/refresh-preview', [PortalLinkController::class, 'refreshPreview']);
$router->get('/links/:id/go', [PortalLinkController::class, 'go']);

// Mises en avant ABHD (redirection publique avec compteur de clic)
$router->get('/highlights/:id/go', [HighlightController::class, 'go']);

// Projects
$router->get('/projects', [ProjectController::class, 'index']);
$router->get('/api/projects/calendar', [ProjectController::class, 'apiCalendar']);
$router->get('/api/projects/:id/calendar', [ProjectController::class, 'apiProjectCalendar']);
$router->get('/projects/:id', [ProjectController::class, 'show']);
$router->post('/api/projects', [ProjectController::class, 'create']);
$router->post('/api/projects/:id', [ProjectController::class, 'update']);
$router->post('/api/projects/:id/delete', [ProjectController::class, 'delete']);
$router->post('/api/projects/:id/task', [ProjectController::class, 'createTask']);
$router->post('/api/projects/task/:id', [ProjectController::class, 'updateTask']);
$router->post('/api/projects/task/:id/delete', [ProjectController::class, 'deleteTask']);
$router->post('/api/projects/:id/expense', [ProjectController::class, 'createExpense']);
$router->post('/api/projects/expense/:id/delete', [ProjectController::class, 'deleteExpense']);
$router->post('/api/projects/:id/material', [ProjectController::class, 'createMaterial']);
$router->post('/api/projects/material/:id', [ProjectController::class, 'updateMaterial']);
$router->post('/api/projects/material/:id/toggle', [ProjectController::class, 'toggleMaterial']);
$router->post('/api/projects/material/:id/delete', [ProjectController::class, 'deleteMaterial']);

// Admin
$router->get('/admin/login', [AdminController::class, 'showLogin']);
$router->post('/admin/login', [AdminController::class, 'login']);
$router->get('/admin/logout', [AdminController::class, 'logout']);
$router->post('/admin/logout', [AdminController::class, 'logout']);
$router->get('/admin', [AdminController::class, 'index']);
$router->get('/admin/search', [AdminController::class, 'search']);
$router->post('/admin/users/:id/block', [\App\Controllers\Admin\ClientsController::class, 'blockUser']);
$router->post('/admin/users/:id/unblock', [\App\Controllers\Admin\ClientsController::class, 'unblockUser']);
$router->post('/admin/users/:id/storage-unlimited', [\App\Controllers\Admin\ClientsController::class, 'setUserStorageUnlimited']);
$router->post('/admin/users/:id/nextcloud-username', [\App\Controllers\Admin\ClientsController::class, 'setUserNextcloudUsername']);
$router->post('/admin/users/:id/delete', [\App\Controllers\Admin\ClientsController::class, 'deleteUserAccount']);
$router->post('/admin/deleted-users/:id/purge', [\App\Controllers\Admin\ClientsController::class, 'purgeDeletedUser']);
$router->post('/admin/deleted-users/:id/resend-report', [\App\Controllers\Admin\ClientsController::class, 'resendDeletedUserReport']);
$router->post('/admin/users/:id/impersonate', [\App\Controllers\Admin\ClientsController::class, 'impersonate']);
$router->get('/admin/stop-impersonating', [\App\Controllers\Admin\ClientsController::class, 'stopImpersonating']);
$router->post('/admin/ips', [\App\Controllers\Admin\SecurityController::class, 'addIp']);
$router->post('/admin/ips/:id/delete', [\App\Controllers\Admin\SecurityController::class, 'deleteIp']);
$router->post('/admin/namedays', [\App\Controllers\Admin\ContentController::class, 'addNameDay']);
$router->post('/admin/namedays/:id/delete', [\App\Controllers\Admin\ContentController::class, 'deleteNameDay']);
$router->get('/admin/tickets/:id', [\App\Controllers\Admin\SupportController::class, 'viewTicket']);
$router->post('/admin/tickets/:id/reply', [\App\Controllers\Admin\SupportController::class, 'replyTicket']);
$router->post('/admin/tickets/:id/close', [\App\Controllers\Admin\SupportController::class, 'closeTicket']);
$router->post('/admin/tickets/:id/reopen', [\App\Controllers\Admin\SupportController::class, 'reopenTicket']);
$router->post('/admin/tickets/:id/ai-analyze', [\App\Controllers\Admin\SupportController::class, 'analyzeTicketWithAi']);
$router->post('/admin/tickets/:id/ai-publish', [\App\Controllers\Admin\SupportController::class, 'publishTicketFix']);
$router->post('/admin/tickets/:id/ai-reject', [\App\Controllers\Admin\SupportController::class, 'rejectTicketFix']);
$router->post('/admin/github', [\App\Controllers\Admin\IntegrationsController::class, 'updateGithubSettings']);
$router->post('/admin/github/test', [\App\Controllers\Admin\IntegrationsController::class, 'testGithubConnection']);
$router->get('/admin/login/2fa', [AdminController::class, 'showTwoFactor']);
$router->post('/admin/login/2fa', [AdminController::class, 'verifyTwoFactor']);
$router->get('/admin/profile', [\App\Controllers\Admin\AccountController::class, 'showProfile']);
$router->post('/admin/profile', [\App\Controllers\Admin\AccountController::class, 'updateProfile']);
$router->post('/admin/profile/password', [\App\Controllers\Admin\AccountController::class, 'changePassword']);
$router->post('/admin/profile/2fa/start', [\App\Controllers\Admin\AccountController::class, 'startTwoFactor']);
$router->post('/admin/profile/2fa/enable', [\App\Controllers\Admin\AccountController::class, 'enableTwoFactor']);
$router->post('/admin/profile/2fa/cancel', [\App\Controllers\Admin\AccountController::class, 'cancelTwoFactorSetup']);
$router->post('/admin/profile/2fa/disable', [\App\Controllers\Admin\AccountController::class, 'disableTwoFactor']);
$router->post('/admin/profile/2fa/recovery', [\App\Controllers\Admin\AccountController::class, 'regenerateRecoveryCodes']);
$router->post('/admin/profile/sessions/revoke-others', [\App\Controllers\Admin\AccountController::class, 'revokeOtherSessions']);
$router->post('/admin/profile/sessions/:id/revoke', [\App\Controllers\Admin\AccountController::class, 'revokeSession']);
$router->post('/admin/accounts', [\App\Controllers\Admin\AccountsController::class, 'create']);
$router->post('/admin/accounts/policy', [\App\Controllers\Admin\AccountsController::class, 'updatePolicy']);
$router->post('/admin/accounts/:id/role', [\App\Controllers\Admin\AccountsController::class, 'updateRole']);
$router->post('/admin/accounts/:id/toggle', [\App\Controllers\Admin\AccountsController::class, 'toggle']);
$router->post('/admin/accounts/:id/reset-password', [\App\Controllers\Admin\AccountsController::class, 'resetPassword']);
$router->post('/admin/accounts/:id/reset-2fa', [\App\Controllers\Admin\AccountsController::class, 'resetTwoFactor']);
$router->post('/admin/accounts/:id/revoke-sessions', [\App\Controllers\Admin\AccountsController::class, 'revokeSessions']);
$router->post('/admin/accounts/:id/delete', [\App\Controllers\Admin\AccountsController::class, 'delete']);
$router->post('/admin/smtp', [\App\Controllers\Admin\IntegrationsController::class, 'updateSmtp']);
$router->post('/admin/smtp/test', [\App\Controllers\Admin\IntegrationsController::class, 'testSmtp']);
$router->post('/admin/smtp/send-test', [\App\Controllers\Admin\IntegrationsController::class, 'sendTestEmail']);
$router->post('/admin/email-content', [\App\Controllers\Admin\CommunicationController::class, 'saveEmailContent']);
$router->post('/admin/email-content/:type/reset', [\App\Controllers\Admin\CommunicationController::class, 'resetEmailContent']);
$router->get('/admin/email-content/:type/preview', [\App\Controllers\Admin\CommunicationController::class, 'previewEmailContent']);
$router->post('/admin/notifications/send', [\App\Controllers\Admin\CommunicationController::class, 'sendSystemNotification']);
$router->post('/admin/meteofrance-key', [\App\Controllers\Admin\IntegrationsController::class, 'updateMeteoFranceKey']);
$router->post('/admin/meteofrance-key/test', [\App\Controllers\Admin\IntegrationsController::class, 'testMeteoFranceKey']);
$router->post('/admin/tavily-key', [\App\Controllers\Admin\IntegrationsController::class, 'updateTavilyKey']);
$router->post('/admin/tavily-key/test', [\App\Controllers\Admin\IntegrationsController::class, 'testTavilyKey']);
$router->post('/admin/2fa-policy', [\App\Controllers\Admin\SecurityController::class, 'updateTwoFactorPolicy']);
$router->post('/admin/vaultwarden', [\App\Controllers\Admin\IntegrationsController::class, 'updateVaultwardenSettings']);
$router->post('/admin/vaultwarden/test', [\App\Controllers\Admin\IntegrationsController::class, 'testVaultwardenConnection']);
$router->post('/admin/abmailserver', [\App\Controllers\Admin\IntegrationsController::class, 'updateAbmailSettings']);
$router->post('/admin/abmailserver/test', [\App\Controllers\Admin\IntegrationsController::class, 'testAbmailConnection']);
$router->post('/admin/ollama', [\App\Controllers\Admin\IntegrationsController::class, 'updateOllamaSettings']);
$router->post('/admin/ollama/test', [\App\Controllers\Admin\IntegrationsController::class, 'testOllamaConnection']);
$router->post('/admin/ai-provider', [\App\Controllers\Admin\IntegrationsController::class, 'updateAiProvider']);
$router->post('/admin/onemin', [\App\Controllers\Admin\IntegrationsController::class, 'updateOneMinSettings']);
$router->post('/admin/onemin/test', [\App\Controllers\Admin\IntegrationsController::class, 'testOneMinConnection']);
$router->get('/admin/platform/operations/:id', [\App\Controllers\Admin\PlatformController::class, 'viewOperation']);
$router->post('/admin/integrations/check/:key', [\App\Controllers\Admin\IntegrationsController::class, 'runCheck']);
$router->post('/admin/season-theme', [\App\Controllers\Admin\PlatformController::class, 'updateSeasonTheme']);
$router->post('/admin/maintenance-mode', [\App\Controllers\Admin\PlatformController::class, 'updateMaintenanceMode']);
$router->post('/admin/families/:id/export', [\App\Controllers\Admin\ClientsController::class, 'exportFamilyData']);
$router->post('/admin/gdpr', [\App\Controllers\Admin\GdprController::class, 'create']);
$router->post('/admin/gdpr/:id/handled', [\App\Controllers\Admin\GdprController::class, 'handled']);
$router->post('/admin/platform/update-status', [\App\Controllers\Admin\PlatformController::class, 'platformUpdateStatus']);
$router->post('/admin/platform/update', [\App\Controllers\Admin\PlatformController::class, 'platformUpdate']);
$router->post('/admin/subscriptions/settings', [\App\Controllers\Admin\BillingController::class, 'updateSubscriptionSettings']);
$router->post('/admin/subscriptions/stripe', [\App\Controllers\Admin\BillingController::class, 'updateStripeSettings']);
$router->post('/admin/referrals/settings', [\App\Controllers\Admin\BillingController::class, 'updateReferralSettings']);
$router->post('/admin/announcements', [\App\Controllers\Admin\CommunicationController::class, 'createAnnouncement']);
$router->post('/admin/announcements/:id', [\App\Controllers\Admin\CommunicationController::class, 'updateAnnouncement']);
$router->post('/admin/announcements/:id/publish', [\App\Controllers\Admin\CommunicationController::class, 'publishAnnouncement']);
$router->post('/admin/announcements/:id/unpublish', [\App\Controllers\Admin\CommunicationController::class, 'unpublishAnnouncement']);
$router->post('/admin/announcements/:id/delete', [\App\Controllers\Admin\CommunicationController::class, 'deleteAnnouncement']);
$router->post('/admin/newsletter/draft', [\App\Controllers\Admin\CommunicationController::class, 'saveNewsletterDraft']);
$router->post('/admin/newsletter/:id/send', [\App\Controllers\Admin\CommunicationController::class, 'sendNewsletterCampaign']);
$router->post('/admin/newsletter/:id/delete', [\App\Controllers\Admin\CommunicationController::class, 'deleteNewsletterCampaign']);
$router->post('/admin/newsletter/subscribers/:id/delete', [\App\Controllers\Admin\CommunicationController::class, 'deleteNewsletterSubscriber']);
$router->post('/admin/testimonials', [\App\Controllers\Admin\ContentController::class, 'createTestimonial']);
$router->post('/admin/testimonials/:id/approve', [\App\Controllers\Admin\ContentController::class, 'approveTestimonial']);
$router->post('/admin/testimonials/:id/reject', [\App\Controllers\Admin\ContentController::class, 'rejectTestimonial']);
$router->post('/admin/testimonials/:id/order', [\App\Controllers\Admin\ContentController::class, 'updateTestimonialOrder']);
$router->post('/admin/testimonials/:id/delete', [\App\Controllers\Admin\ContentController::class, 'deleteTestimonial']);
$router->post('/admin/subscriptions/urssaf', [\App\Controllers\Admin\BillingController::class, 'updateUrssafSettings']);
$router->post('/admin/subscriptions/urssaf/send-now', [\App\Controllers\Admin\BillingController::class, 'sendUrssafReportNow']);
$router->post('/admin/plans', [\App\Controllers\Admin\BillingController::class, 'savePlan']);
$router->post('/admin/plans/:id/deactivate', [\App\Controllers\Admin\BillingController::class, 'deactivatePlan']);
$router->post('/admin/families/:id/storage-unlimited', [\App\Controllers\Admin\ClientsController::class, 'setFamilyStorageUnlimited']);
$router->post('/admin/families/:id/subscription/grant', [\App\Controllers\Admin\BillingController::class, 'grantManualSubscription']);
$router->post('/admin/families/:id/subscription/revoke', [\App\Controllers\Admin\BillingController::class, 'revokeManualSubscription']);
$router->post('/admin/families/:id/subscription/restart-trial', [\App\Controllers\Admin\BillingController::class, 'restartFamilyTrial']);
$router->post('/admin/families/:id/free-tier-overrides', [\App\Controllers\Admin\ClientsController::class, 'updateFamilyFreeTierOverrides']);
$router->get('/admin/families/:id/charges', [\App\Controllers\Admin\BillingController::class, 'familyCharges']);
$router->post('/admin/families/:id/refund', [\App\Controllers\Admin\BillingController::class, 'refundCharge']);
$router->post('/admin/storage/settings', [\App\Controllers\Admin\PlatformController::class, 'updateStorageSettings']);
$router->post('/admin/storage/infra', [\App\Controllers\Admin\IntegrationsController::class, 'updateStorageInfraSettings']);
$router->post('/admin/storage/products', [\App\Controllers\Admin\BillingController::class, 'saveStorageProduct']);
$router->post('/admin/storage/products/:id/deactivate', [\App\Controllers\Admin\BillingController::class, 'deactivateStorageProduct']);
$router->post('/admin/storage/backfill', [\App\Controllers\Admin\PlatformController::class, 'runStorageBackfill']);
$router->post('/admin/users/activity-backfill', [\App\Controllers\Admin\PlatformController::class, 'runUserActivityBackfill']);
$router->post('/admin/storage/nextcloud-file-migration', [\App\Controllers\Admin\PlatformController::class, 'runNextcloudFileMigration']);
$router->post('/admin/storage/nextcloud-group-resync', [\App\Controllers\Admin\PlatformController::class, 'resyncNextcloudGroups']);
$router->post('/admin/users/migrate-ldap', [\App\Controllers\Admin\PlatformController::class, 'migrateLegacyUsersToLdap']);
$router->post('/admin/users/resync-ldap-roles', [\App\Controllers\Admin\PlatformController::class, 'resyncLdapRoles']);
$router->post('/admin/users/audit-ldap', [\App\Controllers\Admin\PlatformController::class, 'auditLdapConsistency']);
$router->post('/admin/users/move-ldap-account', [\App\Controllers\Admin\PlatformController::class, 'moveLdapAccount']);
$router->post('/admin/users/resync-nextcloud-visibility', [\App\Controllers\Admin\PlatformController::class, 'resyncNextcloudVisibility']);
$router->post('/admin/storage/nextcloud-file-rename', [\App\Controllers\Admin\PlatformController::class, 'runNextcloudFileRename']);
$router->post('/admin/storage/ldap/test', [\App\Controllers\Admin\IntegrationsController::class, 'testStorageLdapConnection']);
$router->post('/admin/storage/ldap/test-account', [\App\Controllers\Admin\IntegrationsController::class, 'testStorageLdapAccount']);
$router->post('/admin/storage/synology/test', [\App\Controllers\Admin\IntegrationsController::class, 'testStorageSynologyConnection']);
$router->post('/admin/storage/nextcloud/test', [\App\Controllers\Admin\IntegrationsController::class, 'testStorageNextcloudConnection']);
$router->post('/admin/storage/nextcloud-caldav/test', [\App\Controllers\Admin\IntegrationsController::class, 'testStorageNextcloudCalDavConnection']);
$router->post('/admin/storage/nextcloud-carddav/test', [\App\Controllers\Admin\IntegrationsController::class, 'testStorageNextcloudCardDavConnection']);
$router->post('/admin/nextcloud/calendar-sync/run', [\App\Controllers\Admin\PlatformController::class, 'runNextcloudCalendarSync']);
$router->post('/admin/nextcloud/contact-sync/run', [\App\Controllers\Admin\PlatformController::class, 'runNextcloudContactSync']);
$router->post('/admin/storage/ldap/migration/analyze', [\App\Controllers\Admin\PlatformController::class, 'analyzeStorageLdapMigration']);
$router->post('/admin/storage/ldap/migration/:id/resolve', [\App\Controllers\Admin\PlatformController::class, 'resolveStorageLdapMigration']);
$router->post('/admin/storage/provisioning/run', [\App\Controllers\Admin\PlatformController::class, 'runStorageProvisioning']);
$router->post('/admin/storage/provisioning/:id/retry', [\App\Controllers\Admin\PlatformController::class, 'retryStorageProvisioningJob']);
$router->get('/files/:id', [FileController::class, 'serve']);
$router->get('/admin/premium-purges/:id/export', [\App\Controllers\Admin\ClientsController::class, 'viewPremiumPurgeExport']);
$router->post('/admin/highlights', [\App\Controllers\Admin\ContentController::class, 'createHighlight']);
$router->post('/admin/highlights/:id', [\App\Controllers\Admin\ContentController::class, 'updateHighlight']);
$router->post('/admin/highlights/:id/delete', [\App\Controllers\Admin\ContentController::class, 'deleteHighlight']);
$router->post('/admin/modals', [\App\Controllers\Admin\CommunicationController::class, 'createAdminModal']);
$router->post('/admin/modals/:id', [\App\Controllers\Admin\CommunicationController::class, 'updateAdminModal']);
$router->post('/admin/modals/:id/toggle', [\App\Controllers\Admin\CommunicationController::class, 'toggleAdminModal']);
$router->post('/admin/modals/:id/delete', [\App\Controllers\Admin\CommunicationController::class, 'deleteAdminModal']);
$router->post('/admin/links', [\App\Controllers\Admin\ContentController::class, 'createCertifiedLink']);
$router->post('/admin/links/:id', [\App\Controllers\Admin\ContentController::class, 'updateCertifiedLink']);
$router->post('/admin/links/:id/delete', [\App\Controllers\Admin\ContentController::class, 'deleteCertifiedLink']);
$router->post('/admin/links/:id/refresh-preview', [\App\Controllers\Admin\ContentController::class, 'refreshCertifiedLinkPreview']);
$router->post('/admin/legal', [\App\Controllers\Admin\ContentController::class, 'updateLegalContent']);
$router->post('/admin/legal/:type/reset', [\App\Controllers\Admin\ContentController::class, 'resetLegalContent']);
$router->post('/admin/roadmap', [\App\Controllers\Admin\ContentController::class, 'createRoadmapItem']);
$router->post('/admin/roadmap/:id', [\App\Controllers\Admin\ContentController::class, 'updateRoadmapItem']);
$router->post('/admin/roadmap/:id/delete', [\App\Controllers\Admin\ContentController::class, 'deleteRoadmapItem']);
// Pages de l'admin : /admin/<section>/<page> (registre App\Core\AdminPages). Déclaré en dernier :
// les routes à motif sont testées dans l'ordre, les routes plus précises ci-dessus passent d'abord.
$router->get('/admin/:section/:page', [AdminController::class, 'page']);

// Support (user-facing)
$router->get('/nextcloud-inbox', [NextcloudInboxController::class, 'index']);
$router->post('/api/nextcloud-inbox/attach', [NextcloudInboxController::class, 'attach']);
$router->post('/api/nextcloud-inbox/:id/dismiss', [NextcloudInboxController::class, 'dismiss']);
$router->post('/share-target', [ShareTargetController::class, 'receive']);
$router->get('/support', [SupportController::class, 'index']);
$router->post('/support', [SupportController::class, 'create']);
$router->get('/support/:id', [SupportController::class, 'show']);
$router->post('/support/:id/reply', [SupportController::class, 'reply']);

// Contacts
$router->get('/contacts', [ContactController::class, 'index']);
$router->get('/contacts/export.vcf', [ContactController::class, 'exportVcf']);
$router->get('/contacts/:id/vcard', [ContactController::class, 'downloadVcard']);
$router->post('/api/contacts', [ContactController::class, 'create']);
$router->post('/api/contacts/:id', [ContactController::class, 'update']);
$router->post('/api/contacts/:id/delete', [ContactController::class, 'delete']);
$router->post('/api/contacts/:id/avatar', [ContactController::class, 'uploadAvatar']);
$router->post('/api/contacts/import-vcf', [ContactController::class, 'importVcf']);

// Liste de cadeaux
$router->get('/wishlist', [WishlistController::class, 'index']);
$router->get('/wishlist/:id/image', [WishlistController::class, 'serveImage']);
$router->post('/api/wishlist', [WishlistController::class, 'create']);
$router->post('/api/wishlist/:id', [WishlistController::class, 'update']);
$router->post('/api/wishlist/:id/delete', [WishlistController::class, 'delete']);
$router->post('/api/wishlist/:id/reserve', [WishlistController::class, 'reserve']);
$router->post('/api/wishlist/:id/unreserve', [WishlistController::class, 'unreserve']);
$router->post('/api/wishlist/:id/purchased', [WishlistController::class, 'markPurchased']);
$router->post('/api/wishlist/:id/refresh-image', [WishlistController::class, 'refreshImage']);
$router->post('/api/wishlist/children/:id/regenerate-link', [WishlistController::class, 'regenerateChildLink']);
$router->get('/liste-cadeaux/:token', [WishlistChildAccessController::class, 'view']);
$router->post('/liste-cadeaux/:token/items/:itemId/reserve', [WishlistChildAccessController::class, 'reserve']);
$router->post('/liste-cadeaux/:token/items/:itemId/unreserve', [WishlistChildAccessController::class, 'unreserve']);

// Sondages familiaux
$router->get('/polls', [PollController::class, 'index']);
$router->post('/api/polls', [PollController::class, 'create']);
$router->post('/api/polls/:id/vote', [PollController::class, 'vote']);
$router->post('/api/polls/:id/close', [PollController::class, 'close']);
$router->post('/api/polls/:id/act', [PollController::class, 'actOnResult']);
$router->post('/api/polls/:id/delete', [PollController::class, 'delete']);
$router->get('/notes', [NoteController::class, 'index']);
$router->get('/notes/:id', [NoteController::class, 'show']);
$router->post('/api/notes', [NoteController::class, 'create']);
$router->post('/api/notes/:id', [NoteController::class, 'update']);
$router->post('/api/notes/:id/pin', [NoteController::class, 'togglePin']);
$router->post('/api/notes/:id/share', [NoteController::class, 'share']);
$router->post('/api/notes/:id/delete', [NoteController::class, 'delete']);

// Settings
$router->get('/settings', [\App\Controllers\Settings\PagesController::class, 'hub']);
$router->post('/settings/profile', [\App\Controllers\Settings\ProfileController::class, 'updateProfile']);
$router->post('/settings/family',   [\App\Controllers\Settings\FamilyController::class, 'updateFamily']);
$router->post('/settings/modules',  [\App\Controllers\Settings\FamilyController::class, 'updateModules']);
$router->post('/settings/family/code', [\App\Controllers\Settings\FamilyController::class, 'regenerateCode']);
$router->post('/api/children', [FamilyChildController::class, 'create']);
$router->post('/api/children/:id', [FamilyChildController::class, 'update']);
$router->post('/api/children/:id/delete', [FamilyChildController::class, 'delete']);
$router->get('/onboarding', [OnboardingController::class, 'index']);
$router->get('/onboarding/modules', [OnboardingController::class, 'modules']);
$router->post('/onboarding/modules', [OnboardingController::class, 'saveModules']);
$router->post('/onboarding/complete', [OnboardingController::class, 'complete']);
$router->post('/settings/member/:id/remove', [\App\Controllers\Settings\MembersController::class, 'removeMember']);
$router->post('/settings/member/:id/promote', [\App\Controllers\Settings\MembersController::class, 'promoteMember']);
$router->post('/settings/member/:id/demote', [\App\Controllers\Settings\MembersController::class, 'demoteMember']);
$router->post('/settings/member/:id/set-ado', [\App\Controllers\Settings\MembersController::class, 'setAdo']);
$router->post('/settings/member/:id/unset-ado', [\App\Controllers\Settings\MembersController::class, 'unsetAdo']);
$router->get('/settings/export', [\App\Controllers\Settings\PrivacyController::class, 'exportData']);
$router->post('/settings/delete-account', [\App\Controllers\Settings\PrivacyController::class, 'deleteAccount']);
$router->get('/api/notifications', [\App\Controllers\Settings\NotificationsController::class, 'getNotifications']);
$router->post('/api/notifications/:id/read', [\App\Controllers\Settings\NotificationsController::class, 'markNotificationRead']);
$router->post('/api/notifications/:id/unread', [\App\Controllers\Settings\NotificationsController::class, 'markNotificationUnread']);
$router->post('/api/notifications/:id/delete', [\App\Controllers\Settings\NotificationsController::class, 'deleteNotification']);
$router->post('/api/notifications/clear-read', [\App\Controllers\Settings\NotificationsController::class, 'clearReadNotifications']);
$router->get('/notifications', [NotificationController::class, 'index']);
$router->post('/api/notifications/read-all', [\App\Controllers\Settings\NotificationsController::class, 'markAllNotificationsRead']);
$router->get('/api/notifications/:id/preview', [NotificationController::class, 'preview']);
$router->post('/settings/notify', [\App\Controllers\Settings\MembersController::class, 'sendNotification']);
$router->post('/settings/2fa/totp/start', [\App\Controllers\Settings\SecurityController::class, 'startTwoFactorTotp']);
$router->post('/settings/2fa/totp/confirm', [\App\Controllers\Settings\SecurityController::class, 'confirmTwoFactorTotp']);
$router->post('/settings/2fa/email/enable', [\App\Controllers\Settings\SecurityController::class, 'enableTwoFactorEmail']);
$router->post('/settings/2fa/disable', [\App\Controllers\Settings\SecurityController::class, 'disableTwoFactor']);
$router->post('/settings/logout-all-devices', [\App\Controllers\Settings\SecurityController::class, 'logoutAllDevices']);
$router->post('/settings/vault/invite', [\App\Controllers\Settings\SecurityController::class, 'requestVaultInvite']);
$router->get('/vault-passwords', [VaultPasswordsController::class, 'index']);
$router->post('/api/vaultwarden/prelogin', [VaultwardenProxyController::class, 'prelogin']);
$router->post('/api/vaultwarden/token', [VaultwardenProxyController::class, 'token']);
$router->get('/api/vaultwarden/sync', [VaultwardenProxyController::class, 'sync']);
$router->post('/api/vaultwarden/ciphers', [VaultwardenProxyController::class, 'createCipher']);
$router->post('/api/vaultwarden/ciphers/:id/update', [VaultwardenProxyController::class, 'updateCipher']);
$router->post('/api/vaultwarden/ciphers/:id/delete', [VaultwardenProxyController::class, 'deleteCipher']);
$router->post('/settings/webhooks', [\App\Controllers\Settings\WebhooksController::class, 'create']);
$router->post('/settings/webhooks/:id/toggle', [\App\Controllers\Settings\WebhooksController::class, 'toggle']);
$router->post('/settings/webhooks/:id/secret', [\App\Controllers\Settings\WebhooksController::class, 'regenerate']);
$router->post('/settings/webhooks/:id/test', [\App\Controllers\Settings\WebhooksController::class, 'test']);
$router->post('/settings/webhooks/:id/delete', [\App\Controllers\Settings\WebhooksController::class, 'delete']);
$router->post('/settings/timers', [\App\Controllers\Settings\SharingController::class, 'createTimer']);
$router->post('/settings/timers/:id/delete', [\App\Controllers\Settings\SharingController::class, 'deleteTimer']);
$router->post('/settings/home-location', [\App\Controllers\Settings\FamilyController::class, 'updateHomeLocation']);
$router->post('/settings/testimonial', [\App\Controllers\Settings\PrivacyController::class, 'submitTestimonial']);
$router->post('/settings/home-location/clear', [\App\Controllers\Settings\FamilyController::class, 'clearHomeLocation']);
$router->get('/settings/:page', [\App\Controllers\Settings\PagesController::class, 'page']);
$router->post('/settings/password', [\App\Controllers\Settings\SecurityController::class, 'changePassword']);
$router->post('/settings/devices/:id/revoke', [\App\Controllers\Settings\SecurityController::class, 'revokeDevice']);
$router->post('/settings/devices/revoke-others', [\App\Controllers\Settings\SecurityController::class, 'revokeOtherDevices']);
$router->post('/settings/security/alerts', [\App\Controllers\Settings\SecurityController::class, 'updateAlerts']);
$router->post('/settings/notifications/channel', [\App\Controllers\Settings\NotificationsController::class, 'saveChannel']);
$router->post('/settings/notifications/channel/test', [\App\Controllers\Settings\NotificationsController::class, 'testChannel']);
$router->post('/settings/notifications/channel/delete', [\App\Controllers\Settings\NotificationsController::class, 'deleteChannel']);
$router->post('/settings/notifications', [\App\Controllers\Settings\NotificationsController::class, 'savePreferences']);
$router->post('/settings/push-devices/:id/delete', [\App\Controllers\Settings\NotificationsController::class, 'removePushDevice']);
$router->post('/api/nav/favorites', [\App\Controllers\NavController::class, 'saveFavorites']);
$router->post('/api/nav/shortcuts', [\App\Controllers\NavController::class, 'saveShortcuts']);
$router->post('/api/nav/collapsed', [\App\Controllers\NavController::class, 'saveCollapsed']);
$router->post('/api/preferences/theme', [\App\Controllers\Settings\AppearanceController::class, 'setTheme']);
$router->post('/settings/consents', [\App\Controllers\Settings\PrivacyController::class, 'updateConsents']);
$router->get('/api/subscription/invoices', [\App\Controllers\Settings\BillingController::class, 'invoices']);
$router->post('/api/settings/connect-nextcloud-storage', [\App\Controllers\Settings\StorageController::class, 'connectNextcloudStorage']);
$router->get('/notifications/:id', [NotificationController::class, 'show']);
$router->get('/api/alerts/active', [AlertController::class, 'active']);
$router->get('/alertes/:category', [AlertController::class, 'category']);

// Push notifications
$router->get('/api/push/vapid-public-key', [PushController::class, 'vapidPublicKey']);
$router->post('/api/push/subscribe', [PushController::class, 'subscribe']);
$router->post('/api/push/unsubscribe', [PushController::class, 'unsubscribe']);

// Remontée automatique d'erreurs techniques (surveillance continue)
$router->post('/api/errors/report', [ErrorReportController::class, 'report']);
$router->post('/api/errors/report-manual', [ErrorReportController::class, 'reportManual']);

// Warranties
$router->get('/warranties', [WarrantyController::class, 'index']);
$router->get('/warranties/file/:id', [WarrantyController::class, 'serveFile']);
$router->post('/api/warranties', [WarrantyController::class, 'create']);
$router->post('/api/warranties/ocr', [WarrantyController::class, 'ocr']);
$router->get('/api/warranties/search', [WarrantyController::class, 'search']);
$router->get('/api/warranties/ocr-check', [WarrantyController::class, 'ocrCheck']);
$router->post('/api/warranties/:id', [WarrantyController::class, 'update']);
$router->post('/api/warranties/:id/delete', [WarrantyController::class, 'delete']);

$router->get('/medication', [MedicalTreatmentController::class, 'index']);
$router->post('/api/medication', [MedicalTreatmentController::class, 'create']);
$router->post('/api/medication/:id', [MedicalTreatmentController::class, 'update']);
$router->post('/api/medication/:id/delete', [MedicalTreatmentController::class, 'delete']);

// Documents
$router->get('/documents', [DocumentController::class, 'index']);
$router->get('/documents/file/:id', [DocumentController::class, 'serveFile']);
$router->post('/api/documents', [DocumentController::class, 'create']);
$router->post('/api/documents/ocr', [DocumentController::class, 'ocr']);
$router->get('/api/documents/search', [DocumentController::class, 'search']);
$router->post('/api/documents/:id', [DocumentController::class, 'update']);
$router->post('/api/documents/:id/delete', [DocumentController::class, 'delete']);
$router->get('/api/documents/:id/history', [DocumentController::class, 'history']);
$router->post('/api/documents/:id/summarize', [DocumentController::class, 'summarize']);

// Baby
$router->get('/baby', [BabyController::class, 'index']);
$router->post('/api/baby', [BabyController::class, 'createBaby']);
$router->post('/api/baby/:id', [BabyController::class, 'updateBaby']);
$router->post('/api/baby/:id/avatar', [BabyController::class, 'uploadBabyAvatar']);
$router->post('/api/baby/:id/delete', [BabyController::class, 'deleteBaby']);
$router->get('/api/baby/:baby_id/pregnancy', [BabyController::class, 'getPregnancy']);
$router->post('/api/baby/:baby_id/pregnancy', [BabyController::class, 'upsertPregnancy']);
$router->post('/api/baby/pregnancy/:pregnancy_id/consultations', [BabyController::class, 'createPregnancyConsultation']);
$router->post('/api/baby/pregnancy-consultations/:id/delete', [BabyController::class, 'deletePregnancyConsultation']);
$router->post('/api/baby/pregnancy-images/:id/delete', [BabyController::class, 'deletePregnancyImage']);
$router->get('/api/baby/:baby_id/events', [BabyController::class, 'apiEvents']);
$router->post('/api/baby/:baby_id/events', [BabyController::class, 'createEvent']);
$router->post('/api/baby/:baby_id/events/:id', [BabyController::class, 'updateEvent']);
$router->post('/api/baby/:baby_id/events/:id/delete', [BabyController::class, 'deleteEvent']);
$router->post('/api/baby/:baby_id/sleeps', [BabyController::class, 'createSleep']);
$router->post('/api/baby/:baby_id/sleeps/:id', [BabyController::class, 'updateSleep']);
$router->post('/api/baby/:baby_id/sleeps/:id/end', [BabyController::class, 'endSleep']);
$router->post('/api/baby/:baby_id/sleeps/:id/delete', [BabyController::class, 'deleteSleep']);
$router->get('/api/baby/:baby_id/milestones', [BabyController::class, 'apiMilestones']);
$router->post('/api/baby/:baby_id/milestones', [BabyController::class, 'createMilestone']);
$router->post('/api/baby/:baby_id/milestones/:id/delete', [BabyController::class, 'deleteMilestone']);
$router->get('/api/baby/:baby_id/consultations', [BabyController::class, 'apiConsultations']);
$router->post('/api/baby/:baby_id/consultations', [BabyController::class, 'createConsultation']);
$router->post('/api/baby/:baby_id/consultations/:id', [BabyController::class, 'updateConsultation']);
$router->post('/api/baby/:baby_id/consultations/:id/delete', [BabyController::class, 'deleteConsultation']);

// Family Wall (écran mural)
$router->get('/family-wall', [FamilyWallController::class, 'index']);
$router->get('/api/family-wall/data', [FamilyWallController::class, 'apiData']);
$router->get('/api/family-wall/timers-status', [FamilyWallController::class, 'timersStatus']);
$router->post('/api/family-wall/timers/:timerId/start', [FamilyWallController::class, 'startTimer']);
$router->post('/api/family-wall/timers/:timerId/stop', [FamilyWallController::class, 'stopTimer']);

// Location (partage de position ponctuel)
$router->get('/location', [LocationController::class, 'index']);
$router->get('/api/location/current', [LocationController::class, 'apiCurrent']);
$router->post('/api/location/places', [LocationController::class, 'createPlace']);
$router->post('/api/location/places/:id/delete', [LocationController::class, 'deletePlace']);
$router->post('/api/location/checkin', [LocationController::class, 'checkin']);
$router->post('/api/location/clear', [LocationController::class, 'clear']);
$router->post('/api/location/ping', [LocationController::class, 'ping']);

// Emergency cards (fiches urgence)
$router->get('/emergency', [EmergencyController::class, 'index']);
$router->post('/api/emergency', [EmergencyController::class, 'save']);
$router->post('/api/emergency/:id/regenerate-token', [EmergencyController::class, 'regenerateToken']);
$router->get('/api/emergency/:id/access-log', [EmergencyController::class, 'accessLog']);
$router->get('/emergency/public/:token', [EmergencyController::class, 'publicView']);

// Journal parental (communication horodatée, immuable)
$router->get('/comm-log', [CommLogController::class, 'index']);
$router->post('/api/comm-log/send', [CommLogController::class, 'send']);
$router->get('/api/comm-log/poll', [CommLogController::class, 'poll']);
$router->get('/api/comm-log/integrity', [CommLogController::class, 'integrity']);
$router->get('/api/comm-log/:id/audio', [CommLogController::class, 'serveAudio']);
$router->get('/comm-log/export', [CommLogController::class, 'exportJudicial']);
$router->get('/announcements', [AnnouncementController::class, 'index']);

// Repas
$router->get('/meals', [MealController::class, 'index']);
$router->post('/api/meals/recipes', [MealController::class, 'createRecipe']);
$router->post('/api/meals/recipes/:id', [MealController::class, 'updateRecipe']);
$router->post('/api/meals/recipes/:id/delete', [MealController::class, 'deleteRecipe']);
$router->post('/api/meals/recipes/:id/add-to-shopping-list', [MealController::class, 'addIngredientsToShoppingList']);
$router->post('/api/meals/add-week-to-shopping-list', [MealController::class, 'addWeekIngredientsToShoppingList']);
$router->post('/api/meals/plan', [MealController::class, 'setMeal']);
$router->post('/api/meals/plan/clear', [MealController::class, 'clearMeal']);

// Mode baby-sitter
$router->post('/api/sitter/links', [SitterController::class, 'create']);
$router->post('/api/sitter/links/:id/revoke', [SitterController::class, 'revoke']);
$router->get('/sitter/:token', [SitterController::class, 'view']);

// Mode kiosque (écran mural)
$router->post('/api/kiosk/links', [KioskController::class, 'create']);
$router->post('/api/kiosk/links/:id/revoke', [KioskController::class, 'revoke']);
$router->get('/tv', [KioskController::class, 'tvEntry']);
$router->post('/tv', [KioskController::class, 'tvRedeem']);
$router->get('/kiosk/:token', [KioskController::class, 'view']);
$router->get('/kiosk/:token/data', [KioskController::class, 'data']);
$router->post('/kiosk/:token/tasks', [KioskController::class, 'createTask']);
$router->post('/kiosk/:token/tasks/:id/toggle', [KioskController::class, 'toggleTask']);
$router->post('/kiosk/:token/timers/:timerId/start', [KioskController::class, 'startTimer']);
$router->post('/kiosk/:token/timers/:timerId/stop', [KioskController::class, 'stopTimer']);

// Invitations
$router->get('/invite/:token', [InvitationController::class, 'show']);
$router->post('/invite/:token', [InvitationController::class, 'accept']);
$router->post('/api/settings/invite', [InvitationController::class, 'sendInvite']);

$router->dispatch();
