<?php
namespace App\Core;

/**
 * Quel module protège quelles routes. Lu par ModuleGate (garde appliquée à CHAQUE route d'un module, API incluse).
 *
 * Règle : tout contrôleur référencé par index.php doit figurer ci-dessous, soit dans CONTROLLER_MODULE (le module qui le
 * protège), soit dans UNGATED (avec la raison). tests/ModuleGateTest.php échoue sinon : un nouveau module ne peut donc plus
 * être livré sans garde, ni par oubli d'un requireModule() sur une route de l'API. Les contrôleurs des espaces
 * Admin\ et Settings\ ont leurs propres gardes (rôles d'administration, administrateur de la famille).
 *
 * Les routes publiques à jeton (partages, flux ICS, liens d'invitation…) ne sont jamais gardées : elles servent des visiteurs, ou
 * des membres d'AUTRES familles, qui n'ont ni l'offre ni les modules de la famille propriétaire (PUBLIC_PATTERN).
 * Les clés sont les noms courts de classe ; les valeurs, des clés de Family::MODULES.
 */
final class ModuleRoutes
{
    public const CONTROLLER_MODULE = [
        'AdditionController' => 'additions',
        'AdminProcedureController' => 'admin_procedures',
        'AiAssistantController' => 'ai_assistant',
        'AlbumController' => 'albums',
        'AnnualRecapController' => 'albums',
        'BabyController' => 'baby',
        'BirthListController' => 'baby',
        'BudgetController' => 'budget',
        'CalendarController' => 'calendar',
        'CalendarFeedController' => 'calendar',
        'ChatController' => 'chat',
        'CommLogController' => 'comm_log',
        'ContactController' => 'contacts',
        'CustodyController' => 'custody',
        'DealController' => 'deals',
        'DirectMessageController' => 'wall',
        'DisputeController' => 'disputes',
        'DocumentController' => 'documents',
        'EmergencyController' => 'emergency',
        'EmploymentController' => 'employment',
        'FamilyWallController' => 'family-wall',
        'HealthController' => 'health',
        'KioskController' => 'kiosk',
        'LeaveRequestController' => 'leave',
        'LetterController' => 'letters',
        'LocationController' => 'location',
        'LoyaltyCardController' => 'loyalty_cards',
        'MailController' => 'mail',
        'MealController' => 'meals',
        'MedicalTreatmentController' => 'medication',
        'MeterController' => 'meters',
        'NannyController' => 'nanny',
        'NoteController' => 'notes',
        'PetController' => 'pets',
        'PollController' => 'polls',
        'PortalLinkController' => 'links',
        'ProjectController' => 'projects',
        'SchoolController' => 'school',
        'SitterController' => 'sitter',
        'StockController' => 'stock',
        'TaskController' => 'tasks',
        'TravelController' => 'travels',
        'VaultController' => 'vault',
        'VehicleController' => 'vehicles',
        'WallController' => 'wall',
        'WarrantyController' => 'warranties',
        'WishlistController' => 'wishlist',
    ];

    /** Contrôleurs volontairement sans garde de module, avec la raison. */
    public const UNGATED = [
        'AdminController' => 'ancien contrôleur de /admin : authentification et rôles d\'administration (AdminAuth), pas de famille',
        'AlertController' => 'alertes officielles, tous comptes',
        'AnnouncementController' => 'annonces de la plateforme',
        'AppearanceController' => 'préférences personnelles',
        'AuthController' => 'connexion, inscription, réinitialisation',
        'BirthListAccessController' => 'liste de naissance partagée par jeton (visiteurs)',
        'CoparentController' => 'espace du co-parent : il consulte les données d\'une AUTRE famille selon ses accès (CoparentController, Custody::userHasAccessToSchedule)',
        'DashboardController' => 'tableau de bord (les widgets filtrent eux-mêmes par module)',
        'DeletedAccountController' => 'compte supprimé',
        'ErrorReportController' => 'signalement d\'erreurs',
        'FamilyChildController' => 'registre central des enfants, partagé par plusieurs modules',
        'FamilyController' => 'réglages de la famille (administrateur)',
        'FileController' => 'sert un fichier selon ses propres droits (FileStore)',
        'FollowController' => 'liens sociaux entre familles',
        'FriendController' => 'familles amies',
        'GdprController' => 'demandes RGPD de l\'utilisateur',
        'HealthShareController' => 'partage santé par jeton (visiteurs)',
        'HelpController' => 'guide et aide en ligne',
        'HighlightController' => 'mises en avant de la plateforme',
        'InvitationController' => 'invitations par jeton',
        'LegalController' => 'pages légales',
        'MailScanController' => 'ingestion signée par abmailserver (pas d\'utilisateur connecté)',
        'MemberStorageController' => 'stockage payant : facturation',
        'PackController' => 'achat de packs : facturation (réservé à l\'administrateur de la famille)',
        'MembersController' => 'gestion des membres (administrateur)',
        'MigrationController' => 'import de données',
        'NavController' => 'navigation et favoris',
        'NewsletterController' => 'lettre d\'information',
        'NextcloudInboxController' => 'rattache un fichier à plusieurs modules : contrôle ses propres modules (NextcloudInboxController::MODULES)',
        'NotificationController' => 'notifications',
        'NotificationsController' => 'préférences de notification',
        'OnboardingController' => 'configurateur de la famille',
        'PagesController' => 'pages de paramètres',
        'PrivacyController' => 'vie privée',
        'ProfileController' => 'profil de l\'utilisateur',
        'PushController' => 'notifications push',
        'RecordController' => 'aperçu d\'un enregistrement : contrôle ses propres droits',
        'SearchController' => 'recherche (filtre par module)',
        'ShareTargetController' => 'partage depuis le système',
        'SharingController' => 'minuteurs partagés',
        'StorageController' => 'connexion du stockage personnel',
        'SupportController' => 'tickets de support de l\'utilisateur : doit rester accessible hors offre',
        'SubscriptionController' => 'abonnement : doit rester accessible hors offre',
        'TourController' => 'visite guidée',
        'VaultAccessController' => 'accès au coffre par jeton (visiteurs)',
        'VaultPasswordsController' => 'gestionnaire de mots de passe Vaultwarden (aucun module dédié dans ModuleRegistry : décision produit à prendre)',
        'VaultwardenProxyController' => 'proxy Vaultwarden (voir VaultPasswordsController)',
        'WishlistChildAccessController' => 'liste de cadeaux partagée par jeton (visiteurs)',
    ];

    /** Routes à jeton ou de partage : jamais gardées (visiteurs et membres d'autres familles). */
    public const PUBLIC_PATTERN = '#(^|/):(token|code|slug|key)\b|^/share/|^/s/|^/public/#';

    /** Module protégeant cette route, ou null. $class : nom complet ; $pattern : motif de la route (« /api/budget/:id »). */
    public static function moduleFor(string $class, string $pattern): ?string
    {
        if (str_starts_with($class, 'App\\Controllers\\Admin\\') || str_starts_with($class, 'App\\Controllers\\Settings\\')) return null;
        if (preg_match(self::PUBLIC_PATTERN, $pattern)) return null;
        $short = ($pos = strrpos($class, '\\')) === false ? $class : substr($class, $pos + 1);
        return self::CONTROLLER_MODULE[$short] ?? null;
    }
}
