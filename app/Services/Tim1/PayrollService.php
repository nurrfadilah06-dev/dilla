<?php

namespace App\Services\Tim1;

use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayrollApproval;
use App\Models\PayrollItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PayrollService
{
    /**
     * Buat draft payroll baru dengan mengambil snapshot gaji pokok dari Data Karyawan.
     */
    public function createPayroll(int $employeeId, string $period, array $items, User $actor, ?string $ip = null): Payroll
    {
        return DB::transaction(function () use ($employeeId, $period, $items, $actor, $ip): Payroll {
            $employee = Employee::findOrFail($employeeId);

            if (! $employee->isActive()) {
                throw ValidationException::withMessages([
                    'employee_id' => 'Karyawan berstatus Nonaktif tidak dapat dibuatkan payroll baru.',
                ]);
            }

            $exists = Payroll::where('employee_id', $employee->id)
                ->where('payroll_period', $period)
                ->lockForUpdate()
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages([
                    'payroll_period' => 'Gaji untuk karyawan dan periode ini sudah tercatat.',
                ]);
            }

            $basicSalary = round((float) ($employee->base_salary ?? 0), 2);
            $normalizedItems = $this->normalizeItems($items, $period);
            $totals = $this->calculateTotals($basicSalary, $normalizedItems);

            $payroll = Payroll::create([
                'employee_id' => $employee->id,
                'payroll_period' => $period,
                'basic_salary' => $basicSalary,
                'allowance' => $totals['allowance'],
                'total_incentive' => $totals['total_incentive'],
                'deduction' => $totals['deduction'],
                'gross_salary' => $totals['gross_salary'],
                'net_salary' => $totals['net_salary'],
                'currency' => config('tim1.payroll.currency', 'IDR'),
                'status' => config('tim1.payroll.draft_status', 'Draft'),
            ]);

            $this->persistItems($payroll, $normalizedItems);

            $this->writeAudit($actor, 'created', $payroll->id, null, [
                'employee_id' => $payroll->employee_id,
                'payroll_period' => $payroll->payroll_period,
                'basic_salary' => $payroll->basic_salary,
                'allowance' => $payroll->allowance,
                'total_incentive' => $payroll->total_incentive,
                'deduction' => $payroll->deduction,
                'net_salary' => $payroll->net_salary,
                'status' => $payroll->status,
            ], $ip);

            return $payroll->fresh(['employee', 'items']);
        });
    }

    /**
     * Generate draft payroll massal untuk seluruh karyawan aktif pada periode tertentu.
     */
    public function generateBatch(string $period, User $actor, ?string $ip = null): int
    {
        return DB::transaction(function () use ($period, $actor, $ip): int {
            $employees = Employee::query()
                ->where('employment_status', '!=', 'Nonaktif')
                ->whereNotExists(function ($query) use ($period): void {
                    $query->selectRaw('1')
                        ->from('payrolls')
                        ->whereColumn('payrolls.employee_id', 'employees.id')
                        ->where('payrolls.payroll_period', $period);
                })
                ->orderBy('id')
                ->get();

            $created = 0;
            foreach ($employees as $employee) {
                $basic = round((float) ($employee->base_salary ?? 0), 2);
                $payroll = Payroll::create([
                    'employee_id' => $employee->id,
                    'payroll_period' => $period,
                    'basic_salary' => $basic,
                    'allowance' => 0,
                    'total_incentive' => 0,
                    'deduction' => 0,
                    'gross_salary' => $basic,
                    'net_salary' => $basic,
                    'currency' => config('tim1.payroll.currency', 'IDR'),
                    'status' => config('tim1.payroll.draft_status', 'Draft'),
                ]);

                $this->writeAudit($actor, 'created', $payroll->id, null, [
                    'employee_id' => $employee->id,
                    'payroll_period' => $period,
                    'basic_salary' => $basic,
                    'status' => $payroll->status,
                ], $ip);

                $created++;
            }

            return $created;
        });
    }

    /**
     * Perbarui rincian tunjangan, insentif, dan potongan lalu hitung ulang gaji bersih di backend.
     */
    public function syncItems(Payroll $payroll, array $items, User $actor, ?string $ip = null): Payroll
    {
        return DB::transaction(function () use ($payroll, $items, $actor, $ip): Payroll {
            $locked = Payroll::whereKey($payroll->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isEditable()) {
                abort(409, 'Komponen gaji hanya dapat diubah saat berstatus Draft atau Ditolak Direktur.');
            }

            $before = [
                'allowance' => $locked->allowance,
                'total_incentive' => $locked->total_incentive,
                'deduction' => $locked->deduction,
                'gross_salary' => $locked->gross_salary,
                'net_salary' => $locked->net_salary,
                'items' => $locked->items()->get()->toArray(),
            ];

            $normalizedItems = $this->normalizeItems($items, $locked->payroll_period);
            $totals = $this->calculateTotals((float) $locked->basic_salary, $normalizedItems);

            $locked->items()->delete();
            $this->persistItems($locked, $normalizedItems);

            $locked->update([
                'allowance' => $totals['allowance'],
                'total_incentive' => $totals['total_incentive'],
                'deduction' => $totals['deduction'],
                'gross_salary' => $totals['gross_salary'],
                'net_salary' => $totals['net_salary'],
            ]);

            $this->writeAudit($actor, 'items_updated', $locked->id, $before, [
                'allowance' => $locked->allowance,
                'total_incentive' => $locked->total_incentive,
                'deduction' => $locked->deduction,
                'gross_salary' => $locked->gross_salary,
                'net_salary' => $locked->net_salary,
                'items_count' => count($normalizedItems),
            ], $ip);

            return $locked->fresh(['employee', 'items', 'approvals']);
        });
    }

    public function submit(Payroll $payroll, User $actor, ?string $ip = null): Payroll
    {
        return DB::transaction(function () use ($payroll, $actor, $ip): Payroll {
            $locked = Payroll::whereKey($payroll->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isEditable()) {
                abort(409, 'Payroll hanya dapat diajukan dari status Draft atau Ditolak Direktur.');
            }

            $before = ['status' => $locked->status];
            $pendingStatus = config('tim1.payroll.pending_status', 'Menunggu Persetujuan Direktur');

            // Sinkronkan ulang total dari item bila ada rincian komponen.
            $existingItems = $locked->items()->get();
            if ($existingItems->isNotEmpty()) {
                $totals = $this->calculateTotals((float) $locked->basic_salary, $existingItems->map(fn ($i) => [
                    'component_type' => $i->component_type,
                    'amount' => (float) $i->amount,
                ])->all());
                $locked->allowance = $totals['allowance'];
                $locked->total_incentive = $totals['total_incentive'];
                $locked->deduction = $totals['deduction'];
                $locked->gross_salary = $totals['gross_salary'];
                $locked->net_salary = $totals['net_salary'];
            } else {
                $locked->gross_salary = round((float) $locked->basic_salary + (float) $locked->allowance + (float) $locked->total_incentive, 2);
                $locked->net_salary = round((float) $locked->gross_salary - (float) $locked->deduction, 2);
            }

            $locked->status = $pendingStatus;
            $locked->submitted_at = now();
            $locked->save();

            PayrollApproval::create([
                'payroll_id' => $locked->id,
                'stage' => 'hr_submit',
                'approver_id' => $actor->id,
                'approver_name' => $actor->name,
                'decision' => 'submitted',
                'note' => 'Diajukan oleh HR untuk pemeriksaan dan persetujuan Direktur.',
                'decided_at' => now(),
            ]);

            $this->writeAudit($actor, 'submitted', $locked->id, $before, [
                'status' => $pendingStatus,
                'submitted_at' => $locked->submitted_at?->toDateTimeString(),
            ], $ip);

            return $locked->fresh(['employee', 'items', 'approvals']);
        });
    }

    public function approve(Payroll $payroll, User $director, ?string $note = null, ?string $ip = null): Payroll
    {
        return DB::transaction(function () use ($payroll, $director, $note, $ip): Payroll {
            $locked = Payroll::whereKey($payroll->id)->lockForUpdate()->firstOrFail();

            abort_unless(
                $director->hasRole(config('tim1.payroll.approver_roles', ['director'])),
                403,
                'Hanya Direktur yang dapat menyetujui slip gaji.'
            );
            abort_if(
                $director->employee_id !== null && (int) $director->employee_id === (int) $locked->employee_id,
                403,
                'Anda tidak dapat menyetujui slip gaji milik Anda sendiri.'
            );
            abort_unless(
                $locked->status === config('tim1.payroll.pending_status', 'Menunggu Persetujuan Direktur'),
                409,
                'Payroll tidak berada pada status Menunggu Persetujuan Direktur.'
            );

            $before = ['status' => $locked->status];
            $approvedStatus = config('tim1.payroll.approved_status', 'Disetujui Direktur');
            $now = now();

            $locked->update([
                'status' => $approvedStatus,
                'approved_by' => $director->id,
                'approved_by_name' => $director->name,
                'approved_at' => $now,
                'approval_note' => $note ?: null,
            ]);

            PayrollApproval::create([
                'payroll_id' => $locked->id,
                'stage' => 'director',
                'approver_id' => $director->id,
                'approver_name' => $director->name,
                'decision' => 'approved',
                'note' => $note ?: 'Slip gaji disetujui Direktur.',
                'decided_at' => $now,
            ]);

            $this->writeAudit($director, 'approved', $locked->id, $before, [
                'status' => $approvedStatus,
                'approved_by' => $director->id,
                'approved_by_name' => $director->name,
                'approved_at' => $now->toDateTimeString(),
                'approval_note' => $note,
            ], $ip);

            return $locked->fresh(['employee', 'items', 'approvals']);
        });
    }

    public function reject(Payroll $payroll, User $director, string $reason, ?string $ip = null): Payroll
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => 'Alasan penolakan wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($payroll, $director, $reason, $ip): Payroll {
            $locked = Payroll::whereKey($payroll->id)->lockForUpdate()->firstOrFail();

            abort_unless(
                $director->hasRole(config('tim1.payroll.approver_roles', ['director'])),
                403,
                'Hanya Direktur yang dapat menolak slip gaji.'
            );
            abort_unless(
                $locked->status === config('tim1.payroll.pending_status', 'Menunggu Persetujuan Direktur'),
                409,
                'Payroll tidak berada pada status Menunggu Persetujuan Direktur.'
            );

            $before = ['status' => $locked->status];
            $rejectedStatus = config('tim1.payroll.rejected_status', 'Ditolak Direktur');
            $now = now();

            $locked->update([
                'status' => $rejectedStatus,
                'rejected_by' => $director->id,
                'rejected_by_name' => $director->name,
                'rejected_at' => $now,
                'rejection_reason' => $reason,
            ]);

            PayrollApproval::create([
                'payroll_id' => $locked->id,
                'stage' => 'director',
                'approver_id' => $director->id,
                'approver_name' => $director->name,
                'decision' => 'rejected',
                'note' => $reason,
                'decided_at' => $now,
            ]);

            $this->writeAudit($director, 'rejected', $locked->id, $before, [
                'status' => $rejectedStatus,
                'rejected_by' => $director->id,
                'rejected_by_name' => $director->name,
                'rejection_reason' => $reason,
            ], $ip);

            return $locked->fresh(['employee', 'items', 'approvals']);
        });
    }

    public function returnToDraft(Payroll $payroll, User $director, string $reason, ?string $ip = null): Payroll
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => 'Alasan pengembalian wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($payroll, $director, $reason, $ip): Payroll {
            $locked = Payroll::whereKey($payroll->id)->lockForUpdate()->firstOrFail();

            abort_unless(
                $director->hasRole(config('tim1.payroll.approver_roles', ['director'])),
                403,
                'Hanya Direktur yang dapat mengembalikan slip gaji ke Draft.'
            );

            $returnable = array_values(array_unique(array_filter(array_merge(
                [config('tim1.payroll.pending_status'), config('tim1.payroll.approved_status')],
                config('tim1.payroll.legacy_approved_statuses', ['Disetujui'])
            ))));
            abort_unless(in_array($locked->status, $returnable, true), 409, 'Payroll belum dapat dikembalikan ke Draft.');

            $before = ['status' => $locked->status];
            $draftStatus = config('tim1.payroll.draft_status', 'Draft');

            $locked->update([
                'status' => $draftStatus,
                'return_note' => $reason,
            ]);

            PayrollApproval::create([
                'payroll_id' => $locked->id,
                'stage' => 'director',
                'approver_id' => $director->id,
                'approver_name' => $director->name,
                'decision' => 'returned',
                'note' => $reason,
                'decided_at' => now(),
            ]);

            $this->writeAudit($director, 'returned', $locked->id, $before, [
                'status' => $draftStatus,
                'reason' => $reason,
            ], $ip);

            return $locked->fresh(['employee', 'items', 'approvals']);
        });
    }

    public function recordPayment(Payroll $payroll, User $finance, array $data, ?string $ip = null): Payroll
    {
        return DB::transaction(function () use ($payroll, $finance, $data, $ip): Payroll {
            $locked = Payroll::whereKey($payroll->id)->lockForUpdate()->firstOrFail();

            abort_unless(
                $finance->hasRole(config('tim1.payroll.payer_roles', ['finance'])),
                403,
                'Hanya Finance yang dapat mencatat pembayaran gaji.'
            );

            $payable = array_values(array_unique(array_filter(array_merge(
                [config('tim1.payroll.approved_status')],
                config('tim1.payroll.legacy_approved_statuses', ['Disetujui'])
            ))));
            abort_unless(in_array($locked->status, $payable, true), 409, 'Payroll harus disetujui Direktur sebelum pembayaran dicatat.');

            $before = ['status' => $locked->status, 'paid_at' => $locked->paid_at?->toDateString()];
            $paidStatus = config('tim1.payroll.paid_status', 'Dibayar');
            $paidAt = $data['paid_at'] ?? now()->toDateString();

            $locked->update([
                'status' => $paidStatus,
                'paid_at' => $paidAt,
                'paid_by' => $finance->id,
                'payment_method' => $data['payment_method'] ?? null,
                'payment_reference' => $data['payment_reference'] ?? null,
            ]);

            PayrollApproval::create([
                'payroll_id' => $locked->id,
                'stage' => 'finance_payment',
                'approver_id' => $finance->id,
                'approver_name' => $finance->name,
                'decision' => 'paid',
                'note' => trim(implode(' · ', array_filter([
                    $data['payment_method'] ?? null,
                    ! empty($data['payment_reference']) ? 'Ref: '.$data['payment_reference'] : null,
                ]))) ?: 'Pembayaran gaji dicatat oleh Finance.',
                'decided_at' => now(),
            ]);

            $this->writeAudit($finance, 'paid', $locked->id, $before, [
                'status' => $paidStatus,
                'paid_at' => $paidAt,
                'paid_by' => $finance->id,
                'payment_method' => $data['payment_method'] ?? null,
                'payment_reference' => $data['payment_reference'] ?? null,
            ], $ip);

            return $locked->fresh(['employee', 'items', 'approvals', 'paidByUser']);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function normalizeItems(array $items, string $period): array
    {
        $allowedTypes = config('tim1.payroll.component_types', ['allowance', 'incentive', 'deduction']);
        $normalized = [];

        foreach ($items as $index => $item) {
            $type = (string) ($item['component_type'] ?? '');
            $name = trim((string) ($item['name'] ?? ''));
            $amountRaw = $item['amount'] ?? null;
            $note = isset($item['note']) ? trim((string) $item['note']) : null;
            $itemPeriod = ! empty($item['period']) ? (string) $item['period'] : $period;

            if ($name === '' && ($amountRaw === null || $amountRaw === '' || (float) $amountRaw === 0.0)) {
                continue;
            }

            if (! in_array($type, $allowedTypes, true) || $name === '') {
                throw ValidationException::withMessages([
                    'items' => 'Setiap komponen gaji wajib memiliki jenis dan nama yang valid.',
                ]);
            }

            $amount = round((float) $amountRaw, 2);
            if ($amount < 0) {
                throw ValidationException::withMessages([
                    'items' => 'Nominal komponen gaji tidak boleh negatif.',
                ]);
            }

            $normalized[] = [
                'component_type' => $type,
                'name' => $name,
                'amount' => $amount,
                'note' => $note !== '' ? $note : null,
                'period' => $itemPeriod,
                'sort_order' => $index + 1,
            ];
        }

        return $normalized;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array{allowance: float, total_incentive: float, deduction: float, gross_salary: float, net_salary: float}
     */
    private function calculateTotals(float $basicSalary, array $items): array
    {
        $allowance = 0.0;
        $incentive = 0.0;
        $deduction = 0.0;

        foreach ($items as $item) {
            $amount = (float) ($item['amount'] ?? 0);
            match ($item['component_type'] ?? '') {
                'allowance' => $allowance += $amount,
                'incentive' => $incentive += $amount,
                'deduction' => $deduction += $amount,
                default => null,
            };
        }

        $allowance = round($allowance, 2);
        $incentive = round($incentive, 2);
        $deduction = round($deduction, 2);
        $gross = round($basicSalary + $allowance + $incentive, 2);
        $net = round($gross - $deduction, 2);

        return [
            'allowance' => $allowance,
            'total_incentive' => $incentive,
            'deduction' => $deduction,
            'gross_salary' => $gross,
            'net_salary' => $net,
        ];
    }

    private function persistItems(Payroll $payroll, array $items): void
    {
        $counters = ['allowance' => 0, 'incentive' => 0, 'deduction' => 0];

        foreach ($items as $item) {
            $type = $item['component_type'];
            $counters[$type] = ($counters[$type] ?? 0) + 1;
            $prefix = match ($type) {
                'allowance' => 'TUNJ',
                'incentive' => 'INS',
                'deduction' => 'POT',
                default => 'ITEM',
            };
            $code = sprintf('%s-%03d-%s', $prefix, $counters[$type], Str::upper(Str::random(4)));

            PayrollItem::create([
                'payroll_id' => $payroll->id,
                'component_type' => $type,
                'code' => $code,
                'name' => $item['name'],
                'amount' => $item['amount'],
                'note' => $item['note'],
                'period' => $item['period'],
                'sort_order' => $item['sort_order'],
            ]);
        }
    }

    private function writeAudit(User $actor, string $action, int $recordId, ?array $before, ?array $after, ?string $ip): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => $actor->id,
            'module' => 'payrolls',
            'action' => $action,
            'record_id' => $recordId,
            'before_data' => $before ? json_encode($before) : null,
            'after_data' => $after ? json_encode($after) : null,
            'ip_address' => $ip,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
