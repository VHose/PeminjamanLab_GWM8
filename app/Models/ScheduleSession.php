<?php

namespace App\Models;

use App\Enums\BookingDetailStatus;
use App\Enums\WeekType;
use App\Models\Concerns\HasCompositePrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScheduleSession extends Model
{
    use HasCompositePrimaryKey;

    protected $table = 'schedule_session';

    public $timestamps = false;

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
        if ($this->room_id !== null) {
            return $this->room_id;
        }

        return $this->schedule->room_id;
    }

    public function effectiveStartTime(): string
    {
        if ($this->start_time !== null) {
            return $this->start_time;
        }

        return $this->schedule->start_time;
    }

    public function effectiveEndTime(): string
    {
        if ($this->end_time !== null) {
            return $this->end_time;
        }

        return $this->schedule->end_time;
    }

    public function scopeForEffectiveRoom($query, string $roomId)
    {
        return $query->where(function ($q) use ($roomId) {
            $q->where('room_id', $roomId)
                ->orWhere(function ($sub) use ($roomId) {
                    $sub->whereNull('room_id')
                        ->whereHas('schedule', function ($sc) use ($roomId) {
                            $sc->where('room_id', $roomId);
                        });
                });
        });
    }

    public function combinedScheduleIds(): array
    {
        $sched = $this->schedule;
        if (! $sched) {
            return [(int) $this->schedule_id];
        }

        $rawIds = Schedule::where('period_id', $sched->period_id)
            ->where('day_of_week', $sched->day_of_week)
            ->where('room_id', $sched->room_id)
            ->where('start_time', $sched->start_time)
            ->where('end_time', $sched->end_time)
            ->pluck('id')
            ->all();

        $ids = [];
        foreach ($rawIds as $id) {
            $ids[] = (int) $id;
        }

        return $ids;
    }

    public function combinedSessions()
    {
        $ids = $this->combinedScheduleIds();

        return static::with(['schedule.course', 'schedule.lecturer', 'schedule.room', 'room'])
            ->whereIn('schedule_id', $ids)
            ->where('week_no', $this->week_no)
            ->orderBy('schedule_id')
            ->get();
    }

    public function defaultSessionDate(): ?string
    {
        if (! $this->schedule || ! $this->schedule->period) {
            return null;
        }

        $calendar = $this->schedule->period->weekCalendar();
        $targetWeek = null;

        foreach ($calendar as $week) {
            if ($week['type'] === WeekType::KULIAH && (int) $week['meeting_no'] === (int) $this->week_no) {
                $targetWeek = $week;
                break;
            }
        }

        if (! $targetWeek) {
            return null;
        }

        $dayOfWeek = 1;
        if ($this->schedule->day_of_week) {
            $dayOfWeek = (int) $this->schedule->day_of_week;
        }
        $dayIndex = $dayOfWeek - 1;

        if (! isset($targetWeek['days'][$dayIndex]['date'])) {
            return null;
        }

        return $targetWeek['days'][$dayIndex]['date'];
    }

    public static function activeForRoomOnDate(string $roomId, string $dateStr)
    {
        return static::with('schedule')
            ->whereDate('session_date', $dateStr)
            ->where('is_active', true)
            ->forEffectiveRoom($roomId)
            ->get();
    }

    public function findConflict(
        ?string $targetRoomId = null,
        ?string $targetDate = null,
        ?string $targetStartTime = null,
        ?string $targetEndTime = null
    ): ?string {
        if ($targetRoomId !== null) {
            $roomId = $targetRoomId;
        } else {
            $roomId = $this->effectiveRoomId();
        }

        if ($targetDate !== null) {
            $dateStr = $targetDate;
        } else {
            $dateStr = $this->session_date->toDateString();
        }

        if ($targetStartTime !== null) {
            $rawStart = $targetStartTime;
        } else {
            $rawStart = $this->effectiveStartTime();
        }

        if ($targetEndTime !== null) {
            $rawEnd = $targetEndTime;
        } else {
            $rawEnd = $this->effectiveEndTime();
        }

        $startTimeStr = (string) self::padSeconds($rawStart);
        $endTimeStr = (string) self::padSeconds($rawEnd);

        $approvedConflict = BookingDetail::with('booking')
            ->where('room_id', $roomId)
            ->whereDate('booking_date', $dateStr)
            ->where('status', BookingDetailStatus::APPROVED)
            ->where('start_time', '<', $endTimeStr)
            ->where('end_time', '>', $startTimeStr)
            ->first();

        if ($approvedConflict) {
            $pic = 'Peminjam';
            if ($approvedConflict->booking && $approvedConflict->booking->pic_name) {
                $pic = $approvedConflict->booking->pic_name;
            }
            $bId = $approvedConflict->booking_id;
            $timeSpan = substr($approvedConflict->start_time, 0, 5) . ' - ' . substr($approvedConflict->end_time, 0, 5);

            return "Bentrok dengan peminjaman ruangan yang telah disetujui (#{$bId} oleh {$pic} jam {$timeSpan}).";
        }

        $combinedScheduleIds = $this->combinedScheduleIds();

        $otherSessions = static::with(['schedule.course'])
            ->whereDate('session_date', $dateStr)
            ->where('is_active', true)
            ->where(function ($q) use ($combinedScheduleIds) {
                $q->whereNotIn('schedule_id', $combinedScheduleIds)
                    ->orWhere('week_no', '!=', $this->week_no);
            })
            ->forEffectiveRoom($roomId)
            ->get();

        foreach ($otherSessions as $other) {
            $otherStart = (string) self::padSeconds($other->effectiveStartTime());
            $otherRawEnd = $other->effectiveEndTime();
            $otherBlockedEnd = BookingDetail::roundUpToBlock($otherRawEnd) . ':00';

            if ($otherStart < $endTimeStr && $otherBlockedEnd > $startTimeStr) {
                $courseName = 'Kuliah';
                $classCode = '';
                if ($other->schedule) {
                    $courseName = $other->schedule->displayCourseName();
                    if ($other->schedule->class_code) {
                        $classCode = $other->schedule->class_code;
                    }
                }
                $timeSpan = substr($otherStart, 0, 5) . ' - ' . substr($otherRawEnd, 0, 5);

                return "Bentrok dengan jadwal kuliah aktif lain ({$courseName} Kelas {$classCode} jam {$timeSpan}).";
            }
        }

        return null;
    }

    /**
     * Aturan pemilihan sesi utama dari kelas gabungan: mata kuliah non-"Gabung" lebih diutamakan,
     * lalu schedule_id terkecil.
     */
    public static function prefersCandidate(
        bool $candidateIsGabung,
        int $candidateScheduleId,
        bool $currentIsGabung,
        int $currentScheduleId
    ): bool {
        if ($candidateIsGabung !== $currentIsGabung) {
            return ! $candidateIsGabung;
        }

        return $candidateScheduleId < $currentScheduleId;
    }

    public static function isGabungName(?string $courseName): bool
    {
        return stripos((string) $courseName, 'Gabung') !== false;
    }

    public static function padSeconds(?string $timeStr): ?string
    {
        if (! $timeStr) {
            return null;
        }

        if (strlen($timeStr) === 5) {
            return $timeStr . ':00';
        }

        return $timeStr;
    }

}
