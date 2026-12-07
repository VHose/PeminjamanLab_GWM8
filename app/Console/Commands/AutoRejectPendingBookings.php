<?php

namespace App\Console\Commands;

use App\Enums\BookingDetailStatus;
use App\Enums\BookingStatus;
use App\Models\ActivityLog;
use App\Models\Booking;
use Illuminate\Console\Command;

class AutoRejectPendingBookings extends Command
{
    protected $signature = 'bookings:auto-reject';

    protected $description = 'Reject pending bookings whose earliest room slot is within two days (H-2).';

    public function handle(): int
    {
        $reason = 'Ditolak otomatis sistem karena belum diproses sampai batas waktu H-2.';

        Booking::query()
            ->whereIn('status', [BookingStatus::PENDING_KAPRODI, BookingStatus::PENDING_KALAB])
            ->with(['details', 'user'])
            ->get()
            ->filter(function (Booking $booking) {
                $earliestDetail = $booking->details
                    ->sortBy(function ($d) {
                        return $d->start_datetime;
                    })
                    ->first();

                if (! $earliestDetail) {
                    return false;
                }

                if ($booking->user && $booking->user->isInternal()) {
                    return now()->gte($earliestDetail->start_datetime);
                }

                return $earliestDetail->booking_date->copy()->startOfDay()->lt(now()->startOfDay()->addDays(2));
            })
            ->each(function (Booking $booking) use ($reason): void {
                $booking->update([
                    'status' => BookingStatus::REJECTED,
                    'notes' => $reason,
                ]);

                $booking->details()
                    ->where('status', BookingDetailStatus::PENDING)
                    ->update([
                        'status' => BookingDetailStatus::REJECTED,
                    ]);

                ActivityLog::record(null, 'auto_reject', 'booking', (string) $booking->id, $reason);

                $booking->notifyFinalResult();

                $this->info("Booking #{$booking->id} berhasil di-reject otomatis.");
            });

        return self::SUCCESS;
    }
}
