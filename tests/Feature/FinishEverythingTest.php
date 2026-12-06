<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FinishEverythingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'LongPassphrase!2026', 'role' => 'super_admin', 'is_active' => true]);
    }

    public function test_granular_read_write_permissions(): void
    {
        $finance = User::create(['name' => 'Fin', 'email' => 'fin@example.test', 'password' => 'LongPassphrase!2026', 'role' => 'finance', 'is_active' => true]);
        config(['simlji_permissions.invoices.write' => ['super_admin'], 'simlji_permissions.invoices.read' => ['super_admin', 'director', 'finance', 'operations']]);

        // read ok
        $this->actingAs($finance)->get(route('modules.index', 'invoices'))->assertOk();
        // write ditolak (granular)
        $client = DB::table('clients')->insertGetId(['client_code' => 'CL-x', 'company_name' => 'K', 'status' => 'Aktif', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($finance)->post(route('modules.store', 'invoices'), [
            'invoice_number' => 'INV-G', 'client_id' => $client, 'issue_date' => now()->toDateString(), 'subtotal' => 1000, 'total_amount' => 1000, 'status' => 'Draft',
        ])->assertForbidden();
        $this->assertDatabaseMissing('invoices', ['invoice_number' => 'INV-G']);
    }

    public function test_invoice_readonly_detail(): void
    {
        $client = DB::table('clients')->insertGetId(['client_code' => 'CL-x', 'company_name' => 'Klien Detail', 'status' => 'Aktif', 'created_at' => now(), 'updated_at' => now()]);
        $invoice = DB::table('invoices')->insertGetId(['invoice_number' => 'INV-D', 'client_id' => $client, 'issue_date' => now()->toDateString(), 'subtotal' => 1000000, 'tax_amount' => 110000, 'total_amount' => 1110000, 'amount_paid' => 100000, 'status' => 'Sebagian Dibayar', 'payment_scheme' => 'Kredit', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('invoice_items')->insert(['invoice_id' => $invoice, 'product_name' => 'Produk X', 'item_type' => 'Produk', 'quantity' => 1, 'unit_price' => 1000000, 'discount' => 0, 'total' => 1000000, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('payments')->insert(['payment_number' => 'PAY-D', 'invoice_id' => $invoice, 'payment_date' => now()->toDateString(), 'amount' => 100000, 'payment_type' => 'DP', 'is_dp' => true, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->admin)->get(route('invoices.detail', $invoice))
            ->assertOk()->assertSee('INV-D')->assertSee('Klien Detail')->assertSee('Produk X')->assertSee('PAY-D');
    }

    public function test_separate_utang_module(): void
    {
        $this->actingAs($this->admin)->post(route('modules.store', 'utang'), ['creditor_code' => 'K-1', 'name' => 'Bank Pemberi Pinjaman', 'status' => 'Aktif', 'credit_limit' => 50000000, 'due_amount' => 1000000]);
        $this->assertDatabaseHas('utang', ['creditor_code' => 'K-1', 'credit_limit' => 50000000.0, 'due_amount' => 1000000.0]);

        $this->actingAs($this->admin)->get(route('modules.index', 'utang'))->assertOk();
    }
}
