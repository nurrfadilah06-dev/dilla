<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Panel persetujuan jadwal hanya muncul untuk yang berhak; selain itu
 * halaman menampilkan penjelasan, bukan area kosong.
 */
class ScheduleApprovalVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $email, ?int $employeeId = null): User
    {
        return User::create([
            'name' => ucfirst($role),
            'email' => $email,
            'password' => 'LongPassphrase!2026',
            'role' => $role,
            'employee_id' => $employeeId,
            'is_active' => true,
        ]);
    }

    private function makeEmployee(string $code = 'TEST-KRY-900'): int
    {
        return DB::table('employees')->insertGetId([
            'employee_code' => $code,
            'name' => 'Karyawan Jadwal',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function pendingSchedule(int $employeeId, ?int $requestedBy): int
    {
        return DB::table('employee_work_schedules')->insertGetId([
            'employee_id' => $employeeId,
            'schedule_date' => '2026-12-20',
            'start_at' => '2026-12-20 09:00:00',
            'end_at' => '2026-12-20 17:00:00',
            'kind' => 'request',
            'status' => 'Menunggu Persetujuan',
            'reason' => 'Uji tampilan persetujuan',
            'requested_by' => $requestedBy,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_approver_sees_explanation_for_own_request_instead_of_panel(): void
    {
        $admin = $this->makeUser('super_admin', 'admin-own@example.test');
        $employeeId = $this->makeEmployee();
        $scheduleId = $this->pendingSchedule($employeeId, $admin->id);

        $this->actingAs($admin)->get('/jadwal-kerja/'.$scheduleId)
            ->assertOk()
            ->assertSee('Menunggu Persetujuan Pihak Lain')
            ->assertSee('pembuat pengajuan ini')
            ->assertDontSee('Setujui Jadwal');
    }

    public function test_approver_sees_panel_for_request_made_by_someone_else(): void
    {
        $admin = $this->makeUser('super_admin', 'admin-other@example.test');
        $staff = $this->makeUser('staff', 'staff-other@example.test');
        $employeeId = $this->makeEmployee('TEST-KRY-901');
        $scheduleId = $this->pendingSchedule($employeeId, $staff->id);

        $this->actingAs($admin)->get('/jadwal-kerja/'.$scheduleId)
            ->assertOk()
            ->assertSee('Pemeriksaan & Persetujuan Jadwal', false)
            ->assertSee('Setujui Jadwal')
            ->assertDontSee('Menunggu Persetujuan Pihak Lain');
    }

    public function test_role_without_approval_right_sees_reason(): void
    {
        $director = $this->makeUser('director', 'director-view@example.test');
        $staff = $this->makeUser('staff', 'staff-two@example.test');
        $employeeId = $this->makeEmployee('TEST-KRY-902');
        $scheduleId = $this->pendingSchedule($employeeId, $staff->id);

        $this->actingAs($director)->get('/jadwal-kerja/'.$scheduleId)
            ->assertOk()
            ->assertSee('Menunggu Persetujuan Pihak Lain')
            ->assertSee('tidak berwenang menyetujui jadwal')
            ->assertDontSee('Setujui Jadwal');
    }
}