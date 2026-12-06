<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MitraProdukMultiItemPembayaranPiutangTest extends TestCase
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

    public function test_partner_and_product_modules_are_accessible(): void
    {
        $this->actingAs($this->admin)
            ->get(route('modules.index', 'partners'))->assertOk();
        $this->actingAs($this->admin)
            ->post(route('modules.store', 'partners'), [
                'partner_code' => 'MTR-001', 'name' => 'PT Mitra Sejahtera', 'type' => 'Kerja Sama',
                'status' => 'Aktif',
            ])->assertRedirect(route('modules.index', 'partners'));
        $this->assertDatabaseHas('partners', ['partner_code' => 'MTR-001', 'name' => 'PT Mitra Sejahtera']);

        $this->actingAs($this->admin)
            ->post(route('modules.store', 'products'), [
                'product_code' => 'PRD-001', 'name' => 'Lisensi Perangkat Lunak', 'unit' => 'Paket',
                'price' => 500000, 'status' => 'Aktif',
            ])->assertRedirect(route('modules.index', 'products'));
        $this->assertDatabaseHas('products', ['product_code' => 'PRD-001', 'price' => 500000.0]);
    }

    public function test_multi_product_order_computes_total_server_side(): void
    {
        $client = DB::table('clients')->insertGetId(['client_code' => 'CL-1', 'company_name' => 'Klien', 'status' => 'Aktif', 'created_at' => now(), 'updated_at' => now()]);
        $product = DB::table('products')->insertGetId(['product_code' => 'PRD-1', 'name' => 'Produk A', 'unit' => 'Pcs', 'price' => 100000, 'status' => 'Aktif', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->admin)->post(route('modules.store', 'orders'), [
            'order_number' => 'ORD-1', 'client_id' => $client, 'order_date' => now()->toDateString(),
            'status' => 'Menunggu', 'description' => 'Uji multi',
            'items' => [
                ['product_id' => $product, 'product_name' => 'Produk A', 'unit' => 'Pcs', 'quantity' => 2, 'unit_price' => 100000],
                ['product_id' => '', 'product_name' => 'Jasa Konsultasi', 'unit' => 'Jam', 'quantity' => 3, 'unit_price' => 50000],
            ],
        ])->assertRedirect(route('modules.index', 'orders'));

        // total = 2*100000 + 3*50000 = 350000 (dihitung server, input tidak dipercaya)
        $this->assertDatabaseHas('orders', ['order_number' => 'ORD-1', 'total_amount' => 350000.0]);
        $this->assertDatabaseCount('order_items', 2);
        $this->assertDatabaseHas('order_items', ['product_name' => 'Jasa Konsultasi', 'quantity' => 3, 'total' => 150000.0]);
    }

    public function test_payment_partial_and_full_recalculate_invoice_and_piutang(): void
    {
        $client = DB::table('clients')->insertGetId(['client_code' => 'CL-1', 'company_name' => 'Klien', 'status' => 'Aktif', 'created_at' => now(), 'updated_at' => now()]);
        $invoice = DB::table('invoices')->insertGetId([
            'invoice_number' => 'INV-1', 'client_id' => $client, 'issue_date' => now()->toDateString(),
            'due_date' => now()->subDays(10)->toDateString(), 'subtotal' => 1000000, 'tax_amount' => 0,
            'total_amount' => 1000000, 'amount_paid' => 0, 'status' => 'Terkirim',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // Pembayaran parsial 400.000
        $this->actingAs($this->admin)->post(route('modules.store', 'payments'), [
            'invoice_id' => $invoice, 'payment_date' => now()->toDateString(), 'amount' => 400000, 'payment_method' => 'Transfer',
        ])->assertRedirect(route('modules.index', 'payments'));

        $this->assertDatabaseHas('invoices', ['id' => $invoice, 'amount_paid' => 400000.0, 'status' => 'Sebagian Dibayar']);

        // Piutang menunjukkan sisa 600.000
        $this->actingAs($this->admin)->get(route('piutang'))->assertOk()->assertSee('600.000');

        // Pembayaran sisa 600.000 -> lunas
        $this->actingAs($this->admin)->post(route('modules.store', 'payments'), [
            'invoice_id' => $invoice, 'payment_date' => now()->toDateString(), 'amount' => 600000, 'payment_method' => 'Transfer',
        ]);

        $this->assertDatabaseHas('invoices', ['id' => $invoice, 'amount_paid' => 1000000.0, 'status' => 'Lunas']);
        // Tidak ada lagi piutang
        $this->actingAs($this->admin)->get(route('piutang'))->assertOk()->assertSee('Tidak ada piutang');
    }

    public function test_access_control_blocks_staff_and_hr(): void
    {
        foreach (['staff', 'hr'] as $role) {
            $user = User::create(['name' => 'U', 'email' => $role . '@example.test', 'password' => 'LongPassphrase!2026', 'role' => $role, 'is_active' => true]);
            $this->actingAs($user)->get(route('modules.index', 'partners'))->assertForbidden();
            $this->actingAs($user)->get(route('modules.index', 'products'))->assertForbidden();
            $this->actingAs($user)->get(route('modules.index', 'payments'))->assertForbidden();
            $this->actingAs($user)->get(route('piutang'))->assertForbidden();
        }
    }
}

