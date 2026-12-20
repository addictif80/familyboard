<?php
namespace App\Models;

use App\Core\Database;

/**
 * Modales conditionnelles — voir database/add_admin_conditional_modals.sql et
 * database/add_admin_modal_blocking.sql pour le schéma et la liste des types de condition
 * reconnus. Deux circuits distincts :
 * - Classique (is_blocking=0) : réévaluée à chaque visite du tableau de bord (voir
 *   templates/partials/admin_modal.php), indépendamment de la connexion — toujours fermable
 *   (bouton ✕), mais réapparaît dès qu'on revient sur le tableau de bord tant que ses conditions
 *   tiennent toujours, sans jamais attendre une reconnexion.
 * - Bloquante (is_blocking=1) : réévaluée à chaque page de l'application (voir
 *   templates/partials/admin_modal_blocking.php, inclus depuis layout.php), sans bouton de
 *   fermeture — reste affichée tant que ses conditions tiennent, quelle que soit la navigation.
 *   show_logout_button permet d'y ajouter malgré tout un bouton de déconnexion, pour éviter
 *   qu'une condition mal réglée n'enferme totalement un utilisateur.
 */
class AdminModal
{
    public const CONDITION_TYPES = [
        'role'                => "Rôle de l'utilisateur (admin / member / coparent / ado)",
        'subscription_status' => "Statut d'abonnement (none / trialing / active / past_due / canceled)",
        'nextcloud_connected' => "Espace de stockage Nextcloud connecté (membre courant)",
        'module_enabled'      => "Module activé pour la famille (slug)",
        'app_setting'         => "Réglage applicatif — valeur \"cle=valeur_attendue\"",
    ];

    public static function getAll(): array
    {
        return Database::fetchAll('SELECT * FROM admin_modals ORDER BY created_at DESC');
    }

    public static function getById(int $id): ?array
    {
        return Database::fetch('SELECT * FROM admin_modals WHERE id = ?', [$id]);
    }

    public static function create(array $data): int
    {
        return Database::insert(
            'INSERT INTO admin_modals (title, content, icon, accent_color, button_label, button_url, match_mode, target_family_ids, starts_at, ends_at, is_active, is_blocking, show_logout_button)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [
                $data['title'],
                $data['content'],
                $data['icon'] ?: null,
                $data['accent_color'] ?: null,
                $data['button_label'] ?: null,
                $data['button_url'] ?: null,
                in_array($data['match_mode'] ?? 'all', ['all', 'any'], true) ? $data['match_mode'] : 'all',
                !empty($data['target_family_ids']) ? json_encode(array_map('intval', $data['target_family_ids'])) : null,
                $data['starts_at'] ?: null,
                $data['ends_at'] ?: null,
                !empty($data['is_active']) ? 1 : 0,
                !empty($data['is_blocking']) ? 1 : 0,
                !empty($data['show_logout_button']) ? 1 : 0,
            ]
        );
    }

    public static function update(int $id, array $data): void
    {
        Database::execute(
            'UPDATE admin_modals SET title=?, content=?, icon=?, accent_color=?, button_label=?, button_url=?, match_mode=?, target_family_ids=?, starts_at=?, ends_at=?, is_active=?, is_blocking=?, show_logout_button=? WHERE id=?',
            [
                $data['title'],
                $data['content'],
                $data['icon'] ?: null,
                $data['accent_color'] ?: null,
                $data['button_label'] ?: null,
                $data['button_url'] ?: null,
                in_array($data['match_mode'] ?? 'all', ['all', 'any'], true) ? $data['match_mode'] : 'all',
                !empty($data['target_family_ids']) ? json_encode(array_map('intval', $data['target_family_ids'])) : null,
                $data['starts_at'] ?: null,
                $data['ends_at'] ?: null,
                !empty($data['is_active']) ? 1 : 0,
                !empty($data['is_blocking']) ? 1 : 0,
                !empty($data['show_logout_button']) ? 1 : 0,
                $id,
            ]
        );
    }

    public static function setActive(int $id, bool $active): void
    {
        Database::execute('UPDATE admin_modals SET is_active=? WHERE id=?', [$active ? 1 : 0, $id]);
    }

    public static function delete(int $id): void
    {
        Database::execute('DELETE FROM admin_modals WHERE id=?', [$id]);
    }

    public static function getConditions(int $modalId): array
    {
        return Database::fetchAll('SELECT * FROM admin_modal_conditions WHERE modal_id=? ORDER BY id', [$modalId]);
    }

    public static function addCondition(int $modalId, string $type, string $operator, ?string $value): int
    {
        return Database::insert(
            'INSERT INTO admin_modal_conditions (modal_id, type, operator, value) VALUES (?,?,?,?)',
            [$modalId, $type, in_array($operator, ['is', 'is_not'], true) ? $operator : 'is', $value]
        );
    }

    public static function deleteCondition(int $id): void
    {
        Database::execute('DELETE FROM admin_modal_conditions WHERE id=?', [$id]);
    }

    /** Vrai si cette condition tient pour cet utilisateur/famille — $condition['operator']
     *  inverse le résultat ("ou inversement", voir schéma). */
    private static function conditionTrue(array $condition, array $user, array $family): bool
    {
        $value = trim((string)($condition['value'] ?? ''));
        switch ($condition['type']) {
            case 'role':
                $truth = ($user['role'] ?? '') === $value;
                break;
            case 'subscription_status':
                $sub = FamilySubscription::getByFamily((int)$family['id']);
                $truth = ($sub['status'] ?? 'none') === $value;
                break;
            case 'nextcloud_connected':
                $truth = User::hasNextcloudAppPassword((int)$user['id']);
                break;
            case 'module_enabled':
                $truth = !in_array($value, Family::getDisabledModules($family), true);
                break;
            case 'app_setting':
                [$key, $expected] = array_pad(explode('=', $value, 2), 2, '');
                $truth = (string)(AppSetting::get(trim($key)) ?? '') === trim($expected);
                break;
            default:
                $truth = false;
        }
        return $condition['operator'] === 'is_not' ? !$truth : $truth;
    }

    /** Première modale active (non bloquante), dans la fenêtre de dates, ciblant cette famille
     *  (si ciblage renseigné) et dont les conditions tiennent pour cet utilisateur — ou null.
     *  Appelée à chaque visite du tableau de bord (voir templates/partials/admin_modal.php),
     *  indépendamment de la connexion : les modales bloquantes (is_blocking) en sont exclues,
     *  elles suivent leur propre circuit (voir blockingModalForUser()). */
    public static function eligibleModalForUser(array $user, array $family): ?array
    {
        return self::firstMatching($user, $family, false);
    }

    /** Première modale BLOQUANTE dont les conditions tiennent pour cet utilisateur — ou null.
     *  Contrairement à eligibleModalForUser(), réévaluée à chaque page (voir
     *  templates/partials/admin_modal_blocking.php, inclus depuis layout.php pour tout
     *  utilisateur connecté, pas seulement à l'arrivée sur le tableau de bord) : la modale reste
     *  affichée, sans bouton de fermeture, tant que ses conditions tiennent toujours — c'est
     *  l'admin qui la désactive, ou la condition elle-même qui cesse d'être vraie, qui y met fin,
     *  jamais une simple navigation. */
    public static function blockingModalForUser(array $user, array $family): ?array
    {
        return self::firstMatching($user, $family, true);
    }

    private static function firstMatching(array $user, array $family, bool $blocking): ?array
    {
        $now = date('Y-m-d H:i:s');
        $modals = Database::fetchAll(
            'SELECT * FROM admin_modals WHERE is_active = 1 AND is_blocking = ?
               AND (starts_at IS NULL OR starts_at <= ?)
               AND (ends_at IS NULL OR ends_at >= ?)
             ORDER BY created_at DESC',
            [$blocking ? 1 : 0, $now, $now]
        );
        foreach ($modals as $modal) {
            if ($modal['target_family_ids']) {
                $targetIds = json_decode($modal['target_family_ids'], true) ?: [];
                if (!in_array((int)$family['id'], array_map('intval', $targetIds), true)) continue;
            }
            $conditions = self::getConditions((int)$modal['id']);
            if ($conditions) {
                $results = array_map(fn($c) => self::conditionTrue($c, $user, $family), $conditions);
                $pass = $modal['match_mode'] === 'any' ? in_array(true, $results, true) : !in_array(false, $results, true);
                if (!$pass) continue;
            }
            return $modal;
        }
        return null;
    }
}
