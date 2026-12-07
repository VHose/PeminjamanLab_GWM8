<?php

namespace App\Models;

use App\Enums\WeekType;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

class Period extends Model
{
    protected $table = 'period';

    private const INDONESIAN_MONTHS = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    protected $fillable = [
        'name',
        'start_date',
        'end_date',
        'uts_start',
        'uts_end',
        'uas_start',
        'uas_end',
        'is_active',
    ];

    protected static function booted(): void
    {
        static::saved(static function () {
            static::flushActiveCache();
        });
        static::deleted(static function () {
            static::flushActiveCache();
        });
    }

    public static function activeId(): ?int
    {
        $val = static::where('is_active', true)->value('id');
        if ($val === null) {
            return null;
        }

        return (int) $val;
    }

    public static function flushActiveCache(): void
    {
        User::flushRoleCache();
    }

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'uts_start' => 'date',
            'uts_end' => 'date',
            'uas_start' => 'date',
            'uas_end' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function holidays(): HasMany
    {
        return $this->hasMany(PeriodHoliday::class, 'period_id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class, 'period_id');
    }

    public function userRoles(): HasMany
    {
        return $this->hasMany(UserRole::class, 'period_id');
    }

    public function weekCalendar(): array
    {
        $holidays = [];
        foreach ($this->holidays()->get() as $holiday) {
            $holidays[] = [
                'start_date' => $holiday->start_date->toDateString(),
                'end_date' => $holiday->end_date->toDateString(),
                'note' => $holiday->note,
            ];
        }

        $utsStart = null;
        if ($this->uts_start !== null) {
            $utsStart = $this->uts_start->toDateString();
        }
        $utsEnd = null;
        if ($this->uts_end !== null) {
            $utsEnd = $this->uts_end->toDateString();
        }
        $uasStart = null;
        if ($this->uas_start !== null) {
            $uasStart = $this->uas_start->toDateString();
        }
        $uasEnd = null;
        if ($this->uas_end !== null) {
            $uasEnd = $this->uas_end->toDateString();
        }

        return static::buildWeekCalendar(
            $this->start_date->toDateString(),
            $this->end_date->toDateString(),
            $utsStart,
            $utsEnd,
            $uasStart,
            $uasEnd,
            $holidays
        );
    }

    public static function buildWeekCalendar(
        string $startDate,
        string $endDate,
        ?string $utsStart = null,
        ?string $utsEnd = null,
        ?string $uasStart = null,
        ?string $uasEnd = null,
        array $holidays = []
    ): array {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->startOfDay();

        if ($start->dayOfWeekIso !== 1) {
            throw new InvalidArgumentException("Period start_date must be a Monday (Senin). Given: {$startDate}");
        }

        if ($end->lt($start)) {
            throw new InvalidArgumentException('Period end_date cannot be earlier than start_date.');
        }

        $utsStartCarbon = self::parseNullableDate($utsStart);
        $utsEndCarbon = self::parseNullableDate($utsEnd);
        $uasStartCarbon = self::parseNullableDate($uasStart);
        $uasEndCarbon = self::parseNullableDate($uasEnd);

        $normalizedHolidays = [];
        foreach ($holidays as $h) {
            $note = null;
            if (isset($h['note'])) {
                $note = $h['note'];
            }
            $normalizedHolidays[] = [
                'start' => Carbon::parse($h['start_date'])->startOfDay(),
                'end' => Carbon::parse($h['end_date'])->startOfDay(),
                'note' => $note,
            ];
        }

        $calendar = [];
        $weekIndex = 1;
        $meetingCounter = 0;

        for ($monday = $start->copy(); $monday->lte($end); $monday = $monday->copy()->addWeek()) {
            $friday = $monday->copy()->addDays(4);
            $saturday = $monday->copy()->addDays(5);

            $weekDays = [];
            $allDaysCoveredByHoliday = true;
            $holidayNotesInWeek = [];

            for ($i = 0; $i < 5; $i++) {
                $dayDate = $monday->copy()->addDays($i);
                $matchingHolidayNote = self::findHolidayNote($dayDate, $normalizedHolidays);

                if ($matchingHolidayNote === null) {
                    $allDaysCoveredByHoliday = false;
                } else {
                    $holidayNotesInWeek[] = $matchingHolidayNote;
                }

                $weekDays[] = [
                    'date' => $dayDate->toDateString(),
                    'day_of_week' => $i + 1,
                    'is_holiday' => $matchingHolidayNote !== null,
                    'holiday_note' => $matchingHolidayNote,
                ];
            }

            $saturdayStr = $saturday->toDateString();
            $saturdayHolidayNote = self::findHolidayNote($saturday, $normalizedHolidays);
            $saturdayDay = [
                'date' => $saturdayStr,
                'day_of_week' => 6,
                'is_holiday' => $saturdayHolidayNote !== null,
                'holiday_note' => $saturdayHolidayNote,
            ];

            $isUts = $utsStartCarbon && $utsEndCarbon
                && $monday->lte($utsEndCarbon) && $friday->gte($utsStartCarbon);

            $isUas = $uasStartCarbon && $uasEndCarbon
                && $monday->lte($uasEndCarbon) && $friday->gte($uasStartCarbon);

            $dateRangeLabel = self::formatDateRange($monday, $friday);

            if ($isUts) {
                $type = WeekType::UTS;
                $meetingNo = null;
                $title = 'UTS';
                $label = "UTS ({$dateRangeLabel})";
            } elseif ($isUas) {
                $type = WeekType::UAS;
                $meetingNo = null;
                $title = 'UAS';
                $label = "UAS ({$dateRangeLabel})";
            } elseif ($allDaysCoveredByHoliday) {
                $type = WeekType::LIBUR;
                $meetingNo = null;
                $uniqueNotes = array_values(array_unique($holidayNotesInWeek));
                if (! empty($uniqueNotes)) {
                    $holidayName = $uniqueNotes[0];
                } else {
                    $holidayName = 'Libur';
                }

                if (str_contains($holidayName, 'NATARU')) {
                    $title = 'Libur NATARU';
                } elseif (stripos($holidayName, 'libur') === 0) {
                    $title = $holidayName;
                } else {
                    $title = "Libur {$holidayName}";
                }

                $label = "{$title} ({$dateRangeLabel})";
            } else {
                $type = WeekType::KULIAH;
                $meetingCounter++;
                $meetingNo = $meetingCounter;
                $title = "Minggu {$meetingNo}";
                $label = "Minggu {$meetingNo} ({$dateRangeLabel})";
            }

            $calendar[] = [
                'week_index' => $weekIndex,
                'meeting_no' => $meetingNo,
                'type' => $type,
                'title' => $title,
                'label' => $label,
                'start_date' => $monday->toDateString(),
                'end_date' => $friday->toDateString(),
                'saturday_date' => $saturdayStr,
                'date_range_label' => $dateRangeLabel,
                'days' => $weekDays,
                'saturday' => $saturdayDay,
            ];

            $weekIndex++;
        }

        return $calendar;
    }

    public static function formatDateRange(CarbonInterface $start, CarbonInterface $end): string
    {
        $startDay = $start->day;
        $endDay = $end->day;
        $startMonth = '';
        if (isset(self::INDONESIAN_MONTHS[$start->month])) {
            $startMonth = self::INDONESIAN_MONTHS[$start->month];
        }
        $endMonth = '';
        if (isset(self::INDONESIAN_MONTHS[$end->month])) {
            $endMonth = self::INDONESIAN_MONTHS[$end->month];
        }

        if ($start->year !== $end->year) {
            return "{$startDay} {$startMonth} {$start->year} - {$endDay} {$endMonth} {$end->year}";
        }

        if ($start->month !== $end->month) {
            return "{$startDay} {$startMonth} - {$endDay} {$endMonth} {$start->year}";
        }

        return "{$startDay} - {$endDay} {$endMonth} {$start->year}";
    }

    public static function findDefaultWeek(array $calendar, ?CarbonInterface $today = null): ?array
    {
        if (empty($calendar)) {
            return null;
        }

        if ($today !== null) {
            $now = $today->copy()->startOfDay();
        } else {
            $now = Carbon::now()->startOfDay();
        }
        $nowStr = $now->toDateString();

        foreach ($calendar as $week) {
            if ($nowStr >= $week['start_date'] && $nowStr <= $week['saturday_date']) {
                return $week;
            }
        }

        $kuliahWeeks = [];
        foreach ($calendar as $week) {
            if ($week['type'] === WeekType::KULIAH) {
                $kuliahWeeks[] = $week;
            }
        }

        if (empty($kuliahWeeks)) {
            return $calendar[0];
        }

        $firstKuliah = $kuliahWeeks[0];
        $lastKuliah = $kuliahWeeks[count($kuliahWeeks) - 1];

        if ($nowStr < $firstKuliah['start_date']) {
            return $firstKuliah;
        }

        if ($nowStr > $lastKuliah['end_date']) {
            return $lastKuliah;
        }

        $closestWeek = $firstKuliah;
        $minDiffDays = PHP_INT_MAX;

        foreach ($kuliahWeeks as $week) {
            $diff = abs($now->diffInDays(Carbon::parse($week['start_date']), false));
            if ($diff < $minDiffDays) {
                $minDiffDays = $diff;
                $closestWeek = $week;
            }
        }

        return $closestWeek;
    }

    public function generateScheduleSessions(): array
    {
        $calendar = $this->weekCalendar();

        $kuliahWeeks = [];
        foreach ($calendar as $week) {
            if ($week['type'] === WeekType::KULIAH) {
                $kuliahWeeks[] = $week;
            }
        }

        $schedules = Schedule::where('period_id', $this->id)->get();
        $scheduleIds = $schedules->pluck('id')->all();

        $existingSessions = ScheduleSession::whereIn('schedule_id', $scheduleIds)
            ->get()
            ->keyBy(function (ScheduleSession $s) {
                return "{$s->schedule_id}_{$s->week_no}";
            });

        $createdCount = 0;
        $skippedCount = 0;
        $batch = [];

        foreach ($schedules as $schedule) {
            foreach ($kuliahWeeks as $week) {
                $meetingNo = $week['meeting_no'];
                $key = "{$schedule->id}_{$meetingNo}";

                if ($existingSessions->has($key)) {
                    $skippedCount++;
                    continue;
                }

                $dayIndex = $schedule->day_of_week - 1;
                if (! isset($week['days'][$dayIndex])) {
                    continue;
                }
                $dayInfo = $week['days'][$dayIndex];

                $isSchedDeactivated = $schedule->isDeactivated();
                if ($isSchedDeactivated) {
                    $sessionActive = false;
                    $sessionNote = Schedule::DEACTIVATED_NOTE;
                } else {
                    $sessionActive = ! $dayInfo['is_holiday'];
                    $sessionNote = $dayInfo['holiday_note'];
                }

                $batch[] = [
                    'schedule_id' => $schedule->id,
                    'week_no' => $meetingNo,
                    'session_date' => $dayInfo['date'],
                    'is_active' => $sessionActive,
                    'room_id' => $schedule->room_id,
                    'start_time' => $schedule->start_time,
                    'end_time' => $schedule->end_time,
                    'note' => $sessionNote,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                $createdCount++;

                if (count($batch) >= 500) {
                    ScheduleSession::insert($batch);
                    $batch = [];
                }
            }
        }

        if (! empty($batch)) {
            ScheduleSession::insert($batch);
        }

        return [
            'created' => $createdCount,
            'skipped' => $skippedCount,
        ];
    }

    public function holidayNotesByDate(): array
    {
        $notes = [];
        foreach ($this->holidays()->get() as $holiday) {
            $cur = $holiday->start_date->copy()->startOfDay();
            $end = $holiday->end_date->copy()->startOfDay();
            $label = self::normalizeHolidayNote($holiday->note);

            while ($cur->lte($end)) {
                $notes[$cur->toDateString()] = $label;
                $cur->addDay();
            }
        }

        return $notes;
    }

    public function applyHolidayToSessions(CarbonInterface $startDate, CarbonInterface $endDate, ?string $note): int
    {
        $scheduleIds = $this->scheduleIds();
        if (empty($scheduleIds)) {
            return 0;
        }

        $holidayNote = self::normalizeHolidayNote($note);

        return ScheduleSession::whereIn('schedule_id', $scheduleIds)
            ->whereBetween('session_date', [$startDate->toDateString(), $endDate->toDateString()])
            ->where('is_active', true)
            ->update([
                'is_active' => false,
                'note' => $holidayNote,
                'updated_at' => now(),
            ]);
    }

    public function restoreSessionsFromDeletedHoliday(CarbonInterface $startDate, CarbonInterface $endDate, ?string $holidayNote): int
    {
        $scheduleIds = $this->scheduleIds();
        if (empty($scheduleIds)) {
            return 0;
        }

        $targetNote = self::normalizeHolidayNote($holidayNote);
        $remainingHolidays = $this->holidayNotesByDate();

        $candidates = ScheduleSession::with('schedule')
            ->whereIn('schedule_id', $scheduleIds)
            ->whereBetween('session_date', [$startDate->toDateString(), $endDate->toDateString()])
            ->where('is_active', false)
            ->where('note', $targetNote)
            ->get();

        $restored = 0;
        foreach ($candidates as $sess) {
            if ($sess->schedule && $sess->schedule->isDeactivated()) {
                continue;
            }

            $dateStr = $sess->session_date->toDateString();
            if (isset($remainingHolidays[$dateStr])) {
                continue;
            }

            if ($sess->findConflict() !== null) {
                continue;
            }

            $sess->update([
                'is_active' => true,
                'note' => null,
            ]);
            $restored++;
        }

        return $restored;
    }

    private function scheduleIds(): array
    {
        return Schedule::where('period_id', $this->id)->pluck('id')->all();
    }

    private static function parseNullableDate(?string $date): ?Carbon
    {
        if ($date === null || $date === '') {
            return null;
        }

        return Carbon::parse($date)->startOfDay();
    }

    private static function normalizeHolidayNote(?string $note): string
    {
        if ($note !== null && trim($note) !== '') {
            return trim($note);
        }

        return 'Libur';
    }

    private static function findHolidayNote(CarbonInterface $date, array $normalizedHolidays): ?string
    {
        foreach ($normalizedHolidays as $holiday) {
            if ($date->betweenIncluded($holiday['start'], $holiday['end'])) {
                if (isset($holiday['note'])) {
                    return $holiday['note'];
                }

                return 'Libur';
            }
        }

        return null;
    }
}
