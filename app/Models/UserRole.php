<?php

namespace App\Models;

use App\Models\Concerns\HasCompositePrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserRole extends Model
{
    use HasCompositePrimaryKey;

    protected $table = 'user_role';

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = ['user_id', 'role_id', 'period_id'];

    protected $fillable = [
        'user_id',
        'role_id',
        'period_id',
    ];

    protected static function booted(): void
    {
        static::saved(static function () {
            User::flushRoleCache();
        });
        static::deleted(static function () {
            User::flushRoleCache();
        });
    }

    protected function casts(): array
    {
        return [
            'role_id' => 'integer',
            'period_id' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class, 'period_id');
    }
}
