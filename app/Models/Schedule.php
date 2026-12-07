<?php

namespace App\Models;

use App\Enums\ScheduleType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Schedule extends Model
{
    public const DEACTIVATED_NOTE = 'Kelas dinonaktifkan';

    protected $table = 'schedule';

    protected $attributes = [
        'sks' => '0',
    ];

    protected $fillable = [
        'period_id',
        'course_id',
        'class_code',
        'type',
        'day_of_week',
        'user_id',
        'room_id',
        'start_time',
        'end_time',
        'notes',
        'sks',
    ];

    protected function casts(): array
    {
        return [
            'type' => ScheduleType::class,
            'day_of_week' => 'integer',
        ];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class, 'period_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id');
    }

    public function lecturer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(ScheduleSession::class, 'schedule_id');
    }

    public function isDeactivated(): bool
    {
        $notes = $this->notes;
        if ($notes === null) {
            $notes = '';
        }

        return trim((string) $notes) === self::DEACTIVATED_NOTE;
    }

    public function displayCourseName(?bool $courseHasBothTypes = null): string
    {
        $rawName = '';
        if ($this->course && $this->course->name) {
            $rawName = trim((string) $this->course->name);
        }

        if ($rawName === '') {
            return 'Kuliah';
        }

        if ($this->type instanceof ScheduleType) {
            $typeInt = $this->type->value;
        } else {
            $typeInt = (int) $this->type;
        }

        $mainTitle = $rawName;
        $gabungSuffix = '';
        if (preg_match('/^(.*?)\s*(\(Gabung\b.*\))$/iu', $rawName, $m)) {
            $mainTitle = trim($m[1]);
            $gabungSuffix = $m[2];
        }

        if ($typeInt === ScheduleType::PRACTICUM->value) {
            if (preg_match('/\(Teori\)/iu', $mainTitle)) {
                $mainTitle = (string) preg_replace('/\(Teori\)/iu', '(Praktikum)', $mainTitle);
            } elseif (! preg_match('/\(Praktikum\)/iu', $mainTitle)) {
                $mainTitle .= ' (Praktikum)';
            }

            if ($gabungSuffix !== '') {
                $gabungSuffix = (string) preg_replace('/\(T\)/u', '(P)', $gabungSuffix);
            }
        } else {
            if (preg_match('/\(Praktikum\)/iu', $mainTitle)) {
                $mainTitle = (string) preg_replace('/\(Praktikum\)/iu', '(Teori)', $mainTitle);
                if ($gabungSuffix !== '') {
                    $gabungSuffix = (string) preg_replace('/\(P\)/u', '(T)', $gabungSuffix);
                }
            } elseif (! preg_match('/\(Teori\)/iu', $mainTitle)) {
                if ($courseHasBothTypes !== null) {
                    $hasBoth = $courseHasBothTypes;
                } else {
                    $hasBoth = static::where('period_id', $this->period_id)
                        ->where('course_id', $this->course_id)
                        ->where('type', ScheduleType::PRACTICUM->value)
                        ->exists();
                }

                if ($hasBoth) {
                    $mainTitle .= ' (Teori)';
                }
            }
        }

        if ($gabungSuffix !== '') {
            return "{$mainTitle} {$gabungSuffix}";
        }

        return $mainTitle;
    }

    public function combinedSchedules()
    {
        return static::with(['course', 'lecturer', 'room'])
            ->where('period_id', $this->period_id)
            ->where('day_of_week', $this->day_of_week)
            ->where('room_id', $this->room_id)
            ->where('start_time', $this->start_time)
            ->where('end_time', $this->end_time)
            ->orderBy('id')
            ->get();
    }
}
