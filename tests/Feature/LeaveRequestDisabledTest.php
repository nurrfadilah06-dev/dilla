<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Web hanya untuk rekap: pengajuan dan persetujuan izin/sakit dinonaktifkan
 * karena aplikasi presensi hanya mencatat masuk/pulang.
 */
class LeaveRequestDisabledTest extends TestCase
{
    use RefreshDatabase;

    private function makeEmployee(string $code = 'LEAVE-01'): Employee
    {
        return Employee::create([
            'employee_code' => $code,
            'name' => 'Karyawan Izin',
            'employment_status' => 'Tetap',
            'join_date' => '2026-01-01',
        ]);
    }

    private function staff(Employee $employee): User
    {
        return User::create([
            'name' => 'Staff Izin', 'email' => 'staff-leave@example.test',
            'password' => 'LongPassphrase!2026', 'role' => 'staff',
            'employee_id' => $employee->id, 'is_active' => true,
        ]);
    }

    private function hr(): User
    {
        return User::create([
            'name' => 'HR', 'email' => 'hr-leave@example.test',
            'password' => 'LongPassphrase!2026', 'role' => 'hr', 'is_active' => true,
        ]);
    }

    public function test_staff_attendance_page_has_no_leave_history(): void
    {
        $employee = $this->makeEmployee();

        $this->actingAs($this->staff($employee))->get('/modul/attendances')
            ->assertOk()
            ->assertDontSee('Riwayat Pengajuan')
            ->assertDontSee('Pengajuan Izin');
    }

    public function test_hr_attendance_page_has_no_pending_leave_panel(): void
    {
        $this->actingAs($this->hr())->get('/modul/attendances')
            ->assertOk()
            ->assertDontSee('Pengajuan Izin dan Sakit');
    }

    public function test_leave_request_endpoints_are_forbidden_by_default(): void
    {
        $staff = $this->staff($this->makeEmployee());
        $hr = $this->hr();

        $this->actingAs($staff)->post('/absensi/pengajuan', [
            'attendance_date' => '2026-12-10',
            'request_type' => 'Izin',
            'reason' => 'Keperluan keluarga',
        ])->assertForbidden();

        $this->actingAs($hr)->post('/absensi/pengajuan/1/setujui', ['review_note' => 'ok'])
            ->assertForbidden();
        $this->actingAs($hr)->post('/absensi/pengajuan/1/tolak', ['review_note' => 'tidak'])
            ->assertForbidden();
    }
}
