<?php
namespace App\Core;

/**
 * Aspect de chaque type de notification (icône, couleur, libellé de niveau) : une seule définition, utilisée par la
 * page /notifications (PHP) et par le panneau de la cloche (app.js, via window.NOTIF_TYPES injectée par layout.php).
 * Un type absent d'ici s'affiche avec l'aspect par défaut (🔔) : jamais d'erreur.
 */
final class NotificationTypes
{
    public const TYPES = [
        'system'         => ['icon' => '🛡️', 'color' => '#8E44AD', 'level' => 'Annonce système'],
        'family_admin'   => ['icon' => '📣', 'color' => '#E67E22', 'level' => 'Admin famille'],
        'calendar'       => ['icon' => '📅', 'color' => '#2E86DE', 'level' => 'Calendrier'],
        'task'           => ['icon' => '✅', 'color' => '#27AE60', 'level' => 'Tâches'],
        'wall'           => ['icon' => '📝', 'color' => '#D6336C', 'level' => 'Mur familial'],
        'chat'           => ['icon' => '💬', 'color' => '#16A2A2', 'level' => 'Chat'],
        'custody'        => ['icon' => '👨‍👧', 'color' => '#4A5FC1', 'level' => 'Garde partagée'],
        'comm_log'       => ['icon' => '📓', 'color' => '#4A5FC1', 'level' => 'Journal parental'],
        'location'       => ['icon' => '📍', 'color' => '#E74C3C', 'level' => 'Position'],
        'documents'      => ['icon' => '📄', 'color' => '#7F8C8D', 'level' => 'Documents'],
        'projects'       => ['icon' => '🗂️', 'color' => '#8E44AD', 'level' => 'Projets'],
        'warranties'     => ['icon' => '🧾', 'color' => '#A0692B', 'level' => 'Garanties'],
        'addition'       => ['icon' => '💶', 'color' => '#27AE60', 'level' => 'Additions'],
        'medication'     => ['icon' => '💊', 'color' => '#E74C3C', 'level' => 'Médicaments'],
        'budget'         => ['icon' => '💰', 'color' => '#27AE60', 'level' => 'Budget'],
        'mail'           => ['icon' => '📬', 'color' => '#2E86DE', 'level' => 'Messagerie'],
        'nextcloud_inbox' => ['icon' => '📥', 'color' => '#2E86DE', 'level' => 'Fichiers'],
        'post'           => ['icon' => '📝', 'color' => '#D6336C', 'level' => 'Mur familial'],
    ];

    public const DEFAULT = ['icon' => '🔔', 'color' => 'var(--accent)', 'level' => null];

    public static function for(string $type): array
    {
        return self::TYPES[$type] ?? self::DEFAULT;
    }
}
