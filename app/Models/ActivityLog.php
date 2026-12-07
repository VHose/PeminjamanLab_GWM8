<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    protected $table = 'activity_log';

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'created_at';

    protected $keyType = 'string';

    protected $fillable = [
        'created_at',
        'user_id',
        'action',
        'subject_type',
        'subject_id',
        'description',
        'ip_address',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function getCreatedAtAttribute($value)
    {
        if (! $value) {
            return null;
        }

        return Carbon::parse($value);
    }

    public static function record(
        ?string $userId,
        string $action,
        string $subjectType,
        string|int $subjectId,
        ?string $description = null,
        ?string $ipAddress = null
    ): self {
        $timestamp = Carbon::now()->format('Y-m-d H:i:s.u');

        while (static::where('created_at', $timestamp)->exists()) {
            $timestamp = Carbon::parse($timestamp)->addMicroseconds(1)->format('Y-m-d H:i:s.u');
        }

        $truncatedDescription = null;
        if ($description !== null) {
            $truncatedDescription = substr($description, 0, 255);
        }

        $resolvedIp = $ipAddress;
        if ($resolvedIp === null && request()) {
            $resolvedIp = request()->ip();
        }

        return static::create([
            'created_at' => $timestamp,
            'user_id' => $userId,
            'action' => substr($action, 0, 30),
            'subject_type' => substr($subjectType, 0, 30),
            'subject_id' => substr((string) $subjectId, 0, 30),
            'description' => $truncatedDescription,
            'ip_address' => $resolvedIp,
        ]);
    }
}
