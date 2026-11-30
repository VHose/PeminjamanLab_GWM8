<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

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

    private ?int $cachedRoleNamesAppHash = null;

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
     * Ambil daftar nama role user pada periode tertentu dengan memoization per-request.
     *
     * @return array<int, string>
     */
    public function getRoleNamesForPeriod(?int $periodId = null): array
    {
        $appHash = spl_object_id(app());
        if ($this->cachedRoleNamesAppHash !== $appHash || $this->cachedRoleNamesGen !== self::$roleCacheGeneration) {
            $this->cachedRoleNamesByPeriod = [];
            $this->cachedRoleNamesAppHash = $appHash;
            $this->cachedRoleNamesGen = self::$roleCacheGeneration;
        }

        $targetPeriodId = $periodId ?? $this->activePeriodId();
        $cacheKey = $targetPeriodId === null ? 'all' : (string) $targetPeriodId;

        if (! array_key_exists($cacheKey, $this->cachedRoleNamesByPeriod)) {
            $this->cachedRoleNamesByPeriod[$cacheKey] = $this->activeRoles($targetPeriodId)
                ->pluck('role.name')
                ->all();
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

    public function canManageSchedule(?Schedule $schedule, ?iterable $siblingSchedules = null): bool
    {
        if ($this->hasRole('Admin', 'Kepala_Lab', 'Staf_Lab')) {
            return true;
        }

        if ($schedule && $this->hasRole('Dosen', 'Kepala_Prodi')) {
            if ($this->teachesSchedule($schedule)) {
                return true;
            }

            $siblings = $siblingSchedules ?? $schedule->combinedSchedules();
            foreach ($siblings as $sib) {
                if ($sib instanceof Schedule && $this->teachesSchedule($sib)) {
                    return true;
                }
            }
        }

        return false;
    }

    /* ── Queued Auth Notifications (Non-Blocking SMTP) ── */

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new \App\Notifications\QueuedVerifyEmailNotification);
        \App\Services\NotificationService::scheduleQueueWorker();
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new \App\Notifications\QueuedResetPasswordNotification($token));
        \App\Services\NotificationService::scheduleQueueWorker();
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
}
