<?php
namespace App\Core;

/**
 * Registre des pages des paramètres client (/settings/<page>) : source de vérité du menu, de la page
 * d'accueil « Paramètres », de la recherche, des droits par rôle et des redirections depuis les anciennes
 * ancres (/settings#tab-… et #pwa-install-section…). Même principe que App\Core\AdminPages.
 *
 * Rôles de l'application : admin (administrateur de la famille), member, ado (membre aux modules sensibles
 * masqués), coparent (accès restreint à la garde partagée : ne voit que son compte).
 */
class SettingsPages
{
    private const ALL = ['admin', 'member', 'ado', 'coparent'];
    private const FAMILY_MEMBERS = ['admin', 'member', 'ado'];

    /** @return array<string,array{label:string,icon:string,pages:array<string,array>}> */
    public static function groups(): array
    {
        return [
            'compte' => ['label' => 'Mon compte', 'icon' => '👤', 'pages' => [
                'profil' => ['title' => 'Profil', 'icon' => '👤', 'desc' => 'Photo, nom, couleur, téléphone, anniversaire', 'keywords' => 'avatar photo nom couleur téléphone anniversaire naissance', 'template' => 'profil', 'data' => [], 'roles' => self::ALL],
                'securite' => ['title' => 'Sécurité', 'icon' => '🔐', 'desc' => 'Mot de passe, double authentification, appareils connectés, activité récente', 'keywords' => 'mot de passe 2fa double authentification appareils sessions connexion déconnecter coffre-fort totp', 'template' => 'securite', 'data' => ['twoFactor', 'vault', 'security'], 'roles' => self::ALL],
                'notifications' => ['title' => 'Notifications', 'icon' => '🔔', 'desc' => 'Quels rappels et résumés recevoir, par push ou par e-mail', 'keywords' => 'notifications rappels push e-mail heures calmes résumé digest alertes historique emails', 'template' => 'notifications', 'data' => ['notificationPrefs', 'emailLogs', 'pushDevices', 'pushChannel'], 'roles' => self::ALL],
                'apparence' => ['title' => 'Apparence et application', 'icon' => '🎨', 'desc' => 'Thème, installation, favoris du menu, calendrier sur le mobile', 'keywords' => 'thème sombre clair mode sombre installer pwa application barre rapide favoris étoile menu calendrier ical caldav mobile', 'template' => 'apparence', 'data' => ['appearance'], 'roles' => self::ALL],
                'donnees' => ['title' => 'Données et confidentialité', 'icon' => '🛡️', 'desc' => 'Consentements, export de vos données, avis, suppression du compte', 'keywords' => 'rgpd données export consentement localisation newsletter suppression supprimer compte avis témoignage confidentialité', 'template' => 'donnees', 'data' => ['privacy'], 'roles' => self::ALL],
            ]],
            'famille' => ['label' => 'Famille', 'icon' => '👨‍👩‍👧', 'pages' => [
                'famille' => ['title' => 'Ma famille', 'icon' => '🏠', 'desc' => 'Nom, code d\'invitation, ville, zone scolaire, domicile, enfants', 'keywords' => 'famille nom code invitation ville météo zone scolaire fuseau adresse courrier domicile enfants', 'template' => 'famille', 'data' => ['family', 'children'], 'roles' => ['admin']],
                'membres' => ['title' => 'Membres et rôles', 'icon' => '👥', 'desc' => 'Membres, invitations, rôles, notification à la famille', 'keywords' => 'membres inviter invitation rôle administrateur ado retirer notification famille', 'template' => 'membres', 'data' => ['members'], 'roles' => self::FAMILY_MEMBERS],
                'modules' => ['title' => 'Modules', 'icon' => '🧩', 'desc' => 'Choisir les modules actifs de la famille', 'keywords' => 'modules activer désactiver fonctionnalités', 'template' => 'modules', 'data' => ['family'], 'roles' => ['admin']],
                'partage' => ['title' => 'Partage et écrans', 'icon' => '🔗', 'desc' => 'Baby-sitter, écran mural, minuteurs, familles amies', 'keywords' => 'baby-sitter kiosque écran mural minuteur familles amies partage accès lien', 'template' => 'partage', 'data' => ['family', 'sharing'], 'roles' => self::FAMILY_MEMBERS],
                'integrations' => ['title' => 'Automatisations (webhooks)', 'icon' => '⚡', 'desc' => 'Envoyer les événements de la famille vers n8n, Home Assistant, Zapier…', 'keywords' => 'webhook webhooks automatisation n8n home assistant zapier intégration api signature', 'template' => 'integrations', 'data' => ['webhooks'], 'roles' => ['admin']],
            ]],
            'abonnement' => ['label' => 'Abonnement', 'icon' => '💳', 'pages' => [
                'offre' => ['title' => 'Offre et facturation', 'icon' => '💳', 'desc' => 'Plan, essai, usage, factures, parrainage', 'keywords' => 'abonnement offre plan essai premium facture paiement parrainage résiliation', 'template' => 'offre', 'data' => ['family', 'billing', 'referral'], 'roles' => ['admin']],
                'stockage' => ['title' => 'Stockage', 'icon' => '📦', 'desc' => 'Espace personnel et familial, paliers, Nextcloud', 'keywords' => 'stockage espace quota nextcloud go palier fichiers', 'template' => 'stockage', 'data' => ['family', 'storage'], 'roles' => self::FAMILY_MEMBERS],
            ]],
        ];
    }

    /** Ancienne ancre (#tab-…, #pwa-install-section…) → page (et ancre éventuelle). */
    public const LEGACY_ANCHORS = [
        'tab-compte' => 'profil', 'tab-app' => 'apparence', 'tab-famille' => 'famille', 'tab-acces' => 'partage',
        'tab-abonnement' => 'offre', 'tab-stockage' => 'stockage', 'tab-historique' => 'notifications',
        'pwa-install-section' => 'apparence#pwa-install-section', 'calendar-sync-section' => 'apparence#calendar-sync-section',
        'push-notifications-section' => 'notifications#push-notifications-section', 'friends' => 'partage#friends',
        'members' => 'membres', 'family-children-list' => 'famille#family-children-list', 'tfa-status-none' => 'securite',
    ];

    public static function find(string $id): ?array
    {
        foreach (self::groups() as $gKey => $g) {
            if (isset($g['pages'][$id])) return $g['pages'][$id] + ['id' => $id, 'group' => $gKey];
        }
        return null;
    }

    public static function url(string $id): string
    {
        return BASE_URL . '/settings/' . $id;
    }

    /** La page est-elle utilisable par cet utilisateur (rôle + disponibilité de la fonction) ? */
    public static function canAccess(array $page, array $user): bool
    {
        if (!in_array($user['role'] ?? '', $page['roles'], true)) return false;
        if ($page['id'] === 'stockage') {
            $fresh = \App\Models\User::findById((int)$user['id']);
            $hasNextcloud = !empty($fresh['ldap_username']) && (\App\Models\StorageSettings::get()['nextcloud_url'] ?? '') !== '';
            return StorageQuota::billingEnabled() || $hasNextcloud;
        }
        return true;
    }

    /** Groupes et pages visibles pour cet utilisateur. */
    public static function visibleGroups(array $user): array
    {
        $out = [];
        foreach (self::groups() as $gKey => $g) {
            $pages = [];
            foreach ($g['pages'] as $id => $p) {
                if (self::canAccess($p + ['id' => $id], $user)) $pages[$id] = $p;
            }
            if ($pages) $out[$gKey] = ['pages' => $pages] + $g;
        }
        return $out;
    }

    /** Index de recherche (titre, description, mots-clés) des pages visibles. */
    public static function searchIndex(array $user): array
    {
        $out = [];
        foreach (self::visibleGroups($user) as $g) {
            foreach ($g['pages'] as $id => $p) {
                $out[] = ['id' => $id, 'title' => $p['title'], 'desc' => $p['desc'], 'icon' => $p['icon'], 'group' => $g['label'], 'url' => self::url($id), 'kw' => mb_strtolower($p['title'] . ' ' . $p['desc'] . ' ' . $p['keywords'])];
            }
        }
        return $out;
    }

    /** Chemin interne ancien (« /settings#tab-x ») → nouveau ; tout autre chemin est renvoyé tel quel. */
    public static function translatePath(string $path): string
    {
        if (!preg_match('~^/settings(\?[^#]*)?(#(.+))?$~', $path, $m)) return $path;
        $qs = $m[1] ?? '';
        $anchor = $m[3] ?? '';
        $target = self::LEGACY_ANCHORS[$anchor] ?? null;
        if ($target === null) return $path;
        [$page, $frag] = array_pad(explode('#', $target, 2), 2, null);
        return '/settings/' . $page . $qs . ($frag ? '#' . $frag : '');
    }
}
