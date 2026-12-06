<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Tim1EmployeeAndPayrollTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $role, ?int $employeeId = null, string $name = ''): User
    {
        return User::create([
            'name' => $name ?: ucfirst($role).' User',
            'email' => $role.'-'.uniqid().'@tim1.example.test',
            'password' => 'LongPassphrase!2026',
            'role' => $role,
            'employee_id' => $employeeId,
            'is_active' => true,
        ]);
    }

    public function test_employee_crud_unique_code_and_admin_without_employee_id(): void
    {
        $hr = $this->createUser('hr', null, 'HR Admin');
        $superAdmin = $this->createUser('super_admin', null, 'Super Admin');

        // Admin tanpa employee_id tetap dapat mengakses halaman administrasi tanpa error
        $this->actingAs($superAdmin)->get(route('users.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('tim1.payroll.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('tim1.schedules.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('tim1.visits.index'))->assertOk();
        $this->actingAs($hr)->get(route('tim1.payroll.index'))->assertOk();

        // Tambah karyawan
        $this->actingAs($hr)->post('/modul/employees', [
            'employee_code' => 'EMP-TIM1-01',
            'name' => 'Budi Santoso',
            'email' => 'budi@tim1.example.test',
            'phone' => '081234567890',
            'department' => 'Engineering',
            'position' => 'Backend Engineer',
            'employment_status' => 'Tetap',
            'join_date' => '2026-01-10',
            'base_salary' => 5000000,
        ])->assertRedirect(route('modules.index', 'employees'));

        $employee = Employee::where('employee_code', 'EMP-TIM1-01')->firstOrFail();
        $this->assertNotNull($employee->user);

        // Kode karyawan unik ditolak
        $this->actingAs($hr)->post('/modul/employees', [
            'employee_code' => 'EMP-TIM1-01',
            'name' => 'Duplikat Kode',
            'employment_status' => 'Tetap',
            'base_salary' => 4000000,
        ])->assertSessionHasErrors('employee_code');

        // Staff hanya melihat data dirinya tanpa gaji pokok
        $staffUser = $employee->user;
        $otherEmp = Employee::create([
            'employee_code' => 'EMP-TIM1-02',
            'name' => 'Karyawan Lain',
            'employment_status' => 'Tetap',
            'base_salary' => 9900000,
        ]);

        $this->actingAs($staffUser)->get('/modul/employees')
            ->assertOk()
            ->assertSee('Budi Santoso')
            ->assertDontSee('Karyawan Lain')
            ->assertDontSee('9.900.000');

        // Edit karyawan & nonaktifkan
        $this->actingAs($hr)->put('/modul/employees/'.$employee->id, [
            'employee_code' => 'EMP-TIM1-01',
            'name' => 'Budi Santoso Senior',
            'email' => 'budi@tim1.example.test',
            'employment_status' => 'Nonaktif',
            'base_salary' => 5500000,
        ])->assertRedirect(route('modules.index', 'employees'));

        $staffUser->refresh();
        $this->assertFalse($staffUser->is_active);
        $this->assertDatabaseHas('employees', ['id' => $otherEmp->id]);
    }

    public function test_automatic_payroll_snapshot_components_and_backend_calculation(): void
    {
        $hr = $this->createUser('hr');
        $employee = Employee::create([
            'employee_code' => 'PAY-001',
            'name' => 'Siti Aminah',
            'department' => 'Operasional',
            'position' => 'Supervisor',
            'employment_status' => 'Tetap',
            'base_salary' => 4000000,
        ]);

        // Buat payroll dengan 2 tunjangan, 2 insentif, 1 potongan (+ coba kirim nominal palsu basic_salary/net_salary)
        $response = $this->actingAs($hr)->post(route('tim1.payroll.store'), [
            'employee_id' => $employee->id,
            'payroll_period' => '2026-12',
            'basic_salary' => 99999999,
            'net_salary' => 99999999,
            'action' => 'draft',
            'items' => [
                ['component_type' => 'allowance', 'name' => 'Transportasi', 'amount' => 300000, 'note' => 'Penugasan lapangan'],
                ['component_type' => 'allowance', 'name' => 'Makan', 'amount' => 200000, 'note' => 'Tunjangan makan'],
                ['component_type' => 'allowance', 'name' => 'Komunikasi', 'amount' => 150000, 'note' => 'Kebutuhan pekerjaan'],
                ['component_type' => 'incentive', 'name' => 'Insentif Proyek', 'amount' => 500000, 'note' => 'Penyelesaian proyek'],
                ['component_type' => 'incentive', 'name' => 'Insentif Target', 'amount' => 250000, 'note' => 'Pencapaian target'],
                ['component_type' => 'deduction', 'name' => 'Potongan Keterlambatan', 'amount' => 100000, 'note' => 'Akumulasi terlambat 2x'],
            ],
        ]);

        $payroll = Payroll::where('employee_id', $employee->id)->where('payroll_period', '2026-12')->firstOrFail();
        $response->assertRedirect(route('tim1.payroll.show', $payroll));

        // 4.000.000 + 650.000 + 750.000 - 100.000 = 5.300.000
        $this->assertSame('4000000.00', number_format((float) $payroll->basic_salary, 2, '.', ''));
        $this->assertSame('650000.00', number_format((float) $payroll->allowance, 2, '.', ''));
        $this->assertSame('750000.00', number_format((float) $payroll->total_incentive, 2, '.', ''));
        $this->assertSame('100000.00', number_format((float) $payroll->deduction, 2, '.', ''));
        $this->assertSame('5400000.00', number_format((float) $payroll->gross_salary, 2, '.', ''));
        $this->assertSame('5300000.00', number_format((float) $payroll->net_salary, 2, '.', ''));
        $this->assertSame('Draft', $payroll->status);
        $this->assertSame(6, $payroll->items()->count());

        // Cegah payroll ganda untuk employee + periode sama
        $this->actingAs($hr)->post(route('tim1.payroll.store'), [
            'employee_id' => $employee->id,
            'payroll_period' => '2026-12',
        ])->assertSessionHasErrors('payroll_period');

        // Snapshot: ubah gaji pokok karyawan -> payroll yang sudah dibuat tidak berubah
        $employee->update(['base_salary' => 6000000]);
        $payroll->refresh();
        $this->assertSame('4000000.00', number_format((float) $payroll->basic_salary, 2, '.', ''));

        // Batch payroll periode berikutnya memakai gaji pokok baru
        $this->actingAs($hr)->post(route('tim1.payroll.generate-batch'), ['period' => '2027-01'])
            ->assertRedirect(route('tim1.payroll.index', ['periode' => '2027-01']));

        $nextPayroll = Payroll::where('employee_id', $employee->id)->where('payroll_period', '2027-01')->firstOrFail();
        $this->assertSame('6000000.00', number_format((float) $nextPayroll->basic_salary, 2, '.', ''));
    }

    public function test_director_approval_rejection_revision_finance_payment_and_payslip_security(): void
    {
        $hr = $this->createUser('hr', null, 'HR Pembuat');
        $director = $this->createUser('director', null, 'Direktur Utama');
        $finance = $this->createUser('finance', null, 'Staf Finance');
        $superAdmin = $this->createUser('super_admin', null, 'Super Admin');

        $employeeA = Employee::create([
            'employee_code' => 'DIR-001',
            'name' => 'Andi Karyawan',
            'department' => 'IT',
            'position' => 'Developer',
            'employment_status' => 'Tetap',
            'base_salary' => 5000000,
        ]);
        $employeeB = Employee::create([
            'employee_code' => 'DIR-002',
            'name' => 'Rina Karyawan',
            'employment_status' => 'Tetap',
            'base_salary' => 4500000,
        ]);
        $staffA = $this->createUser('staff', $employeeA->id, 'Andi');
        $staffB = $this->createUser('staff', $employeeB->id, 'Rina');

        // HR membuat payroll Draft
        $this->actingAs($hr)->post(route('tim1.payroll.store'), [
            'employee_id' => $employeeA->id,
            'payroll_period' => '2026-12',
            'action' => 'draft',
            'items' => [
                ['component_type' => 'incentive', 'name' => 'Bonus Rilis', 'amount' => 500000, 'note' => 'Rilis modul Q4'],
            ],
        ]);
        $payroll = Payroll::where('employee_id', $employeeA->id)->firstOrFail();

        // HR mengajukan ke Direktur
        $this->actingAs($hr)->post(route('tim1.payroll.submit', $payroll))
            ->assertRedirect(route('tim1.payroll.show', $payroll));
        $payroll->refresh();
        $this->assertSame('Menunggu Persetujuan Direktur', $payroll->status);

        // Slip final tidak boleh diakses staff sebelum disetujui Direktur
        $this->actingAs($staffA)->get(route('tim1.payroll.slip', $payroll))->assertForbidden();
        $this->actingAs($staffA)->get(route('payrolls.slip', $payroll->id))->assertForbidden();

        // HR, Finance, dan Super Admin TIDAK boleh menyetujui slip gaji
        $this->actingAs($hr)->post(route('tim1.payroll.approve', $payroll))->assertForbidden();
        $this->actingAs($finance)->post(route('tim1.payroll.approve', $payroll))->assertForbidden();
        $this->actingAs($superAdmin)->post(route('tim1.payroll.approve', $payroll))->assertForbidden();

        // Finance tidak dapat melihat atau membayar payroll yang belum disetujui
        $this->actingAs($finance)->get(route('tim1.payroll.show', $payroll))->assertForbidden();
        $this->actingAs($finance)->post(route('tim1.payroll.pay', $payroll), ['paid_at' => '2026-12-25'])->assertForbidden();

        // Direktur menolak tanpa alasan -> gagal validasi
        $this->actingAs($director)->post(route('tim1.payroll.reject', $payroll), ['reason' => ''])
            ->assertSessionHasErrors('reason');

        // Direktur menolak dengan alasan
        $this->actingAs($director)->post(route('tim1.payroll.reject', $payroll), [
            'reason' => 'Lampirkan keterangan tunjangan makan',
        ])->assertRedirect(route('tim1.payroll.show', $payroll));

        $payroll->refresh();
        $this->assertSame('Ditolak Direktur', $payroll->status);
        $this->assertSame('Lampirkan keterangan tunjangan makan', $payroll->rejection_reason);

        // HR merevisi rincian lalu mengajukan ulang
        $this->actingAs($hr)->put(route('tim1.payroll.items.update', $payroll), [
            'items' => [
                ['component_type' => 'allowance', 'name' => 'Makan', 'amount' => 250000, 'note' => 'Revisi sesuai catatan Direktur'],
                ['component_type' => 'incentive', 'name' => 'Bonus Rilis', 'amount' => 500000, 'note' => 'Rilis modul Q4'],
            ],
        ])->assertRedirect(route('tim1.payroll.show', $payroll));

        $this->actingAs($hr)->post(route('tim1.payroll.submit', $payroll))
            ->assertRedirect(route('tim1.payroll.show', $payroll));

        // Direktur melihat halaman pemeriksaan & menyetujui
        $this->actingAs($director)->get(route('tim1.payroll.show', $payroll))
            ->assertOk()
            ->assertSee('Revisi sesuai catatan Direktur')
            ->assertSee('Rilis modul Q4');

        $this->actingAs($director)->post(route('tim1.payroll.approve', $payroll), [
            'approval_note' => 'Disetujui untuk pencairan',
        ])->assertRedirect(route('tim1.payroll.show', $payroll));

        $payroll->refresh();
        $this->assertSame('Disetujui Direktur', $payroll->status);
        $this->assertSame($director->id, $payroll->approved_by);
        $this->assertSame('Direktur Utama', $payroll->approved_by_name);
        $this->assertNotNull($payroll->approved_at);

        // Staff A kini dapat melihat slip miliknya, Staff B ditolak (403)
        $this->actingAs($staffA)->get(route('tim1.payroll.slip', $payroll))
            ->assertOk()
            ->assertSee('Andi Karyawan')
            ->assertSee('Bonus Rilis')
            ->assertSee('Direktur Utama');
        $this->actingAs($staffB)->get(route('tim1.payroll.slip', $payroll))->assertForbidden();

        // Finance mencatat pembayaran setelah disetujui Direktur
        $this->actingAs($finance)->post(route('tim1.payroll.pay', $payroll), [
            'paid_at' => '2026-12-28',
            'payment_method' => 'Transfer',
            'payment_reference' => 'BCA-202612-889',
        ])->assertRedirect(route('tim1.payroll.show', $payroll));

        $payroll->refresh();
        $this->assertSame('Dibayar', $payroll->status);
        $this->assertSame('2026-12-28', $payroll->paid_at->toDateString());
        $this->assertSame('Transfer', $payroll->payment_method);
        $this->assertSame('BCA-202612-889', $payroll->payment_reference);
        $this->assertGreaterThanOrEqual(4, $payroll->approvals()->count());
    }

    public function test_legacy_payroll_item_without_note_shows_fallback_label(): void
    {
        $director = $this->createUser('director');
        $employee = Employee::create([
            'employee_code' => 'LEG-001',
            'name' => 'Karyawan Lama',
            'employment_status' => 'Tetap',
            'base_salary' => 3000000,
        ]);

        $payroll = Payroll::create([
            'employee_id' => $employee->id,
            'payroll_period' => '2026-10',
            'basic_salary' => 3000000,
            'allowance' => 250000,
            'total_incentive' => 0,
            'deduction' => 0,
            'gross_salary' => 3250000,
            'net_salary' => 3250000,
            'status' => 'Disetujui',
        ]);
        PayrollItem::create([
            'payroll_id' => $payroll->id,
            'component_type' => 'allowance',
            'code' => 'LEGACY_ALLOWANCE',
            'name' => 'Tunjangan (data lama)',
            'amount' => 250000,
            'note' => null,
            'period' => '2026-10',
            'sort_order' => 1,
        ]);

        $this->actingAs($director)->get(route('tim1.payroll.show', $payroll))
            ->assertOk()
            ->assertSee('Keterangan belum tersedia');

        $this->actingAs($director)->get(route('tim1.payroll.slip', $payroll))
            ->assertOk()
            ->assertSee('Keterangan belum tersedia');
    }

    public function test_director_return_to_draft_and_pages_render_for_authorized_roles(): void
    {
        $hr = $this->createUser('hr');
        $director = $this->createUser('director');
        $employee = Employee::create([
            'employee_code' => 'RET-001',
            'name' => 'Karyawan Return',
            'employment_status' => 'Tetap',
            'base_salary' => 4200000,
        ]);

        $this->actingAs($hr)->get(route('tim1.payroll.create'))->assertOk()->assertSee('Buat Payroll Baru');

        $this->actingAs($hr)->post(route('tim1.payroll.store'), [
            'employee_id' => $employee->id,
            'payroll_period' => '2026-12',
            'action' => 'submit',
        ])->assertRedirect();

        $payroll = Payroll::where('employee_id', $employee->id)->firstOrFail();
        $this->actingAs($hr)->get(route('tim1.payroll.items.edit', $payroll))->assertForbidden();

        // Direktur mengembalikan ke Draft dengan alasan
        $this->actingAs($director)->post(route('tim1.payroll.return', $payroll), [
            'reason' => 'Periksa ulang komponen tunjangan',
        ])->assertRedirect(route('tim1.payroll.show', $payroll));

        $payroll->refresh();
        $this->assertSame('Draft', $payroll->status);
        $this->assertSame('Periksa ulang komponen tunjangan', $payroll->return_note);

        // Sekarang HR dapat membuka form rincian komponen
        $this->actingAs($hr)->get(route('tim1.payroll.items.edit', $payroll))
            ->assertOk()
            ->assertSee('Kelola Komponen Gaji');
    }
}
