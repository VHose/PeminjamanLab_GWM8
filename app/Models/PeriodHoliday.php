<?php

namespace App\Models;

use App\Models\Concerns\HasCompositePrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PeriodHoliday extends Model
{
    use HasCompositePrimaryKey;

    protected $table = 'period_holiday';

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = ['period_id', 'start_date'];

    protected $fillable = [
        'period_id',
        'start_date',
        'end_date',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'period_id' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class, 'period_id');
    }
}
