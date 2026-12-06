<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Kartu total pada tiap tab Laporan Terpadu, Laporan Akhir Aktivitas
 * Karyawan, dan tidak adanya lagi sebutan tim pada halaman laporan.
 */
class ReportTotalsAndFinalActivityTest extends TestCase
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
            'email' => 'admin-uji@test.local',
            'password' => bcrypt('rahasia12345'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);
    }

    public function test_setiap_tab_laporan_menampilkan_kartu_total(): void
    {
        $admin = $this->admin();

        $tabs = [
            'penjualan' => 'Total Nilai Pesanan',
            'penerimaan' => 'Total Kas Diterima',
            'piutang' => 'Total Sisa Piutang',
            'pengeluaran' => 'Total Pengeluaran',
            'utang' => 'Total Sisa Utang',
            'penggajian' => 'Total Gaji Bersih',
            'mitra' => 'Jumlah Mitra',
        ];

        foreach ($tabs as $type => $label) {
            $this->actingAs($admin)
                ->get(route('reports.index', ['type' => $type]))
                ->assertOk()
                ->assertSee($label);
        }
    }

    public function test_total_penjualan_sesuai_data_pada_periode(): void
    {
        $admin = $this->admin();
        $start = now()->startOfMonth()->toDateString();
        $end = now()->endOfMonth()->toDateString();
        $total = (float) DB::table('orders')
            ->whereBetween('order_date', [$start, $end])
            ->sum('total_amount');

        $this->actingAs($admin)
            ->get(route('reports.index', ['type' => 'penjualan', 'start' => $start, 'end' => $end]))
            ->assertOk()
            ->assertSee('Rp ' . number_format($total, 0, ',', '.'));
    }

    public function test_total_mitra_sesuai_data(): void
    {
        $admin = $this->admin();
        $jumlah = (int) DB::table('partners')->count();

        $this->actingAs($admin)
            ->get(route('reports.index', ['type' => 'mitra']))
            ->assertOk()
            ->assertSee('Jumlah Mitra')
            ->assertSee((string) $jumlah);
    }

    public function test_laporan_akhir_menampilkan_rekap_aktivitas_karyawan(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('reports.final'))
            ->assertOk()
            ->assertSee('Laporan Akhir Aktivitas Karyawan')
            ->assertSee('Rekap per Karyawan')
            ->assertSee('Total Aktivitas')
            ->assertSee('Total Kunjungan')
            ->assertSee('Rincian Aktivitas')
            ->assertDontSee('Tim 1')
            ->assertDontSee('Tim 2')
            ->assertDontSee('Tim 3')
            ->assertDontSee('Tim 4');
    }

    public function test_halaman_laporan_tidak_lagi_menyebut_tim(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('reports.index', ['type' => 'penggajian']))->assertOk()
            ->assertDontSee('Tim 1');
        // Tab Karyawan sudah dipindah ke Laporan Akhir; URL lama dialihkan.
        $this->actingAs($admin)->get(route('reports.index', ['type' => 'karyawan']))
            ->assertRedirect(route('reports.final', [
                'start' => now()->startOfMonth()->toDateString(),
                'end' => now()->endOfMonth()->toDateString(),
            ]));
        $this->actingAs($admin)->get(route('system-design.docs'))->assertOk()
            ->assertDontSee('Tim 1')
            ->assertDontSee('Tim 2')
            ->assertDontSee('Tim 3')
            ->assertDontSee('Tim 4');
    }
}
