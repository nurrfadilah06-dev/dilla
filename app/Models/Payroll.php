<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payroll extends Model
{
    protected $fillable = [
        'employee_id',
        'payroll_period',
        'basic_salary',
        'allowance',
        'total_incentive',
        'deduction',
        'gross_salary',
        'net_salary',
        'currency',
        'status',
        'submitted_at',
        'approved_by',
        'approved_by_name',
        'approved_at',
        'approval_note',
        'rejected_by',
        'rejected_by_name',
        'rejected_at',
        'rejection_reason',
        'return_note',
        'paid_at',
        'paid_by',
        'payment_method',
        'payment_reference',
    ];

    protected function casts(): array
    {
        return [
            'basic_salary' => 'decimal:2',
            'allowance' => 'decimal:2',
            'total_incentive' => 'decimal:2',
            'deduction' => 'decimal:2',
            'gross_salary' => 'decimal:2',
            'net_salary' => 'decimal:2',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'paid_at' => 'date',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(PayrollApproval::class)->orderByDesc('decided_at')->orderByDesc('id');
    }

    public function approvedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rejectedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function paidByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, config('tim1.payroll.editable_statuses', ['Draft', 'Ditolak Direktur']), true);
    }

    public function isReleasedForStaff(): bool
    {
        $released = array_values(array_unique(array_filter(array_merge(
            [config('tim1.payroll.approved_status'), config('tim1.payroll.paid_status')],
            config('tim1.payroll.legacy_approved_statuses', ['Disetujui'])
        ))));

        return in_array($this->status, $released, true);
    }
}
