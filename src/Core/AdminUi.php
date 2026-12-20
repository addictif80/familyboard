<?php
namespace App\Core;

/** Aides d'affichage de /admin : icônes SVG inline (trait 1.75) et messages flash. */
class AdminUi
{
    private const ICONS = [
        'chart' => '<path d="M3 3v18h18"/><path d="M7 15v3M12 9v9M17 5v13"/>',
        'gauge' => '<path d="M12 14l4-4"/><path d="M3.3 17a9 9 0 1 1 17.4 0"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'card' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
        'life-buoy' => '<circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="4"/><path d="M4.9 4.9l4.3 4.3M14.8 14.8l4.3 4.3M14.8 9.2l4.3-4.3M4.9 19.1l4.3-4.3"/>',
        'megaphone' => '<path d="M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1z"/><path d="M15 9a4 4 0 0 1 0 6"/><path d="M18 6a8 8 0 0 1 0 12"/>',
        'file-text' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h8M8 9h2"/>',
        'server' => '<rect x="2" y="3" width="20" height="8" rx="2"/><rect x="2" y="13" width="20" height="8" rx="2"/><path d="M6 7h.01M6 17h.01"/>',
        'plug' => '<path d="M9 2v6M15 2v6"/><path d="M6 8h12v4a6 6 0 0 1-12 0z"/><path d="M12 18v4"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/>',
        'check-circle' => '<circle cx="12" cy="12" r="10"/><path d="M8 12l3 3 5-6"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>',
        'menu' => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'bell' => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
        'chevron-down' => '<path d="M6 9l6 6 6-6"/>',
        'chevrons-left' => '<path d="M11 17l-5-5 5-5M18 17l-5-5 5-5"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        'moon' => '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>',
        'log-out' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5M21 12H9"/>',
        'arrow-left' => '<path d="M19 12H5M12 19l-7-7 7-7"/>',
        'alert' => '<path d="M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/>',
        'x' => '<path d="M18 6L6 18M6 6l12 12"/>',
        'info' => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>',
        'external' => '<path d="M15 3h6v6M10 14L21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
    ];

    public static function icon(string $name, int $size = 18): string
    {
        $paths = self::ICONS[$name] ?? self::ICONS['info'];
        return '<svg class="admin-icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths . '</svg>';
    }

    private const ERRORS = [
        'highlight_invalid', 'link_invalid', 'link_unreachable', 'delete_failed', 'delete_admin_blocked',
        'report_resend_failed', 'nameday_invalid', 'roadmap_invalid', 'plan_saved_stripe_error', 'storage_product_saved_stripe_error', 'urssaf_send_failed',
        'urssaf_no_admin_email', 'urssaf_stripe_not_configured', 'announcement_invalid', 'modal_invalid',
        'newsletter_invalid', 'testimonial_invalid', 'blocked_user', 'not_found', 'wrong_password',
        'password_mismatch', 'password_short', 'invalid_email',
    ];

    private const TEXTS = [
        'blocked' => 'Utilisateur bloqué.',
        'unblocked' => 'Utilisateur débloqué.',
        'user_deleted' => 'Compte supprimé, e-mail de notification envoyé.',
        'delete_failed' => 'Suppression annulée : motif requis.',
        'delete_admin_blocked' => "Impossible de supprimer un compte administrateur depuis ce panneau (transfert de rôle ou suppression de la famille à faire depuis le compte lui-même).",
        'report_resent' => 'Rapport de suppression renvoyé.',
        'report_resend_failed' => "Échec de l'envoi du rapport.",
        'purged' => 'Données purgées.',
        'smtp_saved' => 'Configuration SMTP enregistrée.',
        'email_saved' => "Contenu de l'e-mail enregistré.",
        'notification_sent' => 'Notification envoyée.',
        'meteofrance_saved' => 'Clé API Météo-France enregistrée.',
        'tavily_saved' => 'Clé API Tavily enregistrée.',
        'vaultwarden_saved' => 'Configuration Vaultwarden enregistrée.',
        'ollama_saved' => 'Configuration enregistrée.',
        '2fa_policy_saved' => 'Politique de double authentification enregistrée.',
        'highlight_saved' => 'Mise en avant enregistrée.',
        'highlight_deleted' => 'Mise en avant supprimée.',
        'highlight_invalid' => 'Titre et lien (http/https valide) requis.',
        'link_saved' => 'Lien certifié enregistré.',
        'link_deleted' => 'Lien certifié supprimé.',
        'link_invalid' => 'Lien (http/https) requis.',
        'link_unreachable' => "Ce lien n'a pas pu être vérifié (adresse non autorisée ou site injoignable).",
        'nameday_added' => 'Fête ajoutée au calendrier des prénoms.',
        'nameday_invalid' => 'Prénom et date requis.',
        'roadmap_saved' => 'Idée enregistrée.',
        'roadmap_deleted' => 'Idée supprimée.',
        'roadmap_invalid' => 'Titre et statut requis.',
        'sub_settings_saved' => 'Réglages de facturation enregistrés.',
        'stripe_saved' => 'Clés Stripe enregistrées.',
        'plan_saved' => 'Palier enregistré. Produit/prix Stripe synchronisés automatiquement.',
        'plan_saved_stripe_error' => "Palier enregistré, mais la synchronisation avec Stripe a échoué (vérifiez la clé secrète dans Intégrations › Stripe).",
        'plan_deactivated' => 'Palier désactivé.',
        'urssaf_settings_saved' => 'Réglages du rapport URSSAF enregistrés.',
        'urssaf_sent' => 'Rapport URSSAF envoyé par e-mail.',
        'urssaf_send_failed' => "Échec de l'envoi du rapport URSSAF (vérifiez la configuration SMTP).",
        'urssaf_no_admin_email' => 'Aucune adresse e-mail admin configurée (Mon profil).',
        'urssaf_stripe_not_configured' => "Stripe n'est pas configuré (Intégrations › Stripe).",
        'announcement_saved' => 'Annonce enregistrée.',
        'announcement_published' => 'Annonce publiée.',
        'announcement_unpublished' => 'Annonce dépubliée.',
        'announcement_deleted' => 'Annonce supprimée.',
        'announcement_invalid' => 'Titre et contenu requis.',
        'modal_saved' => 'Modale enregistrée.',
        'modal_deleted' => 'Modale supprimée.',
        'modal_invalid' => 'Titre et contenu requis.',
        'newsletter_saved' => 'Brouillon enregistré.',
        'newsletter_sent' => 'Campagne envoyée.',
        'newsletter_deleted' => 'Campagne supprimée.',
        'newsletter_sub_deleted' => 'Abonné supprimé.',
        'newsletter_invalid' => 'Objet et contenu requis.',
        'testimonial_saved' => 'Témoignage enregistré.',
        'testimonial_approved' => 'Témoignage approuvé.',
        'testimonial_rejected' => 'Témoignage rejeté.',
        'testimonial_deleted' => 'Témoignage supprimé.',
        'testimonial_invalid' => 'Informations du témoignage incomplètes.',
        'legal_saved' => 'Texte légal enregistré.',
        'legal_reset' => 'Texte légal réinitialisé.',
        'referral_settings_saved' => 'Réglages du parrainage enregistrés.',
        'family_free_tier_updated' => "Offre gratuite de la famille mise à jour.",
        'family_storage_unlimited_updated' => 'Stockage familial mis à jour.',
        'storage_unlimited_updated' => 'Stockage du membre mis à jour.',
        'nextcloud_username_updated' => "Identifiant Nextcloud mis à jour.",
        'trial_restarted' => "Période d'essai relancée.",
        'storage_settings_saved' => 'Réglages du stockage enregistrés.',
        'storage_infra_saved' => 'Connexions LDAP / Synology / Nextcloud enregistrées.',
        'storage_product_saved' => 'Palier de stockage enregistré.',
        'storage_product_saved_stripe_error' => 'Palier de stockage enregistré, mais la synchronisation Stripe a échoué (vérifiez Intégrations › Stripe).',
        'storage_product_deactivated' => 'Palier de stockage désactivé.',
        'storage_backfill_done' => 'Rattrapage terminé — voir le rapport ci-dessous.',
        'storage_provisioning_done' => 'File de provisioning traitée.',
        'storage_provisioning_retried' => 'Job de provisioning relancé.',
        'storage_ldap_migration_analyzed' => 'Analyse de la migration LDAP terminée.',
        'storage_ldap_migration_resolved' => 'Cas de migration LDAP résolu.',
        'nextcloud_file_migration_done' => 'Migration des fichiers vers Nextcloud terminée.',
        'nextcloud_file_rename_done' => 'Renommage des fichiers Nextcloud terminé.',
        'nextcloud_group_resync_done' => 'Groupes Nextcloud resynchronisés.',
        'nextcloud_calendar_sync_done' => 'Synchronisation des calendriers terminée.',
        'nextcloud_contacts_sync_done' => 'Synchronisation des contacts terminée.',
        'nextcloud_visibility_resync_done' => 'Visibilité Nextcloud resynchronisée.',
        'ldap_migration_done' => 'Migration LDAP lancée — e-mails de réinitialisation envoyés.',
        'ldap_role_resync_done' => 'Rôles LDAP resynchronisés.',
        'ldap_audit_done' => "Vérification LDAP terminée — voir le rapport.",
        'saved' => 'Enregistré.',
        'blocked_user' => "Impossible de se connecter en tant qu'un compte bloqué — débloquez-le d'abord.",
        'not_found' => 'Introuvable.',
    ];

    /** @return array{kind:string,text:string}|null kind : success | error | info */
    public static function flash(?string $code): ?array
    {
        if ($code === null || $code === '') return null;
        $kind = in_array($code, self::ERRORS, true) ? 'error' : (isset(self::TEXTS[$code]) ? 'success' : 'info');
        return ['kind' => $kind, 'text' => self::TEXTS[$code] ?? 'Action effectuée.'];
    }
}
