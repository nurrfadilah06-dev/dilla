<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Catatan konsolidasi:
 * Form payroll lama (/modul/payrolls/buat) sudah dihapus. Satu-satunya form
 * adalah /penggajian/buat. Test di bawah menjaga perilaku bisnis yang sama
 * (pesan validasi Indonesia, rentang tahun wajar, pemilih periode bulan,
 * dan aksi pengembalian tanpa prompt browser) pada jalur tunggal itu.
 */
class QaFindingsFixTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $suffix = ''): User
    {
        return User::create([
            'name' => ucfirst($role), 'email' => $role . $suffix . '-qa@example.test',
            'password' => 'LongPassphrase!2026', 'role' => $role, 'is_active' => true,
        ]);
    }

    private function employee(): int
    {
        return DB::table('employees')->insertGetId([
            'employee_code' => 'QA-FIX-001', 'name' => 'Karyawan QA',
            'base_salary' => 1000000,
            'employment_status' => 'Tetap',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_validation_errors_are_translated_into_indonesian(): void
    {
        $employeeId = $this->employee();
        $hr = $this->user('hr');

        $this->actingAs($hr)
            ->post(route('tim1.payroll.store'), [
                'employee_id' => $employeeId,
                'payroll_period' => '2027-13',
            ])
            ->assertSessionHasErrors('payroll_period');

        $content = $this->actingAs($hr)
            ->get(route('tim1.payroll.create'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Format Periode gaji tidak valid.', $content);
        $this->assertStringNotContainsString('validation.date_format', $content);
        $this->assertStringNotContainsString('validation.required', $content);
    }

    public function test_implausible_payroll_year_is_rejected(): void
    {
        $employeeId = $this->employee();
        $hr = $this->user('hr');
        $yearFrom = now()->year - 2;

        $this->actingAs($hr)
            ->post(route('tim1.payroll.store'), [
                'employee_id' => $employeeId,
                'payroll_period' => '2006-03',
            ])
            ->assertSessionHasErrors('payroll_period');

        $this->assertSame(0, DB::table('payrolls')->count());

        $content = $this->actingAs($hr)
            ->get(route('tim1.payroll.create'))
            ->getContent();
        $this->assertStringContainsString("rentang tahun {$yearFrom}", $content);
    }

    public function test_payroll_period_field_uses_month_picker(): void
    {
        $content = $this->actingAs($this->user('hr'))
            ->get(route('tim1.payroll.create'))
            ->assertOk()
            ->getContent();

        // Pemilih bulan kustom: input tersembunyi bernama payroll_period
        // di dalam komponen month-picker (bukan <input type="month"> biasa).
        $this->assertStringContainsString('class="month-picker"', $content);
        $this->assertMatchesRegularExpression('/name="payroll_period"/', $content);
        $this->assertStringContainsString('Periode Penggajian', $content);
    }

    public function test_return_action_uses_form_instead_of_browser_prompt(): void
    {
        $employeeId = $this->employee();
        $id = DB::table('payrolls')->insertGetId([
            'employee_id' => $employeeId, 'payroll_period' => '2026-11',
            'basic_salary' => 1000000, 'allowance' => 0, 'deduction' => 0,
            'net_salary' => 1000000, 'status' => 'Disetujui Direktur',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $content = $this->actingAs($this->user('director'))
            ->get(route('tim1.payroll.show', $id))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Kembalikan ke Draft', $content);
        $this->assertStringContainsString('name="reason"', $content);
        $this->assertStringNotContainsString('prompt(', $content);
    }
}
