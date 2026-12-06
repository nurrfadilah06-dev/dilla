<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeWorkSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Tim1FlexibleScheduleAndAttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Test ini menguji logika clock-in/out web; di produksi fitur ini mati.
        config(['tim1.attendance.web_clock_enabled' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createEmployee(string $code, string $name, string $status = 'Tetap', ?string $joinDate = null): Employee
    {
        return Employee::create([
            'employee_code' => $code,
            'name' => $name,
            'employment_status' => $status,
            'join_date' => $joinDate,
            'base_salary' => 4500000,
        ]);
    }

    private function createUser(string $role, ?int $employeeId = null): User
    {
        return User::create([
            'name' => ucfirst($role).' Test',
            'email' => $role.'-'.uniqid().'@sched.example.test',
            'password' => 'LongPassphrase!2026',
            'role' => $role,
            'employee_id' => $employeeId,
            'is_active' => true,
        ]);
    }

    public function test_flexible_schedule_creation_approval_rejection_overlap_and_revision(): void
    {
        $emp = $this->createEmployee('FLEX-01', 'Karyawan Fleksibel');
        $inactiveEmp = $this->createEmployee('FLEX-OFF', 'Nonaktif', 'Nonaktif');
        $staff = $this->createUser('staff', $emp->id);
        $ops = $this->createUser('operations');
        $hr = $this->createUser('hr');

        // 1. Karyawan mengajukan jadwal lebih pagi (06:00 - 14:00)
        $this->actingAs($staff)->post(route('tim1.schedules.store'), [
            'start_at' => '2026-12-03 06:00',
            'end_at' => '2026-12-03 14:00',
            'work_type' => 'Pagi Awal',
            'reason' => 'Persiapan deployment pagi',
            'location' => 'Kantor Pusat',
            'responsible_person' => 'Manajer Ops',
            'submit_action' => 'submit',
        ])->assertRedirect();

        $morning = EmployeeWorkSchedule::firstOrFail();
        $this->assertSame('Menunggu Persetujuan', $morning->status);

        // Pembuat pengajuan tidak boleh menyetujui pengajuannya sendiri
        $this->actingAs($staff)->post(route('tim1.schedules.approve', $morning))->assertForbidden();

        // Karyawan nonaktif / jadwal untuk karyawan nonaktif ditolak
        $this->actingAs($hr)->post(route('tim1.schedules.store'), [
            'employee_id' => $inactiveEmp->id,
            'mode' => 'admin',
            'start_at' => '2026-12-03 09:00',
            'end_at' => '2026-12-03 17:00',
            'reason' => 'Test nonaktif',
        ])->assertSessionHasErrors('employee_id');

        // Operations menyetujui pengajuan
        $this->actingAs($ops)->post(route('tim1.schedules.approve', $morning), [
            'change_note' => 'Disetujui sesuai kebutuhan rilis',
        ])->assertRedirect(route('tim1.schedules.show', $morning));

        $morning->refresh();
        $this->assertSame('Disetujui', $morning->status);

        // Jadwal bertabrakan ditolak (2026-12-03 13:00 - 18:00 bertabrakan dengan 06:00 - 14:00)
        $this->actingAs($hr)->post(route('tim1.schedules.store'), [
            'employee_id' => $emp->id,
            'mode' => 'admin',
            'start_at' => '2026-12-03 13:00',
            'end_at' => '2026-12-03 18:00',
            'reason' => 'Overlap test',
        ])->assertSessionHasErrors('start_at');

        // Jadwal lintas tanggal (2026-12-03 20:00 - 2026-12-04 04:00) oleh Admin langsung -> sah dan disetujui
        $this->actingAs($hr)->post(route('tim1.schedules.store'), [
            'employee_id' => $emp->id,
            'mode' => 'admin',
            'start_at' => '2026-12-03 20:00',
            'end_at' => '2026-12-04 04:00',
            'work_type' => 'Maintenance Malam',
            'reason' => 'Migrasi database malam',
        ])->assertRedirect();

        $overnight = EmployeeWorkSchedule::where('work_type', 'Maintenance Malam')->firstOrFail();
        $this->assertSame('Disetujui', $overnight->status);
        $this->assertSame(480, $overnight->durationMinutes());

        // Overlap pada tanggal berikutnya (2026-12-04 03:00 - 10:00 bertabrakan 1 jam dengan 20:00 - 04:00)
        $this->actingAs($staff)->post(route('tim1.schedules.store'), [
            'start_at' => '2026-12-04 03:00',
            'end_at' => '2026-12-04 10:00',
            'reason' => 'Bentrok lintas tanggal',
            'submit_action' => 'submit',
        ])->assertSessionHasErrors('start_at');

        // Mekanisme revisi eksplisit pada jadwal Disetujui
        $this->actingAs($hr)->put(route('tim1.schedules.update', $overnight), [
            'start_at' => '2026-12-03 21:00',
            'end_at' => '2026-12-04 05:00',
            'work_type' => 'Maintenance Malam',
            'reason' => 'Migrasi database malam',
            'change_note' => 'Geser 1 jam sesuai jadwal downtime',
        ])->assertRedirect();

        $overnight->refresh();
        $this->assertSame('Dibatalkan', $overnight->status);
        $this->assertDatabaseHas('employee_work_schedules', [
            'revision_of_id' => $overnight->id,
            'status' => 'Disetujui',
            'change_note' => 'Geser 1 jam sesuai jadwal downtime',
        ]);
    }

    public function test_various_shift_windows_and_cross_midnight_clock_in_and_clock_out(): void
    {
        $hr = $this->createUser('hr');
        $empMorning = $this->createEmployee('SH-PAGI', 'Shift Pagi');
        $empNoon = $this->createEmployee('SH-SIANG', 'Shift Siang');
        $empEvening = $this->createEmployee('SH-SORE', 'Shift Sore');
        $empEarly = $this->createEmployee('SH-DINI', 'Shift Dini Hari');
        $empCross = $this->createEmployee('SH-MALAM', 'Shift Lintas Tanggal');
        $empRegular = $this->createEmployee('SH-REG', 'Shift Reguler');

        $staffMorning = $this->createUser('staff', $empMorning->id);
        $staffEarly = $this->createUser('staff', $empEarly->id);
        $staffCross = $this->createUser('staff', $empCross->id);
        $staffRegular = $this->createUser('staff', $empRegular->id);

        // Buat jadwal bervariasi pada Kamis 2026-12-03
        $shifts = [
            [$empMorning->id, '2026-12-03 06:00', '2026-12-03 14:00'],
            [$empNoon->id, '2026-12-03 10:00', '2026-12-03 18:00'],
            [$empEvening->id, '2026-12-03 14:00', '2026-12-03 22:00'],
            [$empEarly->id, '2026-12-03 01:00', '2026-12-03 07:00'], // durasi 6 jam
            [$empCross->id, '2026-12-03 20:00', '2026-12-04 04:00'], // lintas tanggal
        ];
        foreach ($shifts as [$empId, $start, $end]) {
            $this->actingAs($hr)->post(route('tim1.schedules.store'), [
                'employee_id' => $empId,
                'mode' => 'admin',
                'start_at' => $start,
                'end_at' => $end,
                'reason' => 'Penjadwalan fleksibel',
            ])->assertRedirect();
        }

        // Shift dini hari: clock-in tepat waktu pukul 01:10 -> Hadir
        $this->travelTo(Carbon::parse('2026-12-03 01:10:00', 'Asia/Makassar'));
        $this->actingAs($staffEarly)->post(route('attendance.clock-in'))->assertSessionHas('success');
        $this->assertDatabaseHas('attendances', [
            'employee_id' => $empEarly->id,
            'attendance_date' => '2026-12-03',
            'status' => 'Hadir',
        ]);

        // Shift pagi 06:00: clock-in terlambat pukul 07:15 (toleransi 60m -> >07:00) -> Terlambat (75 menit)
        $this->travelTo(Carbon::parse('2026-12-03 07:15:00', 'Asia/Makassar'));
        $this->actingAs($staffMorning)->post(route('attendance.clock-in'))->assertSessionHas('success');
        $this->assertDatabaseHas('attendances', [
            'employee_id' => $empMorning->id,
            'attendance_date' => '2026-12-03',
            'status' => 'Terlambat',
            'late_minutes' => 75,
        ]);

        // Shift lintas tanggal 20:00: jika mencoba clock-in jam 08:00 pagi ditolak karena belum waktunya!
        $this->travelTo(Carbon::parse('2026-12-03 08:05:00', 'Asia/Makassar'));
        $this->actingAs($staffCross)->post(route('attendance.clock-in'))->assertSessionHas('error');

        // Karyawan reguler tetap ikut jadwal reguler 08:00 -> Hadir saat 08:05
        $this->actingAs($staffRegular)->post(route('attendance.clock-in'))->assertSessionHas('success');
        $this->assertDatabaseHas('attendances', [
            'employee_id' => $empRegular->id,
            'attendance_date' => '2026-12-03',
            'status' => 'Hadir',
            'schedule_id' => null,
        ]);

        // Shift lintas tanggal: clock-in pada 3 Des pukul 20:05
        $this->travelTo(Carbon::parse('2026-12-03 20:05:00', 'Asia/Makassar'));
        $this->actingAs($staffCross)->post(route('attendance.clock-in'))->assertSessionHas('success');
        $this->assertDatabaseHas('attendances', [
            'employee_id' => $empCross->id,
            'attendance_date' => '2026-12-03',
            'status' => 'Hadir',
        ]);

        // Pada tengah malam 4 Des pukul 00:05 scheduler ALPA berjalan -> tidak boleh membuat ALPA baru / memutus shift!
        $this->travelTo(Carbon::parse('2026-12-04 00:05:00', 'Asia/Makassar'));
        $this->artisan('attendance:mark-absent')->assertExitCode(0);
        $this->assertSame(1, DB::table('attendances')->where('employee_id', $empCross->id)->count());

        // Clock-out pada 4 Des pukul 04:05 -> memperbarui catatan absensi 3 Des (BUKAN membuat baris 4 Des)
        $this->travelTo(Carbon::parse('2026-12-04 04:05:00', 'Asia/Makassar'));
        $this->actingAs($staffCross)->post(route('attendance.clock-out'))->assertSessionHas('success');

        $this->assertSame(1, DB::table('attendances')->where('employee_id', $empCross->id)->count());
        $crossAttendance = DB::table('attendances')->where('employee_id', $empCross->id)->first();
        $this->assertSame('2026-12-03', $crossAttendance->attendance_date);
        $this->assertSame('04:05:00', $crossAttendance->check_out);
        $this->assertSame(480, (int) $crossAttendance->worked_minutes);
    }

    public function test_individual_alpha_scheduler_handles_flexible_pending_rejected_holiday_and_idempotency(): void
    {
        $hr = $this->createUser('hr');
        $empFlexLate = $this->createEmployee('ALP-FLEX', 'Flex Malam', 'Tetap', '2026-12-01');
        $empOpen = $this->createEmployee('ALP-OPEN', 'Belum Clock Out', 'Tetap', '2026-12-01');
        $empPending = $this->createEmployee('ALP-PEND', 'Pending Jadwal', 'Tetap', '2026-12-01');
        $empRejected = $this->createEmployee('ALP-REJ', 'Ditolak Jadwal', 'Tetap', '2026-12-01');
        $empReg = $this->createEmployee('ALP-REG', 'Reguler Absen', 'Tetap', '2026-12-01');

        $staffPending = $this->createUser('staff', $empPending->id);
        $staffRejected = $this->createUser('staff', $empRejected->id);
        $staffOpen = $this->createUser('staff', $empOpen->id);

        // Flex malam 2026-12-03 20:00 -> 2026-12-04 04:00 (belum selesai saat jam 17:00)
        $this->actingAs($hr)->post(route('tim1.schedules.store'), [
            'employee_id' => $empFlexLate->id,
            'mode' => 'admin',
            'start_at' => '2026-12-03 20:00',
            'end_at' => '2026-12-04 04:00',
            'reason' => 'Shift malam',
        ]);

        // Pending jadwal hari ini
        $this->actingAs($staffPending)->post(route('tim1.schedules.store'), [
            'start_at' => '2026-12-03 14:00',
            'end_at' => '2026-12-03 22:00',
            'reason' => 'Pengajuan belum diputus',
            'submit_action' => 'submit',
        ]);

        // Ditolak jadwal -> kembali ikut jadwal reguler
        $this->actingAs($staffRejected)->post(route('tim1.schedules.store'), [
            'start_at' => '2026-12-03 14:00',
            'end_at' => '2026-12-03 22:00',
            'reason' => 'Minta shift sore',
            'submit_action' => 'submit',
        ]);
        $rejSched = EmployeeWorkSchedule::where('employee_id', $empRejected->id)->firstOrFail();
        $this->actingAs($hr)->post(route('tim1.schedules.reject', $rejSched), [
            'rejection_reason' => 'Tetap ikut reguler',
        ]);

        // empOpen sudah clock-in jam 08:10 tapi belum clock-out
        $this->travelTo(Carbon::parse('2026-12-03 08:10:00', 'Asia/Makassar'));
        $this->actingAs($staffOpen)->post(route('attendance.clock-in'))->assertSessionHas('success');

        // Jam 17:00 (reguler berakhir 16:30):
        // - empReg -> Alpha
        // - empRejected -> Alpha (karena jadwal fleksibelnya ditolak, kembali reguler)
        // - empOpen -> TIDAK Alpha (sudah clock-in meski belum clock-out)
        // - empFlexLate -> TIDAK Alpha (shift baru mulai 20:00)
        // - empPending -> TIDAK Alpha (menunggu verifikasi dalam SLA)
        $this->travelTo(Carbon::parse('2026-12-03 17:00:00', 'Asia/Makassar'));
        $this->artisan('attendance:mark-absent')->assertExitCode(0);

        $this->assertDatabaseHas('attendances', ['employee_id' => $empReg->id, 'attendance_date' => '2026-12-03', 'status' => 'Alpha']);
        $this->assertDatabaseHas('attendances', ['employee_id' => $empRejected->id, 'attendance_date' => '2026-12-03', 'status' => 'Alpha']);
        $this->assertDatabaseHas('attendances', ['employee_id' => $empOpen->id, 'attendance_date' => '2026-12-03', 'status' => 'Hadir']);
        $this->assertDatabaseMissing('attendances', ['employee_id' => $empFlexLate->id, 'attendance_date' => '2026-12-03']);
        $this->assertDatabaseMissing('attendances', ['employee_id' => $empPending->id, 'attendance_date' => '2026-12-03']);

        // Jalankan scheduler berulang -> tetap idempotent (tidak ada Alpha ganda)
        $this->artisan('attendance:mark-absent')->assertExitCode(0);
        $this->assertSame(1, DB::table('attendances')->where('employee_id', $empReg->id)->count());

        // Setelah shift malam berakhir (2026-12-04 05:00) dan empFlexLate tidak pernah clock-in -> barulah ditandai Alpha untuk 2026-12-03
        $this->travelTo(Carbon::parse('2026-12-04 05:00:00', 'Asia/Makassar'));
        $this->artisan('attendance:mark-absent')->assertExitCode(0);
        $this->assertDatabaseHas('attendances', [
            'employee_id' => $empFlexLate->id,
            'attendance_date' => '2026-12-03',
            'status' => 'Alpha',
            'is_auto_alpha' => 1,
        ]);
        // Tidak menghasilkan Alpha palsu pada 2026-12-04 saat subuh
        $this->assertDatabaseMissing('attendances', [
            'employee_id' => $empFlexLate->id,
            'attendance_date' => '2026-12-04',
        ]);
    }

    public function test_holiday_flexible_schedule_requires_authorization(): void
    {
        $hr = $this->createUser('hr');
        $emp = $this->createEmployee('HOL-FLEX', 'Petugas Hari Libur', 'Tetap', '2026-12-01');
        $staff = $this->createUser('staff', $emp->id);

        DB::table('company_holidays')->insert([
            'holiday_date' => '2026-12-25',
            'description' => 'Natal',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Admin menetapkan jadwal khusus hari libur yang diotorisasi
        $this->actingAs($hr)->post(route('tim1.schedules.store'), [
            'employee_id' => $emp->id,
            'mode' => 'admin',
            'start_at' => '2026-12-25 09:00',
            'end_at' => '2026-12-25 15:00',
            'reason' => 'Piket siaga libur nasional',
            'is_holiday_authorized' => 1,
        ])->assertRedirect();

        $this->travelTo(Carbon::parse('2026-12-25 09:05:00', 'Asia/Makassar'));
        $this->actingAs($staff)->post(route('attendance.clock-in'))->assertSessionHas('success');
        $this->assertDatabaseHas('attendances', [
            'employee_id' => $emp->id,
            'attendance_date' => '2026-12-25',
            'status' => 'Hadir',
        ]);
    }

    public function test_schedule_draft_edit_cancel_sla_expiry_api_cross_midnight_and_correction(): void
    {
        $hr = $this->createUser('hr');
        $emp = $this->createEmployee('MISC-01', 'Karyawan Lengkap', 'Tetap', '2026-12-01');
        $staff = $this->createUser('staff', $emp->id);

        // 1. Draft -> edit -> submit -> cancel
        $this->actingAs($staff)->post(route('tim1.schedules.store'), [
            'start_at' => '2026-12-10 10:00',
            'end_at' => '2026-12-10 18:00',
            'reason' => 'Draft awal',
            'submit_action' => 'draft',
        ])->assertRedirect();

        $draft = EmployeeWorkSchedule::where('employee_id', $emp->id)->firstOrFail();
        $this->assertSame('Draft', $draft->status);

        $this->actingAs($staff)->get(route('tim1.schedules.edit', $draft))->assertOk();
        $this->actingAs($staff)->put(route('tim1.schedules.update', $draft), [
            'start_at' => '2026-12-10 11:00',
            'end_at' => '2026-12-10 19:00',
            'reason' => 'Draft diperbarui',
            'submit_action' => 'submit',
        ])->assertRedirect();

        $draft->refresh();
        $this->assertSame('Menunggu Persetujuan', $draft->status);

        $this->actingAs($staff)->post(route('tim1.schedules.cancel', $draft), [
            'cancel_reason' => 'Batal karena agenda digeser',
        ])->assertRedirect();
        $draft->refresh();
        $this->assertSame('Dibatalkan', $draft->status);

        // 2. Pengajuan pending yang melewati SLA 24 jam diselesaikan otomatis agar tidak menunda ALPA tanpa batas
        $this->travelTo(Carbon::parse('2026-12-07 07:00:00', 'Asia/Makassar'));
        $this->actingAs($staff)->post(route('tim1.schedules.store'), [
            'start_at' => '2026-12-07 14:00',
            'end_at' => '2026-12-07 20:00',
            'reason' => 'Pending lewat SLA',
            'submit_action' => 'submit',
        ])->assertRedirect();

        $this->travelTo(Carbon::parse('2026-12-08 16:00:00', 'Asia/Makassar'));
        $this->artisan('attendance:mark-absent')->assertExitCode(0);
        $this->assertSame(
            'Ditolak',
            EmployeeWorkSchedule::where('employee_id', $emp->id)
                ->whereDate('schedule_date', '2026-12-07')
                ->value('status')
        );

        // 3. API real-time sync untuk shift lintas tanggal (2026-12-11 20:00 - 2026-12-12 04:00)
        $this->actingAs($hr)->post(route('tim1.schedules.store'), [
            'employee_id' => $emp->id,
            'mode' => 'admin',
            'start_at' => '2026-12-11 20:00',
            'end_at' => '2026-12-12 04:00',
            'reason' => 'API cross midnight',
        ])->assertRedirect();

        config(['services.attendance.api_key' => 'api-test-key']);
        $this->postJson('/api/v1/attendance/record', [
            'employee_code' => 'MISC-01',
            'type' => 'in',
            'timestamp' => '2026-12-11 20:10:00',
        ], ['X-API-KEY' => 'api-test-key'])->assertOk()->assertJsonPath('data.attendance_date', '2026-12-11');

        $this->postJson('/api/v1/attendance/record', [
            'employee_code' => 'MISC-01',
            'type' => 'out',
            'timestamp' => '2026-12-12 04:10:00',
        ], ['X-API-KEY' => 'api-test-key'])
            ->assertOk()
            ->assertJsonPath('data.attendance_date', '2026-12-11')
            ->assertJsonPath('data.check_out', '04:10:00');

        // 4. Koreksi absensi lintas tanggal oleh HR mencatat riwayat di audit_logs
        $attId = DB::table('attendances')->where('employee_id', $emp->id)->whereDate('attendance_date', '2026-12-11')->value('id');
        $this->actingAs($hr)->put(route('attendance.correction.update', $attId), [
            'check_in' => '20:00',
            'check_out' => '04:00',
            'cross_midnight' => '1',
            'status' => 'Hadir',
            'reason' => 'Koreksi shift malam sesuai log mesin',
        ])->assertRedirect();

        $this->assertDatabaseHas('attendances', [
            'id' => $attId,
            'check_in' => '20:00:00',
            'check_out' => '04:00:00',
            'worked_minutes' => 480,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'module' => 'attendances',
            'action' => 'corrected',
            'record_id' => $attId,
        ]);
    }
}
