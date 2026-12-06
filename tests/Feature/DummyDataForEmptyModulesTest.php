<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Verifikasi pengisian data dummy untuk 4 modul yang sebelumnya kosong:
 * Jadwal Kerja, Persetujuan Jadwal, Mitra Kerja Sama, dan Laporan
 * Kunjungan. Data harus konsisten dengan data demo yang sudah ada
 * (karyawan, klien, dan akun demo) dan tampil di halamannya masing-masing.
 */
class DummyDataForEmptyModulesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Administrator SIM-LJI',
            'email' => 'admin@gmail.com',
            'password' => Hash::make('password'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        (new DemoDataSeeder())->run();
    }

    public function test_jadwal_kerja_seeded_with_varied_statuses(): void
    {
        $this->assertDatabaseCount('employee_work_schedules', 7);
        $this->assertSame(1, DB::table('employee_work_schedules')->where('status', 'Menunggu Persetujuan')->count());
        $this->assertSame(2, DB::table('employee_work_schedules')->where('status', 'Disetujui')->count());
        $this->assertSame(1, DB::table('employee_work_schedules')->where('status', 'Selesai')->count());
        $this->assertSame(1, DB::table('employee_work_schedules')->where('status', 'Ditolak')->count());
        $this->assertSame(1, DB::table('employee_work_schedules')->where('status', 'Draft')->count());
        $this->assertSame(1, DB::table('employee_work_schedules')->where('status', 'Dibatalkan')->count());

        // Semua jadwal merujuk ke karyawan demo yang sudah ada.
        $this->assertSame(0, DB::table('employee_work_schedules')
            ->whereNotIn('employee_id', DB::table('employees')->pluck('id'))
            ->count());

        // Kalender bulan berjalan memuat jadwal yang disetujui/menunggu/selesai.
        $this->assertGreaterThanOrEqual(4, DB::table('employee_work_schedules')
            ->whereIn('status', ['Menunggu Persetujuan', 'Disetujui', 'Selesai'])
            ->whereYear('schedule_date', (int) now()->format('Y'))
            ->whereMonth('schedule_date', (int) now()->format('m'))
            ->count());
    }

    public function test_jadwal_kerja_page_shows_seeded_schedules(): void
    {
        $response = $this->actingAs($this->admin)->get('/jadwal-kerja');

        $response->assertOk();
        $response->assertSee('Fajar Ramadhan');
        $response->assertSee('Lembur Pengembangan');
        $response->assertSee('Kunjungan Lapangan');
    }

    public function test_persetujuan_jadwal_queue_shows_only_pending(): void
    {
        $response = $this->actingAs($this->admin)->get('/persetujuan-jadwal');

        $response->assertOk();
        // Antrean hanya berisi pengajuan yang masih menunggu persetujuan.
        $response->assertSee('Fajar Ramadhan');
        $response->assertDontSee('Ahmad Fauzan');
    }

    public function test_mitra_kerja_sama_seeded_with_varied_statuses(): void
    {
        $this->assertDatabaseCount('partners', 4);
        $this->assertSame(2, DB::table('partners')->where('status', 'Aktif')->count());
        $this->assertSame(1, DB::table('partners')->where('status', 'Calon Mitra')->count());
        $this->assertSame(1, DB::table('partners')->where('status', 'Berakhir')->count());

        // Mitra yang tertaut ke klien merujuk ke klien demo yang sudah ada.
        $this->assertSame(0, DB::table('partners')
            ->whereNotNull('client_id')
            ->whereNotIn('client_id', DB::table('clients')->pluck('id'))
            ->count());
    }

    public function test_mitra_kerja_sama_page_shows_seeded_partners(): void
    {
        $response = $this->actingAs($this->admin)->get('/modul/partners');

        $response->assertOk();
        $response->assertSee('PT Solusi Jaringan Nusantara');
        $response->assertSee('CV Karya Bersama Printing');
        $response->assertSee('Universitas Hasanuddin');
        $response->assertSee('PT Global Sarana Teknologi');
    }

    public function test_laporan_kunjungan_seeded_with_varied_statuses(): void
    {
        $this->assertDatabaseCount('activity_reports', 6);
        $this->assertSame(1, DB::table('activity_reports')->where('status', 'Diajukan')->count());
        $this->assertSame(2, DB::table('activity_reports')->where('status', 'Disetujui')->count());
        $this->assertSame(1, DB::table('activity_reports')->where('status', 'Perlu Revisi')->count());
        $this->assertSame(1, DB::table('activity_reports')->where('status', 'Ditolak')->count());
        $this->assertSame(1, DB::table('activity_reports')->where('status', 'Draft')->count());

        // Semua laporan merujuk ke pelapor dan karyawan yang sudah ada.
        $this->assertSame(0, DB::table('activity_reports')
            ->whereNotIn('user_id', DB::table('users')->pluck('id'))
            ->count());
        $this->assertSame(0, DB::table('activity_reports')
            ->whereNotIn('employee_id', DB::table('employees')->pluck('id'))
            ->count());
    }

    public function test_laporan_kunjungan_page_shows_seeded_reports(): void
    {
        $response = $this->actingAs($this->admin)->get('/laporan-kunjungan');

        $response->assertOk();
        $response->assertSee('Rizal Akbar');
        // Tabel indeks menampilkan nama yang dikunjungi dan perusahaan,
        // bukan judul laporan (judul hanya ada di halaman detail).
        $response->assertSee('PT Cakrawala Digital Nusantara');
        $response->assertSee('Arman Saputra');
    }
}
