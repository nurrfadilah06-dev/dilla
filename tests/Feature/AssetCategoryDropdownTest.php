<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Kategori Inventaris memakai dropdown dari master Kategori Aset
 * (asset_categories), bukan lagi ketik bebas. Kolom teks lama tetap
 * disinkronkan dari nama kategori terpilih.
 */
class AssetCategoryDropdownTest extends TestCase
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
            'email' => 'admin-uji-aset@test.local',
            'password' => bcrypt('rahasia12345'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);
    }

    private function categoryId(string $name): int
    {
        return (int) DB::table('asset_categories')->where('name', $name)->value('id');
    }

    public function test_form_tambah_aset_menampilkan_dropdown_kategori(): void
    {
        $this->actingAs($this->admin())
            ->get('/modul/assets/buat')
            ->assertOk()
            ->assertSee('name="asset_category_id"', false)
            ->assertSee('Pilih kategori')
            ->assertSee('Furnitur')
            ->assertSee('Jaringan')
            ->assertSee('Peralatan Kantor')
            ->assertSee('Perangkat IT')
            ->assertDontSee('dari kategori yang dikelola');
    }

    public function test_membuat_aset_dengan_kategori_menyimpan_id_dan_nama(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/modul/assets', [
            'asset_code' => 'AST-UJI-001',
            'name' => 'Router Uji',
            'asset_category_id' => $this->categoryId('Jaringan'),
            'asset_condition' => 'Baik',
            'status' => 'Tersedia',
        ])->assertRedirect(route('modules.index', 'assets'));

        $this->assertDatabaseHas('assets', [
            'asset_code' => 'AST-UJI-001',
            'asset_category_id' => $this->categoryId('Jaringan'),
            'category' => 'Jaringan',
        ]);
    }

    public function test_membuat_aset_tanpa_kategori_menyimpan_lainnya(): void
    {
        $this->actingAs($this->admin())->post('/modul/assets', [
            'asset_code' => 'AST-UJI-002',
            'name' => 'Aset Tanpa Kategori',
            'asset_condition' => 'Baik',
            'status' => 'Tersedia',
        ])->assertRedirect(route('modules.index', 'assets'));

        $this->assertDatabaseHas('assets', [
            'asset_code' => 'AST-UJI-002',
            'asset_category_id' => null,
            'category' => 'Lainnya',
        ]);
    }

    public function test_kategori_tidak_valid_ditolak(): void
    {
        $this->actingAs($this->admin())->from('/modul/assets/buat')->post('/modul/assets', [
            'asset_code' => 'AST-UJI-003',
            'name' => 'Aset Kategori Palsu',
            'asset_category_id' => 999999,
            'asset_condition' => 'Baik',
            'status' => 'Tersedia',
        ])->assertSessionHasErrors('asset_category_id');
    }

    public function test_master_kategori_aset_bisa_ditambah_dan_muncul_di_dropdown(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/modul/asset_categories', [
            'name' => 'Audio Visual',
            'description' => 'Mikrofon, speaker, dan kamera.',
        ])->assertRedirect(route('modules.index', 'asset_categories'));

        $this->assertDatabaseHas('asset_categories', ['name' => 'Audio Visual']);

        $this->actingAs($admin)->get('/modul/assets/buat')
            ->assertOk()
            ->assertSee('Audio Visual');

        $this->actingAs($admin)->get(route('modules.index', 'asset_categories'))
            ->assertOk()
            ->assertSee('Audio Visual');
    }

    public function test_aset_demo_tetap_terkategori_setelah_seeding(): void
    {
        $this->assertSame(4, DB::table('asset_categories')->count());

        $this->assertDatabaseHas('assets', [
            'asset_code' => 'DEMO-AST-001',
            'category' => 'Perangkat IT',
            'asset_category_id' => $this->categoryId('Perangkat IT'),
        ]);
        $this->assertDatabaseHas('assets', [
            'asset_code' => 'DEMO-AST-007',
            'category' => 'Furnitur',
            'asset_category_id' => $this->categoryId('Furnitur'),
        ]);
    }

    public function test_filter_kategori_aset_tetap_berfungsi(): void
    {
        $this->actingAs($this->admin())
            ->get('/modul/assets?category=Jaringan')
            ->assertOk()
            ->assertSee('DEMO-AST-004')
            ->assertDontSee('DEMO-AST-001');
    }

    public function test_sidebar_menampilkan_menu_kategori_aset(): void
    {
        $content = $this->actingAs($this->admin())->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('Kategori Aset', $content);
        $this->assertStringContainsString('/modul/asset_categories', $content);
    }
}
