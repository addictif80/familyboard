<?php
namespace App\Controllers;

use App\Core\Session;
use App\Models\Custody;
use App\Models\CustodyActivityLog;
use App\Models\CustodyChecklist;
use App\Models\Family;
use App\Models\FamilyChild;
use App\Models\User;
use App\Models\Notification;
use App\Models\EmailContent;
use App\Core\EmailLayout;

class CustodyController extends BaseController
{
    public function index(array $params): void
    {
        $this->requireAuth();
        $this->requireModule('custody');
        $user = Session::user();
        $schedules = Custody::getSchedules($user['family_id']);
        $familyChildren = FamilyChild::getByFamily($user['family_id']);
        // Pour le raccourci "Partager une dépense" (voir Additions) — regroupé par schedule_id
        // plutôt que par utilisateur, l'inverse de Custody::getCoparentUsersForFamily().
        $coparentsBySchedule = [];
        foreach (Custody::getCoparentUsersForFamily($user['family_id']) as $cp) {
            foreach ($cp['schedule_ids'] as $sid) $coparentsBySchedule[$sid][] = $cp;
        }
        $family = Family::findById((int)$user['family_id']);
        $additionsEnabled = $family && !in_array('additions', Family::getDisabledModules($family), true);
        $members = User::getByFamily($user['family_id']);
        $checklistItems = CustodyChecklist::getItemsForFamily($user['family_id']);

        // Plannings dont le transfert (début d'un bloc de garde) tombe aujourd'hui — c'est là,
        // et seulement là, que la checklist a un sens ; elle reste hors de vue le reste du temps
        // pour ne pas être un rappel permanent et fini par être ignorée.
        $today = date('Y-m-d');
        $todayEvents = Custody::getAllEventsForFamily($user['family_id'], $today, $today);
        $handoffScheduleIds = array_values(array_unique(array_map(
            fn($e) => (int)$e['schedule_id'],
            array_filter($todayEvents, fn($e) => $e['start_date'] === $today)
        )));
        $handoffChecklists = [];
        foreach ($handoffScheduleIds as $sid) {
            $handoffChecklists[$sid] = CustodyChecklist::getForSchedule($sid, $user['family_id'], $today);
        }

        require BASE_PATH . '/templates/custody/index.php';
    }

    // ── Checklist "à ne pas oublier" ─────────────────────────────────

    public function addChecklistItem(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $label = trim($this->jsonInput()['label'] ?? '');
            $scheduleId = (int)($this->jsonInput()['schedule_id'] ?? 0) ?: null;
            if ($label === '') return ['success' => false, 'error' => 'Libellé requis.'];
            if ($scheduleId) {
                $schedule = Custody::getScheduleById($scheduleId);
                if (!$schedule || $schedule['family_id'] !== $user['family_id']) {
                    return ['success' => false, 'error' => 'Planning invalide.'];
                }
            }
            $id = CustodyChecklist::create($user['family_id'], $scheduleId, $label, (int)$user['id']);
            return ['success' => true, 'id' => $id];
        });
    }

    public function deleteChecklistItem(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            CustodyChecklist::delete((int)$params['id'], $user['family_id']);
            return ['success' => true];
        });
    }

    public function toggleChecklistItem(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $data = $this->jsonInput();
            $date = $data['date'] ?? date('Y-m-d');
            $itemId = (int)$params['id'];
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) return ['success' => false];
            if (!CustodyChecklist::itemBelongsToFamily($itemId, $user['family_id'])) return ['success' => false];
            CustodyChecklist::setChecked($itemId, $date, !empty($data['checked']), (int)$user['id']);
            return ['success' => true];
        });
    }

    public function apiEvents(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $start = $_GET['start'] ?? date('Y-m-01');
            $end = $_GET['end'] ?? date('Y-m-t');
            $events = Custody::getAllEventsForFamily($user['family_id'], $start, $end);
            return array_map(function ($e) {
                $range = Custody::toDisplayRange($e);
                return [
                    'id'              => 'custody_' . $e['id'],
                    'title'           => $e['child_name'] . ' chez ' . $e['parent_name'],
                    'start'           => $range['start'],
                    'end'             => $range['end'],
                    'allDay'          => false,
                    'color'           => $e['parent_color'],
                    'backgroundColor' => $e['schedule_color'],
                    'borderColor'     => $e['parent_color'],
                    'extendedProps'   => [
                        'child_name'     => $e['child_name'],
                        'parent_name'    => $e['parent_name'],
                        'arrival_time'   => $e['arrival_time'],
                        'departure_time' => $e['departure_time'],
                        'notes'          => $e['notes'],
                        'is_recurring'   => !empty($e['is_recurring']),
                        'type'           => 'custody',
                    ],
                ];
            }, $events);
        });
    }

    /** Valeurs de custody_schedules.recurrence_type (voir database/add_custody_weekends.sql et add_custody_weekday_extra.sql). */
    private const RECURRENCE_TYPES = [
        'none', 'every_other_day', 'every_other_week', 'every_2weeks', 'every_month',
        'weekends_every_2', 'weekends_monthly', 'weekends_every_2_plus_weekday',
    ];

    /** Type de récurrence demandé, ou null s'il n'est pas dans la liste blanche (évite une erreur SQL « Data truncated »). */
    private function validRecurrenceType($value): ?string
    {
        $value = $value ?? 'none';
        return is_string($value) && in_array($value, self::RECURRENCE_TYPES, true) ? $value : null;
    }

    public function createSchedule(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $data = $this->jsonInput();
            $familyId = (int)$user['family_id'];
            $recType = $this->validRecurrenceType($data['recurrence_type'] ?? null);
            if ($recType === null) { http_response_code(422); return ['success' => false, 'error' => 'Type de récurrence invalide.']; }

            // L'enfant est identifié via le registre familial central (voir App\Models\
            // FamilyChild) : soit une fiche déjà existante, soit un nouveau nom (enregistré
            // dans le registre en même temps) — le planning garde ensuite son propre nom/
            // couleur, modifiables indépendamment par la suite.
            $newChildName = trim($data['new_child_name'] ?? '');
            $familyChildId = (int)($data['family_child_id'] ?? 0) ?: null;
            if ($newChildName !== '') {
                $familyChildId = FamilyChild::findOrCreateByName($familyId, (int)$user['id'], $newChildName, $data['color'] ?? '#E67E22');
            } elseif ($familyChildId) {
                $fc = FamilyChild::getById($familyChildId);
                if (!$fc || (int)$fc['family_id'] !== $familyId) $familyChildId = null;
            }
            if (!$familyChildId) return ['success' => false, 'error' => 'Choisissez un enfant ou saisissez le nom d\'un nouvel enfant.'];
            $childName = FamilyChild::getById($familyChildId)['name'];

            $recurrence = [
                'type'             => $recType,
                'start'            => $data['recurrence_start'] ?? null,
                'handover_weekday' => $data['handover_weekday'] ?? null,
                'extra_weekday'    => $data['extra_weekday'] ?? null,
                'handover_time'    => $data['handover_time'] ?? null,
                'parent1_id'       => $this->resolveScheduleParentId($data['recurrence_parent1_id'] ?? null, $user['family_id']),
                'parent2_id'       => $this->resolveScheduleParentId($data['recurrence_parent2_id'] ?? null, $user['family_id']),
                'parent1_label'    => $data['recurrence_parent1_label'] ?? null,
                'parent1_color'    => $data['recurrence_parent1_color'] ?? '#4A90D9',
                'parent2_label'    => $data['recurrence_parent2_label'] ?? null,
                'parent2_color'    => $data['recurrence_parent2_color'] ?? '#E74C3C',
            ];
            $id = Custody::createSchedule($familyId, $childName, $data['color'] ?? '#E67E22', $data['notes'] ?? '', $recurrence, $familyChildId);
            return ['success' => true, 'id' => $id];
        });
    }

    public function updateSchedule(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $id = (int)$params['id'];
            $schedule = Custody::getScheduleById($id);
            if (!$schedule || $schedule['family_id'] !== $user['family_id']) return ['success' => false];
            $data = $this->jsonInput();
            $recType = $this->validRecurrenceType($data['recurrence_type'] ?? null);
            if ($recType === null) { http_response_code(422); return ['success' => false, 'error' => 'Type de récurrence invalide.']; }
            $recurrence = [
                'type'             => $recType,
                'start'            => $data['recurrence_start'] ?? null,
                'handover_weekday' => $data['handover_weekday'] ?? null,
                'extra_weekday'    => $data['extra_weekday'] ?? null,
                'handover_time'    => $data['handover_time'] ?? null,
                'parent1_id'       => $this->resolveScheduleParentId($data['recurrence_parent1_id'] ?? null, $user['family_id'], $id),
                'parent2_id'       => $this->resolveScheduleParentId($data['recurrence_parent2_id'] ?? null, $user['family_id'], $id),
                'parent1_label'    => $data['recurrence_parent1_label'] ?? null,
                'parent1_color'    => $data['recurrence_parent1_color'] ?? '#4A90D9',
                'parent2_label'    => $data['recurrence_parent2_label'] ?? null,
                'parent2_color'    => $data['recurrence_parent2_color'] ?? '#E74C3C',
            ];
            Custody::updateSchedule($id, $data['child_name'], $data['color'] ?? '#E67E22', $data['notes'] ?? '', $recurrence);
            CustodyActivityLog::record($id, $user['id'], 'schedule_updated');
            return ['success' => true];
        });
    }

    public function deleteSchedule(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $id = (int)$params['id'];
            $schedule = Custody::getScheduleById($id);
            if (!$schedule || $schedule['family_id'] !== $user['family_id']) return ['success' => false];
            CustodyActivityLog::record($id, $user['id'], 'schedule_deleted');
            Custody::deleteSchedule($id);
            return ['success' => true];
        });
    }

    public function createEvent(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $data = $this->jsonInput();
            $schedule = Custody::getScheduleById((int)$data['schedule_id']);
            if (!$schedule || $schedule['family_id'] !== $user['family_id']) return ['success' => false];
            $parentUserId = $this->resolveCustodyParent($data['parent_user_id'] ?? null, $user, (int)$data['schedule_id']);
            $id = Custody::createEvent($data['schedule_id'], $parentUserId, $data);
            CustodyActivityLog::record((int)$data['schedule_id'], $user['id'], 'custody_event_created', $data['notes'] ?? null);
            Notification::notifyFamily($user['family_id'], $user['id'], 'custody', 'Garde mise à jour', 'Le planning de garde de ' . $schedule['child_name'] . ' a été mis à jour.', BASE_URL . '/custody', (int)$data['schedule_id'], 'custody_event', $id);
            return ['success' => true, 'id' => $id];
        });
    }

    public function updateEvent(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $id = (int)$params['id'];
            $event = Custody::getEvent($id);
            if (!$event || $event['family_id'] !== $user['family_id']) return ['success' => false];
            $data = $this->jsonInput();
            if (isset($data['parent_user_id'])) {
                $data['parent_user_id'] = $this->resolveCustodyParent($data['parent_user_id'], $user, (int)$event['schedule_id']);
            }
            Custody::updateEvent($id, $data);
            CustodyActivityLog::record((int)$event['schedule_id'], $user['id'], 'custody_event_updated');
            return ['success' => true];
        });
    }

    /**
     * Valide le parent assigné à un évènement de garde : soit un membre de la famille, soit un
     * co-parent explicitement autorisé sur ce planning via custody_access (cas normal d'un
     * parent séparé rattaché à un autre compte famille) — jamais un ID arbitraire fourni par le
     * client sans lien avec ce planning.
     */
    /**
     * Valide le parent1_id/parent2_id d'un planning (garde partagée) : soit un membre de la
     * famille, soit (à l'édition d'un planning existant) un co-parent déjà autorisé via
     * custody_access — jamais un ID arbitraire, qui exposerait le nom/couleur d'un utilisateur
     * d'une autre famille dans ce planning. Retourne null si non fourni ou invalide (au lieu de
     * imposer une valeur par défaut : ce champ est optionnel).
     */
    private function resolveScheduleParentId(mixed $parentId, int $familyId, ?int $scheduleId = null): ?int
    {
        if ($parentId === null || $parentId === '') return null;
        $id = (int)$parentId;
        if (User::belongsToFamily($id, $familyId)) return $id;
        if ($scheduleId !== null && Custody::userHasAccessToSchedule($id, $scheduleId)) return $id;
        return null;
    }

    private function resolveCustodyParent(mixed $parentUserId, array $user, int $scheduleId): int
    {
        $id = (int)($parentUserId ?? $user['id']);
        if ($id === $user['id']) return $id;
        if (User::belongsToFamily($id, $user['family_id'])) return $id;
        if (Custody::userHasAccessToSchedule($id, $scheduleId)) return $id;
        return $user['id'];
    }

    public function deleteEvent(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $id = (int)$params['id'];
            $event = Custody::getEvent($id);
            if (!$event || $event['family_id'] !== $user['family_id']) return ['success' => false];
            CustodyActivityLog::record((int)$event['schedule_id'], $user['id'], 'custody_event_deleted');
            Custody::deleteEvent($id);
            return ['success' => true];
        });
    }

    public function applyProposal(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user  = Session::user();
            $data  = $this->jsonInput();
            $scheduleId = (int)($data['schedule_id'] ?? 0);
            $days  = $data['days'] ?? [];

            $schedule = Custody::getScheduleById($scheduleId);
            if (!$schedule || $schedule['family_id'] !== $user['family_id']) {
                return ['success' => false, 'error' => 'Planning introuvable'];
            }

            if (empty($days)) return ['success' => true, 'created' => 0];

            $created = Custody::applyProposalDays($scheduleId, $days);
            CustodyActivityLog::record($scheduleId, $user['id'], 'proposal_applied', $created . ' bloc(s)');

            Notification::notifyFamily(
                $user['family_id'], $user['id'], 'custody',
                'Proposition de garde appliquée',
                'Le planning de garde de ' . $schedule['child_name'] . ' a été mis à jour.',
                BASE_URL . '/custody', $scheduleId, 'custody_schedule', $scheduleId
            );

            return ['success' => true, 'created' => $created];
        });
    }

    public function listVacationPeriods(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $scheduleId = (int)$params['id'];
            $schedule = Custody::getScheduleById($scheduleId);
            if (!$schedule || $schedule['family_id'] !== $user['family_id']) return [];
            return Custody::getVacationPeriods($scheduleId);
        });
    }

    public function createVacationPeriod(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $scheduleId = (int)$params['id'];
            $schedule = Custody::getScheduleById($scheduleId);
            if (!$schedule || $schedule['family_id'] !== $user['family_id']) return ['success' => false];
            $data = $this->jsonInput();
            $id = Custody::createVacationPeriod($scheduleId, $data);
            CustodyActivityLog::record($scheduleId, $user['id'], 'vacation_created', $data['label'] ?? null);
            return ['success' => true, 'id' => $id];
        });
    }

    public function updateVacationPeriod(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $id = (int)$params['id'];
            $vacation = Custody::getVacationPeriodById($id);
            if (!$vacation || $vacation['family_id'] !== $user['family_id']) return ['success' => false];
            Custody::updateVacationPeriod($id, $this->jsonInput());
            CustodyActivityLog::record((int)$vacation['schedule_id'], $user['id'], 'vacation_updated', $vacation['label'] ?? null);
            return ['success' => true];
        });
    }

    public function deleteVacationPeriod(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $id = (int)$params['id'];
            $vacation = Custody::getVacationPeriodById($id);
            if (!$vacation || $vacation['family_id'] !== $user['family_id']) return ['success' => false];
            CustodyActivityLog::record((int)$vacation['schedule_id'], $user['id'], 'vacation_deleted', $vacation['label'] ?? null);
            Custody::deleteVacationPeriod($id);
            return ['success' => true];
        });
    }

    public function activityLog(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $id = (int)$params['id'];
            $schedule = Custody::getScheduleById($id);
            if (!$schedule || $schedule['family_id'] !== $user['family_id']) return ['active' => false, 'entries' => []];

            return [
                'active'  => CustodyActivityLog::isActiveForSchedule($id),
                'entries' => array_map(fn($e) => [
                    'id'         => $e['id'],
                    'action'     => $e['action'],
                    'label'      => CustodyActivityLog::labelFor($e['action']),
                    'details'    => $e['details'],
                    'ip'         => $e['ip'],
                    'user_name'  => $e['user_name'] ?? 'Compte supprimé',
                    'user_color' => $e['user_color'] ?? '#95A5A6',
                    'created_at' => $e['created_at'],
                ], CustodyActivityLog::getForSchedule($id)),
            ];
        });
    }

    /** Invite un co-parent à accès restreint (garde + journal + docs/évènements tagués) pour un ou plusieurs enfants. */
    public function inviteCoparent(array $params): void
    {
        $this->requireAdmin();
        $this->json(function () use ($params) {
            $user = Session::user();
            $anchorSchedule = Custody::getScheduleById((int)$params['id']);
            if (!$anchorSchedule || $anchorSchedule['family_id'] !== $user['family_id']) {
                return ['success' => false, 'error' => 'Planning introuvable'];
            }

            $data  = $this->jsonInput();
            $email = trim($data['email'] ?? '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return ['success' => false, 'error' => 'Adresse email invalide.'];
            }

            $scheduleIds = array_map('intval', $data['schedule_ids'] ?? [(int)$params['id']]);
            $scheduleIds = array_values(array_unique(array_filter($scheduleIds)));
            $childNames = [];
            foreach ($scheduleIds as $sid) {
                $s = Custody::getScheduleById($sid);
                if (!$s || $s['family_id'] !== $user['family_id']) {
                    return ['success' => false, 'error' => 'Planning introuvable'];
                }
                $childNames[] = $s['child_name'];
            }
            if (empty($scheduleIds)) {
                return ['success' => false, 'error' => 'Sélectionnez au moins un enfant.'];
            }

            $token = \App\Models\Invitation::create($user['family_id'], $user['id'], $email, 'coparent', $scheduleIds);

            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $inviteUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . BASE_URL . '/invite/' . $token;
            $family = \App\Models\Family::findById($user['family_id']);
            $childList = implode(', ', $childNames);

            $rendered = EmailContent::render('custody_invitation', [
                'sender_name' => $user['name'],
                'family_name' => $family['name'] ?? '',
                'child_list'  => $childList,
            ]);
            $html = EmailLayout::render($rendered['subject'], $rendered['message_html'], [
                'label' => "Accepter l'invitation",
                'url'   => $inviteUrl,
            ]);

            $ok = \App\Core\Mail::send($user['family_id'], $email, $email, $rendered['subject'], $html, 'invitation', $user['id']);
            if ($ok) return ['success' => true];
            return ['success' => false, 'error' => "Erreur d'envoi. Vérifiez la configuration SMTP."];
        });
    }

    /** Liste les co-parents ayant accès à ce planning — pour pouvoir révoquer un accès devenu
     *  inutile (ex. compte de test) sans toucher aux autres plannings de ce même compte. */
    public function accessList(array $params): void
    {
        $this->requireAdmin();
        $this->json(function () use ($params) {
            $user = Session::user();
            $schedule = Custody::getScheduleById((int)$params['id']);
            if (!$schedule || $schedule['family_id'] !== $user['family_id']) {
                return ['success' => false, 'error' => 'Planning introuvable'];
            }
            return ['success' => true, 'access' => Custody::getAccessForSchedule((int)$params['id'])];
        });
    }

    public function revokeAccess(array $params): void
    {
        $this->requireAdmin();
        $this->json(function () use ($params) {
            $user = Session::user();
            $schedule = Custody::getScheduleById((int)$params['id']);
            if (!$schedule || $schedule['family_id'] !== $user['family_id']) {
                return ['success' => false, 'error' => 'Planning introuvable'];
            }
            $targetUserId = (int)($this->jsonInput()['user_id'] ?? 0);
            if (!$targetUserId) return ['success' => false, 'error' => 'Utilisateur invalide'];

            Custody::revokeAccess($targetUserId, (int)$params['id']);
            CustodyActivityLog::record((int)$params['id'], $user['id'], 'access_revoked', null);
            return ['success' => true];
        });
    }
}
