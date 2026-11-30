<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Period;
use App\Models\User;
use App\Notifications\BookingApprovedByKaprodiNotification;
use App\Notifications\BookingFinalResultNotification;
use App\Notifications\BookingSubmittedRequesterNotification;
use App\Notifications\NewBookingSubmittedNotification;
use App\Notifications\RescheduleBookingSubmittedNotification;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    private static ?int $workerScheduledAppHash = null;

    /** @var array<string, \Illuminate\Database\Eloquent\Collection<int, User>> */
    private static array $roleUsersCache = [];

    private static ?int $roleUsersCacheAppHash = null;

    /**
     * Jadwalkan paling banyak 1 background queue worker per HTTP request (setelah response selesai),
     * sehingga submit form multi-ruangan / approval / registrasi tidak tertahan proses spawn atau SMTP.
     */
    public static function scheduleQueueWorker(): void
    {
        if (app()->runningUnitTests() || config('queue.default') !== 'database') {
            return;
        }

        $appHash = spl_object_id(app());
        if (self::$workerScheduledAppHash === $appHash) {
            return;
        }
        self::$workerScheduledAppHash = $appHash;

        app()->terminating(function () {
            try {
                $php = PHP_BINARY;
                $artisan = base_path('artisan');
                if (PHP_OS_FAMILY === 'Windows') {
                    $desc = [
                        0 => ['file', 'NUL', 'r'],
                        1 => ['file', 'NUL', 'w'],
                        2 => ['file', 'NUL', 'w'],
                    ];
                    $cmd = "cmd /c start \"\" /B \"{$php}\" \"{$artisan}\" queue:work database --stop-when-empty --max-time=60";
                    $proc = @proc_open($cmd, $desc, $pipes);
                    if (is_resource($proc)) {
                        @proc_close($proc);
                    }
                } else {
                    @exec('php "' . $artisan . '" queue:work database --stop-when-empty --max-time=60 > /dev/null 2>&1 &');
                }
            } catch (\Throwable $e) {
                Log::warning('Gagal menjalankan background queue worker: ' . $e->getMessage());
            }
        });
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    private function getUsersByRoleForActivePeriod(string $roleName)
    {
        $appHash = spl_object_id(app());
        if (self::$roleUsersCacheAppHash !== $appHash) {
            self::$roleUsersCache = [];
            self::$roleUsersCacheAppHash = $appHash;
        }

        $activePeriodId = Period::activeId();
        $cacheKey = $roleName . '|' . ($activePeriodId ?? 'null');

        if (! isset(self::$roleUsersCache[$cacheKey])) {
            self::$roleUsersCache[$cacheKey] = User::whereHas('roles', function ($q) use ($roleName, $activePeriodId) {
                $q->where('name', $roleName);
                if ($activePeriodId) {
                    $q->where('user_role.period_id', $activePeriodId);
                }
            })->get();
        }

        return self::$roleUsersCache[$cacheKey];
    }

    private function runAsync(callable $callback): void
    {
        if (app()->runningUnitTests()) {
            $callback();
            return;
        }

        try {
            $callback();
        } finally {
            self::scheduleQueueWorker();
        }
    }

    public function notifyNewBooking(Booking $booking): void
    {
        $this->runAsync(function () use ($booking) {
            try {
                $kaprodis = $this->getUsersByRoleForActivePeriod('Kepala_Prodi');

                foreach ($kaprodis as $kaprodi) {
                    $kaprodi->notify(new NewBookingSubmittedNotification($booking));
                }

                $requester = $booking->requester;
                if ($requester && $requester->email) {
                    $requester->notify(new BookingSubmittedRequesterNotification($booking));
                }
            } catch (\Throwable $e) {
                Log::error('Gagal mengirim email pengajuan baru: ' . $e->getMessage(), ['booking_id' => $booking->id]);
            }
        });
    }

    public function notifyKaprodiApproved(Booking $booking): void
    {
        $this->runAsync(function () use ($booking) {
            try {
                $kalabs = $this->getUsersByRoleForActivePeriod('Kepala_Lab');

                foreach ($kalabs as $kalab) {
                    $kalab->notify(new BookingApprovedByKaprodiNotification($booking));
                }
            } catch (\Throwable $e) {
                Log::error('Gagal mengirim email persetujuan Kaprodi ke Kalab: ' . $e->getMessage(), ['booking_id' => $booking->id]);
            }
        });
    }

    public function notifyRescheduleSubmitted(Booking $booking): void
    {
        $this->runAsync(function () use ($booking) {
            try {
                $kalabs = $this->getUsersByRoleForActivePeriod('Kepala_Lab');

                foreach ($kalabs as $kalab) {
                    $kalab->notify(new RescheduleBookingSubmittedNotification($booking));
                }

                $requester = $booking->requester;
                if ($requester && $requester->email) {
                    $requester->notify(new BookingSubmittedRequesterNotification($booking));
                }
            } catch (\Throwable $e) {
                Log::error('Gagal mengirim email ubah jadwal: ' . $e->getMessage(), ['booking_id' => $booking->id]);
            }
        });
    }

    public function notifyFinalResult(Booking $booking): void
    {
        $this->runAsync(function () use ($booking) {
            try {
                $requester = $booking->requester;
                if ($requester && $requester->email) {
                    $requester->notify(new BookingFinalResultNotification($booking));
                }
            } catch (\Throwable $e) {
                Log::error('Gagal mengirim email hasil akhir ke peminjam: ' . $e->getMessage(), ['booking_id' => $booking->id]);
            }
        });
    }
}
