<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class EmployeeWorkSchedule extends Model
{
    protected $fillable = [
        'employee_id',
        'schedule_date',
        'start_at',
        'end_at',
        'kind',
        'status',
        'work_type',
        'reason',
        'location',
        'responsible_person',
        'notes',
        'requested_by',
        'submitted_at',
        'approved_by',
        'approved_at',
        'reviewed_by',
        'reviewed_at',
        'rejection_reason',
        'cancelled_by',
        'cancelled_at',
        'cancel_reason',
        'change_note',
        'revision_of_id',
        'is_holiday_authorized',
    ];

    protected function casts(): array
    {
        return [
            'schedule_date' => 'date',
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'is_holiday_authorized' => 'boolean',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function revisionOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'revision_of_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(WorkScheduleHistory::class, 'schedule_id')->orderByDesc('id');
    }

    public function attendance(): HasOne
    {
        return $this->hasOne(Attendance::class, 'schedule_id');
    }

    public function durationMinutes(): int
    {
        if (! $this->start_at || ! $this->end_at) {
            return 0;
        }

        return (int) $this->start_at->diffInMinutes($this->end_at);
    }

    public function crossesMidnight(): bool
    {
        return $this->start_at && $this->end_at && $this->start_at->toDateString() !== $this->end_at->toDateString();
    }
}
