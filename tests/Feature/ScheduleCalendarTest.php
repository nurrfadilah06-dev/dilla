<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Kalender jadwal kerja: tampilan bulanan dan navigasi antar bulan.
 */
class ScheduleCalendarTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'name' => 'Admin', 'email' => 'admin-calendar@example.test',
            'password' => 'LongPassphrase!2026', 'role' => 'super_admin', 'is_active' => true,
        ]);
    }

    private function employee(string $code = 'TEST-KRY-950'): int
    {
        return DB::table('employees')->insertGetId([
            'employee_code' => $code,
            'name' => 'Karyawan Kalender',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_calendar_shows_current_month_by_default(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');

        $this->actingAs($this->admin())->get('/jadwal-kerja')
            ->assertOk()
            ->assertSee('Kalender Jadwal — Desember 2026')
            ->assertSee('calendar-grid', false)
            ->assertSee('kalender_bulan=2026-11', false)
            ->assertSee('kalender_bulan=2027-01', false);

        Carbon::setTestNow();
    }

    public function test_calendar_can_navigate_to_another_month(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');

        $this->actingAs($this->admin())->get('/jadwal-kerja?kalender_bulan=2026-11')
            ->assertOk()
            ->assertSee('Kalender Jadwal — November 2026')
            ->assertSee('kalender_bulan=2026-10', false)
            ->assertSee('kalender_bulan=2026-12', false);

        Carbon::setTestNow();
    }

    public function test_calendar_lists_schedule_of_the_month(): void
    {
        Carbon::setTestNow('2026-11-02 10:00:00');
        $admin = $this->admin();
        $employeeId = $this->employee();

        DB::table('employee_work_schedules')->insert([
            'employee_id' => $employeeId,
            'schedule_date' => '2026-11-10',
            'start_at' => '2026-11-10 08:00:00',
            'end_at' => '2026-11-10 16:00:00',
            'kind' => 'admin',
            'status' => 'Disetujui',
            'work_type' => 'Shift Pagi Kalender',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)->get('/jadwal-kerja?kalender_bulan=2026-11')
            ->assertOk()
            ->assertSee('Karyawan Kalender')
            ->assertSee('08:00')
            ->assertSee('is-disetujui', false);

        Carbon::setTestNow();
    }

    public function test_weekly_view_shows_seven_days(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');

        $this->actingAs($this->admin())->get('/jadwal-kerja?tampilan=minggu')
            ->assertOk()
            ->assertSee('Kalender Jadwal — Minggu, 30/11 – 06/12/2026')
            ->assertSee('kalender_minggu=2026-11-23', false)
            ->assertSee('kalender_minggu=2026-12-07', false)
            ->assertSee('Minggu ini');

        Carbon::setTestNow();
    }

    public function test_calendar_day_links_to_create_with_date(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');

        $this->actingAs($this->admin())->get('/jadwal-kerja')
            ->assertOk()
            ->assertSee('tanggal=2026-12-01', false)
            ->assertSee('Buat jadwal pada 01/12/2026', false);

        Carbon::setTestNow();
    }

    public function test_create_form_prefills_date_from_calendar_link(): void
    {
        $this->actingAs($this->admin())->get('/jadwal-kerja/buat?tanggal=2026-12-15')
            ->assertOk()
            ->assertSee('2026-12-15T09:00', false)
            ->assertSee('2026-12-15T17:00', false);
    }

    public function test_staff_only_sees_own_schedules_in_calendar(): void
    {
        Carbon::setTestNow('2026-11-02 10:00:00');
        $employeeA = $this->employee('TEST-KRY-951');
        $employeeB = $this->employee('TEST-KRY-952');

        DB::table('employees')->where('id', $employeeB)->update(['name' => 'Karyawan Lain']);

        $staff = User::create([
            'name' => 'Staff Kalender', 'email' => 'staff-calendar@example.test',
            'password' => 'LongPassphrase!2026', 'role' => 'staff',
            'employee_id' => $employeeA, 'is_active' => true,
        ]);

        foreach ([[$employeeA, '2026-11-10'], [$employeeB, '2026-11-11']] as [$employeeId, $date]) {
            DB::table('employee_work_schedules')->insert([
                'employee_id' => $employeeId,
                'schedule_date' => $date,
                'start_at' => $date.' 08:00:00',
                'end_at' => $date.' 16:00:00',
                'kind' => 'admin',
                'status' => 'Disetujui',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($staff)->get('/jadwal-kerja?kalender_bulan=2026-11')
            ->assertOk()
            ->assertSee('Karyawan Kalender')
            ->assertDontSee('Karyawan Lain');

        Carbon::setTestNow();
    }
}