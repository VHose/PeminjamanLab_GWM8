<?php

namespace App\Models;

use App\Models\Concerns\HasCompositePrimaryKey;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserRole extends Model
{
    use HasCompositePrimaryKey;

    public const TENURE_ROLES = ['Kepala_Lab', 'Kepala_Prodi', 'Staf_Lab'];

    protected $table = 'user_role';

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = ['user_id', 'role_id'];

    protected $fillable = [
        'user_id',
        'role_id',
        'start_date',
        'end_date',
    ];

    protected static function booted(): void
    {
        static::saving(function (UserRole $userRole): void {
            $roleName = $userRole->role?->name
                ?? Role::where('id', $userRole->role_id)->value('name');

            if ($roleName === 'Admin') {
                $userRole->start_date = null;
                $userRole->end_date = null;
            }
        });

        static::saved(static function (): void {
            User::flushRoleCache();
        });

        static::deleted(static function (): void {
            User::flushRoleCache();
        });
    }

    protected function casts(): array
    {
        return [
            'role_id' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    public function getRouteKey(): string
    {
        return "{$this->user_id}~{$this->role_id}";
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        if (is_string($value) && preg_match('/^(.+)~(\d+)$/', $value, $matches)) {
            return $this->where('user_id', $matches[1])
                ->where('role_id', (int) $matches[2])
                ->first();
        }

        return null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public static function requiresTenureDates(?string $roleName): bool
    {
        if ($roleName === null) {
            return false;
        }

        return in_array($roleName, self::TENURE_ROLES, true);
    }

    public function scopeActiveOn(Builder $query, ?CarbonInterface $date = null): Builder
    {
        $dateStr = ($date ?? Carbon::now())->toDateString();

        return $query->where(function (Builder $outer) use ($dateStr): void {
            $outer->whereHas('role', function (Builder $rq): void {
                $rq->where('name', 'Admin');
            })->orWhere(function (Builder $dated) use ($dateStr): void {
                self::applyActiveDateRange($dated, $dateStr);
            });
        });
    }

    /**
     * Sumber tunggal aturan masa jabatan: start_date <= tanggal <= end_date (NULL = tak terbatas).
     */
    public static function applyActiveDateRange($query, string $dateStr, string $columnPrefix = ''): void
    {
        $query->where(function ($s) use ($dateStr, $columnPrefix): void {
            $s->whereNull($columnPrefix . 'start_date')
                ->orWhereDate($columnPrefix . 'start_date', '<=', $dateStr);
        })->where(function ($e) use ($dateStr, $columnPrefix): void {
            $e->whereNull($columnPrefix . 'end_date')
                ->orWhereDate($columnPrefix . 'end_date', '>=', $dateStr);
        });
    }

    public function tenureStatus(?CarbonInterface $date = null): string
    {
        $roleName = $this->role?->name;
        if ($roleName === 'Admin') {
            return 'permanent';
        }

        if ($this->start_date === null && $this->end_date === null) {
            return 'permanent';
        }

        $todayStr = ($date ?? Carbon::now())->toDateString();

        if ($this->start_date !== null && $this->start_date->toDateString() > $todayStr) {
            return 'upcoming';
        }

        if ($this->end_date !== null && $this->end_date->toDateString() < $todayStr) {
            return 'expired';
        }

        return 'active';
    }

    public function isActiveOn(?CarbonInterface $date = null): bool
    {
        return in_array($this->tenureStatus($date), ['active', 'permanent'], true);
    }
}
