<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkScheduleHistory extends Model
{
    protected $fillable = [
        'schedule_id',
        'action',
        'from_status',
        'to_status',
        'actor_id',
        'actor_name',
        'note',
        'snapshot',
    ];

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
        ];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(EmployeeWorkSchedule::class, 'schedule_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
