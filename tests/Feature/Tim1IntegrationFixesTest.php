<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\MenuAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Tim1IntegrationFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_attendance_filter_with_empty_dates_does_not_throw_500(): void
    {
        $employeeId = DB::table('employees')->insertGetId([
            'employee_code' => 'FIX-EMP-01',
            'name' => 'Karyawan Filter Hadir',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('attendances')->insert([
            'employee_id' => $employeeId,
            'attendance_date' => '2026-12-02',
            'check_in' => '08:00:00',
            'status' => 'Hadir',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $admin = User::create([
            'name' => 'Admin Filter',
            'email' => 'admin-filter@example.test',
            'password' => 'LongPassphrase!2026',
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $staff = User::create([
            'name' => 'Staff Filter',
            'email' => 'staff-filter@example.test',
            'password' => 'LongPassphrase!2026',
            'role' => 'staff',
            'employee_id' => $employeeId,
            'is_active' => true,
        ]);

        // Query string berisi parameter kosong (diubah menjadi null oleh ConvertEmptyStringsToNull).
        $this->actingAs($admin)
            ->get('/modul/attendances?q=&nama=&tanggal_mulai=&tanggal_akhir=&status=Hadir')
            ->assertOk()
            ->assertSee('Karyawan Filter Hadir');

        $this->actingAs($admin)
            ->get('/modul/attendances?q=Filter&nama=&tanggal_mulai=&tanggal_akhir=&status=')
            ->assertOk()
            ->assertSee('Karyawan Filter Hadir');

        $this->actingAs($staff)
            ->get('/modul/attendances?tanggal_mulai=&tanggal_akhir=&status=Hadir')
            ->assertOk()
            ->assertSee('08:00');
    }

    public function test_tim1_sidebar_links_follow_menu_access_permissions(): void
    {
        $operations = User::create([
            'name' => 'Operasional Uji',
            'email' => 'ops-sidebar@example.test',
            'password' => 'LongPassphrase!2026',
            'role' => 'operations',
            'is_active' => true,
        ]);

        $this->actingAs($operations)
            ->get('/')
            ->assertOk()
            ->assertSee('Jadwal Kerja')
            ->assertSee('Persetujuan Jadwal')
            ->assertSee('Laporan Kunjungan');

        // Cabut izin menu HR untuk akun ini -> tautan harus hilang dari sidebar.
        MenuAccess::sync($operations, ['menu:clients']);

        $this->actingAs($operations)
            ->get('/')
            ->assertOk()
            ->assertDontSee('Jadwal Kerja')
            ->assertDontSee('Persetujuan Jadwal')
            ->assertDontSee('Laporan Kunjungan');
    }

    public function test_profit_loss_is_merged_into_unified_reports_hub(): void
    {
        $finance = User::create([
            'name' => 'Finance Merged Report',
            'email' => 'finance-merged-report@example.test',
            'password' => 'LongPassphrase!2026',
            'role' => 'finance',
            'is_active' => true,
        ]);

        $clientId = DB::table('clients')->insertGetId([
            'client_code' => 'CL-MRG-01',
            'company_name' => 'Klien Gabung Laporan',
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('orders')->insert([
            'order_number' => 'ORD-MRG-001',
            'client_id' => $clientId,
            'order_date' => '2026-12-02',
            'description' => 'Order Laba Rugi Terpadu',
            'quantity' => 1,
            'unit_price' => 2500000,
            'total_amount' => 2500000,
            'status' => 'Selesai',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Sidebar hanya menampilkan Laporan Terpadu (tidak menggandakan Laporan Laba/Rugi).
        $this->actingAs($finance)
            ->get('/')
            ->assertOk()
            ->assertSee('Laporan Terpadu')
            ->assertDontSee('>Laporan Laba/Rugi<', false);

        // Tab Laba/Rugi di Laporan Terpadu menampilkan rincian lengkap & mendukung Ekspor CSV.
        $this->actingAs($finance)
            ->get(route('reports.index', ['type' => 'laba-rugi', 'start' => '2026-12-01', 'end' => '2026-12-31']))
            ->assertOk()
            ->assertSee('Laporan Laba/Rugi')
            ->assertSee('Ringkasan Keuangan')
            ->assertSee('ORD-MRG-001')
            ->assertSee('Rp 2.500.000');

        $this->actingAs($finance)
            ->get(route('reports.export', ['type' => 'laba-rugi', 'start' => '2026-12-01', 'end' => '2026-12-31']))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_unified_utang_hub_combines_money_and_goods_debts(): void
    {
        $finance = User::create([
            'name' => 'Finance Unified Utang',
            'email' => 'finance-utang@example.test',
            'password' => 'LongPassphrase!2026',
            'role' => 'finance',
            'is_active' => true,
        ]);

        $staff = User::create([
            'name' => 'Staff Utang',
            'email' => 'staff-utang@example.test',
            'password' => 'LongPassphrase!2026',
            'role' => 'staff',
            'is_active' => true,
        ]);

        $this->actingAs($staff)->get(route('debts.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('debts.create'))->assertForbidden();

        // Sidebar hanya menampilkan satu menu Utang (tidak memisah Utang Uang & Utang Barang).
        $this->actingAs($finance)
            ->get('/')
            ->assertOk()
            ->assertSee('<span>Utang</span>', false)
            ->assertDontSee('<span>Utang Uang</span>', false)
            ->assertDontSee('<span>Utang Barang</span>', false);

        // Buat Utang Uang melalui form terpadu.
        $this->actingAs($finance)->post(route('debts.store'), [
            'debt_type' => 'money_debts',
            'creditor' => 'Bank Terpadu',
            'principal' => 1000000,
            'transaction_date' => '2026-12-01',
            'status' => 'Belum Dibayar',
            'purpose' => 'Modal kerja terpadu',
        ])->assertRedirect(route('debts.index', ['jenis' => 'money_debts']));

        // Buat Utang Barang melalui form terpadu.
        $this->actingAs($finance)->post(route('debts.store'), [
            'debt_type' => 'goods_debts',
            'supplier' => 'Supplier Terpadu',
            'item_name' => 'Switch Manageable',
            'quantity' => 2,
            'unit_price' => 250000,
            'received_date' => '2026-12-02',
            'receipt_status' => 'Diterima',
            'payment_status' => 'Belum Dibayar',
        ])->assertRedirect(route('debts.index', ['jenis' => 'goods_debts']));

        $moneyDebt = DB::table('money_debts')->where('creditor', 'Bank Terpadu')->first();
        $goodsDebt = DB::table('goods_debts')->where('supplier', 'Supplier Terpadu')->first();
        $this->assertNotNull($moneyDebt);
        $this->assertNotNull($goodsDebt);

        // Daftar terpadu menampilkan keduanya & bisa difilter berdasarkan Jenis Utang.
        $this->actingAs($finance)->get(route('debts.index'))
            ->assertOk()
            ->assertSee($moneyDebt->debt_number)
            ->assertSee($goodsDebt->debt_number)
            ->assertSee('Utang Uang')
            ->assertSee('Utang Barang');

        $this->actingAs($finance)->get(route('debts.index', ['jenis' => 'money_debts']))
            ->assertOk()
            ->assertSee($moneyDebt->debt_number)
            ->assertDontSee($goodsDebt->debt_number);

        $this->actingAs($finance)->get(route('debts.index', ['jenis' => 'goods_debts']))
            ->assertOk()
            ->assertSee($goodsDebt->debt_number)
            ->assertDontSee($moneyDebt->debt_number);

        // Cicilan dari /utang kembali ke /utang.
        $this->actingAs($finance)->post(route('debts.payment.store', ['money_debts', $moneyDebt->id]), [
            'from' => 'utang',
            'amount' => 400000,
            'payment_date' => '2026-12-02',
            'method' => 'Transfer',
        ])->assertRedirect(route('debts.index', ['jenis' => 'money_debts']));

        $this->assertDatabaseHas('money_debts', [
            'id' => $moneyDebt->id,
            'remaining_amount' => 600000,
            'status' => 'Dibayar Sebagian',
        ]);
    }

    public function test_payroll_is_unified_into_penggajian_and_requires_director_approval_first(): void
    {
        $admin = User::create([
            'name' => 'Admin Payroll', 'email' => 'admin-pay-merge@example.test',
            'password' => 'LongPassphrase!2026', 'role' => 'super_admin', 'is_active' => true,
        ]);
        $hr = User::create([
            'name' => 'HR Payroll', 'email' => 'hr-pay-merge@example.test',
            'password' => 'LongPassphrase!2026', 'role' => 'hr', 'is_active' => true,
        ]);
        $director = User::create([
            'name' => 'Direktur Payroll', 'email' => 'dir-pay-merge@example.test',
            'password' => 'LongPassphrase!2026', 'role' => 'director', 'is_active' => true,
        ]);
        $finance = User::create([
            'name' => 'Finance Payroll', 'email' => 'fin-pay-merge@example.test',
            'password' => 'LongPassphrase!2026', 'role' => 'finance', 'is_active' => true,
        ]);

        // Sidebar hanya menampilkan Penggajian (tanpa menu ganda Data Gaji).
        $this->actingAs($hr)->get('/')
            ->assertOk()
            ->assertSee('<span>Penggajian</span>', false)
            ->assertDontSee('<span>Data Gaji</span>', false);

        $empId = DB::table('employees')->insertGetId([
            'employee_code' => 'EMP-PAY-MRG-01',
            'name' => 'Karyawan Gaji Terpadu',
            'base_salary' => 5000000,
            'employment_status' => 'Tetap',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($hr)->post(route('tim1.payroll.store'), [
            'employee_id' => $empId,
            'payroll_period' => '2026-12',
        ])->assertRedirect();

        $payrollId = DB::table('payrolls')->where('employee_id', $empId)->value('id');
        $this->assertNotNull($payrollId);

        // Sebelum disetujui Direktur, Finance tidak bisa membayar dari rute mana pun.
        // Rute lama modules.pay kini menjadi adaptor ke alur Tim 1, sehingga
        // otorisasi statusnya sama (403 dari PayrollPolicy), bukan logika kedua.
        $this->actingAs($finance)->post(route('tim1.payroll.pay', $payrollId))->assertForbidden();
        $this->actingAs($finance)->post(route('modules.pay', ['payrolls', $payrollId]))->assertForbidden();

        // Ajukan ke Direktur.
        $this->actingAs($hr)->post(route('tim1.payroll.submit', $payrollId))->assertRedirect();

        // HR, Finance, maupun Super Admin tidak bisa menyetujui; hanya Direktur.
        $this->actingAs($hr)->post(route('tim1.payroll.approve', $payrollId))->assertForbidden();
        $this->actingAs($finance)->post(route('tim1.payroll.approve', $payrollId))->assertForbidden();
        $this->actingAs($admin)->post(route('tim1.payroll.approve', $payrollId))->assertForbidden();
        $this->actingAs($finance)->post(route('modules.approve', ['payrolls', $payrollId]))->assertForbidden();
        $this->actingAs($admin)->post(route('modules.approve', ['payrolls', $payrollId]))->assertForbidden();

        // Direktur menyetujui -> status Disetujui Direktur -> ikut dihitung di Laporan Laba/Rugi.
        $this->actingAs($director)->post(route('tim1.payroll.approve', $payrollId))->assertRedirect();
        $this->assertDatabaseHas('payrolls', ['id' => $payrollId, 'status' => 'Disetujui Direktur']);

        $this->actingAs($finance)
            ->get(route('reports.index', ['type' => 'laba-rugi', 'start' => '2026-12-01', 'end' => '2026-12-31']))
            ->assertOk()
            ->assertSee('Karyawan Gaji Terpadu')
            ->assertSee('Rp 5.000.000');

        // Baru setelah disetujui Direktur, Finance bisa mencatat pembayaran.
        $this->actingAs($finance)->post(route('tim1.payroll.pay', $payrollId), [
            'paid_at' => '2026-12-28',
            'payment_method' => 'Transfer',
        ])->assertRedirect();

        $this->assertDatabaseHas('payrolls', ['id' => $payrollId, 'status' => 'Dibayar']);
    }
}
