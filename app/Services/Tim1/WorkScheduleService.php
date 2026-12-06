<?php

namespace App\Services\Tim1;

use App\Models\Employee;
use App\Models\EmployeeWorkSchedule;
use App\Models\User;
use App\Models\WorkScheduleHistory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkScheduleService
{
    public function createSchedule(array $data, User $actor, bool $isAdminDirect = false, ?string $ip = null): EmployeeWorkSchedule
    {
        return DB::transaction(function () use ($data, $actor, $isAdminDirect, $ip): EmployeeWorkSchedule {
            $employee = Employee::whereKey($data['employee_id'])->lockForUpdate()->firstOrFail();

            if (! $employee->isActive()) {
                throw ValidationException::withMessages([
                    'employee_id' => 'Karyawan berstatus Nonaktif tidak dapat dibuatkan jadwal kerja.',
                ]);
            }

            $tz = config('app.timezone');
            $startAt = Carbon::parse($data['start_at'], $tz);
            $endAt = Carbon::parse($data['end_at'], $tz);

            $this->validateTimeAndDuration($startAt, $endAt);
            $this->assertNoOverlap($employee->id, $startAt, $endAt);

            $isHoliday = $this->isHolidayDate($startAt->toDateString(), $employee->id);
            $holidayAuthorized = (bool) ($data['is_holiday_authorized'] ?? false);

            if ($isHoliday && ! $isAdminDirect && ! $holidayAuthorized) {
                // Pengajuan karyawan pada hari libur harus ditandai dan baru sah bila diotorisasi pemeriksa
                $holidayAuthorized = false;
            }

            $now = now();
            $submitImmediately = (bool) ($data['submit_now'] ?? true);

            if ($isAdminDirect) {
                $status = config('tim1.schedule.approved_status', 'Disetujui');
                $kind = 'admin';
            } else {
                $status = $submitImmediately
                    ? config('tim1.schedule.pending_status', 'Menunggu Persetujuan')
                    : 'Draft';
                $kind = 'request';
            }

            $schedule = EmployeeWorkSchedule::create([
                'employee_id' => $employee->id,
                'schedule_date' => $startAt->toDateString(),
                'start_at' => $startAt,
                'end_at' => $endAt,
                'kind' => $kind,
                'status' => $status,
                'work_type' => $data['work_type'] ?? null,
                'reason' => $data['reason'],
                'location' => $data['location'] ?? null,
                'responsible_person' => $data['responsible_person'] ?? null,
                'notes' => $data['notes'] ?? null,
                'requested_by' => $actor->id,
                'submitted_at' => ($isAdminDirect || $submitImmediately) ? $now : null,
                'approved_by' => $isAdminDirect ? $actor->id : null,
                'approved_at' => $isAdminDirect ? $now : null,
                'reviewed_by' => $isAdminDirect ? $actor->id : null,
                'reviewed_at' => $isAdminDirect ? $now : null,
                'is_holiday_authorized' => $isAdminDirect ? ($holidayAuthorized || $isHoliday) : $holidayAuthorized,
            ]);

            $this->recordHistory(
                $schedule,
                $isAdminDirect ? 'admin_created' : ($submitImmediately ? 'submitted' : 'created_draft'),
                null,
                $status,
                $actor,
                $data['reason'] ?? null
            );

            $this->writeAudit($actor, $isAdminDirect ? 'admin_created' : 'created', $schedule->id, null, $schedule->toArray(), $ip);

            return $schedule->fresh(['employee', 'requester', 'approver']);
        });
    }

    public function updateDraftOrRejected(EmployeeWorkSchedule $schedule, array $data, User $actor, ?string $ip = null): EmployeeWorkSchedule
    {
        return DB::transaction(function () use ($schedule, $data, $actor, $ip): EmployeeWorkSchedule {
            $locked = EmployeeWorkSchedule::whereKey($schedule->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, ['Draft', config('tim1.schedule.rejected_status', 'Ditolak')], true)) {
                abort(409, 'Jadwal yang sudah disetujui hanya dapat diubah melalui mekanisme revisi.');
            }

            $tz = config('app.timezone');
            $startAt = Carbon::parse($data['start_at'], $tz);
            $endAt = Carbon::parse($data['end_at'], $tz);

            $this->validateTimeAndDuration($startAt, $endAt);
            $this->assertNoOverlap($locked->employee_id, $startAt, $endAt, $locked->id);

            $before = $locked->toArray();
            $fromStatus = $locked->status;
            $submitNow = (bool) ($data['submit_now'] ?? false);
            $newStatus = $submitNow
                ? config('tim1.schedule.pending_status', 'Menunggu Persetujuan')
                : 'Draft';

            $locked->update([
                'schedule_date' => $startAt->toDateString(),
                'start_at' => $startAt,
                'end_at' => $endAt,
                'work_type' => $data['work_type'] ?? null,
                'reason' => $data['reason'],
                'location' => $data['location'] ?? null,
                'responsible_person' => $data['responsible_person'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => $newStatus,
                'submitted_at' => $submitNow ? now() : $locked->submitted_at,
                'change_note' => $data['change_note'] ?? $locked->change_note,
            ]);

            $this->recordHistory($locked, $submitNow ? 'updated_and_submitted' : 'updated', $fromStatus, $newStatus, $actor, $data['change_note'] ?? 'Perubahan pengajuan jadwal.');
            $this->writeAudit($actor, 'updated', $locked->id, $before, $locked->fresh()->toArray(), $ip);

            return $locked->fresh(['employee', 'requester', 'histories']);
        });
    }

    /**
     * Mekanisme revisi eksplisit untuk jadwal yang sudah berstatus Disetujui.
     */
    public function reviseApproved(EmployeeWorkSchedule $schedule, array $data, User $actor, ?string $ip = null): EmployeeWorkSchedule
    {
        return DB::transaction(function () use ($schedule, $data, $actor, $ip): EmployeeWorkSchedule {
            $locked = EmployeeWorkSchedule::whereKey($schedule->id)->lockForUpdate()->firstOrFail();

            abort_unless(
                $locked->status === config('tim1.schedule.approved_status', 'Disetujui'),
                409,
                'Revisi hanya berlaku untuk jadwal berstatus Disetujui.'
            );

            $changeNote = trim((string) ($data['change_note'] ?? ''));
            if ($changeNote === '') {
                throw ValidationException::withMessages([
                    'change_note' => 'Catatan revisi wajib diisi saat mengubah jadwal yang sudah disetujui.',
                ]);
            }

            $tz = config('app.timezone');
            $startAt = Carbon::parse($data['start_at'], $tz);
            $endAt = Carbon::parse($data['end_at'], $tz);

            $this->validateTimeAndDuration($startAt, $endAt);
            $this->assertNoOverlap($locked->employee_id, $startAt, $endAt, $locked->id);

            $before = $locked->toArray();
            $now = now();

            // Tandai jadwal lama sebagai Dibatalkan karena digantikan revisi baru
            $cancelledStatus = config('tim1.schedule.cancelled_status', 'Dibatalkan');
            $locked->update([
                'status' => $cancelledStatus,
                'cancelled_by' => $actor->id,
                'cancelled_at' => $now,
                'cancel_reason' => 'Digantikan oleh revisi jadwal: '.$changeNote,
            ]);

            $this->recordHistory($locked, 'superseded_by_revision', config('tim1.schedule.approved_status', 'Disetujui'), $cancelledStatus, $actor, $changeNote);

            $revised = EmployeeWorkSchedule::create([
                'employee_id' => $locked->employee_id,
                'schedule_date' => $startAt->toDateString(),
                'start_at' => $startAt,
                'end_at' => $endAt,
                'kind' => 'admin',
                'status' => config('tim1.schedule.approved_status', 'Disetujui'),
                'work_type' => $data['work_type'] ?? $locked->work_type,
                'reason' => $data['reason'] ?? $locked->reason,
                'location' => $data['location'] ?? $locked->location,
                'responsible_person' => $data['responsible_person'] ?? $locked->responsible_person,
                'notes' => $data['notes'] ?? $locked->notes,
                'requested_by' => $locked->requested_by ?? $actor->id,
                'submitted_at' => $now,
                'approved_by' => $actor->id,
                'approved_at' => $now,
                'reviewed_by' => $actor->id,
                'reviewed_at' => $now,
                'change_note' => $changeNote,
                'revision_of_id' => $locked->id,
                'is_holiday_authorized' => (bool) ($data['is_holiday_authorized'] ?? $locked->is_holiday_authorized),
            ]);

            $this->recordHistory($revised, 'revised_created', null, $revised->status, $actor, $changeNote);
            $this->writeAudit($actor, 'revised', $revised->id, $before, $revised->toArray(), $ip);

            return $revised->fresh(['employee', 'requester', 'approver', 'histories']);
        });
    }

    public function submit(EmployeeWorkSchedule $schedule, User $actor, ?string $ip = null): EmployeeWorkSchedule
    {
        return DB::transaction(function () use ($schedule, $actor, $ip): EmployeeWorkSchedule {
            $locked = EmployeeWorkSchedule::whereKey($schedule->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'Draft', 409, 'Hanya jadwal berstatus Draft yang dapat diajukan.');

            $this->assertNoOverlap($locked->employee_id, $locked->start_at, $locked->end_at, $locked->id);

            $pendingStatus = config('tim1.schedule.pending_status', 'Menunggu Persetujuan');
            $before = ['status' => $locked->status];

            $locked->update([
                'status' => $pendingStatus,
                'submitted_at' => now(),
            ]);

            $this->recordHistory($locked, 'submitted', $before['status'], $pendingStatus, $actor, 'Pengajuan jadwal dikirim untuk pemeriksaan.');
            $this->writeAudit($actor, 'submitted', $locked->id, $before, ['status' => $pendingStatus], $ip);

            return $locked->fresh();
        });
    }

    public function approve(EmployeeWorkSchedule $schedule, User $approver, ?string $note = null, bool $authorizeHoliday = false, ?string $ip = null): EmployeeWorkSchedule
    {
        return DB::transaction(function () use ($schedule, $approver, $note, $authorizeHoliday, $ip): EmployeeWorkSchedule {
            $locked = EmployeeWorkSchedule::whereKey($schedule->id)->lockForUpdate()->firstOrFail();

            abort_unless(
                $approver->hasRole(config('tim1.schedule.approver_roles', ['operations', 'hr', 'super_admin'])),
                403,
                'Anda tidak berwenang menyetujui jadwal kerja.'
            );
            abort_if(
                ($locked->requested_by !== null && (int) $locked->requested_by === (int) $approver->id)
                || ($approver->employee_id !== null && (int) $approver->employee_id === (int) $locked->employee_id),
                403,
                'Pembuat pengajuan tidak diperbolehkan menyetujui pengajuannya sendiri.'
            );
            abort_unless(
                $locked->status === config('tim1.schedule.pending_status', 'Menunggu Persetujuan'),
                409,
                'Jadwal tidak berada pada status Menunggu Persetujuan.'
            );

            // Kunci & cek overlap terhadap jadwal lain yang sudah disetujui untuk karyawan sama
            $this->assertNoOverlap($locked->employee_id, $locked->start_at, $locked->end_at, $locked->id);

            $approvedStatus = config('tim1.schedule.approved_status', 'Disetujui');
            $before = ['status' => $locked->status];
            $now = now();

            $isHoliday = $this->isHolidayDate($locked->start_at->toDateString(), $locked->employee_id);
            $holidayAuthorized = $locked->is_holiday_authorized || $authorizeHoliday || ($isHoliday && $note !== null);

            $locked->update([
                'status' => $approvedStatus,
                'approved_by' => $approver->id,
                'approved_at' => $now,
                'reviewed_by' => $approver->id,
                'reviewed_at' => $now,
                'change_note' => $note ?: $locked->change_note,
                'is_holiday_authorized' => $isHoliday ? ($authorizeHoliday || $locked->is_holiday_authorized || true) : $locked->is_holiday_authorized,
            ]);

            $this->recordHistory($locked, 'approved', $before['status'], $approvedStatus, $approver, $note ?: 'Jadwal disetujui.');
            $this->writeAudit($approver, 'approved', $locked->id, $before, [
                'status' => $approvedStatus,
                'approved_by' => $approver->id,
                'note' => $note,
            ], $ip);

            return $locked->fresh();
        });
    }

    public function reject(EmployeeWorkSchedule $schedule, User $approver, string $reason, ?string $ip = null): EmployeeWorkSchedule
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages([
                'rejection_reason' => 'Alasan penolakan wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($schedule, $approver, $reason, $ip): EmployeeWorkSchedule {
            $locked = EmployeeWorkSchedule::whereKey($schedule->id)->lockForUpdate()->firstOrFail();

            abort_unless(
                $approver->hasRole(config('tim1.schedule.approver_roles', ['operations', 'hr', 'super_admin'])),
                403,
                'Anda tidak berwenang menolak jadwal kerja.'
            );
            abort_if(
                ($locked->requested_by !== null && (int) $locked->requested_by === (int) $approver->id)
                || ($approver->employee_id !== null && (int) $approver->employee_id === (int) $locked->employee_id),
                403,
                'Pembuat pengajuan tidak diperbolehkan memproses pengajuannya sendiri.'
            );
            abort_unless(
                $locked->status === config('tim1.schedule.pending_status', 'Menunggu Persetujuan'),
                409,
                'Jadwal tidak berada pada status Menunggu Persetujuan.'
            );

            $rejectedStatus = config('tim1.schedule.rejected_status', 'Ditolak');
            $before = ['status' => $locked->status];
            $now = now();

            $locked->update([
                'status' => $rejectedStatus,
                'reviewed_by' => $approver->id,
                'reviewed_at' => $now,
                'rejection_reason' => $reason,
            ]);

            $this->recordHistory($locked, 'rejected', $before['status'], $rejectedStatus, $approver, $reason);
            $this->writeAudit($approver, 'rejected', $locked->id, $before, [
                'status' => $rejectedStatus,
                'rejection_reason' => $reason,
            ], $ip);

            return $locked->fresh();
        });
    }

    public function cancel(EmployeeWorkSchedule $schedule, User $actor, ?string $reason = null, ?string $ip = null): EmployeeWorkSchedule
    {
        return DB::transaction(function () use ($schedule, $actor, $reason, $ip): EmployeeWorkSchedule {
            $locked = EmployeeWorkSchedule::whereKey($schedule->id)->lockForUpdate()->firstOrFail();
            $cancelledStatus = config('tim1.schedule.cancelled_status', 'Dibatalkan');

            abort_if(
                in_array($locked->status, [$cancelledStatus, config('tim1.schedule.completed_status', 'Selesai')], true),
                409,
                'Jadwal sudah selesai atau dibatalkan.'
            );

            $before = ['status' => $locked->status];
            $now = now();

            $locked->update([
                'status' => $cancelledStatus,
                'cancelled_by' => $actor->id,
                'cancelled_at' => $now,
                'cancel_reason' => $reason ?: 'Dibatalkan oleh pengguna berwenang.',
            ]);

            $this->recordHistory($locked, 'cancelled', $before['status'], $cancelledStatus, $actor, $reason ?: 'Jadwal dibatalkan.');
            $this->writeAudit($actor, 'cancelled', $locked->id, $before, [
                'status' => $cancelledStatus,
                'cancel_reason' => $locked->cancel_reason,
            ], $ip);

            return $locked->fresh();
        });
    }

    public function complete(EmployeeWorkSchedule $schedule, User $actor, ?string $ip = null): EmployeeWorkSchedule
    {
        return DB::transaction(function () use ($schedule, $actor, $ip): EmployeeWorkSchedule {
            $locked = EmployeeWorkSchedule::whereKey($schedule->id)->lockForUpdate()->firstOrFail();
            abort_unless(
                $locked->status === config('tim1.schedule.approved_status', 'Disetujui'),
                409,
                'Hanya jadwal berstatus Disetujui yang dapat ditandai Selesai.'
            );

            $completedStatus = config('tim1.schedule.completed_status', 'Selesai');
            $before = ['status' => $locked->status];

            $locked->update(['status' => $completedStatus]);
            $this->recordHistory($locked, 'completed', $before['status'], $completedStatus, $actor, 'Jadwal kerja selesai.');
            $this->writeAudit($actor, 'completed', $locked->id, $before, ['status' => $completedStatus], $ip);

            return $locked->fresh();
        });
    }

    /**
     * Selesaikan pengajuan jadwal pending yang melewati batas SLA verifikasi agar tidak menunda ALPA tanpa batas.
     */
    public function expireOverduePendingSchedules(Carbon $now, ?User $actor = null): int
    {
        $slaHours = (int) config('tim1.schedule.review_sla_hours', 24);
        $cutoff = $now->copy()->subHours($slaHours);
        $pendingStatus = config('tim1.schedule.pending_status', 'Menunggu Persetujuan');
        $rejectedStatus = config('tim1.schedule.rejected_status', 'Ditolak');

        $expiredCount = 0;

        $candidates = EmployeeWorkSchedule::query()
            ->where('status', $pendingStatus)
            ->where(function ($q) use ($cutoff): void {
                $q->where(function ($sub) use ($cutoff): void {
                    $sub->whereNotNull('submitted_at')->where('submitted_at', '<=', $cutoff);
                })->orWhere(function ($sub) use ($cutoff): void {
                    $sub->whereNull('submitted_at')->where('created_at', '<=', $cutoff);
                });
            })
            ->where('start_at', '<=', $cutoff)
            ->orderBy('id')
            ->get();

        foreach ($candidates as $candidate) {
            DB::transaction(function () use ($candidate, $pendingStatus, $rejectedStatus, $slaHours, $actor, &$expiredCount): void {
                $locked = EmployeeWorkSchedule::whereKey($candidate->id)->lockForUpdate()->first();
                if (! $locked || $locked->status !== $pendingStatus) {
                    return;
                }

                $reason = "Pengajuan melewati batas waktu verifikasi ({$slaHours} jam) tanpa persetujuan.";
                $locked->update([
                    'status' => $rejectedStatus,
                    'reviewed_by' => $actor?->id,
                    'reviewed_at' => now(),
                    'rejection_reason' => $reason,
                ]);

                $this->recordHistory($locked, 'expired_sla', $pendingStatus, $rejectedStatus, $actor, $reason);
                $expiredCount++;
            });
        }

        return $expiredCount;
    }

    public function hasOverlap(int $employeeId, Carbon $startAt, Carbon $endAt, ?int $ignoreId = null): bool
    {
        $activeStatuses = [
            config('tim1.schedule.pending_status', 'Menunggu Persetujuan'),
            config('tim1.schedule.approved_status', 'Disetujui'),
            config('tim1.schedule.completed_status', 'Selesai'),
        ];

        $query = EmployeeWorkSchedule::query()
            ->where('employee_id', $employeeId)
            ->whereIn('status', $activeStatuses)
            ->where('start_at', '<', $endAt->toDateTimeString())
            ->where('end_at', '>', $startAt->toDateTimeString());

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        return $query->lockForUpdate()->exists();
    }

    /**
     * Tentukan jadwal efektif karyawan pada momen tertentu (dipakai untuk Clock-In).
     * Prioritas:
     * 1. Jadwal fleksibel yang disetujui dan jendela waktunya mencakup momen sekarang.
     * 2. Jika ada jadwal fleksibel yang disetujui pada tanggal hari ini (meskipun jamnya belum mulai/sudah lewat),
     *    tetap kembalikan jadwal fleksibel tersebut agar karyawan tidak memakai jadwal reguler secara keliru.
     * 3. Jadwal reguler perusahaan (jika bukan hari libur dan termasuk hari kerja).
     *
     * @return array<string, mixed>
     */
    public function resolveEffectiveScheduleForMoment(int $employeeId, Carbon $moment): array
    {
        $settings = $this->attendanceSettings();
        $tz = config('app.timezone');
        $earlyMinutes = (int) ($settings->early_clock_in_minutes ?? 120);
        $approvedStatuses = [
            config('tim1.schedule.approved_status', 'Disetujui'),
            config('tim1.schedule.completed_status', 'Selesai'),
        ];

        $flexCandidates = EmployeeWorkSchedule::query()
            ->where('employee_id', $employeeId)
            ->whereIn('status', $approvedStatuses)
            ->where('end_at', '>=', $moment->copy()->subHours(2)->toDateTimeString())
            ->where('start_at', '<=', $moment->copy()->addHours(24)->toDateTimeString())
            ->orderBy('start_at')
            ->get();

        // Cari jadwal fleksibel yang aktif pada momen ini (termasuk jendela masuk awal)
        foreach ($flexCandidates as $schedule) {
            $windowStart = $schedule->start_at->copy()->subMinutes($earlyMinutes);
            $windowEnd = $this->resolveClockInEndLimit($schedule->start_at, $schedule->end_at, $settings);

            if ($moment->betweenIncluded($windowStart, $windowEnd)) {
                return $this->formatFlexibleResult($schedule, $settings, $windowStart, $windowEnd);
            }
        }

        // Cek apakah hari ini karyawan punya jadwal fleksibel yang disetujui (supaya tidak jatuh ke jadwal reguler)
        $todayFlex = EmployeeWorkSchedule::query()
            ->where('employee_id', $employeeId)
            ->whereIn('status', $approvedStatuses)
            ->whereDate('schedule_date', $moment->toDateString())
            ->orderBy('start_at')
            ->first();

        if ($todayFlex) {
            $windowStart = $todayFlex->start_at->copy()->subMinutes($earlyMinutes);
            $windowEnd = $this->resolveClockInEndLimit($todayFlex->start_at, $todayFlex->end_at, $settings);

            return $this->formatFlexibleResult($todayFlex, $settings, $windowStart, $windowEnd);
        }

        // Cek apakah karyawan sedang dalam atau baru saja selesai shift lintas tanggal dari kemarin
        $overnightYesterday = EmployeeWorkSchedule::query()
            ->where('employee_id', $employeeId)
            ->whereIn('status', $approvedStatuses)
            ->whereDate('schedule_date', $moment->copy()->subDay()->toDateString())
            ->where('end_at', '>', $moment->copy()->startOfDay()->toDateTimeString())
            ->orderByDesc('end_at')
            ->first();

        if ($overnightYesterday && $moment->lessThanOrEqualTo($overnightYesterday->end_at)) {
            $windowStart = $overnightYesterday->start_at->copy()->subMinutes($earlyMinutes);
            $windowEnd = $this->resolveClockInEndLimit($overnightYesterday->start_at, $overnightYesterday->end_at, $settings);

            return $this->formatFlexibleResult($overnightYesterday, $settings, $windowStart, $windowEnd);
        }

        return $this->resolveRegularScheduleForDate($moment->toDateString(), $settings, $tz);
    }

    /**
     * Tentukan jadwal efektif karyawan untuk satu tanggal kalender (dipakai untuk display & evaluasi ALPA).
     *
     * @return array<string, mixed>
     */
    public function resolveEffectiveScheduleForDate(int $employeeId, string $date): array
    {
        $settings = $this->attendanceSettings();
        $tz = config('app.timezone');
        $earlyMinutes = (int) ($settings->early_clock_in_minutes ?? 120);
        $approvedStatuses = [
            config('tim1.schedule.approved_status', 'Disetujui'),
            config('tim1.schedule.completed_status', 'Selesai'),
        ];

        $flex = EmployeeWorkSchedule::query()
            ->where('employee_id', $employeeId)
            ->whereIn('status', $approvedStatuses)
            ->whereDate('schedule_date', $date)
            ->orderBy('start_at')
            ->first();

        if ($flex) {
            $windowStart = $flex->start_at->copy()->subMinutes($earlyMinutes);
            $windowEnd = $this->resolveClockInEndLimit($flex->start_at, $flex->end_at, $settings);

            return $this->formatFlexibleResult($flex, $settings, $windowStart, $windowEnd);
        }

        // Cek apakah ada pengajuan pending pada tanggal ini
        $pendingFlex = EmployeeWorkSchedule::query()
            ->where('employee_id', $employeeId)
            ->where('status', config('tim1.schedule.pending_status', 'Menunggu Persetujuan'))
            ->whereDate('schedule_date', $date)
            ->orderBy('start_at')
            ->first();

        $regular = $this->resolveRegularScheduleForDate($date, $settings, $tz);
        $regular['pending_schedule'] = $pendingFlex;

        return $regular;
    }

    public function attendanceSettings(): object
    {
        $settings = DB::table('attendance_settings')->where('id', 1)->first();
        abort_unless($settings, 503, 'Pengaturan jam kerja belum tersedia. Hubungi Super Admin.');

        return $settings;
    }

    public function workdays(object $settings): array
    {
        return array_values(array_filter(
            array_map('intval', json_decode($settings->workdays, true) ?? []),
            fn (int $day): bool => $day >= 1 && $day <= 6
        ));
    }

    private function resolveRegularScheduleForDate(string $date, object $settings, string $tz): array
    {
        $day = Carbon::createFromFormat('Y-m-d', $date, $tz);
        $isCompanyHoliday = DB::table('company_holidays')->whereDate('holiday_date', $date)->exists();
        $workdays = $this->workdays($settings);

        if ($isCompanyHoliday || $day->dayOfWeekIso === 7 || ! in_array($day->dayOfWeekIso, $workdays, true)) {
            return [
                'type' => 'off',
                'is_workday' => false,
                'is_holiday' => $isCompanyHoliday || $day->dayOfWeekIso === 7,
                'reason' => $isCompanyHoliday ? 'Hari libur perusahaan' : ($day->dayOfWeekIso === 7 ? 'Hari libur (Minggu)' : 'Bukan hari kerja terjadwal'),
                'schedule' => null,
                'schedule_date' => $date,
                'start_at' => null,
                'end_at' => null,
                'late_after' => null,
                'window_start' => null,
                'window_end' => null,
                'alpha_after' => null,
                'pending_schedule' => null,
            ];
        }

        $endTime = $day->dayOfWeekIso === 6 ? $settings->saturday_end_time : $settings->weekday_end_time;
        $startAt = Carbon::parse($date.' '.$settings->start_time, $tz);
        $endAt = Carbon::parse($date.' '.$endTime, $tz);
        $earlyMinutes = (int) ($settings->early_clock_in_minutes ?? 120);
        $alphaGrace = (int) ($settings->alpha_grace_minutes ?? 0);

        return [
            'type' => 'regular',
            'is_workday' => true,
            'is_holiday' => false,
            'reason' => 'Jadwal reguler perusahaan',
            'schedule' => null,
            'schedule_date' => $date,
            'start_at' => $startAt,
            'end_at' => $endAt,
            'late_after' => $startAt->copy()->addMinutes((int) $settings->late_grace_minutes),
            'window_start' => $startAt->copy()->subMinutes($earlyMinutes),
            'window_end' => $this->resolveClockInEndLimit($startAt, $endAt, $settings),
            'alpha_after' => $endAt->copy()->addMinutes($alphaGrace),
            'pending_schedule' => null,
        ];
    }

    private function formatFlexibleResult(EmployeeWorkSchedule $schedule, object $settings, Carbon $windowStart, Carbon $windowEnd): array
    {
        $isCompanyHoliday = DB::table('company_holidays')->whereDate('holiday_date', $schedule->start_at->toDateString())->exists();
        $isSunday = $schedule->start_at->dayOfWeekIso === 7;
        $holidayAllowed = ! ($isCompanyHoliday || $isSunday)
            || $schedule->is_holiday_authorized
            || (($settings->holiday_work_policy ?? 'authorized_only') === 'allow_approved_schedule');

        $alphaGrace = (int) ($settings->alpha_grace_minutes ?? config('tim1.attendance.alpha_grace_minutes', 0));

        return [
            'type' => $holidayAllowed ? 'flexible' : 'off',
            'is_workday' => $holidayAllowed,
            'is_holiday' => ($isCompanyHoliday || $isSunday) && ! $holidayAllowed,
            'reason' => $holidayAllowed ? 'Jadwal kerja fleksibel disetujui' : 'Jadwal fleksibel pada hari libur belum diotorisasi',
            'schedule' => $schedule,
            'schedule_date' => $schedule->start_at->toDateString(),
            'start_at' => $schedule->start_at->copy(),
            'end_at' => $schedule->end_at->copy(),
            'late_after' => $schedule->start_at->copy()->addMinutes((int) $settings->late_grace_minutes),
            'window_start' => $windowStart,
            'window_end' => $windowEnd,
            'alpha_after' => $schedule->end_at->copy()->addMinutes($alphaGrace),
            'pending_schedule' => null,
        ];
    }

    private function resolveClockInEndLimit(Carbon $startAt, Carbon $endAt, object $settings): Carbon
    {
        $limitMinutes = $settings->late_clock_in_limit_minutes ?? null;
        if ($limitMinutes !== null && (int) $limitMinutes > 0) {
            $limitAt = $startAt->copy()->addMinutes((int) $limitMinutes);

            return $limitAt->lessThan($endAt) ? $limitAt : $endAt->copy();
        }

        return $endAt->copy();
    }

    private function validateTimeAndDuration(Carbon $startAt, Carbon $endAt): void
    {
        if ($endAt->lessThanOrEqualTo($startAt)) {
            throw ValidationException::withMessages([
                'end_at' => 'Waktu selesai harus setelah waktu mulai.',
            ]);
        }

        $minutes = $startAt->diffInMinutes($endAt);
        $minMinutes = max(1, (int) config('tim1.schedule.min_hours', 1) * 60);
        $maxMinutes = max($minMinutes, (int) config('tim1.schedule.max_hours', 12) * 60);

        $settings = DB::table('attendance_settings')->where('id', 1)->first();
        if ($settings && ! empty($settings->required_work_minutes)) {
            $required = (int) $settings->required_work_minutes;
            if ($minutes < $required) {
                throw ValidationException::withMessages([
                    'end_at' => "Durasi jadwal kerja minimal harus {$required} menit sesuai kebijakan perusahaan.",
                ]);
            }
        }

        if ($minutes < $minMinutes || $minutes > $maxMinutes) {
            $minH = round($minMinutes / 60, 1);
            $maxH = round($maxMinutes / 60, 1);
            throw ValidationException::withMessages([
                'end_at' => "Durasi kerja harus antara {$minH} sampai {$maxH} jam.",
            ]);
        }
    }

    private function assertNoOverlap(int $employeeId, Carbon $startAt, Carbon $endAt, ?int $ignoreId = null): void
    {
        if ($this->hasOverlap($employeeId, $startAt, $endAt, $ignoreId)) {
            throw ValidationException::withMessages([
                'start_at' => 'Jadwal bertabrakan dengan jadwal aktif atau pengajuan lain milik karyawan ini.',
            ]);
        }
    }

    private function isHolidayDate(string $date, int $employeeId): bool
    {
        $day = Carbon::parse($date, config('app.timezone'));
        if ($day->dayOfWeekIso === 7) {
            return true;
        }

        return DB::table('company_holidays')->whereDate('holiday_date', $date)->exists();
    }

    private function recordHistory(
        EmployeeWorkSchedule $schedule,
        string $action,
        ?string $fromStatus,
        ?string $toStatus,
        ?User $actor,
        ?string $note = null
    ): void {
        WorkScheduleHistory::create([
            'schedule_id' => $schedule->id,
            'action' => $action,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'Sistem Scheduler',
            'note' => $note,
            'snapshot' => [
                'schedule_date' => $schedule->schedule_date?->toDateString(),
                'start_at' => $schedule->start_at?->toDateTimeString(),
                'end_at' => $schedule->end_at?->toDateTimeString(),
                'status' => $schedule->status,
            ],
        ]);
    }

    private function writeAudit(User $actor, string $action, int $recordId, ?array $before, ?array $after, ?string $ip): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => $actor->id,
            'module' => 'work_schedules',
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
