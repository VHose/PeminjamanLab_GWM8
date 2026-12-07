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
        static::saved(fn () => static::flushActiveCache());
        static::deleted(fn () => static::flushActiveCache());
    }

    public static function activeId(): ?int
    {
        if (! app()->bound('period.active_id')) {
            $val = static::where('is_active', true)->value('id');
            $activeId = $val !== null ? (int) $val : null;
            app()->instance('period.active_id', ['id' => $activeId]);
        }

        return app('period.active_id')['id'] ?? null;
    }

    public static function flushActiveCache(): void
    {
        if (function_exists('app') && app()->bound('period.active_id')) {
            app()->forgetInstance('period.active_id');
        }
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

    /**
     * Membangun kalender mingguan dari objek periode ini beserta daftar hari liburnya.
     */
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

        return static::buildWeekCalendar(
            $this->start_date->toDateString(),
            $this->end_date->toDateString(),
            $this->uts_start?->toDateString(),
            $this->uts_end?->toDateString(),
            $this->uas_start?->toDateString(),
            $this->uas_end?->toDateString(),
            $holidays
        );
    }

    /**
     * Menghitung kalender mingguan periode secara murni tanpa query database.
     *
     * @param  array<int, array{start_date: string, end_date: string, note?: ?string}>  $holidays
     */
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

        $utsStartCarbon = $utsStart ? Carbon::parse($utsStart)->startOfDay() : null;
        $utsEndCarbon = $utsEnd ? Carbon::parse($utsEnd)->startOfDay() : null;
        $uasStartCarbon = $uasStart ? Carbon::parse($uasStart)->startOfDay() : null;
        $uasEndCarbon = $uasEnd ? Carbon::parse($uasEnd)->startOfDay() : null;

        $normalizedHolidays = [];
        foreach ($holidays as $h) {
            $normalizedHolidays[] = [
                'start' => Carbon::parse($h['start_date'])->startOfDay(),
                'end' => Carbon::parse($h['end_date'])->startOfDay(),
                'note' => $h['note'] ?? null,
            ];
        }

        $calendar = [];
        $weekIndex = 1;
        $meetingCounter = 0;

        for ($monday = $start->copy(); $monday->lte($end); $monday = $monday->copy()->addWeek()) {
            $friday = $monday->copy()->addDays(4);
            $saturday = $monday->copy()->addDays(5);

            // Cek 5 hari kerja (Senin s/d Jumat)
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
                // Seluruh Senin-Jumat libur -> minggu LIBUR dilewati tanpa nomor pertemuan
                $type = WeekType::LIBUR;
                $meetingNo = null;
                $uniqueNotes = array_values(array_unique($holidayNotesInWeek));
                $holidayName = ! empty($uniqueNotes) ? $uniqueNotes[0] : 'Libur';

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

    /**
     * Format rentang tanggal Senin-Jumat dalam bahasa Indonesia.
     */
    public static function formatDateRange(CarbonInterface $start, CarbonInterface $end): string
    {
        $startDay = $start->day;
        $endDay = $end->day;
        $startMonth = self::INDONESIAN_MONTHS[$start->month] ?? '';
        $endMonth = self::INDONESIAN_MONTHS[$end->month] ?? '';

        if ($start->year !== $end->year) {
            return "{$startDay} {$startMonth} {$start->year} - {$endDay} {$endMonth} {$end->year}";
        }

        if ($start->month !== $end->month) {
            return "{$startDay} {$startMonth} - {$endDay} {$endMonth} {$start->year}";
        }

        return "{$startDay} - {$endDay} {$endMonth} {$start->year}";
    }

    /**
     * Mencari minggu default (yang memuat hari ini, atau minggu KULIAH terdekat jika di luar periode).
     */
    public static function findDefaultWeek(array $calendar, ?CarbonInterface $today = null): ?array
    {
        if (empty($calendar)) {
            return null;
        }

        $now = $today ? $today->copy()->startOfDay() : Carbon::now()->startOfDay();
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

    /**
     * Generate atau regenerate baris schedule_session untuk periode ini.
     * Regenerate tidak menimpa sesi yang sudah ada (menjaga override manual/libur).
     *
     * @return array{created: int, skipped: int}
     */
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
            ->keyBy(fn (ScheduleSession $s) => "{$s->schedule_id}_{$s->week_no}");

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
                $dayInfo = $week['days'][$dayIndex] ?? null;
                if (! $dayInfo) {
                    continue;
                }

                $isSchedDeactivated = $schedule->isDeactivated();

                $batch[] = [
                    'schedule_id' => $schedule->id,
                    'week_no' => $meetingNo,
                    'session_date' => $dayInfo['date'],
                    'is_active' => $isSchedDeactivated ? false : ! $dayInfo['is_holiday'],
                    'room_id' => $schedule->room_id,
                    'start_time' => $schedule->start_time,
                    'end_time' => $schedule->end_time,
                    'note' => $isSchedDeactivated ? Schedule::DEACTIVATED_NOTE : $dayInfo['holiday_note'],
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

    /**
     * Peta tanggal libur akademik periode ('YYYY-MM-DD' => catatan libur).
     *
     * @return array<string, string>
     */
    public function holidayNotesByDate(): array
    {
        $notes = [];
        foreach ($this->holidays()->get() as $holiday) {
            $cur = $holiday->start_date->copy()->startOfDay();
            $end = $holiday->end_date->copy()->startOfDay();
            $label = ($holiday->note !== null && trim($holiday->note) !== '') ? trim($holiday->note) : 'Libur';

            while ($cur->lte($end)) {
                $notes[$cur->toDateString()] = $label;
                $cur->addDay();
            }
        }

        return $notes;
    }

    /**
     * Menandai sesi pertemuan aktif pada rentang libur menjadi nonaktif tanpa menimpa override/nonaktif manual.
     */
    public function applyHolidayToSessions(CarbonInterface $startDate, CarbonInterface $endDate, ?string $note): int
    {
        $scheduleIds = Schedule::where('period_id', $this->id)->pluck('id')->all();
        if (empty($scheduleIds)) {
            return 0;
        }

        $holidayNote = ($note !== null && trim($note) !== '') ? trim($note) : 'Libur';

        return ScheduleSession::whereIn('schedule_id', $scheduleIds)
            ->whereBetween('session_date', [$startDate->toDateString(), $endDate->toDateString()])
            ->where('is_active', true)
            ->update([
                'is_active' => false,
                'note' => $holidayNote,
                'updated_at' => now(),
            ]);
    }

    /**
     * Mengaktifkan kembali sesi yang sebelumnya nonaktif khusus karena hari libur yang dihapus.
     */
    public function restoreSessionsFromDeletedHoliday(CarbonInterface $startDate, CarbonInterface $endDate, ?string $holidayNote): int
    {
        $scheduleIds = Schedule::where('period_id', $this->id)->pluck('id')->all();
        if (empty($scheduleIds)) {
            return 0;
        }

        $targetNote = ($holidayNote !== null && trim($holidayNote) !== '') ? trim($holidayNote) : 'Libur';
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

    private static function findHolidayNote(CarbonInterface $date, array $normalizedHolidays): ?string
    {
        foreach ($normalizedHolidays as $holiday) {
            if ($date->betweenIncluded($holiday['start'], $holiday['end'])) {
                return $holiday['note'] ?? 'Libur';
            }
        }

        return null;
    }
}
