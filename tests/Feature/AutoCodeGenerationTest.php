<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Kode inventaris, klien, dan karyawan dibuat otomatis saat menambah data.
 */
class AutoCodeGenerationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'name' => 'Admin', 'email' => 'admin-autocode@example.test',
            'password' => 'LongPassphrase!2026', 'role' => 'super_admin', 'is_active' => true,
        ]);
    }

    private function prefix(string $prefix): string
    {
        return $prefix.'-'.now()->format('Y').'-';
    }

    public function test_create_forms_prefill_generated_codes(): void
    {
        $this->actingAs($this->admin());

        $this->get('/modul/assets/buat')->assertOk()->assertSee($this->prefix('AST').'001');
        // Klien memakai format (CL-YYYY-0001) lewat storeClient/generateClientCode.
        $this->get('/modul/clients/buat')->assertOk()->assertSee($this->prefix('CL').'0001');
        $this->get('/modul/employees/buat')->assertOk()->assertSee($this->prefix('KRY').'001');
        $this->get('/modul/utang/buat')->assertOk()->assertSee($this->prefix('UTG').'001');
        $this->get('/utang/buat')->assertOk()
            ->assertSee($this->prefix('UTU').'001')
            ->assertSee($this->prefix('UTB').'001');
    }

    public function test_utang_codes_are_generated_and_incremented_automatically(): void
    {
        $this->actingAs($this->admin());
        $year = now()->format('Y');

        $this->post('/modul/utang', [
            'creditor_code' => '',
            'name' => 'Bank Otomatis 1',
            'status' => 'Aktif',
        ])->assertRedirect(route('modules.index', 'utang'));

        $this->post('/modul/utang', [
            'creditor_code' => '',
            'name' => 'Bank Otomatis 2',
            'status' => 'Aktif',
        ])->assertRedirect(route('modules.index', 'utang'));

        $this->assertSame(
            ['UTG-'.$year.'-001', 'UTG-'.$year.'-002'],
            DB::table('utang')->orderBy('id')->pluck('creditor_code')->all()
        );
    }

    public function test_asset_codes_increment_automatically(): void
    {
        $this->actingAs($this->admin());
        $year = now()->format('Y');
        $categoryId = DB::table('asset_categories')->insertGetId([
            'name' => 'Elektronik', 'description' => null, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->post('/modul/assets', [
            'asset_code' => 'AST-'.$year.'-001',
            'name' => 'Laptop Uji 1',
            'asset_category_id' => $categoryId,
            'asset_condition' => 'Baik',
            'status' => 'Tersedia',
        ])->assertRedirect(route('modules.index', 'assets'));

        // Permintaan kedua mengirim kode kosong: sistem wajib membuat kode berikutnya.
        $this->post('/modul/assets', [
            'asset_code' => '',
            'name' => 'Laptop Uji 2',
            'asset_category_id' => $categoryId,
            'asset_condition' => 'Baik',
            'status' => 'Tersedia',
        ])->assertRedirect(route('modules.index', 'assets'));

        $this->assertSame(
            ['AST-'.$year.'-001', 'AST-'.$year.'-002'],
            DB::table('assets')->orderBy('id')->pluck('asset_code')->all()
        );
        // Nama kategori tersinkron ke kolom teks lama.
        $this->assertSame('Elektronik', DB::table('assets')->where('asset_code', 'AST-'.$year.'-001')->value('category'));
    }

    public function test_client_and_employee_codes_are_generated(): void
    {
        $this->actingAs($this->admin());
        $year = now()->format('Y');

        $this->post('/modul/clients', [
            'client_code' => '',
            'company_name' => 'PT Uji Otomatis',
            'status' => 'Aktif',
        ])->assertRedirect(route('modules.index', 'clients'));

        $this->post('/modul/employees', [
            'employee_code' => '',
            'name' => 'Karyawan Uji Otomatis',
            'employment_status' => 'Tetap',
        ])->assertRedirect(route('modules.index', 'employees'));

        $this->assertDatabaseHas('clients', ['client_code' => 'CL-'.$year.'-0001']);
        $this->assertDatabaseHas('employees', ['employee_code' => 'KRY-'.$year.'-001']);
    }

    public function test_manual_code_is_respected_and_duplicate_is_rejected(): void
    {
        $this->actingAs($this->admin());
        $categoryId = DB::table('asset_categories')->insertGetId([
            'name' => 'Lainnya', 'description' => null, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->post('/modul/assets', [
            'asset_code' => 'ASET-CUSTOM-01',
            'name' => 'Aset Manual',
            'asset_category_id' => $categoryId,
            'asset_condition' => 'Baik',
            'status' => 'Tersedia',
        ])->assertRedirect(route('modules.index', 'assets'));

        $this->assertDatabaseHas('assets', ['asset_code' => 'ASET-CUSTOM-01']);

        $this->from('/modul/assets/buat')->post('/modul/assets', [
            'asset_code' => 'ASET-CUSTOM-01',
            'name' => 'Aset Duplikat',
            'asset_category_id' => $categoryId,
            'asset_condition' => 'Baik',
            'status' => 'Tersedia',
        ])->assertSessionHasErrors('asset_code');

        $this->assertSame(1, DB::table('assets')->where('asset_code', 'ASET-CUSTOM-01')->count());
    }
}