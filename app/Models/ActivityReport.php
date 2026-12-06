<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ActivityReport extends Model
{
    protected $fillable = [
        'user_id',
        'employee_id',
        'activity_id',
        'report_type',
        'title',
        'report_date',
        'visit_time',
        'visited_name',
        'company_name',
        'phone',
        'purpose',
        'result',
        'discussion',
        'follow_up',
        'notes',
        'latitude',
        'longitude',
        'location_accuracy_m',
        'location_recorded_at',
        'location_source',
        'location_note',
        'location_address',
        'location_maps_url',
        'submitted_at',
        'status',
        'reviewed_by',
        'reviewed_at',
        'review_note',
    ];

    protected function casts(): array
    {
        return [
            'report_date' => 'date',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'location_accuracy_m' => 'integer',
            'location_recorded_at' => 'datetime',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ActivityPhoto::class, 'activity_report_id')->orderBy('sort_order')->orderBy('id');
    }

    public function hasCoordinates(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    public function googleMapsUrl(): ?string
    {
        if (! $this->hasCoordinates()) {
            return null;
        }

        return sprintf('https://www.google.com/maps?q=%s,%s', $this->latitude, $this->longitude);
    }
}
