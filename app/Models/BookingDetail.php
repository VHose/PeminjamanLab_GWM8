<?php

namespace App\Models;

use App\Enums\BookingDetailStatus;
use App\Enums\BookingStatus;
use App\Models\Concerns\HasCompositePrimaryKey;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class BookingDetail extends Model
{
    use HasCompositePrimaryKey;

    public const QUEUE_LOCK_HOURS = 24;

    protected $table = 'booking_detail';

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = ['booking_id', 'room_id', 'booking_date', 'start_time'];

    protected $fillable = [
        'booking_id',
        'room_id',
        'booking_date',
        'start_time',
        'end_time',
        'status',
        'start_datetime',
        'end_datetime',
    ];

    public function setBookingDateAttribute($value): void
    {
        if ($value instanceof \DateTimeInterface) {
            $this->attributes['booking_date'] = $value->format('Y-m-d');
        } else {
            $this->attributes['booking_date'] = Carbon::parse($value)->toDateString();
        }
    }

    public function setStartDatetimeAttribute($value): void
    {
        $dt = Carbon::parse($value);
        $this->attributes['booking_date'] = $dt->toDateString();
        $this->attributes['start_time'] = $dt->format('H:i:s');
    }

    public function setEndDatetimeAttribute($value): void
    {
        $dt = Carbon::parse($value);
        $this->attributes['end_time'] = $dt->format('H:i:s');
    }

    public function getRouteKey(): string
    {
        return "{$this->booking_id}_{$this->room_id}_{$this->bookingDateString()}_{$this->start_time}";
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        if (is_string($value) && preg_match('/^(\d+)_(.+)_(\d{4}-\d{2}-\d{2})_(\d{2}:\d{2}(?::\d{2})?)$/', $value, $matches)) {
            return $this->where('booking_id', $matches[1])
                ->where('room_id', $matches[2])
                ->where('booking_date', $matches[3])
                ->where('start_time', $matches[4])
                ->first();
        }

        if (is_string($value) && str_contains($value, '_')) {
            $parts = explode('_', $value);
            if (count($parts) === 3) {
                return $this->where('booking_id', $parts[0])
                    ->where('booking_date', $parts[1])
                    ->where('start_time', $parts[2])
                    ->first();
            }
            if (count($parts) === 4) {
                return $this->where('booking_id', $parts[0])
                    ->where('room_id', $parts[1])
                    ->where('booking_date', $parts[2])
                    ->where('start_time', $parts[3])
                    ->first();
            }
        }

        return $this->where('booking_id', $value)->first();
    }

    protected function casts(): array
    {
        return [
            'booking_date' => 'date',
            'status' => BookingDetailStatus::class,
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id');
    }

    public function statusValue(): int
    {
        if ($this->status instanceof BookingDetailStatus) {
            return $this->status->value;
        }

        return (int) $this->status;
    }

    public function getStatusLabelAttribute(): string
    {
        if ($this->status !== null) {
            return $this->status->label();
        }

        return 'Tidak Diketahui';
    }

    public function getStartDatetimeAttribute(): Carbon
    {
        return Carbon::parse($this->bookingDateString() . ' ' . $this->start_time);
    }

    public function getEndDatetimeAttribute(): Carbon
    {
        return Carbon::parse($this->bookingDateString() . ' ' . $this->end_time);
    }

    public static function roundUpToBlock(string $timeStr, int $blockMinutes = 30): string
    {
        [$hour, $minute] = explode(':', substr($timeStr, 0, 5));
        $totalMinutes = (int) $hour * 60 + (int) $minute;
        $remainder = $totalMinutes % $blockMinutes;

        if ($remainder > 0) {
            $totalMinutes += ($blockMinutes - $remainder);
        }

        $newHour = min(23, (int) floor($totalMinutes / 60));
        $newMinute = $totalMinutes % 60;

        return sprintf('%02d:%02d', $newHour, $newMinute);
    }

    public static function isSlotAvailable(
        string|int $roomId,
        Carbon $start,
        Carbon $end,
        ?int $excludeBookingId = null
    ): bool {
        if ($start->isSunday()) {
            return false;
        }

        $dateStr = $start->toDateString();
        $startTimeStr = $start->format('H:i:s');
        $endTimeStr = $end->format('H:i:s');

        $bookingConflictQuery = static::query()
            ->where('room_id', (string) $roomId)
            ->whereDate('booking_date', $dateStr)
            ->where('status', BookingDetailStatus::APPROVED)
            ->where('start_time', '<', $endTimeStr)
            ->where('end_time', '>', $startTimeStr);

        if ($excludeBookingId !== null) {
            $bookingConflictQuery->where('booking_id', '!=', $excludeBookingId);
        }

        if ($bookingConflictQuery->exists()) {
            return false;
        }

        $activeSessions = ScheduleSession::activeForRoomOnDate((string) $roomId, $dateStr);

        foreach ($activeSessions as $session) {
            $sessionStart = (string) ScheduleSession::padSeconds($session->effectiveStartTime());
            $sessionBlockedEnd = self::roundUpToBlock($session->effectiveEndTime()) . ':00';

            if ($sessionStart < $endTimeStr && $sessionBlockedEnd > $startTimeStr) {
                return false;
            }
        }

        return true;
    }

    public static function unavailableRangesForDate(string|int $roomId, Carbon $date, ?int $excludeBookingId = null): Collection
    {
        $ranges = collect();

        if ($date->isSunday()) {
            return $ranges->push(['start' => '00:00', 'end' => '23:59', 'type' => 'holiday']);
        }

        $dateStr = $date->toDateString();
        $activeSessions = ScheduleSession::activeForRoomOnDate((string) $roomId, $dateStr);

        foreach ($activeSessions as $session) {
            $ranges->push([
                'start' => substr($session->effectiveStartTime(), 0, 5),
                'end' => self::roundUpToBlock($session->effectiveEndTime()),
                'type' => 'section',
            ]);
        }

        $approvedBookingsQuery = static::where('room_id', (string) $roomId)
            ->whereDate('booking_date', $dateStr)
            ->where('status', BookingDetailStatus::APPROVED);

        if ($excludeBookingId !== null) {
            $approvedBookingsQuery->where('booking_id', '!=', $excludeBookingId);
        }

        $approvedBookings = $approvedBookingsQuery->get();

        foreach ($approvedBookings as $b) {
            $ranges->push([
                'start' => substr($b->start_time, 0, 5),
                'end' => substr($b->end_time, 0, 5),
                'type' => 'approved_booking',
            ]);
        }

        return $ranges;
    }

    public static function pendingRangesForDate(string|int $roomId, Carbon $date): Collection
    {
        $pendingBookings = static::where('room_id', (string) $roomId)
            ->whereDate('booking_date', $date->toDateString())
            ->where('status', BookingDetailStatus::PENDING)
            ->whereHas('booking', function ($q) {
                $q->whereIn('status', self::pendingParentStatuses());
            })
            ->get();

        $ranges = collect();
        foreach ($pendingBookings as $b) {
            $ranges->push([
                'start' => substr($b->start_time, 0, 5),
                'end' => substr($b->end_time, 0, 5),
                'type' => 'pending_booking',
            ]);
        }

        return $ranges;
    }

    public function pendingQueuePosition(): int
    {
        $earlierCount = static::query()
            ->where('room_id', $this->room_id)
            ->whereDate('booking_date', $this->bookingDateString())
            ->where('status', BookingDetailStatus::PENDING)
            ->where('start_time', '<', $this->end_time)
            ->where('end_time', '>', $this->start_time)
            ->where('booking_id', '<', $this->booking_id)
            ->whereHas('booking', function ($q) {
                $q->whereIn('status', self::pendingParentStatuses());
            })
            ->count();

        return $earlierCount + 1;
    }

    public function blockingQueueLock(): ?array
    {
        $blocker = static::with('booking.user')
            ->where('room_id', (string) $this->room_id)
            ->whereDate('booking_date', $this->bookingDateString())
            ->where('status', BookingDetailStatus::PENDING)
            ->where('start_time', '<', $this->end_time)
            ->where('end_time', '>', $this->start_time)
            ->where('booking_id', '<', $this->booking_id)
            ->whereHas('booking', function ($q) {
                $q->whereIn('status', self::pendingParentStatuses())
                  ->where('created_at', '>', now()->subHours(self::QUEUE_LOCK_HOURS));
            })
            ->orderBy('booking_id')
            ->first();

        if (! $blocker) {
            return null;
        }

        $requesterName = 'Pemohon Sebelumnya';
        if ($blocker->booking && $blocker->booking->requester_name) {
            $requesterName = $blocker->booking->requester_name;
        }

        return [
            'blocking_booking_id' => (int) $blocker->booking_id,
            'blocking_requester' => $requesterName,
            'locked_until' => $blocker->booking->created_at->copy()->addHours(self::QUEUE_LOCK_HOURS),
        ];
    }

    public static function lockRoomDate(string|int $roomId, string $dateStr): void
    {
        static::where('room_id', (string) $roomId)
            ->whereDate('booking_date', $dateStr)
            ->lockForUpdate()
            ->get();
    }

    private static function pendingParentStatuses(): array
    {
        return [
            BookingStatus::PENDING_KAPRODI,
            BookingStatus::PENDING_KALAB,
        ];
    }

    private function bookingDateString(): string
    {
        $date = $this->getAttribute('booking_date');
        if ($date instanceof \DateTimeInterface) {
            return $date->format('Y-m-d');
        }

        return (string) $date;
    }
}
