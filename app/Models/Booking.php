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
        return $this->belongsTo(User::class, 'user_id');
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
        return $this->status?->label() ?? 'Tidak Diketahui';
    }

    public function getTypeLabelAttribute(): string
    {
        return BookingType::label((int) ($this->type ?? 0));
    }

    public function getRequesterNameAttribute(): string
    {
        return $this->pic_name ?? $this->user?->name ?? '-';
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
