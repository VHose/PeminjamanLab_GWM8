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
        return trim((string) ($this->notes ?? '')) === self::DEACTIVATED_NOTE;
    }

    /**
     * Menghasilkan nama mata kuliah sesuai tipe jadwal (Teori vs Praktikum) dan data hasil import:
     * - Jika type = Praktikum (1): pastikan berlabel "(Praktikum)" (dan "(P)" pada info Gabung bila ada).
     * - Jika type = Teori (0):
     *   - Bila course.name terlanjur menyimpan "(Praktikum)" akibat tertimpa baris praktikum saat import,
     *     ubah menjadi "(Teori)" (serta "(P)" -> "(T)" pada info Gabung).
     *   - Bila mata kuliah yang sama pada periode tersebut memiliki kelas Teori sekaligus Praktikum,
     *     tampilkan "(Teori)" pada kelas teori; bila murni teori saja (tanpa kelas praktikum), tampilkan apa adanya.
     */
    public function displayCourseName(?bool $courseHasBothTypes = null): string
    {
        $rawName = trim((string) ($this->course?->name ?? ''));
        if ($rawName === '') {
            return 'Kuliah';
        }

        $typeInt = $this->type instanceof ScheduleType ? $this->type->value : (int) $this->type;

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
                $hasBoth = $courseHasBothTypes ?? static::where('period_id', $this->period_id)
                    ->where('course_id', $this->course_id)
                    ->where('type', ScheduleType::PRACTICUM->value)
                    ->exists();

                if ($hasBoth) {
                    $mainTitle .= ' (Teori)';
                }
            }
        }

        return $gabungSuffix !== '' ? "{$mainTitle} {$gabungSuffix}" : $mainTitle;
    }

    /**
     * Mengembalikan seluruh jadwal kuliah yang digabung (slot induk periode, hari, ruangan, dan jam yang sama).
     */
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
