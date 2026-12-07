<?php

namespace App\Models;

class Section extends Schedule
{
    protected $table = 'schedule';

    protected $fillable = [
        'period_id',
        'course_id',
        'class_code',
        'type',
        'schedule_type',
        'day_of_week',
        'user_id',
        'lecturer_nik',
        'room_id',
        'start_time',
        'end_time',
        'notes',
        'sks',
    ];

    public function setLecturerNikAttribute($value): void
    {
        $this->attributes['user_id'] = $value;
    }

    public function getLecturerNikAttribute(): ?string
    {
        return $this->user_id;
    }

    public function setScheduleTypeAttribute($value): void
    {
        $this->attributes['type'] = $value;
    }

    public function getScheduleTypeAttribute()
    {
        if ($this->type) {
            return $this->type->value;
        }

        return 0;
    }
}
