<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScheduleSession extends Model
{
    protected $table = 'schedule_session';

    public $timestamps = true;

    public $incrementing = false;

    protected $primaryKey = ['schedule_id', 'week_no'];

    protected $fillable = [
        'schedule_id',
        'week_no',
        'session_date',
        'is_active',
        'room_id',
        'start_time',
        'end_time',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'week_no' => 'integer',
            'session_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    protected function setKeysForSaveQuery($query)
    {
        $query->where('schedule_id', '=', $this->getAttribute('schedule_id'))
              ->where('week_no', '=', $this->getAttribute('week_no'));

        return $query;
    }

    protected function getKeyForSelectQuery()
    {
        return $this->getAttribute('schedule_id');
    }

    public function fresh($with = [])
    {
        if (! $this->exists) {
            return null;
        }

        return static::with(is_string($with) ? func_get_args() : $with)
            ->where('schedule_id', $this->schedule_id)
            ->where('week_no', $this->week_no)
            ->first();
    }

    public function refresh()
    {
        if (! $this->exists) {
            return $this;
        }

        $fresh = static::where('schedule_id', $this->schedule_id)
            ->where('week_no', $this->week_no)
            ->first();

        if ($fresh) {
            $this->setRawAttributes($fresh->getAttributes(), true);
            $this->load(array_keys($this->relations));
        }

        return $this;
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class, 'schedule_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id');
    }

    public function effectiveRoomId(): string
    {
        return $this->room_id ?? $this->schedule->room_id;
    }

    public function effectiveStartTime(): string
    {
        return $this->start_time ?? $this->schedule->start_time;
    }

    public function effectiveEndTime(): string
    {
        return $this->end_time ?? $this->schedule->end_time;
    }

    /**
     * Mengembalikan seluruh schedule_id dalam kelompok kelas gabungan (Gabung) yang sama.
     *
     * @return array<int, int>
     */
    public function combinedScheduleIds(): array
    {
        $sched = $this->schedule;
        if (! $sched) {
            return [(int) $this->schedule_id];
        }

        return Schedule::where('period_id', $sched->period_id)
            ->where('day_of_week', $sched->day_of_week)
            ->where('room_id', $sched->room_id)
            ->where('start_time', $sched->start_time)
            ->where('end_time', $sched->end_time)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Mengembalikan seluruh sesi pertemuan (termasuk sesi ini) dalam kelompok kelas gabungan pada minggu yang sama.
     */
    public function combinedSessions()
    {
        $ids = $this->combinedScheduleIds();

        return static::with(['schedule.course', 'schedule.lecturer', 'schedule.room', 'room'])
            ->whereIn('schedule_id', $ids)
            ->where('week_no', $this->week_no)
            ->orderBy('schedule_id')
            ->get();
    }

    /**
     * Mengembalikan tanggal sesi default berdasarkan jadwal induk dan kalender periode.
     */
    public function defaultSessionDate(): ?string
    {
        $period = $this->schedule?->period;
        if (! $period) {
            return null;
        }

        static $calendarCache = [];
        $periodId = $period->id;

        if (! isset($calendarCache[$periodId])) {
            $calendar = $period->weekCalendar();
            $kuliahOnly = [];
            foreach ($calendar as $week) {
                if ($week['type'] === \App\Enums\WeekType::KULIAH) {
                    $kuliahOnly[] = $week;
                }
            }
            $calendarCache[$periodId] = $kuliahOnly;
        }

        $kuliahWeeks = $calendarCache[$periodId];
        $targetWeek = collect($kuliahWeeks)->firstWhere('meeting_no', $this->week_no);

        if (! $targetWeek) {
            return null;
        }

        $dayIndex = ($this->schedule?->day_of_week ?? 1) - 1;
        return $targetWeek['days'][$dayIndex]['date'] ?? null;
    }

    /**
     * Mengambil semua sesi kuliah aktif pada ruangan dan tanggal tertentu (memperhatikan override ruangan).
     */
    public static function activeForRoomOnDate(string $roomId, string $dateStr)
    {
        return static::with('schedule')
            ->where('session_date', $dateStr)
            ->where('is_active', true)
            ->where(function ($q) use ($roomId) {
                $q->where('room_id', $roomId)
                  ->orWhere(function ($sub) use ($roomId) {
                      $sub->whereNull('room_id')
                          ->whereHas('schedule', fn ($sc) => $sc->where('room_id', $roomId));
                  });
            })
            ->get();
    }

    /**
     * Mengecek apakah sesi pertemuan ini bentrok dengan booking disetujui atau kuliah aktif lain.
     * Mengembalikan pesan error jika bentrok, atau null jika aman.
     */
    public function findConflict(
        ?string $targetRoomId = null,
        ?string $targetDate = null,
        ?string $targetStartTime = null,
        ?string $targetEndTime = null
    ): ?string {
        $roomId = (string) ($targetRoomId ?? $this->effectiveRoomId());
        $dateStr = $targetDate ?? $this->session_date->toDateString();

        $rawStart = $targetStartTime ?? $this->effectiveStartTime();
        $rawEnd = $targetEndTime ?? $this->effectiveEndTime();

        $startTimeStr = strlen($rawStart) === 5 ? $rawStart . ':00' : $rawStart;
        $endTimeStr = strlen($rawEnd) === 5 ? $rawEnd . ':00' : $rawEnd;

        // 1. Cek bentrok dengan peminjaman yang sudah disetujui (APPROVED)
        $approvedConflict = BookingDetail::with('booking')
            ->where('room_id', $roomId)
            ->whereDate('booking_date', $dateStr)
            ->where('status', \App\Enums\BookingDetailStatus::APPROVED)
            ->where('start_time', '<', $endTimeStr)
            ->where('end_time', '>', $startTimeStr)
            ->first();

        if ($approvedConflict) {
            $pic = $approvedConflict->booking?->pic_name ?? 'Peminjam';
            $bId = $approvedConflict->booking_id;
            $timeSpan = substr($approvedConflict->start_time, 0, 5) . ' - ' . substr($approvedConflict->end_time, 0, 5);
            return "Bentrok dengan peminjaman ruangan yang telah disetujui (#{$bId} oleh {$pic} jam {$timeSpan}).";
        }

        // 2. Cek bentrok dengan jadwal kuliah aktif lain (kecuali sesama kelas gabungan di minggu yang sama)
        $combinedScheduleIds = $this->combinedScheduleIds();

        $otherSessions = static::with(['schedule.course'])
            ->where('session_date', $dateStr)
            ->where('is_active', true)
            ->where(function ($q) use ($combinedScheduleIds) {
                $q->whereNotIn('schedule_id', $combinedScheduleIds)
                  ->orWhere('week_no', '!=', $this->week_no);
            })
            ->where(function ($q) use ($roomId) {
                $q->where('room_id', $roomId)
                  ->orWhere(function ($sub) use ($roomId) {
                      $sub->whereNull('room_id')
                          ->whereHas('schedule', fn ($sc) => $sc->where('room_id', $roomId));
                  });
            })
            ->get();

        foreach ($otherSessions as $other) {
            $otherStart = $other->effectiveStartTime();
            $otherRawEnd = $other->effectiveEndTime();
            $otherBlockedEnd = BookingDetail::roundUpToBlock($otherRawEnd) . ':00';

            if ($otherStart < $endTimeStr && $otherBlockedEnd > $startTimeStr) {
                $courseName = $other->schedule?->displayCourseName() ?? 'Kuliah';
                $classCode = $other->schedule?->class_code ?? '';
                $timeSpan = substr($otherStart, 0, 5) . ' - ' . substr($otherRawEnd, 0, 5);
                return "Bentrok dengan jadwal kuliah aktif lain ({$courseName} Kelas {$classCode} jam {$timeSpan}).";
            }
        }

        return null;
    }
}
