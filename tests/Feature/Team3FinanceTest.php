<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Team3FinanceTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        static $sequence = 0;
        $sequence++;

        return User::create([
            'name' => ucfirst(str_replace('_', ' ', $role)),
            'email' => $role . '-' . $sequence . '@tim3.test',
            'password' => bcrypt('rahasia12345'),
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function category(string $name = 'Transportasi'): int
    {
        return DB::table('expense_categories')->insertGetId([
            'name' => $name,
            'description' => 'Biaya transportasi operasional',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function expense(array $override = []): int
    {
        return DB::table('expenses')->insertGetId(array_merge([
            'expense_number' => 'EXP-2026-901',
            'expense_date' => '2026-12-01',
            'category' => 'Transportasi',
            'description' => 'Biaya operasional',
            'amount' => 1000000,
            'payment_method' => 'Transfer',
            'status' => 'Draft',
            'payment_status' => 'Belum Dibayar',
            'obligation_status' => 'Dibayar Langsung',
            'created_at' => now(),
            'updated_at' => now(),
        ], $override));
    }

    private function moneyDebt(float $principal = 1000): int
    {
        return DB::table('money_debts')->insertGetId([
            'debt_number' => 'UTU-2026-001',
            'creditor' => 'PT Pemberi Dana',
            'principal' => $principal,
            'transaction_date' => '2026-12-01',
            'due_date' => '2026-12-31',
            'purpose' => 'Modal kerja',
            'paid_amount' => 0,
            'remaining_amount' => $principal,
            'status' => 'Belum Dibayar',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function goodsDebt(): int
    {
        return DB::table('goods_debts')->insertGetId([
            'debt_number' => 'UTB-2026-001',
            'supplier' => 'CV Suplai Abadi',
            'item_name' => 'Kertas A4',
            'specification' => '80 gram',
            'unit' => 'Box',
            'quantity' => 3,
            'unit_price' => 250000,
            'total_value' => 750000,
            'received_date' => '2026-12-01',
            'paid_amount' => 0,
            'remaining_amount' => 750000,
            'receipt_status' => 'Diterima',
            'payment_status' => 'Belum Dibayar',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_kategori_pengeluaran_dapat_dikelola_dan_dibatasi_peran(): void
    {
        $finance = $this->user('finance');

        $this->actingAs($finance)->post(route('modules.store', 'expense_categories'), [
            'name' => 'Transportasi',
            'description' => 'Biaya transport',
        ])->assertRedirect(route('modules.index', 'expense_categories'));

        $this->assertDatabaseHas('expense_categories', ['name' => 'Transportasi']);
        $this->assertDatabaseHas('audit_logs', ['module' => 'expense_categories', 'action' => 'created']);

        $this->actingAs($this->user('director'))
            ->get(route('modules.index', 'expense_categories'))
            ->assertForbidden();
    }

    public function test_pengeluaran_menyimpan_penanggung_jawab_kategori_dan_kewajiban(): void
    {
        $categoryId = $this->category();
        $operations = $this->user('operations');

        $this->actingAs($operations)->post(route('modules.store', 'expenses'), [
            'expense_date' => '2026-12-01',
            'expense_category_id' => $categoryId,
            'item_name' => 'Bensin operasional',
            'recipient' => 'PT Vendor Bensin',
            'pic_name' => 'Andi Penanggung Jawab',
            'description' => 'Perjalanan dinas ke klien',
            'amount' => 750000,
            'payment_method' => 'Transfer',
            'obligation_status' => 'Diutang',
            'payment_note' => 'Menunggu transfer dari finance',
        ])->assertRedirect(route('modules.index', 'expenses'));

        $this->assertDatabaseHas('expenses', [
            'expense_category_id' => $categoryId,
            'category' => 'Transportasi',
            'item_name' => 'Bensin operasional',
            'requested_by' => $operations->id,
            'obligation_status' => 'Diutang',
            'status' => 'Draft',
            'payment_status' => 'Belum Dibayar',
        ]);
        $this->assertDatabaseHas('audit_logs', ['module' => 'expenses', 'action' => 'created']);
    }

    public function test_alur_pengeluaran_mencatat_penyetuju_pembayar_dan_bukti(): void
    {
        $id = $this->expense();
        $finance = $this->user('finance');

        $this->actingAs($this->user('operations'))
            ->post(route('modules.submit', ['expenses', $id]))
            ->assertRedirect();
        $this->assertDatabaseHas('expenses', ['id' => $id, 'status' => 'Menunggu Persetujuan']);

        $this->actingAs($this->user('operations'))
            ->post(route('modules.approve', ['expenses', $id]))
            ->assertForbidden();

        $this->actingAs($finance)->post(route('modules.approve', ['expenses', $id]))->assertRedirect();
        $this->assertDatabaseHas('expenses', [
            'id' => $id,
            'status' => 'Disetujui',
            'approved_by' => $finance->id,
        ]);
        $this->assertNotNull(DB::table('expenses')->where('id', $id)->value('approved_at'));

        $this->actingAs($finance)->post(route('modules.pay', ['expenses', $id]), [
            'payment_method' => 'Transfer',
            'paid_account' => 'BCA 1234567890',
            'payment_reference' => 'TRF-2026-01',
            'payment_note' => 'Sudah ditransfer',
        ])->assertRedirect();

        $this->assertDatabaseHas('expenses', [
            'id' => $id,
            'status' => 'Dibayar',
            'payment_status' => 'Dibayar',
            'paid_by' => $finance->id,
            'payment_reference' => 'TRF-2026-01',
            'paid_account' => 'BCA 1234567890',
        ]);
        $this->assertNotNull(DB::table('expenses')->where('id', $id)->value('paid_at'));
        $this->assertDatabaseHas('audit_logs', ['module' => 'expenses', 'action' => 'approved']);
        $this->assertDatabaseHas('audit_logs', ['module' => 'expenses', 'action' => 'paid']);
    }

    public function test_utang_uang_mempunyai_nomor_otomatis_dan_sisa_kewajiban(): void
    {
        $finance = $this->user('finance');

        $this->actingAs($finance)->post(route('modules.store', 'money_debts'), [
            'creditor' => 'PT Pemberi Dana',
            'principal' => 5000000,
            'transaction_date' => '2026-12-01',
            'due_date' => '2026-12-31',
            'purpose' => 'Modal kerja',
            'status' => 'Belum Dibayar',
        ])->assertRedirect(route('debts.index', ['jenis' => 'money_debts']));

        $row = DB::table('money_debts')->first();
        $this->assertStringStartsWith('UTU-', $row->debt_number);
        $this->assertEquals(5000000, (float) $row->remaining_amount);
        $this->assertEquals($finance->id, $row->requested_by);

        // URL lama tetap ada sebagai adaptor: menolak peran tanpa hak, bukan 404.
        $this->actingAs($this->user('operations'))
            ->get(route('modules.index', 'money_debts'))
            ->assertForbidden();
    }

    public function test_cicilan_utang_uang_dicatat_terpisah_dan_mengubah_sisa(): void
    {
        $id = $this->moneyDebt(1000);
        $finance = $this->user('finance');

        $this->actingAs($finance)->post(route('debts.payment.store', ['money_debts', $id]), [
            'amount' => 400,
            'payment_date' => '2026-12-05',
            'method' => 'Transfer',
            'reference' => 'TRF-001',
        ])->assertRedirect(route('debts.index', ['jenis' => 'money_debts']));

        $this->assertDatabaseHas('debt_payments', [
            'money_debt_id' => $id,
            'amount' => 400,
            'method' => 'Transfer',
            'reference' => 'TRF-001',
            'recorded_by' => $finance->id,
        ]);
        $this->assertDatabaseHas('money_debts', [
            'id' => $id,
            'paid_amount' => 400,
            'remaining_amount' => 600,
            'status' => 'Dibayar Sebagian',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'module' => 'money_debts',
            'action' => 'payment_recorded',
            'record_id' => $id,
        ]);

        $this->actingAs($finance)->post(route('debts.payment.store', ['money_debts', $id]), [
            'amount' => 600,
            'payment_date' => '2026-12-10',
            'method' => 'Tunai',
        ])->assertRedirect();
        $this->assertDatabaseHas('money_debts', ['id' => $id, 'remaining_amount' => 0, 'status' => 'Lunas']);
        $this->assertEquals(2, DB::table('debt_payments')->where('money_debt_id', $id)->count());
    }

    public function test_pembayaran_melebihi_sisa_ditolak(): void
    {
        $id = $this->moneyDebt(100);

        $this->actingAs($this->user('finance'))->post(route('debts.payment.store', ['money_debts', $id]), [
            'amount' => 200,
            'payment_date' => '2026-12-05',
            'method' => 'Tunai',
        ])->assertSessionHasErrors('amount');

        $this->assertEquals(0, DB::table('debt_payments')->count());
        $this->assertDatabaseHas('money_debts', ['id' => $id, 'remaining_amount' => 100]);
    }

    public function test_utang_barang_menghitung_total_dan_dapat_dilunasi(): void
    {
        $finance = $this->user('finance');

        $this->actingAs($finance)->post(route('modules.store', 'goods_debts'), [
            'supplier' => 'CV Suplai Abadi',
            'item_name' => 'Kertas A4',
            'quantity' => 4,
            'unit_price' => 250000,
            'received_date' => '2026-12-01',
            'receipt_status' => 'Diterima',
            'payment_status' => 'Belum Dibayar',
        ])->assertRedirect(route('debts.index', ['jenis' => 'goods_debts']));

        $row = DB::table('goods_debts')->first();
        $this->assertStringStartsWith('UTB-', $row->debt_number);
        $this->assertEquals(1000000, (float) $row->total_value);
        $this->assertEquals(1000000, (float) $row->remaining_amount);

        $this->actingAs($finance)->post(route('debts.payment.store', ['goods_debts', $row->id]), [
            'amount' => 1000000,
            'payment_date' => '2026-12-03',
            'method' => 'Transfer',
        ])->assertRedirect();

        $this->assertDatabaseHas('goods_debts', [
            'id' => $row->id,
            'paid_amount' => 1000000,
            'remaining_amount' => 0,
            'payment_status' => 'Lunas',
        ]);
        $this->assertDatabaseHas('debt_payments', ['goods_debt_id' => $row->id]);
    }

    public function test_bukti_pembayaran_tersimpan_privat_dan_hanya_bisa_diunduh_berwenang(): void
    {
        Storage::fake('local');
        $id = $this->moneyDebt(500);
        $finance = $this->user('finance');

        $this->actingAs($finance)->post(route('debts.payment.store', ['money_debts', $id]), [
            'amount' => 500,
            'payment_date' => '2026-12-05',
            'method' => 'Transfer',
            'attachment' => UploadedFile::fake()->create('bukti.pdf', 100, 'application/pdf'),
        ])->assertRedirect();

        $payment = DB::table('debt_payments')->first();
        $this->assertNotNull($payment->file_path);
        Storage::disk('local')->assertExists($payment->file_path);

        $this->actingAs($finance)->get(route('debts.payment.file', $payment->id))->assertOk();
        $this->actingAs($this->user('operations'))->get(route('debts.payment.file', $payment->id))->assertForbidden();
    }

    public function test_pengeluaran_diutang_otomatis_membuat_utang_uang_dan_pembayarannya(): void
    {
        $categoryId = $this->category('Modal Kerja');
        $operations = $this->user('operations');
        $finance = $this->user('finance');

        $this->actingAs($operations)->post(route('modules.store', 'expenses'), [
            'expense_date' => '2026-12-02',
            'expense_category_id' => $categoryId,
            'recipient' => 'PT Pemberi Dana',
            'pic_name' => 'Budi Penanggung Jawab',
            'description' => 'Pinjaman modal kerja',
            'amount' => 2500000,
            'obligation_status' => 'Diutang',
        ])->assertRedirect();

        $expenseId = (int) DB::table('expenses')->max('id');
        $this->assertDatabaseHas('expenses', [
            'id' => $expenseId,
            'recipient' => 'PT Pemberi Dana',
            'pic_name' => 'Budi Penanggung Jawab',
            'obligation_status' => 'Diutang',
        ]);

        $this->actingAs($operations)->post(route('modules.submit', ['expenses', $expenseId]))->assertRedirect();
        $this->assertEquals(0, DB::table('money_debts')->count());

        $this->actingAs($finance)->post(route('modules.approve', ['expenses', $expenseId]))->assertRedirect();

        $debt = DB::table('money_debts')->first();
        $this->assertNotNull($debt);
        $this->assertEquals('PT Pemberi Dana', $debt->creditor);
        $this->assertEquals(2500000, (float) $debt->remaining_amount);
        $this->assertDatabaseHas('expenses', [
            'id' => $expenseId,
            'debt_module' => 'money_debts',
            'debt_id' => $debt->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'module' => 'money_debts',
            'action' => 'created_from_expense',
            'record_id' => $debt->id,
        ]);

        $this->actingAs($finance)->post(route('modules.pay', ['expenses', $expenseId]), [
            'payment_method' => 'Transfer',
            'payment_reference' => 'TRF-UTANG-1',
        ])->assertRedirect();

        $this->assertDatabaseHas('money_debts', ['id' => $debt->id, 'remaining_amount' => 0, 'status' => 'Lunas']);
        $this->assertDatabaseHas('debt_payments', [
            'money_debt_id' => $debt->id,
            'amount' => 2500000,
            'method' => 'Transfer',
            'reference' => 'TRF-UTANG-1',
        ]);
        $this->assertDatabaseHas('audit_logs', ['module' => 'money_debts', 'action' => 'payment_recorded']);
    }

    public function test_pengeluaran_diutang_dengan_nama_barang_membuat_utang_barang(): void
    {
        $categoryId = $this->category('Pembelian Barang');
        $finance = $this->user('finance');

        $this->actingAs($this->user('operations'))->post(route('modules.store', 'expenses'), [
            'expense_date' => '2026-12-02',
            'expense_category_id' => $categoryId,
            'item_name' => 'Kertas A4',
            'recipient' => 'CV Suplai',
            'pic_name' => 'Siti Penanggung Jawab',
            'description' => 'Pembelian kertas belum dibayar',
            'amount' => 500000,
            'obligation_status' => 'Diutang',
        ])->assertRedirect();

        $expenseId = (int) DB::table('expenses')->max('id');
        $this->actingAs($this->user('operations'))->post(route('modules.submit', ['expenses', $expenseId]))->assertRedirect();
        $this->actingAs($finance)->post(route('modules.approve', ['expenses', $expenseId]))->assertRedirect();

        $this->assertDatabaseHas('goods_debts', [
            'supplier' => 'CV Suplai',
            'item_name' => 'Kertas A4',
            'total_value' => 500000,
            'remaining_amount' => 500000,
            'receipt_status' => 'Diterima',
            'payment_status' => 'Belum Dibayar',
        ]);
        $this->assertDatabaseHas('expenses', ['id' => $expenseId, 'debt_module' => 'goods_debts']);
    }

    public function test_pengeluaran_sudah_dibayar_dapat_dibatalkan_dengan_audit_tanpa_menghapus_riwayat(): void
    {
        $id = $this->expense(['status' => 'Dibayar', 'payment_status' => 'Dibayar']);
        $finance = $this->user('finance');

        $this->actingAs($this->user('operations'))
            ->post(route('modules.cancel', ['expenses', $id]), ['reason' => 'Coba batalkan'])
            ->assertForbidden();

        $this->actingAs($finance)->post(route('modules.cancel', ['expenses', $id]), [
            'reason' => 'Pembayaran duplikat',
        ])->assertRedirect();

        $this->assertDatabaseHas('expenses', [
            'id' => $id,
            'status' => 'Dibatalkan',
            'payment_status' => 'Dibatalkan',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'module' => 'expenses',
            'action' => 'cancelled',
            'record_id' => $id,
        ]);
        $audit = DB::table('audit_logs')->where('module', 'expenses')->where('action', 'cancelled')->first();
        $this->assertStringContainsString('Pembayaran duplikat', $audit->after_data);
    }
}
