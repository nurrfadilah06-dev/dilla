<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Verifikasi perbaikan rekomendasi 1, 2, 5, dan 6 laporan pengujian SIM-LJI:
 * rantai invoice-pembayaran-piutang, master data, audit/ekspor/jatuh tempo
 * utang/hari libur, serta alur CRUD dan persetujuan lintas peran.
 */
class SimLjiFixVerificationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $director;
    private User $hr;
    private User $finance;
    private User $operations;
    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeUser('admin@gmail.com', 'super_admin');
        $this->director = $this->makeUser('direktur@gmail.com', 'director');
        $this->hr = $this->makeUser('hr@gmail.com', 'hr');
        $this->finance = $this->makeUser('keuangan@gmail.com', 'finance');
        $this->operations = $this->makeUser('operasional@gmail.com', 'operations');
        // Akun staf wajib ditautkan ke data karyawan, kalau tidak dashboard
        // mengembalikan 403 oleh design (DashboardController).
        $employeeId = DB::table('employees')->insertGetId([
            'employee_code' => 'UJI-KRY-001', 'name' => 'Staf Uji', 'email' => 'staf@gmail.com',
            'phone' => '000000000999', 'department' => 'Operasional', 'position' => 'Staf',
            'employment_status' => 'Tetap', 'join_date' => now()->toDateString(), 'base_salary' => 5000000,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->staff = $this->makeUser('staf@gmail.com', 'staff', $employeeId);
    }

    private function makeUser(string $email, string $role, ?int $employeeId = null): User
    {
        return User::create([
            'name' => ucfirst($role),
            'email' => $email,
            'password' => Hash::make('password'),
            'role' => $role,
            'employee_id' => $employeeId,
            'is_active' => true,
        ]);
    }

    private function seedDemo(): void
    {
        (new DemoDataSeeder())->run();
    }

    public function test_demo_seeder_links_payments_to_paid_invoices(): void
    {
        $this->seedDemo();

        $this->assertDatabaseCount('payments', 4);
        foreach (['DEMO-INV-001/2026', 'DEMO-INV-002/2026', 'DEMO-INV-003/2026', 'DEMO-INV-004/2026'] as $number) {
            $invoice = DB::table('invoices')->where('invoice_number', $number)->first();
            $this->assertNotNull($invoice);
            $this->assertSame('Lunas', $invoice->status);
            $this->assertEquals((float) $invoice->total_amount, (float) $invoice->amount_paid);
            $this->assertEquals(
                (float) $invoice->total_amount,
                (float) DB::table('payments')->where('invoice_id', $invoice->id)->sum('amount')
            );
        }
        // Invoice belum lunas: sisa = total - amount_paid. Angka ini
        // mencakup Draft (24.420.000); laporan/modul Piutang tidak
        // menghitung Draft sehingga menampilkan 49.506.000.
        // INV-005 17.316.000 + INV-006 18.315.000 + INV-007 13.875.000 + INV-008 24.420.000.
        $unpaid = DB::table('invoices')->whereNotIn('status', ['Lunas', 'Terbayar', 'Dibatalkan'])->get();
        $this->assertCount(4, $unpaid);
        $this->assertEquals(73_926_000, (float) $unpaid->sum(fn ($row) => (float) $row->total_amount - (float) $row->amount_paid));
        // Rincian invoice tertaut ke produk pesanan.
        $this->assertDatabaseCount('invoice_items', 8);
        $this->assertSame(0, (int) DB::table('invoice_items')->whereNull('product_id')->count());
    }

    public function test_demo_seeder_fills_master_data_from_same_sources(): void
    {
        $this->seedDemo();

        $this->assertDatabaseCount('expense_categories', 8);
        $this->assertSame(0, (int) DB::table('expenses')->whereNull('expense_category_id')->count());
        $this->assertDatabaseCount('products', 10);
        $this->assertSame(0, (int) DB::table('order_items')->whereNull('product_id')->count());
        $this->assertDatabaseCount('company_holidays', 5);
        $this->assertDatabaseCount('money_debts', 2);
        $this->assertDatabaseHas('money_debts', ['debt_number' => 'DEMO-UTU-001/2026', 'status' => 'Jatuh Tempo']);
        $this->assertDatabaseHas('money_debts', ['debt_number' => 'DEMO-UTU-002/2026', 'status' => 'Dibayar Sebagian']);
        $this->assertDatabaseCount('debt_payments', 1);
    }

    public function test_reports_use_recorded_payments_and_remaining_balances(): void
    {
        $this->seedDemo();

        $this->assertEquals(86_025_000, (float) DB::table('payments')
            ->whereBetween('payment_date', ['2026-01-01', '2026-12-31'])->sum('amount'));

        $this->actingAs($this->admin)
            ->get(route('reports.index', ['type' => 'penerimaan', 'start' => '2026-01-01', 'end' => '2026-12-31']))
            ->assertOk()
            ->assertSee('DEMO-PAY-001/2026')
            ->assertSee('DEMO-PAY-004/2026');

        $this->actingAs($this->admin)
            ->get(route('reports.index', ['type' => 'piutang', 'start' => '2026-01-01', 'end' => '2026-12-31']))
            ->assertOk()
            ->assertSee('DEMO-INV-005/2026')
            ->assertDontSee('DEMO-INV-001/2026')
            // Sama seperti modul Piutang: Draft bukan piutang (Rp 49.506.000
            // = 17.316.000 + 18.315.000 + 13.875.000, tanpa Draft 24.420.000).
            ->assertDontSee('DEMO-INV-008/2026')
            ->assertSee('49.506.000');
    }

    public function test_partial_and_full_payment_recalculate_invoice(): void
    {
        $client = DB::table('clients')->insertGetId([
            'client_code' => 'CL-UJI', 'company_name' => 'Klien Uji', 'status' => 'Aktif',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $invoice = DB::table('invoices')->insertGetId([
            'invoice_number' => 'INV-UJI-1', 'client_id' => $client,
            'issue_date' => now()->toDateString(), 'due_date' => now()->addDays(30)->toDateString(),
            'subtotal' => 1000000, 'tax_amount' => 0, 'total_amount' => 1000000,
            'amount_paid' => 0, 'status' => 'Terkirim', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->finance)->post(route('modules.store', 'payments'), [
            'invoice_id' => $invoice, 'payment_date' => now()->toDateString(),
            'amount' => 400000, 'payment_method' => 'Transfer',
        ])->assertRedirect(route('modules.index', 'payments'));
        $this->assertDatabaseHas('invoices', ['id' => $invoice, 'amount_paid' => 400000, 'status' => 'Sebagian Dibayar']);

        $this->actingAs($this->finance)->post(route('modules.store', 'payments'), [
            'invoice_id' => $invoice, 'payment_date' => now()->toDateString(),
            'amount' => 600000, 'payment_method' => 'Transfer',
        ])->assertRedirect(route('modules.index', 'payments'));
        $this->assertDatabaseHas('invoices', ['id' => $invoice, 'amount_paid' => 1000000, 'status' => 'Lunas']);
    }

    public function test_debts_mark_overdue_command_uses_due_date(): void
    {
        $yesterday = now()->subDay()->toDateString();
        $tomorrow = now()->addDay()->toDateString();

        $moneyOverdue = DB::table('money_debts')->insertGetId([
            'debt_number' => 'UTU-UJI-1', 'creditor' => 'Kreditur Uji', 'principal' => 1000000,
            'transaction_date' => now()->subDays(30)->toDateString(), 'due_date' => $yesterday,
            'paid_amount' => 0, 'remaining_amount' => 1000000, 'status' => 'Belum Dibayar',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $moneyCurrent = DB::table('money_debts')->insertGetId([
            'debt_number' => 'UTU-UJI-2', 'creditor' => 'Kreditur Uji', 'principal' => 1000000,
            'transaction_date' => now()->toDateString(), 'due_date' => $tomorrow,
            'paid_amount' => 0, 'remaining_amount' => 1000000, 'status' => 'Belum Dibayar',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $goodsOverdue = DB::table('goods_debts')->insertGetId([
            'debt_number' => 'UTB-UJI-1', 'supplier' => 'Pemasok Uji', 'item_name' => 'Barang Uji',
            'quantity' => 1, 'total_value' => 500000, 'received_date' => now()->subDays(20)->toDateString(),
            'due_date' => $yesterday, 'paid_amount' => 0, 'remaining_amount' => 500000,
            'payment_status' => 'Belum Dibayar', 'created_at' => now(), 'updated_at' => now(),
        ]);

        Artisan::call('debts:mark-overdue');

        $this->assertSame('Jatuh Tempo', DB::table('money_debts')->where('id', $moneyOverdue)->value('status'));
        $this->assertSame('Belum Dibayar', DB::table('money_debts')->where('id', $moneyCurrent)->value('status'));
        $this->assertSame('Jatuh Tempo', DB::table('goods_debts')->where('id', $goodsOverdue)->value('payment_status'));
    }

    public function test_login_writes_audit_row(): void
    {
        $this->assertDatabaseCount('audit_logs', 0);

        $this->post('/login', ['email' => 'admin@gmail.com', 'password' => 'password'])
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('audit_logs', [
            'module' => 'auth',
            'action' => 'login',
            'user_id' => $this->admin->id,
        ]);
    }

    public function test_report_exports_csv_xlsx_pdf(): void
    {
        $this->seedDemo();

        $this->actingAs($this->admin)
            ->get(route('reports.export', ['type' => 'penjualan', 'start' => '2026-01-01', 'end' => '2026-12-31']))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $xlsx = $this->actingAs($this->admin)
            ->get(route('reports.export', ['type' => 'penjualan', 'start' => '2026-01-01', 'end' => '2026-12-31', 'format' => 'xlsx']))
            ->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $xlsx->headers->get('Content-Type')
        );
        $this->assertSame('PK', substr($xlsx->getContent(), 0, 2)); // berkas ZIP .xlsx asli

        $pdf = $this->actingAs($this->admin)
            ->get(route('reports.export', ['type' => 'penjualan', 'start' => '2026-01-01', 'end' => '2026-12-31', 'format' => 'pdf']))
            ->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertSame('%PDF', substr($pdf->getContent(), 0, 4));
    }

    public function test_all_roles_can_open_dashboard(): void
    {
        foreach ([$this->admin, $this->director, $this->hr, $this->finance, $this->operations, $this->staff] as $user) {
            $this->actingAs($user)->get(route('dashboard'))->assertOk();
        }
    }

    public function test_expense_crud_and_approval_flow_across_roles(): void
    {
        $categoryId = DB::table('expense_categories')->insertGetId([
            'name' => 'Uji Kategori', 'description' => 'Kategori uji', 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // Staf tidak berwenang membuat pengeluaran.
        $this->actingAs($this->staff)->post(route('modules.store', 'expenses'), $this->expensePayload($categoryId))
            ->assertForbidden();

        // Operasional membuat (Draft), lalu mengajukan.
        $this->actingAs($this->operations)->post(route('modules.store', 'expenses'), $this->expensePayload($categoryId))
            ->assertRedirect(route('modules.index', 'expenses'));
        $expenseId = (int) DB::table('expenses')->where('expense_number', 'UJI-EXP-001')->value('id');
        $this->assertDatabaseHas('expenses', ['id' => $expenseId, 'category' => 'Uji Kategori']);

        // Keuangan tidak boleh menyetujui yang masih Draft.
        $this->actingAs($this->finance)->post(route('modules.approve', ['module' => 'expenses', 'id' => $expenseId]))
            ->assertStatus(409);

        $this->actingAs($this->operations)->post(route('modules.submit', ['module' => 'expenses', 'id' => $expenseId]))
            ->assertRedirect();
        $this->assertDatabaseHas('expenses', ['id' => $expenseId, 'status' => 'Menunggu Persetujuan']);

        // Operasional bukan pemeriksa: tidak boleh menyetujui.
        $this->actingAs($this->operations)->post(route('modules.approve', ['module' => 'expenses', 'id' => $expenseId]))
            ->assertForbidden();

        // Keuangan menyetujui.
        $this->actingAs($this->finance)->post(route('modules.approve', ['module' => 'expenses', 'id' => $expenseId]))
            ->assertRedirect();
        $this->assertDatabaseHas('expenses', ['id' => $expenseId, 'status' => 'Disetujui']);
        $this->assertDatabaseHas('audit_logs', ['module' => 'expenses', 'action' => 'approved', 'record_id' => $expenseId]);
    }

    public function test_product_crud_by_super_admin(): void
    {
        $this->actingAs($this->admin)->post(route('modules.store', 'products'), [
            'product_code' => 'PRD-UJI-1', 'name' => 'Produk Uji', 'unit' => 'Paket',
            'price' => 250000, 'status' => 'Aktif',
        ])->assertRedirect(route('modules.index', 'products'));
        $productId = (int) DB::table('products')->where('product_code', 'PRD-UJI-1')->value('id');

        $this->actingAs($this->admin)->put(route('modules.update', ['module' => 'products', 'id' => $productId]), [
            'product_code' => 'PRD-UJI-1', 'name' => 'Produk Uji Diubah', 'unit' => 'Paket',
            'price' => 300000, 'status' => 'Aktif',
        ])->assertRedirect(route('modules.index', 'products'));
        $this->assertDatabaseHas('products', ['id' => $productId, 'name' => 'Produk Uji Diubah']);

        // destroy() memakai back(), jadi setel referer ke halaman produk.
        $this->actingAs($this->admin)->from(route('modules.index', 'products'))
            ->delete(route('modules.destroy', ['module' => 'products', 'id' => $productId]))
            ->assertRedirect(route('modules.index', 'products'));
        $this->assertDatabaseMissing('products', ['id' => $productId]);
    }

    public function test_payroll_submit_approve_pay_flow_with_separation_of_duties(): void
    {
        $employeeId = (int) DB::table('employees')->where('employee_code', 'UJI-KRY-001')->value('id');
        $payrollId = DB::table('payrolls')->insertGetId([
            'employee_id' => $employeeId, 'payroll_period' => '2026-12',
            'basic_salary' => 5000000, 'allowance' => 500000, 'deduction' => 0,
            'net_salary' => 5500000, 'status' => 'Draft',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // HR mengajukan slip gaji.
        $this->actingAs($this->hr)->post(route('tim1.payroll.submit', $payrollId))
            ->assertRedirect(route('tim1.payroll.show', $payrollId));
        $this->assertDatabaseHas('payrolls', ['id' => $payrollId, 'status' => 'Menunggu Persetujuan Direktur']);

        // Super Admin tidak boleh menyetujui slip gaji (pemisahan tugas).
        $this->actingAs($this->admin)->post(route('tim1.payroll.approve', $payrollId))
            ->assertForbidden();

        // Direktur menyetujui.
        $this->actingAs($this->director)->post(route('tim1.payroll.approve', $payrollId))
            ->assertRedirect(route('tim1.payroll.show', $payrollId));
        $this->assertDatabaseHas('payrolls', ['id' => $payrollId, 'status' => 'Disetujui Direktur']);

        // Finance membayar.
        $this->actingAs($this->finance)->post(route('tim1.payroll.pay', $payrollId), [
            'paid_at' => now()->toDateString(), 'payment_method' => 'Transfer',
        ])
            ->assertRedirect(route('tim1.payroll.show', $payrollId));
        $payroll = DB::table('payrolls')->where('id', $payrollId)->first();
        $this->assertSame('Dibayar', $payroll->status);
        $this->assertNotNull($payroll->paid_at);
        $this->assertDatabaseHas('audit_logs', ['module' => 'payrolls', 'action' => 'approved']);
    }

    private function expensePayload(int $categoryId): array
    {
        return [
            'expense_number' => 'UJI-EXP-001',
            'expense_date' => now()->toDateString(),
            'expense_category_id' => $categoryId,
            'recipient' => 'Vendor Uji',
            'pic_name' => 'PIC Uji',
            'description' => 'Pengeluaran uji alur persetujuan',
            'amount' => 150000,
            'obligation_status' => 'Dibayar Langsung',
            'status' => 'Draft',
        ];
    }
}
