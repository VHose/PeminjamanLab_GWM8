<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\RateLimiter;

class TemporaryUser extends Model implements MustVerifyEmail
{
    use Notifiable;

    public const EXPIRE_HOURS = 24;

    public const IP_COOLDOWN_SECONDS = 60;

    public const MAX_PENDING_PER_IP = 3;

    protected $table = 'temporary_user';

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'created_at';

    protected $keyType = 'string';

    protected $fillable = [
        'created_at',
        'name',
        'email',
        'phone',
        'pic_or_instansi',
        'password',
        'ip_address',
    ];

    protected $hidden = [
        'password',
    ];

    protected static function booted(): void
    {
        static::creating(function (TemporaryUser $model): void {
            if (empty($model->created_at)) {
                $model->created_at = self::nextCreatedAt();
            } else {
                $model->created_at = Carbon::parse($model->created_at)->format('Y-m-d H:i:s.u');
            }
        });
    }

    public static function nextCreatedAt(): string
    {
        $timestamp = Carbon::now()->format('Y-m-d H:i:s.u');

        while (static::where('created_at', $timestamp)->exists()) {
            $timestamp = Carbon::parse($timestamp)->addMicrosecond()->format('Y-m-d H:i:s.u');
        }

        return $timestamp;
    }

    public function createdAtCarbon(): Carbon
    {
        return Carbon::parse($this->created_at);
    }

    public function expiresAtCarbon(): Carbon
    {
        return $this->createdAtCarbon()->copy()->addHours(self::EXPIRE_HOURS);
    }

    public function isExpired(): bool
    {
        if (empty($this->created_at)) {
            return false;
        }

        return $this->expiresAtCarbon()->lte(now());
    }

    public static function purgeExpired(): int
    {
        $cutoff = now()->subHours(self::EXPIRE_HOURS)->format('Y-m-d H:i:s.u');

        return static::query()
            ->where('created_at', '<=', $cutoff)
            ->delete();
    }

    public function hasVerifiedEmail(): bool
    {
        return false;
    }

    public function markEmailAsVerified(): bool
    {
        return false;
    }

    public function getEmailForVerification(): string
    {
        return (string) $this->email;
    }

    public function verificationRouteId(): string
    {
        return (string) preg_replace('/\D/', '', (string) $this->created_at);
    }

    public static function findByVerificationId(string $id): ?self
    {
        $decoded = urldecode($id);
        $candidates = [$decoded];

        if (preg_match('/^\d{20}$/', $decoded)) {
            $candidates[] = sprintf(
                '%s-%s-%s %s:%s:%s.%s',
                substr($decoded, 0, 4),
                substr($decoded, 4, 2),
                substr($decoded, 6, 2),
                substr($decoded, 8, 2),
                substr($decoded, 10, 2),
                substr($decoded, 12, 2),
                substr($decoded, 14, 6)
            );
        } elseif (preg_match('/^\d{14}$/', $decoded)) {
            $candidates[] = sprintf(
                '%s-%s-%s %s:%s:%s.000000',
                substr($decoded, 0, 4),
                substr($decoded, 4, 2),
                substr($decoded, 6, 2),
                substr($decoded, 8, 2),
                substr($decoded, 10, 2),
                substr($decoded, 12, 2)
            );
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}(\.\d+)?$/', $decoded)) {
            try {
                $candidates[] = Carbon::parse($decoded)->format('Y-m-d H:i:s.u');
            } catch (\Throwable) {
            }
        }

        return static::whereIn('created_at', array_values(array_unique($candidates)))->first();
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new \App\Notifications\QueuedVerifyEmailNotification);
        User::scheduleQueueWorker();
    }

    public function resendRateLimiterKey(): string
    {
        return 'verify-resend:' . sha1((string) $this->email);
    }

    public function hitResendCooldown(): void
    {
        RateLimiter::hit($this->resendRateLimiterKey(), self::IP_COOLDOWN_SECONDS);
    }

    public function canResendNow(): bool
    {
        return ! RateLimiter::tooManyAttempts($this->resendRateLimiterKey(), 1);
    }

    public function secondsUntilResend(): int
    {
        return (int) RateLimiter::availableIn($this->resendRateLimiterKey());
    }
}
