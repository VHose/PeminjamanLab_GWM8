<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Period extends Model
{
    protected $table = 'period';

    private static ?int $cachedActiveId = null;

    private static bool $activeIdLoaded = false;

    private static ?int $activeIdAppHash = null;

    protected $fillable = [
        'name',
        'start_date',
        'end_date',
        'uts_start',
        'uts_end',
        'uas_start',
        'uas_end',
        'is_active',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => static::flushActiveCache());
        static::deleted(fn () => static::flushActiveCache());
    }

    public static function activeId(): ?int
    {
        $appHash = spl_object_id(app());
        if (! self::$activeIdLoaded || self::$activeIdAppHash !== $appHash) {
            $val = static::where('is_active', true)->value('id');
            self::$cachedActiveId = $val !== null ? (int) $val : null;
            self::$activeIdLoaded = true;
            self::$activeIdAppHash = $appHash;
        }

        return self::$cachedActiveId;
    }

    public static function flushActiveCache(): void
    {
        self::$activeIdLoaded = false;
        self::$cachedActiveId = null;
        User::flushRoleCache();
    }

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'uts_start' => 'date',
            'uts_end' => 'date',
            'uas_start' => 'date',
            'uas_end' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function holidays(): HasMany
    {
        return $this->hasMany(PeriodHoliday::class, 'period_id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class, 'period_id');
    }

    public function userRoles(): HasMany
    {
        return $this->hasMany(UserRole::class, 'period_id');
    }
}
