<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pesanan bisa masuk dari dua arah: klien langsung memesan
 * (Pesanan Baru) atau kita mengajukan penawaran dulu ke calon
 * klien (Penawaran). Keduanya bertemu di alur yang sama:
 * Menunggu → Disetujui → Diproses → Selesai / Dibatalkan.
 */
class OrderStatusFlowTest extends TestCase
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
            'email' => 'admin-uji-pesanan@test.local',
            'password' => bcrypt('rahasia12345'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);
    }

    private function clientId(): int
    {
        return DB::table('clients')->insertGetId([
            'client_code' => 'CL-UJI-001',
            'company_name' => 'Klien Uji Pesanan',
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function payload(string $number, string $status): array
    {
        return [
            'order_number' => $number,
            'client_id' => $this->clientId(),
            'order_date' => now()->toDateString(),
            'description' => 'Pesanan uji alur status.',
            'quantity' => 1,
            'unit_price' => 1000000,
            'status' => $status,
        ];
    }

    public function test_form_tambah_pesanan_menampilkan_kedua_status_awal(): void
    {
        $this->actingAs($this->admin())
            ->get('/modul/orders/buat')
            ->assertOk()
            ->assertSee('Pesanan Baru')
            ->assertSee('Penawaran');
    }

    public function test_membuat_pesanan_dari_klien_langsung(): void
    {
        $this->actingAs($this->admin())
            ->post('/modul/orders', $this->payload('ORD-UJI-001', 'Pesanan Baru'))
            ->assertRedirect(route('modules.index', 'orders'));

        $this->assertDatabaseHas('orders', [
            'order_number' => 'ORD-UJI-001',
            'status' => 'Pesanan Baru',
            'progress' => 0,
        ]);
    }

    public function test_form_tambah_pesanan_tidak_menampilkan_progres(): void
    {
        // Progres itu urusan karyawan saat pengerjaan berjalan,
        // bukan sesuatu yang diisi waktu pesanan baru dibuat.
        $this->actingAs($this->admin())
            ->get('/modul/orders/buat')
            ->assertOk()
            ->assertDontSee('Progres Pengerjaan');
    }

    public function test_form_ubah_pesanan_tetap_menampilkan_progres(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post('/modul/orders', $this->payload('ORD-UJI-005', 'Diproses'));

        $orderId = DB::table('orders')->where('order_number', 'ORD-UJI-005')->value('id');

        $this->actingAs($admin)
            ->get("/modul/orders/{$orderId}/ubah")
            ->assertOk()
            ->assertSee('Progres Pengerjaan');
    }

    public function test_form_tambah_pesanan_tidak_menampilkan_tanggal_selesai_aktual(): void
    {
        // Tanggal selesai aktual baru ada setelah pengerjaan
        // berjalan/selesai, jadi tidak diisi waktu pesanan baru dibuat.
        $this->actingAs($this->admin())
            ->get('/modul/orders/buat')
            ->assertOk()
            ->assertDontSee('Tanggal Selesai Aktual');
    }

    public function test_form_ubah_pesanan_tetap_menampilkan_tanggal_selesai_aktual(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post('/modul/orders', $this->payload('ORD-UJI-009', 'Diproses'));

        $orderId = DB::table('orders')->where('order_number', 'ORD-UJI-009')->value('id');

        $this->actingAs($admin)
            ->get("/modul/orders/{$orderId}/ubah")
            ->assertOk()
            ->assertSee('Tanggal Selesai Aktual');
    }

    public function test_membuat_pesanan_dari_penawaran_tetap_bisa(): void
    {
        $this->actingAs($this->admin())
            ->post('/modul/orders', $this->payload('ORD-UJI-002', 'Penawaran'))
            ->assertRedirect(route('modules.index', 'orders'));

        $this->assertDatabaseHas('orders', [
            'order_number' => 'ORD-UJI-002',
            'status' => 'Penawaran',
        ]);
    }

    public function test_status_tidak_valid_ditolak(): void
    {
        $this->actingAs($this->admin())
            ->from('/modul/orders/buat')
            ->post('/modul/orders', $this->payload('ORD-UJI-003', 'Ngawur'))
            ->assertSessionHasErrors('status');
    }

    public function test_filter_status_pesanan_baru(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post('/modul/orders', $this->payload('ORD-UJI-004', 'Pesanan Baru'));

        $this->actingAs($admin)
            ->get('/modul/orders?status=Pesanan%20Baru')
            ->assertOk()
            ->assertSee('ORD-UJI-004');
    }

    public function test_tanggal_selesai_aktual_terisi_otomatis_saat_status_selesai(): void
    {
        $this->actingAs($this->admin())
            ->post('/modul/orders', $this->payload('ORD-UJI-006', 'Selesai'))
            ->assertRedirect(route('modules.index', 'orders'));

        $this->assertDatabaseHas('orders', [
            'order_number' => 'ORD-UJI-006',
            'status' => 'Selesai',
            'progress' => 100,
            'actual_end_date' => now()->toDateString(),
        ]);
    }

    public function test_tanggal_selesai_manual_tidak_ditimpa(): void
    {
        $this->actingAs($this->admin())
            ->post('/modul/orders', array_merge(
                $this->payload('ORD-UJI-007', 'Selesai'),
                ['actual_end_date' => '2026-12-01']
            ))
            ->assertRedirect(route('modules.index', 'orders'));

        $this->assertDatabaseHas('orders', [
            'order_number' => 'ORD-UJI-007',
            'actual_end_date' => '2026-12-01',
        ]);
    }

    public function test_tanggal_selesai_tetap_kosong_bila_belum_selesai(): void
    {
        $this->actingAs($this->admin())
            ->post('/modul/orders', $this->payload('ORD-UJI-008', 'Diproses'))
            ->assertRedirect(route('modules.index', 'orders'));

        $this->assertDatabaseHas('orders', [
            'order_number' => 'ORD-UJI-008',
            'actual_end_date' => null,
        ]);
    }
}
