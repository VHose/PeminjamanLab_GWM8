<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Log;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, Notifiable;

    protected $table = 'user';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'study_program_id',
        'name',
        'email',
        'email_verified_at',
        'phone',
        'pic_or_instansi',
        'password',
        'is_active',
        'status',
    ];

    protected $attributes = [
        'study_program_id' => '00',
        'status' => 'active',
        'is_active' => true,
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (User $user) {
            if ($user->status !== 'pending' && is_null($user->email_verified_at)) {
                $user->email_verified_at = now();
            }
        });
    }

    /* ── Relationships ── */

    public function studyProgram(): BelongsTo
    {
        return $this->belongsTo(StudyProgram::class, 'study_program_id');
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_role', 'user_id', 'role_id')
            ->withPivot('period_id');
    }

    public function userRoles(): HasMany
    {
        return $this->hasMany(UserRole::class, 'user_id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class, 'user_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'user_id');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class, 'user_id');
    }

    /* ── Active Role Helpers (Per Periode) ── */

    private static int $roleCacheGeneration = 0;

    private array $cachedRoleNamesByPeriod = [];

    private int $cachedRoleNamesGen = -1;

    public static function flushRoleCache(): void
    {
        self::$roleCacheGeneration++;
    }

    public function refresh()
    {
        $this->cachedRoleNamesByPeriod = [];

        return parent::refresh();
    }

    public function activePeriodId(): ?int
    {
        return Period::activeId();
    }

    public function activeRoles(?int $periodId = null)
    {
        $targetPeriodId = $periodId ?? $this->activePeriodId();

        $query = $this->belongsToMany(Role::class, 'user_role', 'user_id', 'role_id')
            ->withPivot('period_id');

        if ($targetPeriodId !== null) {
            $query->wherePivot('period_id', $targetPeriodId);
        }

        return $query;
    }

    /**
     * Ambil daftar nama role user pada periode tertentu (di-cache per instance & di-reset saat role berubah).
     *
     * @return array<int, string>
     */
    public function getRoleNamesForPeriod(?int $periodId = null): array
    {
        if ($this->cachedRoleNamesGen !== self::$roleCacheGeneration) {
            $this->cachedRoleNamesByPeriod = [];
            $this->cachedRoleNamesGen = self::$roleCacheGeneration;
        }

        $targetPeriodId = $periodId ?? $this->activePeriodId();
        $cacheKey = $targetPeriodId === null ? 'all' : (string) $targetPeriodId;

        if (! array_key_exists($cacheKey, $this->cachedRoleNamesByPeriod)) {
            $names = $this->activeRoles($targetPeriodId)
                ->pluck('role.name')
                ->all();

            // Safety net: jika periode aktif belum memiliki akun Admin sama sekali di user_role,
            // pemegang role Admin aktif tetap mempertahankan akses Admin agar tidak terkunci dari panel admin.
            if ($targetPeriodId !== null && $this->is_active && ! in_array('Admin', $names, true)) {
                $activePeriodHasAdmin = UserRole::where('period_id', $targetPeriodId)
                    ->whereHas('role', fn ($r) => $r->where('name', 'Admin'))
                    ->exists();

                if (! $activePeriodHasAdmin && $this->roles()->where('role.name', 'Admin')->exists()) {
                    $names[] = 'Admin';
                }
            }

            $this->cachedRoleNamesByPeriod[$cacheKey] = $names;
        }

        return $this->cachedRoleNamesByPeriod[$cacheKey];
    }

    public function hasActiveRole(string ...$roleNames): bool
    {
        $assignedNames = $this->getRoleNamesForPeriod();

        foreach ($roleNames as $roleName) {
            if (in_array($roleName, $assignedNames, true)) {
                return true;
            }
        }

        // Jika user tidak punya role aktif pada periode ini, fallback sebagai Visitor
        if (in_array('Visitor', $roleNames, true) && empty($assignedNames)) {
            return true;
        }

        return false;
    }

    /** Backward-compat alias for middleware and existing code. */
    public function hasRole(string ...$roles): bool
    {
        return $this->hasActiveRole(...$roles);
    }

    public function isInternal(?int $periodId = null): bool
    {
        foreach ($this->getRoleNamesForPeriod($periodId) as $name) {
            if ($name !== 'Visitor') {
                return true;
            }
        }

        return false;
    }

    public function teachesSchedule(?Schedule $schedule): bool
    {
        if (! $schedule) {
            return false;
        }

        if ((string) $schedule->user_id === (string) $this->id) {
            return true;
        }

        $lecturerName = trim((string) ($schedule->lecturer?->name ?? ''));
        $myName = trim((string) $this->name);

        return $lecturerName !== '' && $myName !== '' && mb_strtolower($lecturerName) === mb_strtolower($myName);
    }

    public function canManageSchedule(?Schedule $schedule = null, ?iterable $siblingSchedules = null): bool
    {
        return $this->hasRole('Admin', 'Kepala_Lab', 'Staf_Lab');
    }

    /* ── Queued Auth Notifications (Non-Blocking SMTP) ── */

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new \App\Notifications\QueuedVerifyEmailNotification);
        static::scheduleQueueWorker();
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new \App\Notifications\QueuedResetPasswordNotification($token));
        static::scheduleQueueWorker();
    }

    /**
     * Ambil daftar user pemegang role tertentu pada periode aktif.
     */
    public static function activePeriodRoleHolders(string $roleName)
    {
        $activePeriodId = Period::activeId();

        return static::whereHas('roles', function ($q) use ($roleName, $activePeriodId) {
            $q->where('name', $roleName);
            if ($activePeriodId) {
                $q->where('user_role.period_id', $activePeriodId);
            }
        })->get();
    }

    /**
     * Jalankan paling banyak 1 background queue worker per request HTTP setelah respons terkirim
     * agar proses SMTP email tidak memblokir submit form / persetujuan.
     */
    public static function scheduleQueueWorker(): void
    {
        if (app()->runningUnitTests() || config('queue.default') !== 'database') {
            return;
        }

        if (app()->bound('queue.worker_scheduled')) {
            return;
        }
        app()->instance('queue.worker_scheduled', true);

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

    /* ── Visitor ID Generation ── */

    public static function generateVisitorId(): string
    {
        $last = static::where('id', 'like', 'V%')
            ->selectRaw("MAX(CAST(SUBSTR(id, 2) AS UNSIGNED)) as max_num")
            ->value('max_num');

        $next = ($last ?? 0) + 1;

        return 'V' . str_pad($next, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Mengecek apakah akun visitor ini belum memverifikasi email dan sudah melewati batas 24 jam.
     */
    public function isExpiredUnverifiedVisitor(): bool
    {
        if ($this->isInternal()) {
            return false;
        }

        if ($this->hasVerifiedEmail()) {
            return false;
        }

        if ($this->created_at === null) {
            return false;
        }

        return $this->created_at->lte(now()->subHours(24));
    }

    /**
     * Menghapus permanen akun visitor yang belum memverifikasi email melewati batas waktu 24 jam.
     */
    public static function purgeExpiredUnverifiedVisitors(): int
    {
        $expiredIds = static::query()
            ->whereNull('email_verified_at')
            ->where('created_at', '<=', now()->subHours(24))
            ->whereDoesntHave('bookings')
            ->whereDoesntHave('schedules')
            ->whereDoesntHave('userRoles', function ($q) {
                $q->whereHas('role', fn ($rq) => $rq->where('name', '!=', 'Visitor'));
            })
            ->pluck('id')
            ->all();

        if (empty($expiredIds)) {
            return 0;
        }

        UserRole::whereIn('user_id', $expiredIds)->delete();

        return static::whereIn('id', $expiredIds)->delete();
    }
}
