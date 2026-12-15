<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Log;

class User extends Authenticatable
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
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function studyProgram(): BelongsTo
    {
        return $this->belongsTo(StudyProgram::class, 'study_program_id');
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_role', 'user_id', 'role_id')
            ->withPivot(['start_date', 'end_date']);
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

    private static int $roleCacheGeneration = 0;

    private array $cachedRoleNamesByDate = [];

    private int $cachedRoleNamesGen = -1;

    public static function flushRoleCache(): void
    {
        self::$roleCacheGeneration++;
    }

    public function refresh()
    {
        $this->cachedRoleNamesByDate = [];

        return parent::refresh();
    }

    public function activePeriodId(): ?int
    {
        return Period::activeId();
    }

    public function activeRoles(?CarbonInterface $onDate = null): BelongsToMany
    {
        $dateStr = ($onDate ?? Carbon::now())->toDateString();

        return $this->belongsToMany(Role::class, 'user_role', 'user_id', 'role_id')
            ->withPivot(['start_date', 'end_date'])
            ->where(function ($outer) use ($dateStr): void {
                $outer->where('role.name', 'Admin')
                    ->orWhere(function ($dated) use ($dateStr): void {
                        $dated->where(function ($s) use ($dateStr): void {
                            $s->whereNull('user_role.start_date')
                                ->orWhereDate('user_role.start_date', '<=', $dateStr);
                        })->where(function ($e) use ($dateStr): void {
                            $e->whereNull('user_role.end_date')
                                ->orWhereDate('user_role.end_date', '>=', $dateStr);
                        });
                    });
            });
    }

    public function getActiveRoleNames(?CarbonInterface $onDate = null): array
    {
        if ($this->cachedRoleNamesGen !== self::$roleCacheGeneration) {
            $this->cachedRoleNamesByDate = [];
            $this->cachedRoleNamesGen = self::$roleCacheGeneration;
        }

        if (! $this->is_active && $this->status === 'rejected') {
            return [];
        }

        $dateStr = ($onDate ?? Carbon::now())->toDateString();

        if (! array_key_exists($dateStr, $this->cachedRoleNamesByDate)) {
            $this->cachedRoleNamesByDate[$dateStr] = $this->activeRoles($onDate)
                ->pluck('role.name')
                ->all();
        }

        return $this->cachedRoleNamesByDate[$dateStr];
    }

    public function getRoleNamesForPeriod(?int $periodId = null): array
    {
        return $this->getActiveRoleNames();
    }

    public function hasActiveRole(string ...$roleNames): bool
    {
        $assignedNames = $this->getActiveRoleNames();

        foreach ($roleNames as $roleName) {
            if (in_array($roleName, $assignedNames, true)) {
                return true;
            }
        }

        if (in_array('Visitor', $roleNames, true) && empty($assignedNames)) {
            return true;
        }

        return false;
    }

    public function hasRole(string ...$roles): bool
    {
        return $this->hasActiveRole(...$roles);
    }

    public function isInternal(?int $periodId = null): bool
    {
        foreach ($this->getActiveRoleNames() as $name) {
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

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new \App\Notifications\QueuedResetPasswordNotification($token));
        static::scheduleQueueWorker();
    }

    public static function activeRoleHolders(string $roleName, ?CarbonInterface $onDate = null)
    {
        $targetDate = $onDate ?? Carbon::now();

        return static::where('is_active', true)
            ->whereHas('userRoles', function ($q) use ($roleName, $targetDate): void {
                $q->whereHas('role', function ($rq) use ($roleName): void {
                    $rq->where('name', $roleName);
                })->activeOn($targetDate);
            })
            ->get();
    }

    public static function activePeriodRoleHolders(string $roleName)
    {
        return static::activeRoleHolders($roleName);
    }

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

    public static function generateVisitorId(): string
    {
        $last = static::where('id', 'like', 'V%')
            ->selectRaw("MAX(CAST(SUBSTR(id, 2) AS UNSIGNED)) as max_num")
            ->value('max_num');

        $next = 1;
        if ($last !== null) {
            $next = (int) $last + 1;
        }

        return 'V' . str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    }
}
