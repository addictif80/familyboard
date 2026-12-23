<?php
namespace App\Core;

use App\Models\Birthday;
use App\Models\DirectMessage;
use App\Models\Event;

/**
 * « À faire aujourd'hui » : ce qui demande une action de cet utilisateur aujourd'hui (ou qui est en retard), tous
 * modules confondus, pour le haut du tableau de bord. Même règles de visibilité que le menu : un module désactivé par la
 * famille ou restreint au rôle ado (App\Core\ModuleRegistry::moduleEnabled) n'alimente pas la liste.
 *
 * Chaque élément : kind, icon, title, detail, url (sans BASE_URL), urgency (overdue | today | soon), sort, et
 * task_id pour une tâche (case à cocher sur place).
 */
final class TodayAgenda
{
    public const MAX_ITEMS = 12;
    private const URGENCY_ORDER = ['overdue' => 0, 'today' => 1, 'soon' => 2];

    public static function forUser(array $user, array $disabledModules, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable('now');
        $fid = (int)$user['family_id'];
        $uid = (int)$user['id'];
        $role = (string)$user['role'];
        $on = fn (string $module) => ModuleRegistry::moduleEnabled($module, $disabledModules, $role);
        $today = $now->format('Y-m-d');
        $items = [];

        // Tâches en retard ou à faire aujourd'hui : les miennes et celles qui n'ont pas de responsable (pas les courses).
        if ($on('tasks')) {
            $rows = Database::fetchAll(
                "SELECT t.id, t.title, t.due_date, t.priority, tl.name AS list_name
                 FROM tasks t JOIN task_lists tl ON tl.id = t.list_id
                 WHERE tl.family_id = ? AND tl.type <> 'shopping' AND t.is_completed = 0
                   AND t.due_date IS NOT NULL AND t.due_date <= ?
                   AND (t.assigned_to IS NULL OR t.assigned_to = ?)
                 ORDER BY t.due_date, t.id LIMIT 20",
                [$fid, $today, $uid]
            );
            foreach ($rows as $r) {
                $overdue = $r['due_date'] < $today;
                $items[] = [
                    'kind' => 'task', 'icon' => '✅', 'title' => $r['title'], 'task_id' => (int)$r['id'],
                    'detail' => $overdue ? 'Échéance le ' . self::dateFr($r['due_date']) . ' · ' . $r['list_name'] : $r['list_name'],
                    'url' => '/tasks', 'urgency' => $overdue ? 'overdue' : 'today', 'sort' => $r['due_date'] . ' 00:00',
                ];
            }
        }

        // Événements d'aujourd'hui encore à venir (Event::getUpcoming ne renvoie que ceux qui n'ont pas commencé).
        if ($on('calendar')) {
            foreach (Event::getUpcoming($fid, 2) as $e) {
                if (substr($e['start_datetime'], 0, 10) !== $today) continue;
                $time = !empty($e['is_all_day']) ? 'Journée' : substr($e['start_datetime'], 11, 5);
                $items[] = [
                    'kind' => 'event', 'icon' => '📅', 'title' => $e['title'], 'detail' => $time,
                    'url' => '/calendar', 'urgency' => 'today',
                    'sort' => $today . ' ' . (!empty($e['is_all_day']) ? '00:00' : substr($e['start_datetime'], 11, 5)),
                ];
            }
        }

        // Prises de médicaments à heures fixes encore à venir (ou dans les 30 dernières minutes).
        if ($on('medication')) {
            $limit = $now->modify('-30 minutes')->format('H:i');
            foreach (\App\Models\MedicalTreatment::getActiveForFamily($fid) as $t) {
                if (($t['schedule_type'] ?? '') !== 'fixed') continue;
                $times = json_decode((string)($t['fixed_times'] ?? ''), true);
                if (!is_array($times)) continue;
                sort($times);
                foreach ($times as $hhmm) {
                    if (!is_string($hhmm) || !preg_match('/^\d{2}:\d{2}$/', $hhmm) || $hhmm < $limit) continue;
                    $items[] = [
                        'kind' => 'medication', 'icon' => '💊', 'title' => trim($t['name'] . ' ' . ($t['dosage'] ?? '')),
                        'detail' => 'Prise à ' . $hhmm . ($t['subject_name'] ? ' · ' . $t['subject_name'] : ''),
                        'url' => '/medication', 'urgency' => 'today', 'sort' => $today . ' ' . $hhmm,
                    ];
                }
            }
        }

        // Anniversaires du jour.
        foreach (Birthday::getUpcoming($fid, 0) as $b) {
            if ($b['days_until'] !== 0) continue;
            $items[] = [
                'kind' => 'birthday', 'icon' => '🎂', 'title' => $b['name'] . ' fête son anniversaire',
                'detail' => $b['age'] > 0 ? $b['age'] . ' ans' : '', 'url' => '/calendar', 'urgency' => 'today', 'sort' => $today . ' 00:00',
            ];
        }

        // Dépenses récurrentes (mensuelles ou annuelles) à échéance dans les 3 jours.
        if ($on('budget')) {
            foreach (Database::fetchAll(
                "SELECT title, amount, day_of_month, frequency, renewal_month FROM budget_recurring
                 WHERE family_id = ? AND is_active = 1 AND type = 'expense' AND (end_date IS NULL OR end_date >= ?)",
                [$fid, $today]
            ) as $r) {
                $due = self::nextRecurringDate($r, $now);
                if ($due === null) continue;
                $days = (int)$now->setTime(0, 0)->diff($due)->days;
                if ($days > 3) continue;
                $items[] = [
                    'kind' => 'budget', 'icon' => '💰', 'title' => $r['title'],
                    'detail' => number_format((float)$r['amount'], 2, ',', ' ') . ' € · ' . ($days === 0 ? "aujourd'hui" : 'dans ' . $days . ' j'),
                    'url' => '/budget', 'urgency' => $days === 0 ? 'today' : 'soon', 'sort' => $due->format('Y-m-d') . ' 00:00',
                ];
            }
        }

        // Produits du stock périmés ou qui périment dans 3 jours.
        if ($on('stock')) {
            foreach (Database::fetchAll(
                'SELECT name, expiry_date FROM stock_items WHERE family_id = ? AND expiry_date IS NOT NULL AND expiry_date <= ? ORDER BY expiry_date LIMIT 10',
                [$fid, $now->modify('+3 days')->format('Y-m-d')]
            ) as $r) {
                $items[] = [
                    'kind' => 'stock', 'icon' => '🧊', 'title' => $r['name'],
                    'detail' => $r['expiry_date'] < $today ? 'Périmé depuis le ' . self::dateFr($r['expiry_date']) : ($r['expiry_date'] === $today ? "Périme aujourd'hui" : 'Périme le ' . self::dateFr($r['expiry_date'])),
                    'url' => '/stock', 'urgency' => $r['expiry_date'] < $today ? 'overdue' : ($r['expiry_date'] === $today ? 'today' : 'soon'),
                    'sort' => $r['expiry_date'] . ' 00:00',
                ];
            }
        }

        // Garanties et documents qui expirent dans les 14 jours.
        $soon = $now->modify('+14 days')->format('Y-m-d');
        if ($on('warranties')) {
            foreach (Database::fetchAll(
                'SELECT title, warranty_end_date AS d FROM warranties WHERE family_id = ? AND warranty_end_date BETWEEN ? AND ? ORDER BY warranty_end_date LIMIT 5',
                [$fid, $today, $soon]
            ) as $r) {
                $items[] = ['kind' => 'warranty', 'icon' => '🛡️', 'title' => 'Garantie : ' . $r['title'], 'detail' => 'Fin le ' . self::dateFr($r['d']),
                            'url' => '/warranties', 'urgency' => 'soon', 'sort' => $r['d'] . ' 00:00'];
            }
        }
        if ($on('documents')) {
            foreach (Database::fetchAll(
                'SELECT title, expiry_date AS d FROM documents WHERE family_id = ? AND archived_at IS NULL AND expiry_date BETWEEN ? AND ? ORDER BY expiry_date LIMIT 5',
                [$fid, $today, $soon]
            ) as $r) {
                $items[] = ['kind' => 'document', 'icon' => '🗂️', 'title' => 'Document : ' . $r['title'], 'detail' => 'Expire le ' . self::dateFr($r['d']),
                            'url' => '/documents', 'urgency' => 'soon', 'sort' => $r['d'] . ' 00:00'];
            }
        }

        // Messages privés non lus.
        if ($on('wall')) {
            $unread = (int)DirectMessage::getUnreadTotal($uid);
            if ($unread > 0) {
                $items[] = ['kind' => 'messages', 'icon' => '✉️', 'title' => $unread . ' message' . ($unread > 1 ? 's' : '') . ' privé' . ($unread > 1 ? 's' : '') . ' non lu' . ($unread > 1 ? 's' : ''),
                            'detail' => '', 'url' => '/messages', 'urgency' => 'today', 'sort' => $today . ' 23:59'];
            }
        }

        return self::rank($items);
    }

    /** En retard d'abord, puis aujourd'hui, puis bientôt ; à l'intérieur, par date/heure. @return array{items: array, total: int, overdue: int} */
    public static function rank(array $items): array
    {
        usort($items, fn ($a, $b) => (self::URGENCY_ORDER[$a['urgency']] <=> self::URGENCY_ORDER[$b['urgency']]) ?: strcmp($a['sort'], $b['sort']));
        return [
            'items'   => array_slice($items, 0, self::MAX_ITEMS),
            'total'   => count($items),
            'overdue' => count(array_filter($items, fn ($i) => $i['urgency'] === 'overdue')),
        ];
    }

    /** Prochaine échéance (aujourd'hui incluse) d'une dépense récurrente, ou null si elle est mal renseignée. */
    public static function nextRecurringDate(array $r, \DateTimeImmutable $now): ?\DateTimeImmutable
    {
        $day = (int)($r['day_of_month'] ?? 0);
        if ($day < 1 || $day > 31) return null;
        $today = $now->setTime(0, 0);
        $yearly = ($r['frequency'] ?? 'monthly') === 'yearly';
        $month = $yearly ? (int)($r['renewal_month'] ?? 0) : null;
        if ($yearly && ($month < 1 || $month > 12)) return null;
        for ($i = 0; $i < ($yearly ? 2 : 3); $i++) {
            $y = (int)$today->format('Y') + ($yearly ? $i : 0);
            $m = $yearly ? $month : ((int)$today->format('n') + $i - 1) % 12 + 1;
            if (!$yearly) $y += intdiv((int)$today->format('n') + $i - 1, 12);
            $dim = (int)(new \DateTimeImmutable(sprintf('%04d-%02d-01', $y, $m)))->format('t');
            $date = new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $y, $m, min($day, $dim)));
            if ($date >= $today) return $date;
        }
        return null;
    }

    private static function dateFr(string $ymd): string
    {
        return (new \DateTimeImmutable($ymd))->format('d/m');
    }
}
