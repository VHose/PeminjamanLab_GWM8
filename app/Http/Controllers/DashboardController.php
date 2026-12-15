<?php

namespace App\Http\Controllers;

use App\Enums\BookingDetailStatus;
use App\Enums\BookingStatus;
use App\Enums\ScheduleType;
use App\Enums\WeekType;
use App\Models\BookingDetail;
use App\Models\Period;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\ScheduleSession;
use App\Models\StudyProgram;
use App\Models\TemporaryUser;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $allPeriods = Period::with('holidays')->orderByDesc('start_date')->get();
        $defaultPeriod = $allPeriods->firstWhere('is_active', true);
        if (! $defaultPeriod) {
            $defaultPeriod = $allPeriods->first();
        }
        $selectedPeriodId = $request->query('period_id');

        if ($selectedPeriodId) {
            $period = $allPeriods->firstWhere('id', $selectedPeriodId);
            if (! $period) {
                $period = $defaultPeriod;
            }
        } else {
            $period = $defaultPeriod;
        }

        $today = now();
        [$calendarsByPeriod, $kuliahWeekByMeeting, $defaultWeekByPeriod] = $this->buildCalendarContext($allPeriods, $today);

        $calendar = [];
        if ($period && isset($calendarsByPeriod[$period->id])) {
            $calendar = $calendarsByPeriod[$period->id];
        }
        $selectedWeek = null;
        if ($period && ! empty($calendar)) {
            $defaultIdx = $defaultWeekByPeriod[$period->id] ?? 1;
            $selectedWeek = $this->resolveSelectedWeek($calendar, $defaultIdx, $request);
        }
        $weekIndex = $selectedWeek['week_index'] ?? 1;

        $defaultDay = $this->resolveDefaultHomeDay($selectedWeek, $today);
        $day = max(1, min(6, (int) $request->query('day', $defaultDay)));

        [$date, $selectedDayInfo] = $this->resolveTargetDate($selectedWeek, $day, $today);

        $selectedRoomId = $request->query('room_id');
        $allRooms = Room::where('is_active', true)->orderBy('id')->get();
        if ($selectedRoomId) {
            $rooms = $allRooms->where('id', $selectedRoomId);
        } else {
            $rooms = $allRooms;
        }

        $user = $request->user();
        $canSeeInactiveSessions = false;
        $isAdminOrLabStaff = false;

        if ($user) {
            if ($user->hasRole('Admin', 'Kepala_Lab', 'Staf_Lab')) {
                $canSeeInactiveSessions = true;
                $isAdminOrLabStaff = true;
            } elseif ($user->hasRole('Kepala_Prodi', 'Dosen')) {
                $canSeeInactiveSessions = true;
            }
        }

        $isInternal = $user && $user->isInternal();
        $targetDateStr = $date->toDateString();
        $checkInitialDay = ($period && $selectedWeek && $day >= 1 && $day <= 6);
        $selectedPeriodInt = 0;
        if ($period) {
            $selectedPeriodInt = (int) $period->id;
        }

        $holidayDatesByPeriod = [];
        foreach ($allPeriods as $p) {
            $holidayDatesByPeriod[$p->id] = $p->holidayNotesByDate();
        }

        [$schedulesMap, $frontendSessions, $initialDaySessions] = $this->loadScheduleCollections(
            $allPeriods,
            $kuliahWeekByMeeting,
            $holidayDatesByPeriod,
            $canSeeInactiveSessions,
            $isInternal,
            $isAdminOrLabStaff,
            $checkInitialDay,
            $selectedPeriodInt,
            $targetDateStr
        );

        $frontendBookings = $this->loadFrontendBookings($isInternal);
        $timeSlots = $this->buildTimeSlots();

        $studyPrograms = StudyProgram::where('is_active', true)
            ->where(function ($q) {
                $q->whereIn('id', ['72', '73', '79'])->orWhereHas('courses');
            })
            ->orderBy('id')
            ->get();

        $pendingVisitorCount = 0;
        if ($user && $user->hasRole('Kepala_Lab', 'Staf_Lab', 'Admin')) {
            TemporaryUser::purgeExpired();
            $pendingVisitorCount = User::where('status', 'pending')->count();
        }

        $defaultCal = [];
        $defaultWeekIdx = 1;
        if ($defaultPeriod) {
            $defaultCal = $calendarsByPeriod[$defaultPeriod->id] ?? [];
            $defaultWeekIdx = $defaultWeekByPeriod[$defaultPeriod->id] ?? 1;
        }
        $defaultWeekObj = collect($defaultCal)->firstWhere('week_index', $defaultWeekIdx);
        if (! $defaultWeekObj) {
            $defaultWeekObj = $defaultCal[0] ?? null;
        }
        $defaultHomeDay = $this->resolveDefaultHomeDay($defaultWeekObj, $today);

        $frontendPeriods = $this->buildFrontendPeriods($allPeriods, $calendarsByPeriod, $defaultWeekByPeriod);
        $frontendRooms = $this->formatRoomOptions($allRooms);

        if ($isInternal) {
            $minBookingDatetime = now()->format('Y-m-d H:i');
        } else {
            $minBookingDatetime = now()->startOfDay()->addDays(2)->format('Y-m-d 00:00');
        }

        $initialVisibleRooms = $this->formatRoomOptions($rooms);

        $initialDayBookings = [];
        foreach ($frontendBookings as $fb) {
            if ($fb['date'] === $targetDateStr) {
                $initialDayBookings[] = $fb;
            }
        }

        $initialGridRows = $this->buildGridRows(
            $initialVisibleRooms,
            $timeSlots,
            $initialDaySessions,
            $initialDayBookings,
            $targetDateStr,
            $date->isSunday(),
            $minBookingDatetime
        );

        $defaultPeriodStr = '';
        if ($defaultPeriod) {
            $defaultPeriodStr = (string) $defaultPeriod->id;
        }

        $scheduleFrontendPayload = base64_encode(json_encode([
            'is_internal' => (bool) $isInternal,
            'can_see_inactive' => (bool) $canSeeInactiveSessions,
            'min_booking_datetime' => $minBookingDatetime,
            'default_state' => [
                'period_id' => $defaultPeriodStr,
                'week' => (int) $defaultWeekIdx,
                'day' => (int) $defaultHomeDay,
                'room_id' => '',
            ],
            'time_slots' => $timeSlots,
            'rooms' => $frontendRooms,
            'periods' => $frontendPeriods,
            'schedules' => $schedulesMap,
            'sessions' => $frontendSessions,
            'bookings' => $frontendBookings,
        ]));

        return view('welcome', compact(
            'allPeriods',
            'period',
            'calendar',
            'weekIndex',
            'day',
            'date',
            'selectedDayInfo',
            'allRooms',
            'rooms',
            'selectedRoomId',
            'isInternal',
            'studyPrograms',
            'canSeeInactiveSessions',
            'pendingVisitorCount',
            'initialGridRows',
            'scheduleFrontendPayload'
        ));
    }

    private function buildCalendarContext($allPeriods, $today): array
    {
        $calendarsByPeriod = [];
        $kuliahWeekByMeeting = [];
        $defaultWeekByPeriod = [];

        foreach ($allPeriods as $p) {
            $pCal = $p->weekCalendar();
            $calendarsByPeriod[$p->id] = $pCal;

            $defWeek = Period::findDefaultWeek($pCal, $today) ?? ($pCal[0] ?? null);
            $defaultWeekByPeriod[$p->id] = $defWeek['week_index'] ?? 1;

            $kuliahWeekByMeeting[$p->id] = [];
            foreach ($pCal as $w) {
                if ($w['type'] === WeekType::KULIAH && ! empty($w['meeting_no'])) {
                    $kuliahWeekByMeeting[$p->id][(int) $w['meeting_no']] = $w;
                }
            }
        }

        return [$calendarsByPeriod, $kuliahWeekByMeeting, $defaultWeekByPeriod];
    }

    private function resolveSelectedWeek(array $calendar, int $defaultIdx, Request $request): ?array
    {
        $requestedWeekIndex = $request->query('week');
        if ($requestedWeekIndex !== null) {
            foreach ($calendar as $week) {
                if ((int) $week['week_index'] === (int) $requestedWeekIndex) {
                    return $week;
                }
            }
        }

        foreach ($calendar as $week) {
            if ((int) $week['week_index'] === $defaultIdx) {
                return $week;
            }
        }

        return $calendar[0] ?? null;
    }

    private function resolveDefaultHomeDay(?array $weekObj, $today): int
    {
        if ($weekObj && $today->toDateString() >= $weekObj['start_date'] && $today->toDateString() <= $weekObj['saturday_date']) {
            $isoDay = $today->dayOfWeekIso;
            if ($isoDay >= 1 && $isoDay <= 6) {
                return $isoDay;
            }
        }

        return 1;
    }

    private function resolveTargetDate(?array $selectedWeek, int $day, $today): array
    {
        if (! $selectedWeek) {
            return [$today->copy(), null];
        }

        if ($day === 6) {
            return [Carbon::parse($selectedWeek['saturday_date']), $selectedWeek['saturday']];
        }

        $dayIndex = $day - 1;

        return [Carbon::parse($selectedWeek['days'][$dayIndex]['date']), $selectedWeek['days'][$dayIndex]];
    }

    private function loadScheduleCollections(
        $allPeriods,
        array $kuliahWeekByMeeting,
        array $holidayDatesByPeriod,
        bool $canSeeInactiveSessions,
        bool $isInternal,
        bool $isAdminOrLabStaff,
        bool $checkInitialDay,
        int $selectedPeriodInt,
        string $targetDateStr
    ): array {
        if ($allPeriods->isEmpty()) {
            return [[], [], []];
        }

        $allSchedules = Schedule::with(['course.studyProgram', 'lecturer', 'room'])
            ->whereIn('period_id', $allPeriods->pluck('id'))
            ->get();

        $schedulesById = [];
        $groupedSchedules = [];
        $groupKeyByScheduleId = [];
        $isGabungByScheduleId = [];
        $typesByPeriodCourse = [];

        foreach ($allSchedules as $sc) {
            $sId = (int) $sc->id;
            $schedulesById[$sId] = $sc;

            $gk = "{$sc->period_id}|{$sc->day_of_week}|{$sc->room_id}|{$sc->start_time}|{$sc->end_time}";
            $groupKeyByScheduleId[$sId] = $gk;
            $isGabungByScheduleId[$sId] = ScheduleSession::isGabungName($sc->course?->name);
            $groupedSchedules[$gk][] = $sc;

            if ($sc->type instanceof ScheduleType) {
                $typeInt = $sc->type->value;
            } else {
                $typeInt = (int) $sc->type;
            }
            $typesByPeriodCourse["{$sc->period_id}|{$sc->course_id}"][$typeInt] = true;
        }

        $schedulesMap = [];
        foreach ($groupedSchedules as $schedGroup) {
            $combinedIds = [];
            foreach ($schedGroup as $x) {
                $combinedIds[] = (int) $x->id;
            }

            foreach ($schedGroup as $sc) {
                $hasBothTypes = count($typesByPeriodCourse["{$sc->period_id}|{$sc->course_id}"] ?? []) > 1;
                $parentRoom = '-';
                if ($sc->room) {
                    $parentRoom = $sc->room->labelWithCapacity();
                }
                $lecturerName = '';
                if ($isInternal && $sc->lecturer) {
                    $lecturerName = $sc->lecturer->name;
                }
                $schedulesMap[(int) $sc->id] = [
                    'period_id' => (int) $sc->period_id,
                    'combined_ids' => $combinedIds,
                    'parent_room' => $parentRoom,
                    'parent_start' => substr($sc->start_time ?? '', 0, 5),
                    'parent_end' => substr($sc->end_time ?? '', 0, 5),
                    'course_name' => $sc->displayCourseName($hasBothTypes),
                    'class_code' => $sc->class_code ?? '',
                    'color_hex' => $sc->course?->studyProgram?->color_hex ?? '#E2E3E5',
                    'lecturer_name' => $lecturerName,
                    'can_manage' => $isAdminOrLabStaff,
                ];
            }
        }

        if (empty($schedulesById)) {
            return [$schedulesMap, [], []];
        }

        $sessionsQuery = DB::table('schedule_session')
            ->select(['schedule_id', 'week_no', 'session_date', 'is_active', 'room_id', 'start_time', 'end_time', 'note'])
            ->whereIn('schedule_id', array_keys($schedulesById));

        if (! $canSeeInactiveSessions) {
            $sessionsQuery->where('is_active', true);
        }

        $bestSessionByGroupWeek = [];
        foreach ($sessionsQuery->get() as $s) {
            $sId = (int) $s->schedule_id;
            if (! isset($schedulesById[$sId])) {
                continue;
            }

            $gwKey = ($groupKeyByScheduleId[$sId] ?? "single_{$sId}") . "|{$s->week_no}";
            if (! isset($bestSessionByGroupWeek[$gwKey])) {
                $bestSessionByGroupWeek[$gwKey] = $s;
                continue;
            }

            $current = $bestSessionByGroupWeek[$gwKey];
            if ($this->isPreferredGroupSession($s, $current, $isGabungByScheduleId)) {
                $bestSessionByGroupWeek[$gwKey] = $s;
            }
        }

        $sessionBaseUrl = url('/admin/schedule-sessions');
        $frontendSessions = [];
        $initialDaySessions = [];

        foreach ($bestSessionByGroupWeek as $s) {
            $sId = (int) $s->schedule_id;
            $sc = $schedulesById[$sId];
            $pId = (int) ($sc->period_id ?? 0);
            $wNo = (int) $s->week_no;
            $dayIdx = max(0, ((int) ($sc->day_of_week ?? 1)) - 1);
            $curDateStr = substr((string) $s->session_date, 0, 10);
            $defaultDateStr = $kuliahWeekByMeeting[$pId][$wNo]['days'][$dayIdx]['date'] ?? $curDateStr;
            $isActiveBool = (bool) $s->is_active;

            if (! $isActiveBool && isset($holidayDatesByPeriod[$pId][$curDateStr])) {
                continue;
            }

            if ($s->room_id !== null && $s->room_id !== '') {
                $effRoom = $s->room_id;
            } else {
                $effRoom = $sc->room_id;
            }

            $rawEffStart = $sc->start_time;
            if ($s->start_time) {
                $rawEffStart = $s->start_time;
            }
            $effStart = substr($rawEffStart, 0, 5);

            $rawEffEnd = $sc->end_time;
            if ($s->end_time) {
                $rawEffEnd = $s->end_time;
            }
            $effEnd = substr($rawEffEnd, 0, 5);

            $ovRoom = $s->room_id ?? '';
            $ovStart = '';
            if ($s->start_time) {
                $ovStart = substr($s->start_time, 0, 5);
            }
            $ovEnd = '';
            if ($s->end_time) {
                $ovEnd = substr($s->end_time, 0, 5);
            }
            $noteStr = $s->note ?? '';

            $isActiveInt = 0;
            if ($isActiveBool) {
                $isActiveInt = 1;
            }

            $tuple = [$sId, $wNo, $curDateStr, $isActiveInt, $effRoom, $effStart, $effEnd];
            if ($defaultDateStr !== $curDateStr || $ovRoom !== '' || $ovStart !== '' || $ovEnd !== '' || $noteStr !== '') {
                $tupleDateDiff = '';
                if ($defaultDateStr !== $curDateStr) {
                    $tupleDateDiff = $defaultDateStr;
                }
                $tuple[] = $tupleDateDiff;
                $tuple[] = $ovRoom;
                $tuple[] = $ovStart;
                $tuple[] = $ovEnd;
                $tuple[] = $noteStr;
            }
            $frontendSessions[] = $tuple;

            if ($checkInitialDay && $pId === $selectedPeriodInt && $curDateStr === $targetDateStr) {
                $meta = $schedulesMap[$sId] ?? [];
                $initialDaySessions[] = array_merge($meta, [
                    'schedule_id' => $sId,
                    'week_no' => $wNo,
                    'date' => $curDateStr,
                    'default_date' => $defaultDateStr,
                    'is_active' => $isActiveBool,
                    'room_id' => $effRoom,
                    'override_room' => $ovRoom,
                    'start' => $effStart,
                    'end' => $effEnd,
                    'override_start' => $ovStart,
                    'override_end' => $ovEnd,
                    'note' => $noteStr,
                    'toggle_url' => "{$sessionBaseUrl}/{$sId}/{$wNo}/toggle",
                    'update_url' => "{$sessionBaseUrl}/{$sId}/{$wNo}",
                ]);
            }
        }

        return [$schedulesMap, $frontendSessions, $initialDaySessions];
    }

    private function isPreferredGroupSession(object $candidate, object $current, array $isGabungByScheduleId): bool
    {
        if ((bool) $candidate->is_active !== (bool) $current->is_active) {
            return (bool) $candidate->is_active;
        }

        return ScheduleSession::prefersCandidate(
            $isGabungByScheduleId[(int) $candidate->schedule_id] ?? false,
            (int) $candidate->schedule_id,
            $isGabungByScheduleId[(int) $current->schedule_id] ?? false,
            (int) $current->schedule_id
        );
    }

    private function loadFrontendBookings(bool $isInternal): array
    {
        $allBookings = BookingDetail::with(['booking.user'])
            ->whereIn('status', [BookingDetailStatus::PENDING, BookingDetailStatus::APPROVED])
            ->whereHas('booking', function ($q): void {
                $q->whereIn('status', [
                    BookingStatus::PENDING_KAPRODI,
                    BookingStatus::PENDING_KALAB,
                    BookingStatus::APPROVED,
                ]);
            })
            ->orderBy('booking_id')
            ->get();

        $items = [];
        foreach ($allBookings as $b) {
            $rawName = $b->booking->pic_name ?? $b->booking->user?->name ?? 'Peminjam';
            if ($isInternal) {
                $displayRequester = $rawName;
            } else {
                $displayRequester = $this->maskRequesterName((string) $rawName);
            }

            $items[] = [
                'key' => "bk_{$b->booking_id}_{$b->room_id}_{$b->start_time}",
                'date' => $b->booking_date->toDateString(),
                'room_id' => $b->room_id,
                'start' => substr($b->start_time, 0, 5),
                'end' => substr($b->end_time, 0, 5),
                'is_pending' => $b->status === BookingDetailStatus::PENDING,
                'display_requester' => $displayRequester,
            ];
        }

        return $items;
    }

    private function maskRequesterName(string $rawName): string
    {
        $cleanName = preg_replace('/\s*\([^)]*\)?/', '', $rawName);
        $words = preg_split('/\s+/u', trim((string) $cleanName), -1, PREG_SPLIT_NO_EMPTY);
        if ($words === false) {
            $words = [];
        }
        $initials = [];

        foreach ($words as $w) {
            if (preg_match('/\p{L}/u', $w, $m)) {
                $initials[] = mb_strtolower($m[0]);
            }
        }

        if (! empty($initials)) {
            return 'Peminjaman oleh ' . implode('.', $initials);
        }

        return 'Peminjaman oleh pemohon';
    }

    private function formatRoomOptions(iterable $roomCollection): array
    {
        $items = [];
        foreach ($roomCollection as $room) {
            $items[] = [
                'id' => $room->id,
                'name' => $room->name,
                'capacity' => (int) ($room->capacity ?? 0),
                'label' => $room->labelWithCapacity(),
            ];
        }

        return $items;
    }

    private function buildTimeSlots(): array
    {
        $timeSlots = [];
        $curH = 7;
        $curM = 0;

        while ($curH < 22) {
            $slotStart = sprintf('%02d:%02d', $curH, $curM);
            $curM += 30;
            if ($curM >= 60) {
                $curM -= 60;
                $curH++;
            }
            $slotEnd = sprintf('%02d:%02d', $curH, $curM);
            $timeSlots[] = [
                'start' => $slotStart,
                'end' => $slotEnd,
                'label' => "{$slotStart} - {$slotEnd}",
            ];
        }

        return $timeSlots;
    }

    private function buildFrontendPeriods($allPeriods, array $calendarsByPeriod, array $defaultWeekByPeriod): array
    {
        $result = [];

        foreach ($allPeriods as $p) {
            $formattedWeeks = [];
            foreach ($calendarsByPeriod[$p->id] ?? [] as $w) {
                $days = [];
                foreach ($w['days'] as $d) {
                    $days[] = [
                        'date' => $d['date'],
                        'is_holiday' => (bool) ($d['is_holiday'] ?? false),
                        'holiday_note' => $d['holiday_note'] ?? null,
                    ];
                }

                if ($w['type'] instanceof WeekType) {
                    $typeValue = $w['type']->value;
                } else {
                    $typeValue = (string) $w['type'];
                }

                $formattedWeeks[] = [
                    'week_index' => $w['week_index'],
                    'label' => $w['label'],
                    'type' => $typeValue,
                    'start_date' => $w['start_date'],
                    'saturday_date' => $w['saturday_date'],
                    'days' => $days,
                    'saturday' => [
                        'date' => $w['saturday']['date'],
                        'is_holiday' => (bool) ($w['saturday']['is_holiday'] ?? false),
                        'holiday_note' => $w['saturday']['holiday_note'] ?? null,
                    ],
                ];
            }

            $result[] = [
                'id' => $p->id,
                'name' => $p->name,
                'is_active' => (bool) $p->is_active,
                'start_date' => $p->start_date->toDateString(),
                'end_date' => $p->end_date->toDateString(),
                'default_week_index' => $defaultWeekByPeriod[$p->id] ?? 1,
                'calendar' => $formattedWeeks,
            ];
        }

        return $result;
    }

    private function buildGridRows(
        array $visibleRooms,
        array $timeSlots,
        array $daySessions,
        array $dayBookings,
        string $targetDateStr,
        bool $isSunday,
        string $minBookingDatetime
    ): array {
        $totalSlots = count($timeSlots);
        $gridOccupants = [];

        foreach ($visibleRooms as $room) {
            $rId = $room['id'];
            $gridOccupants[$rId] = [];

            foreach ($timeSlots as $slotIdx => $slot) {
                $slotStart = $slot['start'];
                $activeSess = null;
                $inactiveSess = null;

                foreach ($daySessions as $s) {
                    if ($s['room_id'] === $rId && $s['start'] <= $slotStart && $s['end'] > $slotStart) {
                        if ($s['is_active'] && ! $activeSess) {
                            $activeSess = $s;
                        } elseif (! $s['is_active'] && ! $inactiveSess) {
                            $inactiveSess = $s;
                        }
                    }
                }

                $approvedBk = null;
                $pendingItems = [];
                foreach ($dayBookings as $b) {
                    if ($b['room_id'] === $rId && $b['start'] <= $slotStart && $b['end'] > $slotStart) {
                        if (! $b['is_pending'] && ! $approvedBk) {
                            $approvedBk = $b;
                        } elseif ($b['is_pending']) {
                            $pendingItems[] = $b;
                        }
                    }
                }

                if ($activeSess) {
                    $gridOccupants[$rId][$slotIdx] = [
                        'type' => 'active_session',
                        'key' => 'sess_' . $activeSess['schedule_id'] . '_' . $activeSess['week_no'],
                        'item' => $activeSess,
                        'inactive' => null,
                    ];
                } elseif ($approvedBk) {
                    $gridOccupants[$rId][$slotIdx] = [
                        'type' => 'booking',
                        'key' => $approvedBk['key'],
                        'item' => $approvedBk,
                        'inactive' => $inactiveSess,
                    ];
                } elseif (! empty($pendingItems)) {
                    $pendingCount = count($pendingItems);
                    $pendingKeys = array_map(static fn (array $p): string => (string) $p['key'], $pendingItems);
                    sort($pendingKeys);
                    $gridOccupants[$rId][$slotIdx] = [
                        'type' => 'pending_slot',
                        'key' => 'pend_' . $pendingCount . '_' . implode('|', $pendingKeys),
                        'item' => [
                            'count' => $pendingCount,
                            'items' => $pendingItems,
                        ],
                        'inactive' => $inactiveSess,
                    ];
                } elseif ($inactiveSess) {
                    $gridOccupants[$rId][$slotIdx] = [
                        'type' => 'inactive_session',
                        'key' => 'inactive_' . $inactiveSess['schedule_id'] . '_' . $inactiveSess['week_no'],
                        'item' => $inactiveSess,
                        'inactive' => null,
                    ];
                } else {
                    $gridOccupants[$rId][$slotIdx] = [
                        'type' => 'empty',
                        'key' => null,
                        'item' => null,
                        'inactive' => null,
                    ];
                }
            }
        }

        $cellMeta = [];
        foreach ($visibleRooms as $room) {
            $rId = $room['id'];
            $cellMeta[$rId] = [];
            $slotIdx = 0;

            while ($slotIdx < $totalSlots) {
                $occ = $gridOccupants[$rId][$slotIdx];
                if ($occ['type'] === 'empty' || $occ['type'] === 'pending_slot') {
                    // Slot pending tetap rowspan=1 agar drag per 30 menit selalu bisa mulai/berhenti di mana saja.
                    $prev = $slotIdx > 0 ? $gridOccupants[$rId][$slotIdx - 1] : null;
                    $next = ($slotIdx + 1) < $totalSlots ? $gridOccupants[$rId][$slotIdx + 1] : null;

                    $isPendingStart = $occ['type'] === 'pending_slot'
                        && (! $prev || $prev['type'] !== 'pending_slot' || $prev['key'] !== $occ['key']);
                    $hasPendingNext = $occ['type'] === 'pending_slot'
                        && ($next && $next['type'] === 'pending_slot' && $next['key'] === $occ['key']);

                    $cellMeta[$rId][$slotIdx] = [
                        'render' => true,
                        'rowspan' => 1,
                        'data' => $occ,
                        'is_pending_start' => $isPendingStart,
                        'has_pending_next' => $hasPendingNext,
                    ];
                    $slotIdx++;
                } else {
                    $span = 1;
                    while (($slotIdx + $span) < $totalSlots && $gridOccupants[$rId][$slotIdx + $span]['key'] === $occ['key']) {
                        $span++;
                    }
                    $cellMeta[$rId][$slotIdx] = [
                        'render' => true,
                        'rowspan' => $span,
                        'data' => $occ,
                        'is_pending_start' => false,
                        'has_pending_next' => false,
                    ];
                    for ($s = 1; $s < $span; $s++) {
                        $cellMeta[$rId][$slotIdx + $s] = ['render' => false, 'rowspan' => 0, 'data' => null];
                    }
                    $slotIdx += $span;
                }
            }
        }

        $rows = [];
        foreach ($timeSlots as $slotIdx => $slot) {
            $isBookable = ! $isSunday && ("{$targetDateStr} {$slot['start']}" >= $minBookingDatetime);
            $cells = [];

            foreach ($visibleRooms as $room) {
                $meta = $cellMeta[$room['id']][$slotIdx] ?? null;
                if (! $meta || ! $meta['render']) {
                    $cells[] = ['render' => false];
                    continue;
                }

                $occ = $meta['data'];
                $cells[] = [
                    'render' => true,
                    'rowspan' => $meta['rowspan'],
                    'type' => $occ['type'],
                    'item' => $occ['item'],
                    'inactive' => $occ['inactive'],
                    'is_pending_start' => (bool) ($meta['is_pending_start'] ?? false),
                    'has_pending_next' => (bool) ($meta['has_pending_next'] ?? false),
                    'bookable' => $isBookable,
                    'room_id' => $room['id'],
                    'room_label' => $room['label'],
                    'date' => $targetDateStr,
                ];
            }

            $rows[] = [
                'slot_idx' => $slotIdx,
                'label' => $slot['label'],
                'cells' => $cells,
            ];
        }

        return $rows;
    }
}
