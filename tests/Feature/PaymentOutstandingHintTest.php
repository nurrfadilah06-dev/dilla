<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Teks bantuan sisa tagihan pada form Pembayaran.
 *
 * Tujuannya mencegah salah ketik nominal: user melihat Total, Terbayar, dan
 * Sisa sebelum menyimpan. Nominal TIDAK diisikan otomatis — sistem tidak boleh
 * mencatat uang masuk yang belum benar-benar diterima.
 */
class PaymentOutstandingHintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new DemoDataSeeder())->run();
    }

    private function admin(): User
    {
        return User::create([
            'name' => 'Admin Uji',
            'email' => 'admin-hint@test.local',
            'password' => bcrypt('rahasia12345'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);
    }

    /** Ambil JSON sisa tagihan dari halaman form. */
    private function balancesFrom(string $html): array
    {
        $this->assertSame(
            1,
            preg_match('/<script type="application\/json" id="payment-outstanding-data"([^>]*)>(.*?)<\/script>/s', $html, $m),
            'Blok data sisa tagihan tidak ditemukan pada form Pembayaran.'
        );

        return json_decode($m[2], true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_form_pembayaran_baru_menampilkan_sisa_tagihan_tiap_invoice(): void
    {
        $invoice = DB::table('invoices')->where('invoice_number', 'DEMO-INV-005/2026')->first();
        $this->assertNotNull($invoice);

        $response = $this->actingAs($this->admin())->get(route('modules.create', 'payments'))->assertOk();

        $balances = $this->balancesFrom($response->getContent());
        // Mode "create": label memakai "Terbayar" biasa.
        $this->assertStringContainsString('id="payment-outstanding-data" data-mode="create"', $response->getContent());
        $this->assertArrayHasKey((string) $invoice->id, $balances);

        $row = $balances[(string) $invoice->id];
        $this->assertSame('DEMO-INV-005/2026', $row['number']);
        $this->assertSame(17_316_000.0, (float) $row['total']);
        $this->assertSame(0.0, (float) $row['paid']);
        $this->assertSame(17_316_000.0, (float) $row['remaining']);

        // Invoice yang sudah lunas harus berstatus sisa 0, bukan angka negatif.
        $lunas = DB::table('invoices')->where('invoice_number', 'DEMO-INV-001/2026')->first();
        $this->assertSame(0.0, (float) $balances[(string) $lunas->id]['remaining']);
    }

    public function test_terbayar_dihitung_dari_tabel_payments_bukan_kolom_invoice(): void
    {
        $invoice = DB::table('invoices')->where('invoice_number', 'DEMO-INV-005/2026')->first();

        // amount_paid sengaja dibuat berbeda dari jumlah baris `payments`.
        // Hint harus mengikuti `payments` karena itulah yang dipakai
        // assertPaymentWithinOutstanding() saat menyimpan.
        DB::table('invoices')->where('id', $invoice->id)->update(['amount_paid' => 999]);
        $admin = $this->admin();
        DB::table('payments')->insert([
            'payment_number' => 'UJI-HINT-001',
            'invoice_id' => $invoice->id,
            'payment_date' => now()->toDateString(),
            'amount' => 5_000_000,
            'payment_type' => 'Cicilan',
            'payment_method' => 'Transfer',
            'is_dp' => false,
            'recorded_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $balances = $this->balancesFrom(
            $this->actingAs($admin)->get(route('modules.create', 'payments'))->assertOk()->getContent()
        );

        $row = $balances[(string) $invoice->id];
        $this->assertSame(5_000_000.0, (float) $row['paid']);
        $this->assertSame(12_316_000.0, (float) $row['remaining']);
    }

    public function test_saat_mengubah_pembayaran_nominal_sendiri_tidak_dihitung_dua_kali(): void
    {
        $payment = DB::table('payments')->where('payment_number', 'DEMO-PAY-001/2026')->first();
        $this->assertNotNull($payment);
        $admin = $this->admin();

        $html = $this->actingAs($admin)
            ->get(route('modules.edit', ['module' => 'payments', 'id' => $payment->id]))
            ->assertOk()
            ->getContent();

        $balances = $this->balancesFrom($html);

        $row = $balances[(string) $payment->invoice_id];

        // Saat mengubah, transaksi ini dikecualikan: sisa = total penuh,
        // yaitu batas maksimum yang masih boleh disimpan.
        $this->assertSame(0.0, (float) $row['paid']);
        $this->assertSame(20_535_000.0, (float) $row['remaining']);

        // Label di form harus jujur menyebut nominal transaksi ini tidak dihitung.
        $this->assertStringContainsString('data-mode="edit"', $html);
    }

    public function test_hint_hanya_muncul_di_form_pembayaran(): void
    {
        $html = $this->actingAs($this->admin())
            ->get(route('modules.create', 'expenses'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('payment-outstanding-data', $html);
        $this->assertStringNotContainsString('id="payment-outstanding"', $html);
    }
}
