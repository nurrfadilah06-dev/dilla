<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Web hanya untuk rekap: absen masuk/pulang dari web dinonaktifkan dan
 * kehadiran hanya masuk lewat aplikasi presensi (API).
 */
class WebClockDisabledTest extends TestCase
{
    use RefreshDatabase;

    private function staff(): User
    {
        $employee = Employee::create([
            'employee_code' => 'WEB-CLOCK-01',
            'name' => 'Staff Web Rekap',
            'employment_status' => 'Tetap',
            'join_date' => '2026-01-01',
        ]);

        return User::create([
            'name' => 'Staff Web Rekap',
            'email' => 'staff-web-clock@example.test',
            'password' => 'LongPassphrase!2026',
            'role' => 'staff',
            'employee_id' => $employee->id,
            'is_active' => true,
        ]);
    }

    public function test_clock_in_and_out_buttons_are_hidden_by_default(): void
    {
        $this->actingAs($this->staff())->get('/modul/attendances')
            ->assertOk()
            ->assertDontSee('Absen Masuk')
            ->assertDontSee('Absen Pulang')
            ->assertSee('hanya melalui aplikasi presensi perusahaan')
            ->assertDontSee('GPS');
    }

    public function test_clock_in_and_out_endpoints_are_forbidden_by_default(): void
    {
        $staff = $this->staff();

        $this->actingAs($staff)->post('/absensi/masuk')->assertForbidden();
        $this->actingAs($staff)->post('/absensi/pulang')->assertForbidden();
    }

    public function test_endpoints_work_when_explicitly_enabled(): void
    {
        config(['tim1.attendance.web_clock_enabled' => true]);

        $this->actingAs($this->staff())->get('/modul/attendances')
            ->assertOk()
            ->assertSee('Absen Masuk');
    }
}