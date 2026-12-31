<?php
namespace App\Core;

/**
 * Registre unique des pages de /admin : source de vérité du menu latéral, des URL
 * (/admin/<section>/<page>), du fil d'Ariane, de la recherche (palette de commandes) et de la
 * correspondance avec les anciennes URL (?tab=…&sub=…, toujours redirigées).
 *
 * Une page = un template (templates/admin/pages/<template>.php, corps seul : le titre, la
 * description et le fil d'Ariane sont rendus par la mise en page) + des fournisseurs de données
 * (App\Core\AdminPageData). Ajouter une page : l'ajouter ici, c'est tout.
 */
class AdminPages
{
    public const DEFAULT_PAGE = 'pilotage/tableau-de-bord';

    /** Permission requise par défaut pour les pages de chaque section (surchargée par la clé « perm » d'une page). */
    public const SECTION_PERMS = [
        'pilotage' => 'view', 'statistiques' => 'stats', 'clients' => 'clients.read', 'facturation' => 'billing',
        'support' => 'support', 'communication' => 'communication', 'contenu' => 'content', 'plateforme' => 'platform',
        'integrations' => 'integrations', 'securite' => 'security',
    ];

    /** @return array<string,array{label:string,icon:string,pages:array<string,array>}> */
    public static function sections(): array
    {
        return [
            'pilotage' => ['label' => 'Pilotage', 'icon' => 'gauge', 'pages' => [
                'tableau-de-bord' => ['title' => 'Tableau de bord', 'desc' => "Vue d'ensemble de la plateforme", 'template' => 'dashboard', 'data' => ['dashboard', 'alerts']],
                'alertes'         => ['title' => "Centre d'alertes", 'desc' => 'Tout ce qui demande une action de votre part', 'template' => 'alerts', 'data' => ['alerts']],
            ]],
            'statistiques' => ['label' => 'Statistiques', 'icon' => 'chart', 'pages' => [
                'croissance' => ['title' => 'Croissance', 'desc' => 'Inscriptions, ancienneté des comptes et cohortes', 'template' => 'stats-growth', 'data' => ['statsGrowth'], 'csv' => true],
                'engagement' => ['title' => 'Engagement', 'desc' => 'Utilisateurs actifs, adoption de la 2FA et des notifications', 'template' => 'stats-engagement', 'data' => ['statsEngagement'], 'csv' => true],
                'modules'    => ['title' => 'Modules', 'desc' => 'Quelles fonctionnalités les familles utilisent vraiment', 'template' => 'stats-modules', 'data' => ['statsModules'], 'csv' => true],
                'revenus'    => ['title' => 'Revenus', 'desc' => 'MRR, abonnements, essais et résiliations', 'template' => 'stats-revenue', 'data' => ['statsRevenue'], 'csv' => true, 'perm' => 'billing'],
                'stockage'   => ['title' => 'Stockage', 'desc' => 'Volume de fichiers, répartition et prévision de saturation', 'template' => 'stats-storage', 'data' => ['statsStorage'], 'csv' => true],
                'technique'  => ['title' => 'Technique et support', 'desc' => 'E-mails, erreurs, tickets et délais de réponse', 'template' => 'stats-tech', 'data' => ['statsTech'], 'csv' => true],
            ]],
            'clients' => ['label' => 'Clients', 'icon' => 'users', 'pages' => [
                'familles'         => ['title' => 'Familles', 'desc' => 'Comptes famille, abonnements et offre gratuite', 'template' => 'families', 'data' => ['families', 'billingLists']],
                'utilisateurs'     => ['title' => 'Utilisateurs', 'desc' => 'Membres de toutes les familles', 'template' => 'users', 'data' => ['users']],
                'comptes-supprimes'=> ['title' => 'Comptes supprimés', 'desc' => 'Comptes supprimés par un administrateur et rapports envoyés', 'template' => 'deleted-accounts', 'data' => ['deletedUsers']],
                'fiche-famille'    => ['title' => 'Fiche famille', 'desc' => 'Vue complète d\'une famille : membres, offre, stockage, support, journal', 'template' => 'family-sheet', 'data' => ['familySheet', 'billingLists'], 'hidden' => true],
                'demandes-rgpd'    => ['title' => 'Demandes RGPD', 'desc' => 'Registre des demandes d\'accès et d\'effacement, délai légal d\'un mois', 'template' => 'gdpr', 'data' => ['gdprRequests'], 'perm' => 'gdpr'],
                'purges-premium'   => ['title' => 'Purges Premium', 'desc' => 'Données Premium supprimées après un impayé ou un essai non converti', 'template' => 'premium-purges', 'data' => ['premiumPurges']],
                'parrainages'      => ['title' => 'Parrainages', 'desc' => 'Programme de parrainage et récompenses', 'template' => 'referrals', 'data' => ['referrals']],
            ]],
            'facturation' => ['label' => 'Facturation', 'icon' => 'card', 'pages' => [
                'abonnements'     => ['title' => 'Abonnements', 'desc' => 'Abonnements des familles (Stripe et manuels)', 'template' => 'subscriptions-families', 'data' => ['billingLists']],
                'plans'           => ['title' => 'Plans et paliers', 'desc' => 'Offres payantes proposées aux familles', 'template' => 'subscriptions-plans', 'data' => ['billingLists', 'billingSettings', 'stripePublic']],
                'paliers-stockage'=> ['title' => 'Paliers de stockage', 'desc' => "Add-ons de stockage achetables par membre ou par famille", 'template' => 'storage-products', 'data' => ['storageProducts', 'stripePublic']],
                'packs'           => ['title' => 'Packs thématiques', 'desc' => 'Modules vendus à l\'unité (Garde, Maison, Papiers) en plus de Premium', 'template' => 'packs', 'data' => ['packsAdmin', 'stripePublic']],
                'litiges'         => ['title' => 'Litiges commerciaux', 'desc' => 'Contestations de paiement à traiter', 'template' => 'disputes', 'data' => ['disputes']],
                'rapport-urssaf'  => ['title' => 'Rapport URSSAF', 'desc' => "Rapport mensuel de chiffre d'affaires", 'template' => 'subscriptions-urssaf', 'data' => ['urssaf', 'stripePublic']],
                'reglages'        => ['title' => 'Réglages de facturation', 'desc' => 'Essai, délais de grâce, remise annuelle et modules gratuits', 'template' => 'subscriptions-settings', 'data' => ['billingSettings']],
            ]],
            'support' => ['label' => 'Support', 'icon' => 'life-buoy', 'pages' => [
                'tickets' => ['title' => 'Tickets de support', 'desc' => 'Demandes des utilisateurs et signalements', 'template' => 'tickets', 'data' => ['tickets']],
                'erreurs' => ['title' => 'Erreurs techniques', 'desc' => 'Erreurs auto-détectées par la plateforme', 'template' => 'errors', 'data' => ['errors']],
            ]],
            'communication' => ['label' => 'Communication', 'icon' => 'megaphone', 'pages' => [
                'envoyer'         => ['title' => 'Envoyer une notification', 'desc' => 'Notification système vers des familles ou des utilisateurs', 'template' => 'notify', 'data' => ['users']],
                'annonces'        => ['title' => 'Annonces', 'desc' => 'Annonces publiées dans les tableaux de bord', 'template' => 'announcements', 'data' => ['announcements']],
                'newsletter'      => ['title' => 'Newsletter', 'desc' => 'Campagnes et abonnés', 'template' => 'newsletter', 'data' => ['newsletter']],
                'modales'         => ['title' => 'Modales conditionnelles', 'desc' => 'Messages affichés selon des conditions', 'template' => 'modals', 'data' => ['families', 'modals']],
                'modeles-emails'  => ['title' => "Modèles d'e-mails", 'desc' => 'Contenu des e-mails envoyés par la plateforme', 'template' => 'email', 'data' => ['emailContents']],
                'historique'      => ['title' => 'Historique des envois', 'desc' => 'E-mails et notifications envoyés, toutes familles confondues', 'template' => 'history', 'data' => ['families', 'history']],
            ]],
            'contenu' => ['label' => 'Contenu', 'icon' => 'file-text', 'pages' => [
                'temoignages'    => ['title' => 'Témoignages', 'desc' => 'Avis affichés sur le site public', 'template' => 'testimonials', 'data' => ['testimonials']],
                'mises-en-avant' => ['title' => 'Mises en avant ABHD', 'desc' => 'Contenus mis en avant dans l\'application', 'template' => 'highlights', 'data' => ['highlights']],
                'liens-certifies'=> ['title' => 'Liens certifiés', 'desc' => 'Portail de liens vérifiés', 'template' => 'links', 'data' => ['links']],
                'fetes-prenoms'  => ['title' => 'Fêtes des prénoms', 'desc' => 'Fêtes personnalisées du calendrier des prénoms', 'template' => 'namedays', 'data' => ['namedays']],
                'textes-legaux'  => ['title' => 'Textes légaux', 'desc' => 'Confidentialité et conditions d\'utilisation', 'template' => 'legal', 'data' => ['legal']],
                'roadmap'        => ['title' => 'Roadmap', 'desc' => 'Idées et fonctionnalités à venir', 'template' => 'roadmap', 'data' => ['roadmap']],
            ]],
            'plateforme' => ['label' => 'Plateforme', 'icon' => 'server', 'pages' => [
                'sante'            => ['title' => 'Santé de la plateforme', 'desc' => 'Cron, e-mails, base de données, fichiers et migrations', 'template' => 'health', 'data' => ['health']],
                'stockage'         => ['title' => 'Consommation de stockage', 'desc' => 'Espace utilisé par famille et par module', 'template' => 'storage-usage', 'data' => ['storageUsage']],
                'stockage-reglages'=> ['title' => 'Réglages du stockage', 'desc' => 'Quotas, facturation du stockage et dossiers Nextcloud', 'template' => 'storage-settings', 'data' => ['storageSettings']],
                'annuaire-ldap'    => ['title' => 'Annuaire LDAP', 'desc' => 'Groupes et membres de l\'annuaire', 'template' => 'ldap-directory', 'data' => ['ldapDirectory']],
                'maintenance'      => ['title' => 'Maintenance', 'desc' => 'Opérations ponctuelles : rattrapage, migrations, resynchronisations', 'template' => 'maintenance', 'data' => ['maintenance']],
                'taches-planifiees'=> ['title' => 'Tâches planifiées', 'desc' => 'Ce que cron.php a fait, quand, en combien de temps, avec quelles erreurs', 'template' => 'cron-jobs', 'data' => ['cronJobs']],
                'mode-maintenance' => ['title' => 'Mode maintenance', 'desc' => 'Fermer temporairement le site aux visiteurs', 'template' => 'maintenance-mode', 'data' => ['maintenanceMode']],
                'theme-saison'     => ['title' => 'Thème de saison', 'desc' => 'Habiller toute la plateforme pour un événement (Noël, Halloween…)', 'template' => 'season-theme', 'data' => ['seasonTheme']],
                'verification'     => ['title' => 'Vérification de configuration', 'desc' => 'Réglages manquants ou dangereux, avec la marche à suivre', 'template' => 'config-check', 'data' => ['configCheck']],
                'mises-a-jour'     => ['title' => 'Mises à jour', 'desc' => 'Déployer les derniers commits du dépôt', 'template' => 'updates', 'data' => []],
            ]],
            'integrations' => ['label' => 'Intégrations', 'icon' => 'plug', 'pages' => [
                'apercu'         => ['title' => 'Aperçu des intégrations', 'desc' => 'État de configuration de chaque service connecté', 'template' => 'integrations-overview', 'data' => ['integrationsOverview']],
                'smtp'           => ['title' => 'E-mail (SMTP)', 'desc' => 'Serveur d\'envoi des e-mails de la plateforme', 'template' => 'smtp', 'data' => ['smtp']],
                'stripe'         => ['title' => 'Stripe', 'desc' => 'Clés d\'API et webhook de paiement', 'template' => 'subscriptions-stripe', 'data' => ['stripeKeys']],
                'stockage-infra' => ['title' => 'LDAP, Synology et Nextcloud', 'desc' => 'Connexions aux services de stockage et d\'identité', 'template' => 'storage-infra', 'data' => ['storageInfra']],
                'meteo-france'   => ['title' => 'Météo-France Vigilance', 'desc' => 'Veille informationnelle météo', 'template' => 'int-meteofrance', 'data' => ['integrations']],
                'vaultwarden'    => ['title' => 'Vaultwarden', 'desc' => 'Coffre-fort de mots de passe', 'template' => 'int-vaultwarden', 'data' => ['integrations']],
                'abmailserver'   => ['title' => 'Messagerie des familles', 'desc' => 'abmailserver : boîtes famille et adresse de scan', 'template' => 'int-abmailserver', 'data' => ['integrations']],
                'ia'             => ['title' => 'Assistant IA', 'desc' => 'Fournisseur d\'IA, Ollama, 1min.ai et recherche web', 'template' => 'int-ai', 'data' => ['integrations']],
                'github'         => ['title' => 'GitHub', 'desc' => 'Correction de bugs proposée par l\'IA', 'template' => 'int-github', 'data' => ['integrations']],
            ]],
            'securite' => ['label' => 'Sécurité', 'icon' => 'shield', 'pages' => [
                'double-authentification' => ['title' => 'Double authentification', 'desc' => 'Politique 2FA appliquée aux comptes', 'template' => 'sec-2fa', 'data' => ['integrations']],
                'ips-bloquees'            => ['title' => 'IP bloquées', 'desc' => 'Adresses refusées sur toute la plateforme', 'template' => 'ips', 'data' => ['blockedIps']],
                'impersonation'           => ['title' => "Journal d'impersonation", 'desc' => 'Connexions administrateur en tant qu\'un membre', 'template' => 'impersonation', 'data' => [], 'perm' => 'impersonate'],
                'comptes-admin'           => ['title' => 'Comptes administrateurs', 'desc' => 'Qui peut administrer la plateforme, avec quel rôle', 'template' => 'admin-accounts', 'data' => ['adminAccounts'], 'perm' => 'accounts'],
                'journal-audit'           => ['title' => "Journal d'audit", 'desc' => 'Toutes les actions des administrateurs, connexions comprises', 'template' => 'audit-log', 'data' => ['auditLog'], 'perm' => 'audit', 'csv' => true],
                'journal-activite'        => ['title' => "Journal d'activité des membres", 'desc' => 'Actions des membres dans l\'appli, toutes familles confondues — diagnostic support', 'template' => 'user-activity-log', 'data' => ['userActivityLog'], 'perm' => 'audit', 'csv' => true],
            ]],
        ];
    }

    /** Ancienne clé « tab » ou « tab:sub » → page (voir fromLegacy()). */
    private const LEGACY = [
        'dashboard' => 'pilotage/tableau-de-bord',
        'health' => 'plateforme/sante',
        'families' => 'clients/familles',
        'users' => 'clients/utilisateurs',
        'ldap-directory' => 'plateforme/annuaire-ldap',
        'deleted-accounts' => 'clients/comptes-supprimes',
        'referrals' => 'clients/parrainages',
        'disputes' => 'facturation/litiges',
        'subscriptions' => 'facturation/reglages',
        'subscriptions:sub-reglages' => 'facturation/reglages',
        'subscriptions:sub-stripe' => 'integrations/stripe',
        'subscriptions:sub-plans' => 'facturation/plans',
        'subscriptions:sub-families' => 'facturation/abonnements',
        'subscriptions:sub-purges' => 'clients/purges-premium',
        'subscriptions:sub-urssaf' => 'facturation/rapport-urssaf',
        'storage' => 'plateforme/stockage-reglages',
        'storage:storage-reglages' => 'plateforme/stockage-reglages',
        'storage:storage-produits' => 'facturation/paliers-stockage',
        'storage:storage-consommation' => 'plateforme/stockage',
        'storage:storage-rattrapage' => 'plateforme/maintenance',
        'storage:storage-nextcloud-migration' => 'plateforme/maintenance',
        'storage:storage-infra' => 'integrations/stockage-infra',
        'tickets' => 'support/tickets',
        'impersonation' => 'securite/impersonation',
        'ips' => 'securite/ips-bloquees',
        'notifications' => 'communication/envoyer',
        'newsletter' => 'communication/newsletter',
        'smtp' => 'integrations/smtp',
        'email' => 'communication/modeles-emails',
        'history' => 'communication/historique',
        'history:history-emails' => 'communication/historique',
        'history:history-notifications' => 'communication/historique',
        'announcements' => 'communication/annonces',
        'modals' => 'communication/modales',
        'testimonials' => 'contenu/temoignages',
        'namedays' => 'contenu/fetes-prenoms',
        'highlights' => 'contenu/mises-en-avant',
        'links' => 'contenu/liens-certifies',
        'legal' => 'contenu/textes-legaux',
        'roadmap' => 'contenu/roadmap',
    ];

    public static function permFor(array $page): string
    {
        return $page['perm'] ?? self::SECTION_PERMS[$page['section'] ?? ''] ?? 'platform';
    }

    /** Sections et pages que le compte connecté a le droit d'ouvrir (menu, recherche). */
    public static function visibleSections(): array
    {
        $out = [];
        foreach (self::sections() as $sKey => $section) {
            $pages = [];
            foreach ($section['pages'] as $slug => $page) {
                $perm = $page['perm'] ?? self::SECTION_PERMS[$sKey] ?? 'platform';
                if (AdminAuth::can($perm)) $pages[$slug] = $page;   // les pages « hidden » restent routables mais hors menu (voir searchIndex)
            }
            if ($pages) $out[$sKey] = ['pages' => $pages] + $section;
        }
        return $out;
    }

    /** @return array|null définition de la page « section/page », enrichie de 'id', 'section', 'slug' */
    public static function find(string $id): ?array
    {
        [$section, $slug] = array_pad(explode('/', $id, 2), 2, '');
        $def = self::sections()[$section]['pages'][$slug] ?? null;
        return $def ? $def + ['id' => $id, 'section' => $section, 'slug' => $slug] : null;
    }

    public static function url(string $id): string
    {
        return BASE_URL . '/admin/' . $id;
    }

    /** Page correspondant à une ancienne URL ?tab=…&sub=… (null si le tab est inconnu). */
    public static function fromLegacy(string $tab, string $sub = ''): ?string
    {
        if ($sub !== '' && isset(self::LEGACY["$tab:$sub"])) return self::LEGACY["$tab:$sub"];
        return self::LEGACY[$tab] ?? null;
    }

    /** URL nouvelle pour une ancienne clé "tab" ou "tab:sub" (pour les liens des templates). */
    public static function legacyUrl(string $tab, string $sub = ''): string
    {
        return self::url(self::fromLegacy($tab, $sub) ?? self::DEFAULT_PAGE);
    }

    /**
     * Convertit un chemin interne ancien (« /admin?tab=users&msg=x ») en chemin nouveau
     * (« /admin/clients/utilisateurs?msg=x »). Tout autre chemin est renvoyé tel quel.
     */
    public static function translatePath(string $path): string
    {
        if (!preg_match('#^/admin\?(.*)$#', $path, $m)) return $path;
        parse_str($m[1], $q);
        if (!isset($q['tab'])) return $path;
        $id = self::fromLegacy((string)$q['tab'], (string)($q['sub'] ?? ''));
        if ($id === null) return $path;
        unset($q['tab']);
        // Le sous-onglet n'est conservé que pour l'historique (onglets E-mails / Notifications
        // dans la même page) ; ailleurs, la page est déjà précise.
        if ($id !== 'communication/historique') unset($q['sub']);
        return '/admin/' . $id . ($q ? '?' . http_build_query($q) : '');
    }

    /** Liste à plat pour la palette de commandes (recherche côté client). */
    public static function searchIndex(): array
    {
        $out = [];
        foreach (self::visibleSections() as $sKey => $s) {
            foreach ($s['pages'] as $slug => $p) {
                if (!empty($p['hidden'])) continue;
                $out[] = ['t' => $p['title'], 's' => $s['label'], 'u' => self::url("$sKey/$slug"), 'd' => $p['desc']];
            }
        }
        return $out;
    }
}
