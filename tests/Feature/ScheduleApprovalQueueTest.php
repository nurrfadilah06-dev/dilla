<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Halaman "Persetujuan Jadwal" terpisah dari halaman manajemen "Jadwal Kerja".
 */
class ScheduleApprovalQueueTest extends TestCase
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

    private function makeEmployee(string $code, string $name): int
    {
        return DB::table('employees')->insertGetId([
            'employee_code' => $code,
            'name' => $name,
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
            'reason' => 'Uji antrean persetujuan',
            'requested_by' => $requestedBy,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_staff_and_director_cannot_open_approval_queue(): void
    {
        $this->actingAs($this->makeUser('staff', 'staff-queue@example.test'))
            ->get('/persetujuan-jadwal')->assertForbidden();

        $this->actingAs($this->makeUser('director', 'director-queue@example.test'))
            ->get('/persetujuan-jadwal')->assertForbidden();
    }

    public function test_approver_roles_can_open_approval_queue(): void
    {
        foreach (['super_admin', 'hr', 'operations'] as $role) {
            $this->actingAs($this->makeUser($role, $role.'-queue@example.test'))
                ->get('/persetujuan-jadwal')
                ->assertOk()
                ->assertSee('Antrean Persetujuan Jadwal');
        }
    }

    public function test_queue_separates_decidable_and_other_pending_requests(): void
    {
        $admin = $this->makeUser('super_admin', 'admin-queue@example.test');
        $staff = $this->makeUser('staff', 'staff-queue2@example.test');

        $alphaEmployee = $this->makeEmployee('TEST-KRY-810', 'Karyawan Alpha');
        $betaEmployee = $this->makeEmployee('TEST-KRY-811', 'Karyawan Beta');

        // Diajukan staff → bisa diputuskan admin.
        $this->pendingSchedule($alphaEmployee, $staff->id);
        // Diajukan admin sendiri → bukan kewenangan admin.
        $this->pendingSchedule($betaEmployee, $admin->id);

        $this->actingAs($admin)->get('/persetujuan-jadwal')
            ->assertOk()
            ->assertSee('Karyawan Alpha')
            ->assertSee('Karyawan Beta')
            ->assertSee('Bisa diputuskan')
            ->assertSee('Pihak lain');

        $this->actingAs($admin)->get('/persetujuan-jadwal?kewenangan=bisa')
            ->assertOk()
            ->assertSee('Karyawan Alpha')
            ->assertDontSee('Karyawan Beta');

        $this->actingAs($admin)->get('/persetujuan-jadwal?kewenangan=lain')
            ->assertOk()
            ->assertSee('Karyawan Beta')
            ->assertDontSee('Karyawan Alpha');
    }

    public function test_schedule_page_links_to_separate_approval_queue(): void
    {
        $admin = $this->makeUser('super_admin', 'admin-link@example.test');

        $this->actingAs($admin)->get('/jadwal-kerja')
            ->assertOk()
            ->assertSee('Antrean Persetujuan')
            ->assertSee('/persetujuan-jadwal', false);
    }

    public function test_approving_from_queue_returns_to_queue(): void
    {
        $admin = $this->makeUser('super_admin', 'admin-redirect@example.test');
        $staff = $this->makeUser('staff', 'staff-redirect@example.test');
        $employeeId = $this->makeEmployee('TEST-KRY-820', 'Karyawan Gamma');
        $scheduleId = $this->pendingSchedule($employeeId, $staff->id);

        $this->actingAs($admin)
            ->post('/jadwal-kerja/'.$scheduleId.'/setujui', ['from' => 'approvals', 'change_note' => 'Setuju'])
            ->assertRedirect(route('tim1.schedules.approvals'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('employee_work_schedules', [
            'id' => $scheduleId,
            'status' => 'Disetujui',
        ]);
    }

    public function test_approving_from_detail_page_still_returns_to_detail(): void
    {
        $admin = $this->makeUser('super_admin', 'admin-redirect2@example.test');
        $staff = $this->makeUser('staff', 'staff-redirect2@example.test');
        $employeeId = $this->makeEmployee('TEST-KRY-821', 'Karyawan Delta');
        $scheduleId = $this->pendingSchedule($employeeId, $staff->id);

        $this->actingAs($admin)
            ->post('/jadwal-kerja/'.$scheduleId.'/setujui', ['change_note' => 'Setuju'])
            ->assertRedirect(route('tim1.schedules.show', $scheduleId));
    }

    public function test_rejecting_from_queue_returns_to_queue(): void
    {
        $admin = $this->makeUser('super_admin', 'admin-reject@example.test');
        $staff = $this->makeUser('staff', 'staff-reject@example.test');
        $employeeId = $this->makeEmployee('TEST-KRY-822', 'Karyawan Epsilon');
        $scheduleId = $this->pendingSchedule($employeeId, $staff->id);

        $this->actingAs($admin)
            ->post('/jadwal-kerja/'.$scheduleId.'/tolak', [
                'from' => 'approvals',
                'rejection_reason' => 'Jadwal bentrok dengan penugasan lain.',
            ])
            ->assertRedirect(route('tim1.schedules.approvals'));

        $this->assertDatabaseHas('employee_work_schedules', [
            'id' => $scheduleId,
            'status' => 'Ditolak',
        ]);
    }

    public function test_periksa_opens_detail_inside_approval_area(): void
    {
        $admin = $this->makeUser('super_admin', 'admin-area@example.test');
        $staff = $this->makeUser('staff', 'staff-area@example.test');
        $employeeId = $this->makeEmployee('TEST-KRY-830', 'Karyawan Zeta');
        $scheduleId = $this->pendingSchedule($employeeId, $staff->id);

        $this->actingAs($admin)->get('/persetujuan-jadwal')
            ->assertOk()
            ->assertSee('/persetujuan-jadwal/'.$scheduleId, false);

        $this->actingAs($admin)->get('/persetujuan-jadwal/'.$scheduleId)
            ->assertOk()
            ->assertSee('Pemeriksaan & Persetujuan Jadwal', false)
            ->assertSee('name="from" value="approvals"', false);
    }

    public function test_non_approver_cannot_open_approval_detail(): void
    {
        $staffOwner = $this->makeUser('staff', 'staff-area2@example.test');
        $employeeId = $this->makeEmployee('TEST-KRY-831', 'Karyawan Eta');
        $scheduleId = $this->pendingSchedule($employeeId, $staffOwner->id);

        $this->actingAs($this->makeUser('staff', 'staff-area3@example.test'))
            ->get('/persetujuan-jadwal/'.$scheduleId)->assertForbidden();

        $this->actingAs($this->makeUser('director', 'director-area@example.test'))
            ->get('/persetujuan-jadwal/'.$scheduleId)->assertForbidden();
    }
}