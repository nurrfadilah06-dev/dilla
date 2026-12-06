<?php

namespace App\Services\Tim1;

use App\Models\Attendance;
use App\Models\AttendanceClockEvent;
use App\Models\EmployeeWorkSchedule;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AttendanceService
{
    public function __construct(private readonly WorkScheduleService $scheduleService) {}

    /**
     * Proses Clock-In dari halaman web karyawan (memvalidasi jendela waktu jadwal efektif).
     *
     * @return array{ok: bool, message: string, attendance?: object}
     */
    public function webClockIn(int $employeeId, Carbon $now): array
    {
        $effective = $this->scheduleService->resolveEffectiveScheduleForMoment($employeeId, $now);

        if (! $effective['is_workday']) {
            return [
                'ok' => false,
                'message' => $effective['reason'].'. Hubungi HR jika ada jadwal khusus.',
            ];
        }

        /** @var Carbon $windowStart */
        $windowStart = $effective['window_start'];
        /** @var Carbon $windowEnd */
        $windowEnd = $effective['window_end'];
        /** @var Carbon $startAt */
        $startAt = $effective['start_at'];
        /** @var Carbon $lateAfter */
        $lateAfter = $effective['late_after'];
        /** @var Carbon $endAt */
        $endAt = $effective['end_at'];
        $attendanceDate = $effective['schedule_date'];
        $schedule = $effective['schedule'];

        if ($now->lessThan($windowStart)) {
            return [
                'ok' => false,
                'message' => 'Belum waktunya absen masuk. Jadwal dimulai pukul '.$startAt->format('H:i').' (batas awal pukul '.$windowStart->format('H:i').').',
            ];
        }

        if ($now->greaterThan($windowEnd)) {
            return [
                'ok' => false,
                'message' => 'Waktu absen masuk untuk jadwal pukul '.$startAt->format('H:i').'–'.$endAt->format('H:i').' sudah berakhir (batas akhir pukul '.$windowEnd->format('H:i').').',
            ];
        }

        $lateMinutes = $now->greaterThan($lateAfter) ? (int) $startAt->diffInMinutes($now) : 0;
        $status = $now->greaterThan($lateAfter) ? 'Terlambat' : 'Hadir';
        $source = config('tim1.attendance.clock_source_web', 'web');

        try {
            $result = DB::transaction(function () use (
                $employeeId,
                $attendanceDate,
                $now,
                $status,
                $lateMinutes,
                $schedule,
                $startAt,
                $endAt,
                $source
            ): array {
                $existing = DB::table('attendances')
                    ->where('employee_id', $employeeId)
                    ->whereDate('attendance_date', $attendanceDate)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    if (in_array($existing->status, ['Izin', 'Sakit'], true)) {
                        return ['ok' => false, 'message' => 'Anda tercatat memiliki '.$existing->status.' yang disetujui pada tanggal ini.'];
                    }
                    if ($existing->check_in || $existing->check_in_at) {
                        return ['ok' => false, 'message' => 'Absensi untuk jadwal tanggal ini sudah tercatat. Hubungi HR jika perlu koreksi.'];
                    }

                    // Jika sebelumnya terlanjur Alpha sebelum shift/revisi, jangan otomatis menimpa Alpha tanpa koreksi kecuali belum ada check_in dan status Alpha?
                    // Untuk web self clock-in, pertahankan aturan: jika row sudah ada, tolak duplikat dan arahkan ke koreksi HR.
                    return ['ok' => false, 'message' => 'Absensi hari ini sudah tercatat. Hubungi HR jika perlu koreksi.'];
                }

                // Penulisan data disatukan dengan jalur API di insertClockIn().
                $attendanceId = $this->insertClockIn(
                    $employeeId,
                    (string) $attendanceDate,
                    $now->format('H:i:s'),
                    $now,
                    [
                        'schedule' => $schedule,
                        'start_at' => $startAt,
                        'end_at' => $endAt,
                        'late_minutes' => $lateMinutes,
                        'status' => $status,
                        'source' => $source,
                        'now' => $now,
                    ]
                );

                $record = DB::table('attendances')->where('id', $attendanceId)->first();

                return ['ok' => true, 'message' => 'Absen masuk berhasil dicatat pada '.$now->format('H:i').'.', 'attendance' => $record];
            });
        } catch (UniqueConstraintViolationException) {
            return ['ok' => false, 'message' => 'Absensi hari ini sudah tercatat. Hubungi HR jika perlu koreksi.'];
        }

        return $result;
    }

    /**
     * Proses Clock-Out: mencari absensi terbuka milik karyawan (mendukung lintas tanggal).
     *
     * @return array{code: string, message: string, attendance?: object}
     */
    public function webClockOut(int $employeeId, Carbon $now): array
    {
        $source = config('tim1.attendance.clock_source_web', 'web');

        $result = DB::transaction(function () use ($employeeId, $now, $source): array {
            $openAttendance = $this->findOpenAttendanceForUpdate($employeeId);

            if (! $openAttendance) {
                $todayCompleted = DB::table('attendances')
                    ->where('employee_id', $employeeId)
                    ->whereDate('attendance_date', $now->toDateString())
                    ->where(function ($q): void {
                        $q->whereNotNull('check_out')->orWhereNotNull('check_out_at');
                    })
                    ->first();

                if ($todayCompleted) {
                    return ['code' => 'complete', 'message' => 'Absensi pulang hari ini sudah selesai tercatat.'];
                }

                return ['code' => 'missing', 'message' => 'Absen masuk belum tercatat. Silakan absen masuk terlebih dahulu.'];
            }

            $checkInAt = $openAttendance->check_in_at
                ? Carbon::parse($openAttendance->check_in_at, config('app.timezone'))
                : Carbon::parse($openAttendance->attendance_date.' '.$openAttendance->check_in, config('app.timezone'));

            $workedMinutes = $now->greaterThanOrEqualTo($checkInAt)
                ? (int) $checkInAt->diffInMinutes($now)
                : 0;

            // Penulisan data disatukan dengan jalur API di updateClockOut().
            $this->updateClockOut(
                $employeeId,
                (int) $openAttendance->id,
                $openAttendance->schedule_id ? (int) $openAttendance->schedule_id : null,
                (string) $openAttendance->attendance_date,
                $now->format('H:i:s'),
                $now,
                $workedMinutes,
                $source,
                $now
            );

            $updated = DB::table('attendances')->where('id', $openAttendance->id)->first();

            return [
                'code' => 'recorded',
                'message' => 'Absen pulang berhasil dicatat pada '.$now->format('H:i').'.',
                'attendance' => $updated,
            ];
        });

        return $result;
    }

    /**
     * Cari absensi terbuka (sudah check-in, belum check-out) tanpa terikat tanggal kalender hari ini saja.
     */
    public function findOpenAttendanceForUpdate(int $employeeId): ?object
    {
        return DB::table('attendances')
            ->where('employee_id', $employeeId)
            ->where(function ($q): void {
                $q->whereNotNull('check_in_at')->orWhereNotNull('check_in');
            })
            ->whereNull('check_out_at')
            ->whereNull('check_out')
            ->orderByDesc('attendance_date')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();
    }

    /**
     * Satu tempat penulisan absen masuk + event clock-in.
     * Dipakai oleh webClockIn() dan AttendanceApiController::record().
     *
     * @param array $data schedule, start_at, end_at, late_minutes, status, notes,
     *                    source, now, check_out (opsional)
     */
    public function insertClockIn(
        int $employeeId,
        string $attendanceDate,
        string $time,
        Carbon $eventAt,
        array $data
    ): int {
        $schedule = $data['schedule'] ?? null;
        $startAt = $data['start_at'] ?? null;
        $endAt = $data['end_at'] ?? null;
        $now = $data['now'] ?? $eventAt;
        $source = $data['source'] ?? config('tim1.attendance.clock_source_web', 'web');

        $id = DB::table('attendances')->insertGetId([
            'employee_id' => $employeeId,
            'attendance_date' => $attendanceDate,
            'check_in' => $time,
            'check_out' => $data['check_out'] ?? null,
            'schedule_id' => $schedule?->id,
            'scheduled_start_at' => $startAt?->toDateTimeString(),
            'scheduled_end_at' => $endAt?->toDateTimeString(),
            'check_in_at' => $eventAt->toDateTimeString(),
            'late_minutes' => $data['late_minutes'] ?? 0,
            'source' => $source,
            'status' => $data['status'] ?? 'Hadir',
            'notes' => $data['notes'] ?? null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        AttendanceClockEvent::create([
            'employee_id' => $employeeId,
            'attendance_date' => $attendanceDate,
            'event_type' => 'in',
            'event_at' => $eventAt,
            'source' => $source,
        ]);

        return $id;
    }

    /**
     * Satu tempat penutupan absensi + event clock-out + penyelesaian jadwal kerja.
     * Dipakai oleh webClockOut() dan AttendanceApiController::record().
     */
    public function updateClockOut(
        int $employeeId,
        int $attendanceId,
        ?int $scheduleId,
        string $attendanceDate,
        string $time,
        Carbon $eventAt,
        ?int $workedMinutes,
        string $source,
        Carbon $now,
        bool $completeSchedule = true
    ): void {
        DB::table('attendances')->where('id', $attendanceId)->update([
            'check_out' => $time,
            'check_out_at' => $eventAt->toDateTimeString(),
            'worked_minutes' => $workedMinutes,
            'updated_at' => $now,
        ]);

        AttendanceClockEvent::create([
            'employee_id' => $employeeId,
            'attendance_date' => $attendanceDate,
            'event_type' => 'out',
            'event_at' => $eventAt,
            'source' => $source,
        ]);

        if (! $completeSchedule || ! $scheduleId) {
            return;
        }

        $schedule = EmployeeWorkSchedule::whereKey($scheduleId)->lockForUpdate()->first();
        if ($schedule
            && $schedule->status === config('tim1.schedule.approved_status', 'Disetujui')
            && $eventAt->greaterThanOrEqualTo($schedule->end_at)) {
            $schedule->update(['status' => config('tim1.schedule.completed_status', 'Selesai')]);
        }
    }

    /**
     * Ambil absensi aktif untuk ditampilkan di panel absensi karyawan (prioritas shift terbuka, lalu hari ini).
     */
    public function currentAttendanceForDisplay(int $employeeId, Carbon $today): ?object
    {
        $open = DB::table('attendances')
            ->where('employee_id', $employeeId)
            ->where(function ($q): void {
                $q->whereNotNull('check_in_at')->orWhereNotNull('check_in');
            })
            ->whereNull('check_out_at')
            ->whereNull('check_out')
            ->orderByDesc('attendance_date')
            ->orderByDesc('id')
            ->first();

        if ($open) {
            return $open;
        }

        return DB::table('attendances')
            ->where('employee_id', $employeeId)
            ->whereDate('attendance_date', $today->toDateString())
            ->first();
    }

    /**
     * Evaluasi dan tetapkan ALPA otomatis per karyawan berdasarkan jadwal efektif masing-masing.
     *
     * @return array{marked: int, skipped_holiday: bool, waiting_regular_end: bool, pending_skipped: int, expired_pending: int, holiday_message: ?string}
     */
    public function markAbsentForMoment(Carbon $now): array
    {
        $settings = DB::table('attendance_settings')->where('id', 1)->first();
        if (! $settings) {
            return [
                'marked' => 0,
                'skipped_holiday' => false,
                'waiting_regular_end' => false,
                'pending_skipped' => 0,
                'expired_pending' => 0,
                'holiday_message' => null,
            ];
        }

        $expiredPending = $this->scheduleService->expireOverduePendingSchedules($now);

        $todayStr = $now->toDateString();
        $yesterdayStr = $now->copy()->subDay()->toDateString();
        $isTodayHoliday = DB::table('company_holidays')->whereDate('holiday_date', $todayStr)->exists();
        $workdays = $this->scheduleService->workdays($settings);
        $isRegularWorkday = ! $isTodayHoliday
            && $now->dayOfWeekIso !== 7
            && (bool) $settings->automatic_alpha
            && in_array($now->dayOfWeekIso, $workdays, true);

        $regularEndTime = $now->dayOfWeekIso === 6
            ? $settings->saturday_end_time
            : $settings->weekday_end_time;
        $alphaGrace = (int) ($settings->alpha_grace_minutes ?? 0);
        $regularAlphaCutoff = Carbon::parse($todayStr.' '.$regularEndTime, config('app.timezone'))->addMinutes($alphaGrace);

        $marked = 0;
        $pendingSkipped = 0;
        $evaluatedRegular = false;

        $employees = DB::table('employees')
            ->where('employment_status', '<>', 'Nonaktif')
            ->orderBy('id')
            ->get();

        $approvedStatuses = [
            config('tim1.schedule.approved_status', 'Disetujui'),
            config('tim1.schedule.completed_status', 'Selesai'),
        ];
        $pendingStatus = config('tim1.schedule.pending_status', 'Menunggu Persetujuan');

        foreach ($employees as $employee) {
            // 1. Evaluasi jadwal fleksibel dari kemarin yang berakhir melewati tengah malam ke hari ini
            $yesterdayFlex = EmployeeWorkSchedule::query()
                ->where('employee_id', $employee->id)
                ->whereIn('status', $approvedStatuses)
                ->whereDate('schedule_date', $yesterdayStr)
                ->where('end_at', '>', $now->copy()->startOfDay()->toDateTimeString())
                ->orderBy('start_at')
                ->first();

            if ($yesterdayFlex && $this->employeeJoinedOnOrBefore($employee, $yesterdayStr)) {
                $flexAlphaAfter = $yesterdayFlex->end_at->copy()->addMinutes($alphaGrace);
                $isYesterdayHoliday = Carbon::parse($yesterdayStr, config('app.timezone'))->dayOfWeekIso === 7
                    || DB::table('company_holidays')->whereDate('holiday_date', $yesterdayStr)->exists();
                $holidayOk = ! $isYesterdayHoliday
                    || $yesterdayFlex->is_holiday_authorized
                    || (($settings->holiday_work_policy ?? 'authorized_only') === 'allow_approved_schedule');

                if ($holidayOk && $settings->automatic_alpha && $now->greaterThanOrEqualTo($flexAlphaAfter)) {
                    $marked += $this->markSingleEmployeeAbsentIfMissing(
                        $employee->id,
                        $yesterdayStr,
                        $now,
                        $yesterdayFlex,
                        'Tidak ada absensi masuk pada jadwal fleksibel ('.$yesterdayFlex->start_at->format('H:i').'–'.$yesterdayFlex->end_at->format('H:i').').'
                    );
                }
            }

            // 2. Evaluasi hari ini untuk karyawan ini
            if (! $this->employeeJoinedOnOrBefore($employee, $todayStr)) {
                continue;
            }

            // Jadwal fleksibel disetujui pada hari ini?
            $todayFlex = EmployeeWorkSchedule::query()
                ->where('employee_id', $employee->id)
                ->whereIn('status', $approvedStatuses)
                ->whereDate('schedule_date', $todayStr)
                ->orderBy('start_at')
                ->first();

            if ($todayFlex) {
                $isHoliday = $isTodayHoliday || $now->dayOfWeekIso === 7;
                $holidayOk = ! $isHoliday
                    || $todayFlex->is_holiday_authorized
                    || (($settings->holiday_work_policy ?? 'authorized_only') === 'allow_approved_schedule');

                if (! $holidayOk || ! $settings->automatic_alpha) {
                    continue;
                }

                $flexAlphaAfter = $todayFlex->end_at->copy()->addMinutes($alphaGrace);
                if ($now->greaterThanOrEqualTo($flexAlphaAfter)) {
                    $marked += $this->markSingleEmployeeAbsentIfMissing(
                        $employee->id,
                        $todayStr,
                        $now,
                        $todayFlex,
                        'Tidak ada absensi masuk pada jadwal fleksibel ('.$todayFlex->start_at->format('H:i').'–'.$todayFlex->end_at->format('H:i').').'
                    );
                }

                continue;
            }

            // Jika hari ini ada pengajuan jadwal fleksibel yang masih Menunggu Persetujuan -> tunda ALPA sampai keputusan / SLA
            $hasPendingToday = EmployeeWorkSchedule::query()
                ->where('employee_id', $employee->id)
                ->where('status', $pendingStatus)
                ->whereDate('schedule_date', $todayStr)
                ->exists();

            if ($hasPendingToday) {
                $pendingSkipped++;

                continue;
            }

            // Jika karyawan baru menyelesaikan/sedang menjalani shift lintas tanggal dari kemarin dan tidak punya jadwal terpisah hari ini,
            // jangan tandai Alpha di tanggal hari ini hanya karena jadwal reguler berakhir.
            if ($yesterdayFlex) {
                continue;
            }

            // Jadwal reguler perusahaan
            if ($isRegularWorkday && $now->greaterThanOrEqualTo($regularAlphaCutoff)) {
                $evaluatedRegular = true;
                $marked += $this->markSingleEmployeeAbsentIfMissing(
                    $employee->id,
                    $todayStr,
                    $now,
                    null,
                    'Tidak ada absensi masuk pada hari kerja terjadwal.',
                    Carbon::parse($todayStr.' '.$settings->start_time, config('app.timezone')),
                    Carbon::parse($todayStr.' '.$regularEndTime, config('app.timezone'))
                );
            }
        }

        $waitingRegularEnd = $isRegularWorkday && ! $evaluatedRegular && $now->lessThan($regularAlphaCutoff);

        return [
            'marked' => $marked,
            'skipped_holiday' => $isTodayHoliday,
            'waiting_regular_end' => $waitingRegularEnd,
            'pending_skipped' => $pendingSkipped,
            'expired_pending' => $expiredPending,
            'holiday_message' => $isTodayHoliday
                ? "Hari ini ({$todayStr}) adalah hari libur perusahaan. Alpha otomatis dilewati."
                : null,
        ];
    }

    private function employeeJoinedOnOrBefore(object $employee, string $date): bool
    {
        if (empty($employee->join_date)) {
            return true;
        }

        return substr((string) $employee->join_date, 0, 10) <= $date;
    }

    private function markSingleEmployeeAbsentIfMissing(
        int $employeeId,
        string $attendanceDate,
        Carbon $now,
        ?EmployeeWorkSchedule $schedule,
        string $notes,
        ?Carbon $regularStartAt = null,
        ?Carbon $regularEndAt = null
    ): int {
        try {
            return DB::transaction(function () use (
                $employeeId,
                $attendanceDate,
                $now,
                $schedule,
                $notes,
                $regularStartAt,
                $regularEndAt
            ): int {
                $existing = DB::table('attendances')
                    ->where('employee_id', $employeeId)
                    ->whereDate('attendance_date', $attendanceDate)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    return 0;
                }

                $attendanceId = DB::table('attendances')->insertGetId([
                    'employee_id' => $employeeId,
                    'attendance_date' => $attendanceDate,
                    'status' => 'Alpha',
                    'notes' => $notes,
                    'schedule_id' => $schedule?->id,
                    'scheduled_start_at' => $schedule?->start_at?->toDateTimeString() ?? $regularStartAt?->toDateTimeString(),
                    'scheduled_end_at' => $schedule?->end_at?->toDateTimeString() ?? $regularEndAt?->toDateTimeString(),
                    'source' => 'scheduler',
                    'is_auto_alpha' => true,
                    'alpha_marked_at' => $now->toDateTimeString(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('audit_logs')->insert([
                    'user_id' => null,
                    'module' => 'attendances',
                    'action' => 'auto_alpha',
                    'record_id' => $attendanceId,
                    'after_data' => json_encode([
                        'employee_id' => $employeeId,
                        'attendance_date' => $attendanceDate,
                        'schedule_id' => $schedule?->id,
                        'status' => 'Alpha',
                    ]),
                    'ip_address' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                return 1;
            });
        } catch (UniqueConstraintViolationException) {
            return 0;
        }
    }
}
