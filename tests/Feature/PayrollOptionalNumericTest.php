<?php
namespace Tests\Feature;
use App\Models\User; use Illuminate\Foundation\Testing\RefreshDatabase; use Illuminate\Support\Facades\DB; use Tests\TestCase;

/**
 * Catatan konsolidasi:
 * Sebelumnya modul generik /modul/payrolls punya form tulis sendiri
 * (employee_id + basic_salary + allowance + deduction). Sekarang hanya ada satu
 * jalur tulis: /penggajian (Tim 1, PayrollService). Test di bawah menguji
 * perilaku bisnis yang sama lewat jalur tunggal tersebut.
 */
class PayrollOptionalNumericTest extends TestCase
{
    use RefreshDatabase;

    private function hrUser(): User
    {
        return User::create([
            'name' => 'HR', 'email' => 'hr-test@example.test',
            'password' => 'LongPassphrase!2026', 'role' => 'hr', 'is_active' => true,
        ]);
    }

    private function employee(): int
    {
        return DB::table('employees')->insertGetId([
            'employee_code' => 'TEST-KRY-001', 'name' => 'Karyawan Uji',
            'base_salary' => 3000000,
            'employment_status' => 'Tetap',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Payload jalur baru: komponen gaji opsional dengan nilai kosong harus
     * disimpan sebagai nol, bukan memicu error validasi.
     */
    private function payload(int $employeeId, string $period = '2026-11'): array
    {
        return [
            'employee_id' => $employeeId,
            'payroll_period' => $period,
            'items' => [
                ['component_type' => 'allowance', 'name' => 'Tunjangan Kosong', 'amount' => ''],
                ['component_type' => 'deduction', 'name' => 'Potongan Kosong', 'amount' => ''],
            ],
        ];
    }

    public function test_blank_allowance_and_deduction_are_saved_as_zero(): void
    {
        $user = $this->hrUser();
        $employeeId = $this->employee();

        $this->actingAs($user)->post(route('tim1.payroll.store'), $this->payload($employeeId))
            ->assertRedirect();

        $this->assertDatabaseHas('payrolls', [
            'employee_id' => $employeeId,
            'payroll_period' => '2026-11',
            'allowance' => 0,
            'deduction' => 0,
            'net_salary' => 3000000,
            'status' => 'Draft',
        ]);
    }

    public function test_duplicate_employee_and_period_shows_validation_error(): void
    {
        $user = $this->hrUser();
        $employeeId = $this->employee();

        $this->actingAs($user)->post(route('tim1.payroll.store'), $this->payload($employeeId))->assertRedirect();
        $this->actingAs($user)->post(route('tim1.payroll.store'), $this->payload($employeeId))
            ->assertRedirect()
            ->assertSessionHasErrors('payroll_period');

        $this->assertSame(1, DB::table('payrolls')->where('employee_id', $employeeId)->count());
    }

    public function test_editing_same_payroll_with_unchanged_period_is_allowed(): void
    {
        $user = $this->hrUser();
        $employeeId = $this->employee();

        $this->actingAs($user)->post(route('tim1.payroll.store'), $this->payload($employeeId))->assertRedirect();
        $id = DB::table('payrolls')->where('employee_id', $employeeId)->value('id');

        // Menyimpan ulang rincian pada periode yang sama tidak boleh dianggap duplikat.
        $this->actingAs($user)->put(route('tim1.payroll.items.update', $id), [
            'items' => [
                ['component_type' => 'allowance', 'name' => 'Tunjangan Transport', 'amount' => 250000],
            ],
        ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(1, DB::table('payrolls')->where('employee_id', $employeeId)->count());
        $this->assertEquals(250000, (float) DB::table('payrolls')->where('id', $id)->value('allowance'));
    }
}
