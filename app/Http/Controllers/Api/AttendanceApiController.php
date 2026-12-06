<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Tim1\AttendanceService;
use App\Services\Tim1\WorkScheduleService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class AttendanceApiController extends Controller
{
    public function __construct(
        private readonly WorkScheduleService $scheduleService,
        private readonly AttendanceService $attendanceService
    ) {}

    /**
     * Endpoint untuk memeriksa status kesiapan API Absensi.
     */
    public function status(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'service' => 'SIM-LJI Attendance Real-Time Sync API',
            'version' => '1.0',
            'status' => 'ready',
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Endpoint sinkronisasi presensi real-time dari aplikasi absensi eksternal.
     */
    public function record(Request $request): JsonResponse
    {
        // 1. Verifikasi API Key
        $configuredKey = config('services.attendance.api_key') ?: env('ATTENDANCE_API_KEY');
        $incomingKey = $request->header('X-API-KEY') ?: $request->bearerToken();

        if (empty($configuredKey)) {
            if (app()->environment('production')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Layanan API belum dikonfigurasi. Hubungi Administrator.',
                ], 500);
            }
        } elseif (! hash_equals($configuredKey, (string) $incomingKey)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: API Key tidak valid atau tidak disertakan pada header X-API-KEY.',
            ], 401);
        }

        // 2. Validasi Payload
        $validator = Validator::make($request->all(), [
            'employee_code' => ['required_without:employee_id', 'nullable', 'string', 'max:30'],
            'employee_id' => ['required_without:employee_code', 'nullable', 'integer'],
            'type' => ['required', Rule::in(['in', 'out', 'masuk', 'pulang'])],
            'attendance_date' => ['nullable', 'date_format:Y-m-d'],
            'time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/'],
            'timestamp' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Data presensi tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();

        // 3. Identifikasi Karyawan
        $employeeQuery = DB::table('employees');
        if (! empty($validated['employee_id'])) {
            $employeeQuery->where('id', $validated['employee_id']);
        } else {
            $employeeQuery->where('employee_code', $validated['employee_code']);
        }

        $employee = $employeeQuery->first();
        if (! $employee) {
            return response()->json([
                'success' => false,
                'message' => 'Karyawan tidak ditemukan di database SIM-LJI.',
            ], 404);
        }

        if ($employee->employment_status === 'Nonaktif') {
            return response()->json([
                'success' => false,
                'message' => 'Karyawan berstatus Nonaktif.',
            ], 422);
        }

        // 4. Hitung Waktu dan Tanggal Presensi
        $now = now();
        $tz = config('app.timezone');
        if (! empty($validated['timestamp'])) {
            $eventAt = Carbon::parse($validated['timestamp'], $tz);
            $date = $eventAt->toDateString();
            $time = $eventAt->format('H:i:s');
        } else {
            $date = $validated['attendance_date'] ?? $now->toDateString();
            $timeRaw = $validated['time'] ?? $now->format('H:i:s');
            $time = strlen($timeRaw) === 5 ? $timeRaw.':00' : $timeRaw;
            $eventAt = Carbon::parse($date.' '.$time, $tz);
        }

        $type = in_array($validated['type'], ['in', 'masuk'], true) ? 'in' : 'out';
        $notes = $validated['notes'] ?? 'Sinkronisasi real-time dari aplikasi presensi';
        $source = config('tim1.attendance.clock_source_api', 'api');

        // 5. Jadwal Kerja Efektif (Fleksibel > Reguler)
        $effective = $this->scheduleService->resolveEffectiveScheduleForMoment((int) $employee->id, $eventAt);

        if ($type === 'in') {
            if (! $effective['is_workday']) {
                return response()->json([
                    'success' => false,
                    'message' => 'Hari tersebut ('.$date.') bukan merupakan hari kerja terjadwal.',
                ], 422);
            }

            $attendanceDate = $effective['schedule_date'];
            /** @var Carbon $lateAfter */
            $lateAfter = $effective['late_after'];
            /** @var Carbon $startAt */
            $startAt = $effective['start_at'];
            /** @var Carbon $endAt */
            $endAt = $effective['end_at'];
            $schedule = $effective['schedule'];

            $lateMinutes = $eventAt->greaterThan($lateAfter) ? (int) $startAt->diffInMinutes($eventAt) : 0;
            $status = $eventAt->greaterThan($lateAfter) ? 'Terlambat' : 'Hadir';
        } else {
            $attendanceDate = $date;
            $lateMinutes = 0;
            $status = 'Alpha';
            $schedule = null;
            $startAt = null;
            $endAt = null;
        }

        // 6. Simpan / Perbarui Presensi Secara Transaksional
        try {
            $result = DB::transaction(function () use (
                $attendanceDate,
                $date,
                $effective,
                $employee,
                $endAt,
                $eventAt,
                $lateMinutes,
                $notes,
                $now,
                $schedule,
                $source,
                $startAt,
                $status,
                $time,
                $type,
                $tz
            ): array {
                if ($type === 'in') {
                    $existing = DB::table('attendances')
                        ->where('employee_id', $employee->id)
                        ->whereDate('attendance_date', $attendanceDate)
                        ->lockForUpdate()
                        ->first();

                    if ($existing) {
                        if (in_array($existing->status, ['Izin', 'Sakit'], true)) {
                            return ['action' => 'leave_conflict', 'attendance_date' => $attendanceDate, 'record_id' => $existing->id, 'status' => $existing->status, 'check_in' => $existing->check_in, 'check_out' => $existing->check_out];
                        }

                        if ($existing->status === 'Alpha' || empty($existing->check_in)) {
                            DB::table('attendances')->where('id', $existing->id)->update([
                                'check_in' => $time,
                                'check_in_at' => $eventAt->toDateTimeString(),
                                'schedule_id' => $schedule?->id,
                                'scheduled_start_at' => $startAt?->toDateTimeString(),
                                'scheduled_end_at' => $endAt?->toDateTimeString(),
                                'late_minutes' => $lateMinutes,
                                'source' => $source,
                                'status' => $status,
                                'notes' => $notes,
                                'updated_at' => $now,
                            ]);

                            return ['action' => 'updated', 'attendance_date' => $attendanceDate, 'record_id' => $existing->id, 'status' => $status, 'check_in' => $time, 'check_out' => $existing->check_out];
                        }

                        return ['action' => 'already_checked_in', 'attendance_date' => $attendanceDate, 'record_id' => $existing->id, 'status' => $existing->status, 'check_in' => $existing->check_in, 'check_out' => $existing->check_out];
                    }

                    // Penulisan absen masuk memakai method yang sama dengan absen web.
                    $id = $this->attendanceService->insertClockIn(
                        (int) $employee->id,
                        (string) $attendanceDate,
                        $time,
                        $eventAt,
                        [
                            'schedule' => $schedule,
                            'start_at' => $startAt,
                            'end_at' => $endAt,
                            'late_minutes' => $lateMinutes,
                            'status' => $status,
                            'notes' => $notes,
                            'source' => $source,
                            'now' => $now,
                            'check_out' => null,
                        ]
                    );

                    return ['action' => 'created', 'attendance_date' => $attendanceDate, 'record_id' => $id, 'status' => $status, 'check_in' => $time, 'check_out' => null];
                }

                // Type === 'out' (Absen Pulang — cari absensi terbuka lintas tanggal lebih dulu)
                $open = $this->attendanceService->findOpenAttendanceForUpdate((int) $employee->id);
                $target = $open ?? DB::table('attendances')
                    ->where('employee_id', $employee->id)
                    ->whereDate('attendance_date', $date)
                    ->lockForUpdate()
                    ->first();

                if ($target) {
                    if (in_array($target->status, ['Izin', 'Sakit'], true)) {
                        return ['action' => 'leave_conflict', 'attendance_date' => $target->attendance_date, 'record_id' => $target->id, 'status' => $target->status, 'check_in' => $target->check_in, 'check_out' => $target->check_out];
                    }

                    $workedMinutes = null;
                    if ($target->check_in_at || $target->check_in) {
                        $inAt = $target->check_in_at
                            ? Carbon::parse($target->check_in_at, $tz)
                            : Carbon::parse($target->attendance_date.' '.$target->check_in, $tz);
                        if ($eventAt->greaterThanOrEqualTo($inAt)) {
                            $workedMinutes = (int) $inAt->diffInMinutes($eventAt);
                        }
                    }

                    // Penutupan absen memakai method yang sama dengan absen web.
                    $this->attendanceService->updateClockOut(
                        (int) $employee->id,
                        (int) $target->id,
                        $target->schedule_id ? (int) $target->schedule_id : null,
                        (string) $target->attendance_date,
                        $time,
                        $eventAt,
                        $workedMinutes,
                        $source,
                        $now
                    );

                    return ['action' => 'checked_out', 'attendance_date' => $target->attendance_date, 'record_id' => $target->id, 'status' => $target->status, 'check_in' => $target->check_in, 'check_out' => $time];
                }

                if (! $effective['is_workday']) {
                    return ['action' => 'non_workday'];
                }

                $id = DB::table('attendances')->insertGetId([
                    'employee_id' => $employee->id,
                    'attendance_date' => $date,
                    'check_in' => null,
                    'check_out' => $time,
                    'check_out_at' => $eventAt->toDateTimeString(),
                    'source' => $source,
                    'status' => 'Alpha',
                    'notes' => $notes.' (Absen pulang tanpa jam masuk — ditetapkan Alpha otomatis)',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                return ['action' => 'created_out_only', 'attendance_date' => $date, 'record_id' => $id, 'status' => 'Alpha', 'check_in' => null, 'check_out' => $time];
            });
        } catch (UniqueConstraintViolationException) {
            return response()->json([
                'success' => false,
                'message' => 'Konflik data presensi: data tanggal ini sedang diproses.',
            ], 409);
        }

        if ($result['action'] === 'non_workday') {
            return response()->json([
                'success' => false,
                'message' => 'Hari tersebut ('.$date.') bukan merupakan hari kerja terjadwal.',
            ], 422);
        }

        if ($result['action'] === 'leave_conflict') {
            return response()->json([
                'success' => false,
                'message' => 'Karyawan tercatat memiliki izin/sakit pada tanggal ini ('.$result['attendance_date'].'). Presensi tidak dapat dicatat.',
                'data' => [
                    'employee_code' => $employee->employee_code,
                    'employee_name' => $employee->name,
                    'attendance_date' => $result['attendance_date'],
                    'status' => $result['status'],
                ],
            ], 422);
        }

        // 7. Audit Log
        DB::table('audit_logs')->insert([
            'user_id' => null,
            'module' => 'attendances',
            'action' => 'api_sync_'.$type,
            'record_id' => $result['record_id'],
            'after_data' => json_encode([
                'employee_code' => $employee->employee_code,
                'employee_name' => $employee->name,
                'attendance_date' => $result['attendance_date'],
                'type' => $type,
                'time' => $time,
                'status' => $result['status'],
                'ip' => $request->ip(),
            ]),
            'ip_address' => $request->ip(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $message = match ($result['action']) {
            'created' => 'Absen masuk berhasil dicatat secara real-time.',
            'updated' => 'Absen masuk berhasil diperbarui dari rekaman sebelumnya.',
            'already_checked_in' => 'Karyawan sudah tercatat absen masuk hari ini.',
            'checked_out' => 'Absen pulang berhasil dicatat secara real-time.',
            'created_out_only' => 'Absen pulang tercatat tanpa absen masuk; status ditetapkan Alpha otomatis.',
            default => 'Presensi berhasil dicatat.',
        };

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => [
                'employee_code' => $employee->employee_code,
                'employee_name' => $employee->name,
                'attendance_date' => $result['attendance_date'],
                'check_in' => $result['check_in'],
                'check_out' => $result['check_out'],
                'status' => $result['status'],
                'time_recorded' => $time,
            ],
        ], 200);
    }
}
