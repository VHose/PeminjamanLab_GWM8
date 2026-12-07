<?php

namespace App\Models;

use App\Constants\BookingType;
use App\Enums\BookingStatus;
use App\Notifications\BookingApprovedByKaprodiNotification;
use App\Notifications\BookingFinalResultNotification;
use App\Notifications\BookingSubmittedRequesterNotification;
use App\Notifications\NewBookingSubmittedNotification;
use App\Notifications\RescheduleBookingSubmittedNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Log;

class Booking extends Model
{
    protected $table = 'booking';

    protected $fillable = [
        'user_id',
        'parent_booking_id',
        'type',
        'pic_name',
        'requester_name',
        'pic_phone',
        'purpose',
        'status',
        'decision_note',
        'notes',
    ];

    public function setRequesterNameAttribute($value): void
    {
        $this->attributes['pic_name'] = $value;
    }

    public function setNotesAttribute($value): void
    {
        $this->attributes['decision_note'] = $value;
    }

    public function getNotesAttribute(): ?string
    {
        return $this->decision_note;
    }

    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function requester(): BelongsTo
    {
        return $this->user();
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_booking_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_booking_id');
    }

    public function details(): HasMany
    {
        return $this->hasMany(BookingDetail::class, 'booking_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(BookingAttachment::class, 'booking_id');
    }

    public function getStatusLabelAttribute(): string
    {
        if ($this->status !== null) {
            return $this->status->label();
        }

        return 'Tidak Diketahui';
    }

    public function getTypeLabelAttribute(): string
    {
        $type = 0;
        if ($this->type !== null) {
            $type = (int) $this->type;
        }

        return BookingType::label($type);
    }

    public function getRequesterNameAttribute(): string
    {
        if ($this->pic_name !== null && $this->pic_name !== '') {
            return $this->pic_name;
        }

        if ($this->user && $this->user->name) {
            return $this->user->name;
        }

        return '-';
    }

    public function statusValue(): int
    {
        if ($this->status instanceof BookingStatus) {
            return $this->status->value;
        }

        return (int) $this->status;
    }

    public function earliestDetail(): ?BookingDetail
    {
        if ($this->relationLoaded('details')) {
            return $this->details->sortBy('start_datetime')->first();
        }

        return $this->details()
            ->orderBy('booking_date')
            ->orderBy('start_time')
            ->first();
    }

    public function rescheduleParentId(): ?int
    {
        $type = 0;
        if ($this->type !== null) {
            $type = (int) $this->type;
        }

        if ($type === BookingType::RESCHEDULE) {
            return $this->parent_booking_id;
        }

        return null;
    }

    public function isWithinVisitorH2Window(BookingDetail $firstDetail): bool
    {
        return $firstDetail->booking_date->copy()->startOfDay()->lt(now()->startOfDay()->addDays(2));
    }

    public function canBeChangedBy(User $user): bool
    {
        if ((string) $this->user_id !== (string) $user->id) {
            return false;
        }

        if ($this->statusValue() !== BookingStatus::APPROVED->value) {
            return false;
        }

        $firstDetail = $this->earliestDetail();
        if (! $firstDetail) {
            return false;
        }

        if ($user->isInternal()) {
            return \Carbon\Carbon::parse($firstDetail->start_datetime)->gt(now());
        }

        return ! $this->isWithinVisitorH2Window($firstDetail);
    }

    public function canBeCancelledBy(User $user): bool
    {
        if ((string) $this->user_id !== (string) $user->id) {
            return false;
        }

        $statusVal = $this->statusValue();
        if (! in_array($statusVal, [BookingStatus::PENDING_KAPRODI->value, BookingStatus::PENDING_KALAB->value, BookingStatus::APPROVED->value], true)) {
            return false;
        }

        $firstDetail = $this->earliestDetail();
        if (! $firstDetail) {
            return true;
        }

        if ($statusVal === BookingStatus::APPROVED->value) {
            if ($user->isInternal()) {
                return \Carbon\Carbon::parse($firstDetail->start_datetime)->gt(now());
            }

            return ! $this->isWithinVisitorH2Window($firstDetail);
        }

        return now()->lt(\Carbon\Carbon::parse($firstDetail->start_datetime));
    }

    public function notifyNewSubmission(): void
    {
        $kaprodis = User::activePeriodRoleHolders('Kepala_Prodi');
        $this->sendEmailTo($kaprodis, new NewBookingSubmittedNotification($this), 'email pengajuan baru');

        if ($this->requester && $this->requester->email) {
            $this->sendEmailTo([$this->requester], new BookingSubmittedRequesterNotification($this), 'email konfirmasi pemohon');
        }
    }

    public function notifyKaprodiApproved(): void
    {
        $kalabs = User::activePeriodRoleHolders('Kepala_Lab');
        $this->sendEmailTo($kalabs, new BookingApprovedByKaprodiNotification($this), 'email persetujuan Kaprodi ke Kalab');
    }

    public function notifyRescheduleSubmission(): void
    {
        $kalabs = User::activePeriodRoleHolders('Kepala_Lab');
        $this->sendEmailTo($kalabs, new RescheduleBookingSubmittedNotification($this), 'email ubah jadwal ke Kalab');

        if ($this->requester && $this->requester->email) {
            $this->sendEmailTo([$this->requester], new BookingSubmittedRequesterNotification($this), 'email konfirmasi ubah jadwal');
        }
    }

    public function notifyFinalResult(): void
    {
        if ($this->requester && $this->requester->email) {
            $this->sendEmailTo([$this->requester], new BookingFinalResultNotification($this), 'email hasil akhir ke peminjam');
        }
    }

    private function sendEmailTo(iterable $recipients, object $notification, string $errorContext): void
    {
        try {
            foreach ($recipients as $recipient) {
                $recipient->notify($notification);
            }
        } catch (\Throwable $e) {
            Log::error("Gagal mengirim {$errorContext}: " . $e->getMessage(), [
                'booking_id' => $this->id,
            ]);
        } finally {
            User::scheduleQueueWorker();
        }
    }
}
