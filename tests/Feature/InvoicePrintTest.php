<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Halaman cetak invoice: dokumen resmi untuk dikirim ke klien.
 *
 * Fokus pengujian:
 * - hanya peran berwenang (menu.access:invoices) yang bisa membuka;
 * - dokumen memuat identitas klien, nomor invoice, dan angka tagihan;
 * - invoice tanpa rincian item tetap tampil lengkap (fallback ke item pesanan);
 * - sisa tagihan dihitung dari transaksi pembayaran, bukan dari cache status.
 */
class InvoicePrintTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'password' => 'LongPassphrase!2026',
            'role' => 'super_admin',
            'is_active' => true,
        ]);
    }

    private function makeInvoice(array $overrides = []): int
    {
        $clientId = DB::table('clients')->insertGetId([
            'client_code' => 'CL-TEST-001',
            'company_name' => 'PT Klien Uji',
            'contact_name' => 'Budi',
            'address' => 'Jl. Uji No. 1',
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('invoices')->insertGetId(array_merge([
            'invoice_number' => 'INV-PRINT-001/2026',
            'client_id' => $clientId,
            'issue_date' => '2026-12-01',
            'due_date' => '2026-12-15',
            'subtotal' => 1000000,
            'tax_amount' => 110000,
            'total_amount' => 1110000,
            'amount_paid' => 0,
            'status' => 'Terkirim',
            'payment_scheme' => 'Tunai',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    public function test_print_page_renders_invoice_document(): void
    {
        $id = $this->makeInvoice();

        $response = $this->actingAs($this->admin)->get(route('invoices.print', $id));

        $response->assertOk();
        $response->assertSee('PT LINY JAYA INFORMATIKA');
        $response->assertSee('INV-PRINT-001/2026');
        $response->assertSee('PT Klien Uji');
        $response->assertSee('Rp 1.110.000');
        $response->assertSee('Sisa Tagihan');
        $response->assertSee('Cetak / Simpan PDF');
    }

    public function test_print_page_uses_order_items_when_invoice_has_no_detail(): void
    {
        $orderId = DB::table('orders')->insertGetId([
            'order_number' => 'ORD-PRINT-001',
            'client_id' => DB::table('clients')->value('id') ?: DB::table('clients')->insertGetId([
                'client_code' => 'CL-TEST-002',
                'company_name' => 'PT Klien Uji',
                'status' => 'Aktif',
                'created_at' => now(),
                'updated_at' => now(),
            ]),
            'order_date' => '2026-12-01',
            'description' => 'Pesanan uji cetak invoice',
            'quantity' => 1,
            'unit_price' => 1110000,
            'status' => 'Selesai',
            'total_amount' => 1110000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('order_items')->insert([
            'order_id' => $orderId,
            'product_name' => 'Jasa Pemeliharaan Aplikasi',
            'item_type' => 'Jasa',
            'quantity' => 1,
            'unit_price' => 1000000,
            'discount' => 0,
            'total' => 1000000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $id = $this->makeInvoice(['order_id' => $orderId]);

        $response = $this->actingAs($this->admin)->get(route('invoices.print', $id));

        $response->assertOk();
        $response->assertSee('Jasa Pemeliharaan Aplikasi');
        $response->assertDontSee('Belum ada rincian item');
    }

    public function test_print_page_shows_payments_and_remaining_balance(): void
    {
        $id = $this->makeInvoice();

        DB::table('payments')->insert([
            'payment_number' => 'PAY-PRINT-001',
            'invoice_id' => $id,
            'payment_date' => '2026-12-05',
            'amount' => 400000,
            'payment_type' => 'DP',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($this->admin)->get(route('invoices.print', $id));

        $response->assertOk();
        // Sudah dibayar Rp 400.000, sisa Rp 710.000.
        $response->assertSee('Rp 400.000');
        $response->assertSee('Rp 710.000');
    }

    public function test_staff_cannot_print_invoice(): void
    {
        $id = $this->makeInvoice();

        $staff = User::create([
            'name' => 'Staff',
            'email' => 'staff@example.test',
            'password' => 'LongPassphrase!2026',
            'role' => 'staff',
            'is_active' => true,
        ]);

        $this->actingAs($staff)->get(route('invoices.print', $id))->assertForbidden();
    }

    public function test_unknown_invoice_returns_404(): void
    {
        $this->actingAs($this->admin)->get(route('invoices.print', 999999))->assertNotFound();
    }
}
