<?php
namespace App\Controllers;

use App\Core\Session;
use App\Models\CustodyActivityLog;
use App\Models\Event;
use App\Models\CalDAVSource;
use App\Models\Family;
use App\Models\User;
use App\Models\LeaveRequest;
use App\Models\SchoolHoliday;
use App\Models\Notification;
use App\Models\FamilyFriend;
use App\Models\EventShare;
use App\Core\DateHelper;

class CalendarController extends BaseController
{
    /** Date/heure formatées pour le texte de la notification — un événement sans heure
     *  (journée entière) n'affiche que la date. */
    private function eventDateLabel(?array $event): string
    {
        if (!$event) return '';
        $isAllDay = !empty($event['is_all_day']);
        return DateHelper::format($event['start_datetime'], $isAllDay ? 'j F Y' : 'j F Y à H\hi');
    }

    public function index(array $params): void
    {
        $this->requireAuth();
        $this->requireModule('calendar');
        $user = Session::user();
        $familyId = $user['family_id'];
        $members = User::getByFamily($familyId);
        $family = Family::findById($familyId);
        $schoolZone = $family['school_zone'] ?? null;

        try {
            $caldavSources = CalDAVSource::getByFamily($familyId);
            $this->autoSyncCalDAV($caldavSources, $family, $familyId, $user['id']);
            // Reload sources after potential sync so last_sync timestamps are fresh
            $caldavSources = CalDAVSource::getByFamily($familyId);
        } catch (\Exception $e) {
            $caldavSources = [];
        }

        $custodySchedules = \App\Models\Custody::getSchedules($familyId);
        $employmentProfiles = \App\Models\EmploymentProfile::getByFamily($familyId);
        $hasProjects = !empty(\App\Models\Project::getByFamily($familyId));
        try {
            $friendFamilies = FamilyFriend::getAcceptedFor($familyId);
        } catch (\Throwable $e) {
            $friendFamilies = [];
        }
        require BASE_PATH . '/templates/calendar/index.php';
    }

    private function autoSyncCalDAV(array $sources, array $family, int $familyId, int $userId): void
    {
        $interval = (int)($family['caldav_sync_interval'] ?? 0);
        if ($interval <= 0 || empty($sources)) return;

        foreach ($sources as $source) {
            $lastSync = $source['last_sync'];
            $due = !$lastSync || (time() - strtotime($lastSync)) >= $interval * 60;
            if ($due) {
                try {
                    $this->doCalDAVSync($source, $familyId, $userId);
                } catch (\Exception $e) {
                    // Skip failing source silently — don't block calendar load
                }
            }
        }
    }

    public function apiEvents(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $start = $_GET['start'] ?? date('Y-m-01');
            $end = $_GET['end'] ?? date('Y-m-t');
            // $start/$end arrivent en date pure (YYYY-MM-DD) : sans heure, MySQL les compare à
            // minuit, ce qui exclut silencieusement tout événement du dernier jour de la plage
            // ayant une heure de début après 00h00 (ex. un rendez-vous à 14h le 31 du mois).
            $rangeStart = str_contains($start, ':') ? $start : $start . ' 00:00:00';
            $rangeEnd = str_contains($end, ':') ? $end : $end . ' 23:59:59';
            $events = Event::getByFamily($user['family_id'], $rangeStart, $rangeEnd);
            $formatted = array_map(function ($e) {
                $statuses = array_filter(explode(',', (string)($e['share_statuses'] ?? '')));
                $shareStatus = null;
                if ($statuses) {
                    $shareStatus = in_array('pending', $statuses, true) ? 'pending' : 'accepted';
                }
                return [
                'id' => $e['id'],
                'title' => $e['title'],
                'start' => $e['is_all_day'] ? substr($e['start_datetime'], 0, 10) : $e['start_datetime'],
                'end' => $e['is_all_day'] ? substr($e['end_datetime'], 0, 10) : $e['end_datetime'],
                'allDay' => (bool)$e['is_all_day'],
                'color' => $e['color'],
                'extendedProps' => [
                    'description' => $e['description'],
                    'user_name' => $e['user_name'],
                    'user_color' => $e['user_color'],
                    // Rattaché à une personne : permet le filtrage par membre côté client.
                    'user_id' => isset($e['user_id']) && $e['user_id'] !== null ? (int)$e['user_id'] : null,
                    'caldav' => (bool)$e['caldav_uid'],
                    'type' => 'event',
                    'custody_schedule_ids' => $e['custody_schedule_ids'] ?? null,
                    'employment_profile_id' => $e['employment_profile_id'] ?? null,
                    'employment_leave_type' => $e['employment_leave_type'] ?? null,
                    'professional_name' => $e['professional_name'] ?? null,
                    'location' => $e['location'] ?? null,
                    'location_lat' => $e['location_lat'] ?? null,
                    'location_lng' => $e['location_lng'] ?? null,
                    'shared_from_family_name' => $e['shared_from_family_name'] ?? null,
                    'share_status' => $shareStatus,
                ],
                ];
            }, $events);

            // Les sources optionnelles (garde alternée, congés, vacances scolaires, anniversaires,
            // projets) sont indépendantes : si l'une échoue (table ou migration absente, donnée
            // corrompue…), elle ne doit pas faire échouer tout le calendrier. Chacune est donc
            // isolée et son échec est journalisé sans être remonté au client.
            $safe = function (string $label, callable $fn) {
                try {
                    $fn();
                } catch (\Throwable $e) {
                    error_log('apiEvents(' . $label . '): ' . $e->getMessage());
                }
            };

            // Optionally include custody events
            if (!empty($_GET['custody'])) {
                $safe('custody', function () use (&$formatted, $user, $start, $end) {
                $custodyEvents = \App\Models\Custody::getAllEventsForFamily($user['family_id'], $start, $end);
                foreach ($custodyEvents as $e) {
                    $range = \App\Models\Custody::toDisplayRange($e);
                    $formatted[] = [
                        'id'    => 'custody_' . $e['id'],
                        'title' => $e['child_name'] . ' chez ' . $e['parent_name'],
                        'start' => $range['start'],
                        'end'   => $range['end'],
                        'allDay' => false,
                        'color' => $e['parent_color'] ?: '#aaa',
                        'extendedProps' => [
                            'type'        => 'custody',
                            'child_name'  => $e['child_name'],
                            'parent_name' => $e['parent_name'],
                            'is_recurring' => !empty($e['is_recurring']),
                        ],
                    ];
                }
                });
            }

            // Congés (source unique : leave_requests, aussi affichés sur /leave — voir
            // LeaveRequestController. Anciennement sa propre table "vacations", désormais
            // fusionnée pour que poser un congé ici ou depuis /leave produise le même résultat
            // partout, au lieu de deux listes qui ne se voyaient jamais entre elles).
            if (!empty($_GET['vacations'])) {
                $safe('vacations', function () use (&$formatted, $user, $start, $end) {
                $leaves = LeaveRequest::getForRange($user['family_id'], $start, $end);
                foreach ($leaves as $v) {
                    $t = LeaveRequest::TYPES[$v['leave_type']] ?? LeaveRequest::TYPES['autre'];
                    $title = trim($v['title'] ?? '') ?: $t['label'];
                    $formatted[] = [
                        'id'    => 'leave_' . $v['id'],
                        'title' => $t['icon'] . ' ' . $title . ' — ' . $v['user_name'],
                        'start' => $v['start_date'],
                        'end'   => date('Y-m-d', strtotime($v['end_date'] . ' +1 day')),
                        'allDay'=> true,
                        'color' => $v['user_color'],
                        'extendedProps' => [
                            'type'     => 'leave',
                            'leave_id' => (int)$v['id'],
                            'user_id'  => (int)$v['user_id'],
                        ],
                    ];
                }
                });
            }

            // School holidays (if family has a configured zone)
            if (!empty($_GET['school'])) {
                $safe('school', function () use (&$formatted, $user, $start, $end) {
                $family     = Family::findById($user['family_id']);
                $schoolZone = $family['school_zone'] ?? null;
                if ($schoolZone) {
                    $holidays = SchoolHoliday::getByZone($schoolZone, $start, $end);
                    foreach ($holidays as $h) {
                        $formatted[] = [
                            'id'    => 'school_' . md5($h['zone'] . $h['start_date']),
                            'title' => '🎓 ' . $h['description'],
                            'start' => $h['start_date'],
                            'end'   => date('Y-m-d', strtotime($h['end_date'] . ' +1 day')),
                            'allDay'=> true,
                            'color' => '#7C3AED',
                            'extendedProps' => ['type' => 'school_holiday'],
                        ];
                    }
                }
                });
            }

            // Birthdays from contacts directory
            $safe('birthdays', function () use (&$formatted, $user, $start, $end) {
            $contactsWithBirthday = \App\Core\Database::fetchAll(
                'SELECT id, first_name, last_name, birthday, color FROM contacts
                  WHERE family_id=? AND birthday IS NOT NULL AND birthday != \'\' AND is_system=0',
                [$user['family_id']]
            );
            if (!empty($contactsWithBirthday)) {
                $startYear = (int)substr($start, 0, 4);
                $endYear   = (int)substr($end,   0, 4);
                foreach ($contactsWithBirthday as $c) {
                    [$bYear, $bMonth, $bDay] = explode('-', $c['birthday']);
                    for ($yr = $startYear; $yr <= $endYear; $yr++) {
                        if ($bMonth === '02' && $bDay === '29' && !checkdate(2, 29, $yr)) continue;
                        $bDate = sprintf('%04d-%s-%s', $yr, $bMonth, $bDay);
                        if ($bDate < $start || $bDate > $end) continue;
                        $age  = $yr - (int)$bYear;
                        $name = trim($c['first_name'] . ' ' . $c['last_name']);
                        $formatted[] = [
                            'id'    => 'birthday_' . $c['id'] . '_' . $yr,
                            'title' => '🎂 ' . $name . ($age > 0 ? ' (' . $age . ' ans)' : ''),
                            'start' => $bDate,
                            'end'   => $bDate,
                            'allDay'=> true,
                            'color' => $c['color'] ?: '#E91E63',
                            'extendedProps' => [
                                'type' => 'birthday',
                                'name' => $name,
                                'age'  => $age,
                            ],
                        ];
                    }
                }
            }
            });

            // Optionally include project deadlines
            if (!empty($_GET['projects'])) {
                $safe('projects', function () use (&$formatted, $user, $start, $end) {
                $deadlines = \App\Models\Project::getDeadlines($user['family_id'], $start, $end);
                foreach ($deadlines as $p) {
                    $formatted[] = [
                        'id'     => 'project_' . $p['id'],
                        'title'  => $p['name'],
                        'start'  => $p['date'],
                        'end'    => $p['date'],
                        'allDay' => true,
                        'color'  => $p['color'],
                        'extendedProps' => [
                            'type'       => 'project',
                            'project_id' => (int)$p['id'],
                        ],
                    ];
                }
                });
            }

            return $formatted;
        });
    }

    public function create(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $data = $this->jsonInput();
            \App\Core\Validate::fields($data, [
                'title' => ['Le titre', 'required'],
                'start_datetime' => ['La date de début', 'required', 'datetime'],
                'end_datetime' => ['La date de fin', 'required', 'datetime'],
            ]);
            $data['family_id'] = $user['family_id'];
            $data['user_id'] = $user['id'];
            $data['color'] = $this->safeColor($data['color'] ?? null);
            $data['custody_schedule_ids'] = $this->validateFamilyScheduleIds($data['custody_schedule_ids'] ?? [], $user['family_id']);
            $data['employment_profile_id'] = $this->validateFamilyEmploymentProfileId($data['employment_profile_id'] ?? null, (int)$user['family_id']);
            if (!$data['employment_profile_id']) $data['employment_leave_type'] = null;
            $id = Event::create($data);
            $event = Event::getById($id);
            \App\Core\Webhooks::emitCalendarEvent('event.created', $event);
            foreach ($data['custody_schedule_ids'] as $scheduleId) {
                CustodyActivityLog::record($scheduleId, $user['id'], 'event_created', $data['title'] ?? null);
            }
            Notification::notifyFamily($user['family_id'], $user['id'], 'calendar', 'Nouvel événement',
                $user['name'] . ' a ajouté : ' . $data['title'] . ' — ' . $this->eventDateLabel($event),
                BASE_URL . '/calendar', null, 'event', $id);

            // Le partage inter-familles ne doit jamais faire échouer la création d'un événement
            // "normal" — tolère l'absence des tables si la migration n'est pas encore appliquée.
            try {
                $shareFamilyIds = array_values(array_intersect(
                    array_map('intval', (array)($data['share_family_ids'] ?? [])),
                    array_column(FamilyFriend::getAcceptedFor((int)$user['family_id']), 'family_id')
                ));
                if ($shareFamilyIds) {
                    EventShare::invite($id, (int)$user['family_id'], $shareFamilyIds, (int)$user['id']);
                }
            } catch (\Throwable $e) {
                error_log('EventShare invite error: ' . $e->getMessage());
            }

            return ['success' => true, 'id' => $id, 'event' => $event];
        });
    }

    public function update(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $id = (int)$params['id'];
            $event = Event::getById($id);
            if (!$event || $event['family_id'] !== $user['family_id']) {
                return ['success' => false, 'error' => 'Non autorisé'];
            }
            $data = $this->jsonInput();
            \App\Core\Validate::fields($data, [
                'title' => ['Le titre', 'required'],
                'start_datetime' => ['La date de début', 'required', 'datetime'],
                'end_datetime' => ['La date de fin', 'required', 'datetime'],
            ]);
            $data['color'] = $this->safeColor($data['color'] ?? null);
            $data['custody_schedule_ids'] = $this->validateFamilyScheduleIds($data['custody_schedule_ids'] ?? [], $user['family_id']);
            $data['employment_profile_id'] = $this->validateFamilyEmploymentProfileId($data['employment_profile_id'] ?? null, (int)$user['family_id']);
            if (!$data['employment_profile_id']) $data['employment_leave_type'] = null;
            Event::update($id, $data);
            \App\Core\Webhooks::emitCalendarEvent('event.updated', Event::getById($id));
            foreach ($data['custody_schedule_ids'] as $scheduleId) {
                CustodyActivityLog::record($scheduleId, $user['id'], 'event_updated', $data['title'] ?? $event['title']);
            }
            Notification::notifyFamily($user['family_id'], $user['id'], 'calendar', 'Événement modifié',
                $user['name'] . ' a modifié : ' . ($data['title'] ?? $event['title']) . ' — ' . $this->eventDateLabel(Event::getById($id)),
                BASE_URL . '/calendar', null, 'event', $id);

            // Jamais répercuté automatiquement chez les familles participantes : ça crée une
            // alerte à résoudre individuellement, voir EventShare::propagateUpdate(). Ne doit
            // jamais faire échouer la modification elle-même (ex. migration pas encore appliquée).
            try {
                EventShare::propagateUpdate($id, $data);
            } catch (\Throwable $e) {
                error_log('EventShare propagateUpdate error: ' . $e->getMessage());
            }

            return ['success' => true];
        });
    }

    public function delete(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $id = (int)$params['id'];
            $event = Event::getById($id);
            if (!$event || $event['family_id'] !== $user['family_id']) {
                return ['success' => false, 'error' => 'Non autorisé'];
            }
            // Avant suppression : les familles participantes reçoivent une alerte à résoudre
            // (accepter ou refuser la suppression), jamais une répercussion automatique — ne
            // doit jamais empêcher la suppression elle-même (ex. migration pas encore appliquée).
            try {
                EventShare::propagateDelete($id);
            } catch (\Throwable $e) {
                error_log('EventShare propagateDelete error: ' . $e->getMessage());
            }
            Event::delete($id);
            \App\Core\Webhooks::emitCalendarEvent('event.deleted', $event);
            Notification::notifyFamily($user['family_id'], $user['id'], 'calendar', 'Événement supprimé',
                $user['name'] . ' a supprimé : ' . $event['title'] . ' — ' . $this->eventDateLabel($event), BASE_URL . '/calendar');
            // Pas d'entity_type/entity_id ici : l'événement vient d'être supprimé, un clic sur
            // cette notification doit afficher son propre texte (déjà complet), pas tenter une
            // prévisualisation d'un enregistrement qui n'existe plus.
            return ['success' => true];
        });
    }

    // ── Partage inter-familles ──────────────────────────────────────

    /** Familles amies acceptées, pour la case à cocher à la création d'un événement. */
    public function apiFriendFamilies(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            return ['families' => FamilyFriend::getAcceptedFor((int)$user['family_id'])];
        });
    }

    public function apiShareInvitations(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            return [
                'invitations' => EventShare::getPendingInvitations((int)$user['family_id']),
                'changes'     => EventShare::getPendingChanges((int)$user['family_id']),
            ];
        });
    }

    public function acceptShareInvitation(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $ok = EventShare::accept((int)$params['id'], (int)$user['family_id'], (int)$user['id']);
            return ['success' => $ok];
        });
    }

    public function declineShareInvitation(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $ok = EventShare::decline((int)$params['id'], (int)$user['family_id']);
            return ['success' => $ok];
        });
    }

    public function resolveShareChange(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $data = $this->jsonInput();
            $decision = ($data['decision'] ?? '') === 'accept' ? 'accept' : 'decline';
            $reason = trim($data['reason'] ?? '');
            $ok = EventShare::resolveChange((int)$params['id'], (int)$user['family_id'], $decision, $reason ?: null);
            return ['success' => $ok];
        });
    }

    // Poser/supprimer un congé depuis le calendrier passe désormais par
    // LeaveRequestController::create()/delete() (/api/leave), même logique que la page /leave
    // dédiée — plus de doublon createVacation()/deleteVacation() ici.

    public function addCalDAV(array $params): void
    {
        // La synchronisation déclenche une requête HTTP serveur vers une URL fournie par le
        // client (SSRF potentiel vers le réseau interne) — réservé aux admins de la famille.
        $this->requireAdmin();
        $this->json(function () {
            $user = Session::user();
            $data = $this->jsonInput();
            \App\Core\Validate::fields($data, [
                'name' => ['Le nom', 'required'],
                'url' => ['L\'adresse du calendrier', 'required', 'url:http,https,webcal,webcals'],
            ]);
            $id = CalDAVSource::create($user['family_id'], $user['id'], $data);
            // Initial sync
            $source = CalDAVSource::getById($id);
            $this->doCalDAVSync($source, $user['family_id'], $user['id']);
            return ['success' => true, 'id' => $id];
        });
    }

    public function syncCalDAV(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $id = (int)$params['id'];
            $source = CalDAVSource::getById($id);
            if (!$source || $source['family_id'] !== $user['family_id']) {
                return ['success' => false, 'error' => 'Non autorisé'];
            }
            $count = $this->doCalDAVSync($source, $user['family_id'], $user['id']);
            return ['success' => true, 'count' => $count];
        });
    }

    private function doCalDAVSync(array $source, int $familyId, int $userId): int
    {
        $events = CalDAVSource::fetchEvents($source);
        if (empty($events)) {
            // Don't wipe existing events if fetch returned nothing (network error / empty feed)
            CalDAVSource::updateSyncTime($source['id']);
            return 0;
        }
        Event::deleteBySource($source['id']);
        $count = 0;
        foreach ($events as $e) {
            if ($e['start_datetime'] && $e['end_datetime']) {
                Event::createFromCalDAV($familyId, $userId, $source['id'], array_merge($e, ['color' => $source['color']]));
                $count++;
            }
        }
        CalDAVSource::updateSyncTime($source['id']);
        return $count;
    }

    public function deleteCalDAV(array $params): void
    {
        $this->requireAuth();
        $this->json(function () use ($params) {
            $user = Session::user();
            $id = (int)$params['id'];
            $source = CalDAVSource::getById($id);
            if (!$source || $source['family_id'] !== $user['family_id']) {
                return ['success' => false, 'error' => 'Non autorisé'];
            }
            Event::deleteBySource($id);
            CalDAVSource::delete($id);
            return ['success' => true];
        });
    }

    /**
     * POST /api/calendar/import-ics (multipart : file, dry_run=1 pour l'aperçu, color) — import unique d'un fichier .ics (voir App\Core\IcsImport).
     * L'aperçu n'écrit rien ; l'import réel n'a lieu qu'après confirmation de l'utilisateur (second envoi, dry_run=0).
     */
    public function importIcs(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            $f = $_FILES['file'] ?? null;
            if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                return ['success' => false, 'error' => 'Choisissez un fichier .ics.'];
            }
            if ((int)$f['size'] > \App\Core\IcsImport::MAX_BYTES) return ['success' => false, 'error' => 'Fichier trop volumineux (2 Mo au plus).'];
            $parsed = \App\Core\IcsImport::parse((string)file_get_contents($f['tmp_name']), defined('APP_TIMEZONE') ? APP_TIMEZONE : null);
            if ($parsed['error'] !== null) return ['success' => false, 'error' => $parsed['error']];
            $fid = (int)$user['family_id'];
            $dup = \App\Core\IcsImport::countDuplicates($fid, $parsed['events']);
            $summary = ['events' => count($parsed['events']), 'duplicates' => $dup, 'to_create' => count($parsed['events']) - $dup, 'stats' => $parsed['stats']];
            if (!empty($_POST['dry_run'])) return ['success' => true, 'dry_run' => true] + $summary;
            $color = $this->safeColor($_POST['color'] ?? null);
            $r = \App\Core\IcsImport::import($fid, (int)$user['id'], $parsed['events'], $color);
            return ['success' => true, 'dry_run' => false, 'created' => $r['created'], 'duplicates' => $r['duplicates']] + $summary;
        });
    }
}
