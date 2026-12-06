<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FullSpecTim2Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'LongPassphrase!2026', 'role' => 'super_admin', 'is_active' => true]);
    }

    public function test_client_code_is_auto_generated_unique_and_immutable(): void
    {
        $mk = fn (array $extra) => array_merge(['company_name' => 'Klien', 'status' => 'Aktif'], $extra);

        // Kode yang disubmit pengguna diabaikan; kode dibuat sistem.
        $this->actingAs($this->admin)->post(route('modules.store', 'clients'), $mk(['client_code' => 'HACK-999', 'company_name' => 'A']))->assertRedirect();
        $this->actingAs($this->admin)->post(route('modules.store', 'clients'), $mk(['company_name' => 'B']));

        $codes = DB::table('clients')->orderBy('id')->pluck('client_code')->all();
        $this->assertCount(2, $codes);
        $year = now()->format('Y');
        $this->assertMatchesRegularExpression("/^CL-{$year}-\d{4}$/", $codes[0]);
        $this->assertSame($codes, array_unique($codes));
        $this->assertNotSame('HACK-999', $codes[0]);
        // sequence berikutnya
        $this->assertSame(sprintf('CL-%s-%04d', $year, 2), $codes[1]);

        // tidak berubah saat edit
        $id = DB::table('clients')->where('client_code', $codes[0])->value('id');
        $this->actingAs($this->admin)->put(route('modules.update', ['clients', $id]), array_merge($mk(['company_name' => 'A2']), ['client_code' => 'XYZ-1']));
        $this->assertDatabaseHas('clients', ['id' => $id, 'client_code' => $codes[0]]);
    }

    public function test_multi_item_totals_duration_and_status_history(): void
    {
        $client = DB::table('clients')->insertGetId(['client_code' => 'CL-x', 'company_name' => 'K', 'status' => 'Aktif', 'created_at' => now(), 'updated_at' => now()]);
        $product = DB::table('products')->insertGetId(['product_code' => 'P1', 'name' => 'Produk', 'unit' => 'Pcs', 'price' => 100000, 'status' => 'Aktif', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->admin)->post(route('modules.store', 'orders'), [
            'client_id' => $client, 'order_date' => '2026-12-01', 'status' => 'Diproses', 'progress' => 40,
            'start_date' => '2026-12-01', 'target_end_date' => '2026-12-10', 'actual_end_date' => '2026-12-05',
            'order_discount' => 50000, 'tax_rate' => 11, 'additional_fee' => 20000,
            'items' => [
                ['product_id' => $product, 'product_name' => 'Produk', 'item_type' => 'Produk', 'quantity' => 2, 'unit_price' => 100000, 'discount' => 10000, 'description' => 'd1'],
                ['product_name' => 'Jasa', 'item_type' => 'Jasa', 'quantity' => 1, 'unit_price' => 100000, 'discount' => 0, 'description' => 'jasa'],
            ],
        ])->assertRedirect(route('modules.index', 'orders'));

        // items: (2*100000-10000)=190000 + 100000 = 290000; -50000 = 240000; +11%=26400; +20000 = 286400
        $order = DB::table('orders')->first();
        $this->assertEquals(286400.0, (float) $order->total_amount);
        $this->assertEquals(26400.0, (float) $order->tax_amount);
        $this->assertEquals(4, (int) $order->duration_days); // 1->5 Des = 4 hari
        $this->assertEquals(40, (int) $order->progress);
        $this->assertDatabaseCount('order_items', 2);
        $this->assertDatabaseHas('order_status_history', ['order_id' => $order->id, 'to_status' => 'Diproses']);
    }

    public function test_invoice_from_order_and_payment_scheme_and_dp_first_and_overpayment_block(): void
    {
        $client = DB::table('clients')->insertGetId(['client_code' => 'CL-x', 'company_name' => 'K', 'status' => 'Aktif', 'created_at' => now(), 'updated_at' => now()]);
        $order = DB::table('orders')->insertGetId([
            'order_number' => 'ORD-1', 'client_id' => $client, 'order_date' => now()->toDateString(), 'description' => 'd',
            'quantity' => 1, 'unit_price' => 1000000, 'total_amount' => 1000000, 'tax_amount' => 0, 'status' => 'Selesai', 'progress' => 100,
            'payment_scheme' => 'Kredit', 'payment_terms' => 'DP 30% + Net 30', 'dp_amount' => 300000, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('order_items')->insert(['order_id' => $order, 'product_name' => 'Item', 'item_type' => 'Produk', 'quantity' => 1, 'unit_price' => 1000000, 'discount' => 0, 'total' => 1000000, 'created_at' => now(), 'updated_at' => now()]);

        // invoice dari pesanan
        $this->actingAs($this->admin)->get(route('invoices.from-order', $order))->assertRedirect(route('modules.index', 'invoices'));
        $invoice = DB::table('invoices')->first();
        $this->assertSame('ORD-1', DB::table('orders')->where('id', $invoice->order_id)->value('order_number'));
        $this->assertEquals(1000000.0, (float) $invoice->total_amount);
        $this->assertSame('Kredit', $invoice->payment_scheme);
        $this->assertDatabaseCount('invoice_items', 1);

        // DP harus pertama: coba Cicilan dulu pada invoice tanpa pembayaran -> ok (bukan DP), lalu DP setelahnya harus gagal.
        // Namun validasi tidak melebihi sisa. Coba DP melebihi sisa -> gagal.
        $this->actingAs($this->admin)->post(route('modules.store', 'payments'), [
            'invoice_id' => $invoice->id, 'payment_date' => now()->toDateString(), 'amount' => 2000000, 'payment_type' => 'DP',
        ]); // expect validation error, no payment created
        $this->assertDatabaseCount('payments', 0);

        // DP pertama 300.000
        $this->actingAs($this->admin)->post(route('modules.store', 'payments'), [
            'invoice_id' => $invoice->id, 'payment_date' => now()->toDateString(), 'amount' => 300000, 'payment_type' => 'DP', 'payment_method' => 'Transfer', 'reference' => 'BKT-1',
        ]);
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'Sebagian Dibayar', 'amount_paid' => 300000.0]);
        $p = DB::table('payments')->first();
        $this->assertTrue((bool) $p->is_dp);
        $this->assertSame($this->admin->id, $p->recorded_by);
        $this->assertSame('BKT-1', $p->reference);

        // DP kedua kali harus gagal (DP harus pertama)
        $this->actingAs($this->admin)->post(route('modules.store', 'payments'), [
            'invoice_id' => $invoice->id, 'payment_date' => now()->toDateString(), 'amount' => 1000, 'payment_type' => 'DP',
        ]);
        $this->assertDatabaseCount('payments', 1);

        // overpayment: cicilan melebihi sisa ditolak
        $this->actingAs($this->admin)->post(route('modules.store', 'payments'), [
            'invoice_id' => $invoice->id, 'payment_date' => now()->toDateString(), 'amount' => 999999999, 'payment_type' => 'Cicilan',
        ]);
        $this->assertDatabaseCount('payments', 1);

        // pelunasan sisa -> Lunas
        $this->actingAs($this->admin)->post(route('modules.store', 'payments'), [
            'invoice_id' => $invoice->id, 'payment_date' => now()->toDateString(), 'amount' => 700000, 'payment_type' => 'Pelunasan',
        ]);
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'Lunas', 'amount_paid' => 1000000.0]);
    }

    public function test_overdue_scheduler_and_piutang_filter_and_followup(): void
    {
        $client = DB::table('clients')->insertGetId(['client_code' => 'CL-x', 'company_name' => 'K', 'status' => 'Aktif', 'created_at' => now(), 'updated_at' => now()]);
        $inv = DB::table('invoices')->insertGetId([
            'invoice_number' => 'INV-OD', 'client_id' => $client, 'issue_date' => now()->subDays(40)->toDateString(),
            'due_date' => now()->subDays(5)->toDateString(), 'subtotal' => 500000, 'tax_amount' => 0, 'total_amount' => 500000,
            'amount_paid' => 0, 'status' => 'Terkirim', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->artisan('invoices:mark-overdue')->assertExitCode(0);
        $this->assertDatabaseHas('invoices', ['id' => $inv, 'status' => 'Jatuh Tempo']);

        // piutang filter terlambat
        $this->actingAs($this->admin)->get(route('piutang', ['filter' => 'terlambat']))->assertOk()->assertSee('INV-OD');
        // piutang + riwayat
        $this->actingAs($this->admin)->post(route('piutang.followup', $inv), ['contact_method' => 'Telepon', 'result' => 'Janji bayar', 'status_penagihan' => 'Janji Bayar']);
        $this->assertDatabaseHas('collection_followups', ['invoice_id' => $inv, 'status_penagihan' => 'Janji Bayar', 'officer_id' => $this->admin->id]);
        $this->actingAs($this->admin)->get(route('modules.history', ['invoices', $inv]))->assertOk()->assertSee('Janji Bayar');
    }

    public function test_partner_full_fields_status_history_and_filters(): void
    {
        $client = DB::table('clients')->insertGetId(['client_code' => 'CL-x', 'company_name' => 'K', 'status' => 'Aktif', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->admin)->post(route('modules.store', 'partners'), [
            'partner_code' => 'MTR-1', 'name' => 'Mitra X', 'type' => 'Jasa', 'contact_name' => 'Budi', 'phone' => '0812',
            'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'internal_pic' => 'HR Rina', 'client_id' => $client,
            'is_vendor' => '1', 'is_creditor' => '0', 'status' => 'Aktif',
        ]);
        $id = DB::table('partners')->value('id');
        $this->assertDatabaseHas('partners', ['id' => $id, 'internal_pic' => 'HR Rina', 'is_vendor' => 1, 'is_creditor' => 0, 'client_id' => $client]);

        // update status -> riwayat
        $this->actingAs($this->admin)->put(route('modules.update', ['partners', $id]), [
            'partner_code' => 'MTR-1', 'name' => 'Mitra X', 'type' => 'Jasa', 'status' => 'Dihentikan', 'status_reason' => 'Kontrak berakhir',
            'internal_pic' => 'HR Rina',
        ]);
        $this->assertDatabaseHas('partner_status_history', ['partner_id' => $id, 'from_status' => 'Aktif', 'to_status' => 'Dihentikan', 'reason' => 'Kontrak berakhir', 'changed_by' => $this->admin->id]);

        // tindak lanjut
        $this->actingAs($this->admin)->post(route('partners.followup', $id), ['note' => 'Kontak', 'result' => 'OK']);
        $this->assertDatabaseHas('partner_followups', ['partner_id' => $id, 'officer_id' => $this->admin->id]);

        // filter PIC + status
        $this->actingAs($this->admin)->get(route('modules.index', 'partners') . '?internal_pic=HR+Rina')->assertOk()->assertSee('Mitra X');
        $this->actingAs($this->admin)->get(route('modules.index', 'partners') . '?status=Dihentikan')->assertOk();
        $this->actingAs($this->admin)->get(route('modules.history', ['partners', $id]))->assertOk()->assertSee('Kontrak berakhir');
    }

    public function test_attachments_multi_file_private_metadata(): void
    {
        $partner = DB::table('partners')->insertGetId(['partner_code' => 'M1', 'name' => 'M', 'type' => 'Jasa', 'status' => 'Aktif', 'created_at' => now(), 'updated_at' => now()]);

        $pdf = \Illuminate\Http\UploadedFile::fake()->create('MoU.pdf', 100, 'application/pdf');
        $this->actingAs($this->admin)->post(route('attachments.store', ['partners', $partner]), ['file' => $pdf, 'category' => 'MoU'])->assertRedirect();

        $a = DB::table('attachments')->first();
        $this->assertSame('partners', $a->attachable_type);
        $this->assertSame((string) $partner, (string) $a->attachable_id);
        $this->assertSame('MoU.pdf', $a->original_name);
        $this->assertNotNull($a->mime);
        $this->assertGreaterThan(0, $a->size);
        $this->assertSame($this->admin->id, $a->uploaded_by);
        $this->assertNotNull($a->created_at);
        // file privat di disk local (bukan public)
        $this->assertTrue(\Illuminate\Support\Facades\Storage::disk('local')->exists($a->path));
        // kontrol akses
        $staff = User::create(['name' => 'S', 'email' => 's@x.test', 'password' => 'LongPassphrase!2026', 'role' => 'staff', 'is_active' => true]);
        $this->actingAs($staff)->get(route('attachments.download', $a->id))->assertForbidden();
        $this->actingAs($this->admin)->get(route('attachments.download', $a->id))->assertOk();
    }
}
