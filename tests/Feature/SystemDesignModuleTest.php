<?php

namespace Tests\Feature;

use App\Models\SystemDesign;
use App\Models\SystemDesignFile;
use App\Models\User;
use App\Support\MenuAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * PRD Modul Perancang Sistem (System Designer) — menu Rancangan Sistem.
 *
 * Mencakup Epic 1 (isolasi hak akses per proyek, termasuk skenario
 * PRD User A: 1,2,3 dan User B: 3,4,5), Epic 2 (CRUD perancangan),
 * Epic 3 & 4 (unggah desain UI/UX dan source code/backup), serta
 * audit log.
 */
class SystemDesignModuleTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $key): User
    {
        static $sequence = 0;
        $sequence++;

        return User::create([
            'name' => ucfirst(str_replace('_', ' ', $role)) . ' ' . $sequence,
            'email' => $key . '-' . $sequence . '@perancang.test',
            'password' => bcrypt('rahasia12345'),
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function design(string $title, User $creator, array $assigned = []): SystemDesign
    {
        $design = SystemDesign::create([
            'title' => $title,
            'client_info' => 'Klien Demo — ' . $title,
            'modules' => [
                ['name' => 'Modul Utama', 'description' => 'Fungsi utama aplikasi.'],
                ['name' => 'Laporan', 'description' => 'Rekap dan ekspor.'],
            ],
            'specifications' => 'Spesifikasi contoh untuk ' . $title . '.',
            'created_by' => $creator->id,
        ]);

        $design->users()->sync(array_values(array_unique([...$assigned, $creator->id])));

        return $design;
    }

    /** Skenario PRD: A = 1,2,3; B = 3,4,5; keduanya bertemu di 3. */
    private function seedScenario(): array
    {
        $admin = $this->user('super_admin', 'admin');
        $userA = $this->user('staff', 'a');
        $userB = $this->user('operations', 'b');

        $designs = [];
        for ($i = 1; $i <= 5; $i++) {
            $assigned = in_array($i, [1, 2, 3], true) ? [$userA->id] : [];
            if (in_array($i, [3, 4, 5], true)) {
                $assigned[] = $userB->id;
            }
            $designs[$i] = $this->design('Perancangan ' . $i, $admin, $assigned);
        }

        return compact('admin', 'userA', 'userB', 'designs');
    }

    public function test_prd_access_scenario_a_sees_123_b_sees_345_both_see_3(): void
    {
        ['admin' => $admin, 'userA' => $userA, 'userB' => $userB, 'designs' => $designs] = $this->seedScenario();

        $this->actingAs($admin)->get(route('system-design.index'))
            ->assertOk()
            ->assertSee('Perancangan 1')->assertSee('Perancangan 5');

        $this->actingAs($userA)->get(route('system-design.index'))
            ->assertOk()
            ->assertSee('Perancangan 1')->assertSee('Perancangan 2')->assertSee('Perancangan 3')
            ->assertDontSee('Perancangan 4')->assertDontSee('Perancangan 5');

        $this->actingAs($userB)->get(route('system-design.index'))
            ->assertOk()
            ->assertSee('Perancangan 3')->assertSee('Perancangan 4')->assertSee('Perancangan 5')
            ->assertDontSee('Perancangan 1')->assertDontSee('Perancangan 2');

        // URL langsung: tanpa akses -> 403; proyek bersama -> 200 untuk keduanya.
        $this->actingAs($userA)->get(route('system-design.show', $designs[4]))->assertForbidden();
        $this->actingAs($userA)->get(route('system-design.show', $designs[5]))->assertForbidden();
        $this->actingAs($userB)->get(route('system-design.show', $designs[1]))->assertForbidden();
        $this->actingAs($userB)->get(route('system-design.show', $designs[2]))->assertForbidden();
        $this->actingAs($userA)->get(route('system-design.show', $designs[3]))->assertOk();
        $this->actingAs($userB)->get(route('system-design.show', $designs[3]))->assertOk();
        $this->actingAs($admin)->get(route('system-design.show', $designs[5]))->assertOk();
    }

    public function test_menu_access_is_enforced_by_backend(): void
    {
        $staff = $this->user('staff', 'tanpa-menu');

        $this->assertTrue(MenuAccess::allowsMenu($staff, 'system_design'));

        $withoutMenu = array_values(array_diff(MenuAccess::permissions($staff), ['menu:system_design']));
        MenuAccess::sync($staff, $withoutMenu, $staff->id);

        $this->actingAs($staff)->get(route('system-design.index'))->assertForbidden();
    }

    public function test_design_crud_requires_title_and_shows_last_updated(): void
    {
        $admin = $this->user('super_admin', 'crud-admin');
        $analyst = $this->user('hr', 'analis');

        $this->actingAs($admin)->post(route('system-design.store'), [
            'client_info' => 'Klien tanpa judul',
        ])->assertSessionHasErrors('title');

        $response = $this->actingAs($admin)->post(route('system-design.store'), [
            'title' => 'Aplikasi Kasir Demo',
            'client_info' => 'PT Demo — Dina',
            'modules' => [
                ['name' => 'Kasir', 'description' => 'Transaksi dan struk.'],
                ['name' => '', 'description' => 'Baris kosong ini harus diabaikan.'],
            ],
            'specifications' => 'Spesifikasi awal kasir.',
            'user_ids' => [$analyst->id],
        ]);
        $response->assertRedirect();

        $design = SystemDesign::where('title', 'Aplikasi Kasir Demo')->firstOrFail();
        $this->assertCount(1, $design->modules);
        $this->assertSame('Kasir', $design->modules[0]['name']);
        $this->assertTrue($design->isAccessibleBy($analyst));
        $this->assertTrue($design->isAccessibleBy($admin));

        $this->actingAs($analyst)->put(route('system-design.update', $design), [
            'title' => 'Aplikasi Kasir Demo',
            'client_info' => 'PT Demo — Dina',
            'modules' => [['name' => 'Kasir', 'description' => 'Transaksi dan struk.']],
            'specifications' => 'Spesifikasi diperbarui oleh analis.',
            'user_ids' => [$analyst->id],
        ])->assertRedirect(route('system-design.show', $design));

        $this->assertSame('Spesifikasi diperbarui oleh analis.', $design->fresh()->specifications);
        $this->actingAs($analyst)->get(route('system-design.show', $design))
            ->assertOk()
            ->assertSee('Terakhir diperbarui')
            ->assertSee('Spesifikasi diperbarui oleh analis.')
            ->assertSee('Kasir');
    }

    public function test_access_management_only_by_admin_or_creator(): void
    {
        ['admin' => $admin, 'userA' => $userA, 'userB' => $userB, 'designs' => $designs] = $this->seedScenario();

        // User B bukan pembuat Perancangan 1 -> tidak boleh mengatur aksesnya.
        $this->actingAs($userB)->put(route('system-design.access.update', $designs[1]), [
            'user_ids' => [$userB->id],
        ])->assertForbidden();

        // Admin boleh: tambahkan User B ke Perancangan 1.
        $this->actingAs($admin)->put(route('system-design.access.update', $designs[1]), [
            'user_ids' => [$userA->id, $userB->id],
        ])->assertRedirect(route('system-design.show', $designs[1]));

        $this->assertTrue($designs[1]->fresh()->isAccessibleBy($userB));
        $this->actingAs($userB)->get(route('system-design.show', $designs[1]))->assertOk();
    }

    public function test_design_and_backup_upload_download_and_access_check(): void
    {
        Storage::fake('local');
        ['admin' => $admin, 'userA' => $userA, 'userB' => $userB, 'designs' => $designs] = $this->seedScenario();
        $design = $designs[1]; // hanya User A (+ admin) yang punya akses.

        $this->actingAs($userA)->post(route('system-design.design.store', $design), [
            'file' => UploadedFile::fake()->create('desain-figma.pdf', 120, 'application/pdf'),
        ])->assertRedirect();

        $this->actingAs($userA)->post(route('system-design.design.store', $design), [
            'external_url' => 'https://www.figma.com/design/demo-figma',
        ])->assertRedirect();

        $this->actingAs($userA)->post(route('system-design.backup.store', $design), [
            'file' => UploadedFile::fake()->create('source-code.zip', 200, 'application/zip'),
            'version' => 'v1.0.0',
            'release_notes' => 'Rilis awal.',
        ])->assertRedirect();

        $this->actingAs($userA)->post(route('system-design.backup.store', $design), [
            'external_url' => 'https://github.com/demo/aplikasi-kasir',
            'version' => 'v1.1.0',
            'release_notes' => 'Rilis dari repositori.',
        ])->assertRedirect();

        $this->assertSame(2, $design->designFiles()->count());
        $this->assertSame(2, $design->backupFiles()->count());

        $pdf = $design->designFiles()->where('kind', 'design')->whereNotNull('file_path')->firstOrFail();
        $zip = $design->backupFiles()->where('kind', 'backup')->whereNotNull('file_path')->firstOrFail();
        $this->assertSame('v1.0.0', $zip->version);
        $this->assertSame('Rilis awal.', $zip->release_notes);

        // Unduh: yang punya akses boleh, yang tidak punya akses -> 403.
        $this->actingAs($userA)->get(route('system-design.file.download', $pdf))->assertOk();
        $this->actingAs($userA)->get(route('system-design.file.download', $zip))->assertOk();
        $this->actingAs($userB)->get(route('system-design.file.download', $pdf))->assertForbidden();
        $this->actingAs($userB)->get(route('system-design.file.download', $zip))->assertForbidden();
        $this->actingAs($admin)->get(route('system-design.file.download', $zip))->assertOk();

        // Pratinjau PDF boleh untuk yang punya akses.
        $this->actingAs($userA)->get(route('system-design.file.preview', $pdf))->assertOk();

        // Ekstensi yang tidak diizinkan ditolak (422).
        $this->actingAs($userA)->post(route('system-design.design.store', $design), [
            'file' => UploadedFile::fake()->create('jahat.exe', 10, 'application/octet-stream'),
        ])->assertStatus(422);

        // Tanpa file dan tanpa tautan ditolak (422).
        $this->actingAs($userA)->post(route('system-design.backup.store', $design), [])
            ->assertStatus(422);
    }

    public function test_audit_log_records_design_activity(): void
    {
        Storage::fake('local');
        $admin = $this->user('super_admin', 'audit-admin');
        $analyst = $this->user('hr', 'audit-analis');

        $this->actingAs($admin)->post(route('system-design.store'), [
            'title' => 'Aplikasi Audit Demo',
            'user_ids' => [$analyst->id],
        ]);

        $design = SystemDesign::where('title', 'Aplikasi Audit Demo')->firstOrFail();

        $this->actingAs($analyst)->put(route('system-design.update', $design), [
            'title' => 'Aplikasi Audit Demo',
            'specifications' => 'Diubah untuk audit.',
            'user_ids' => [$analyst->id],
        ]);

        $this->actingAs($analyst)->post(route('system-design.design.store', $design), [
            'file' => UploadedFile::fake()->create('mockup.png', 50, 'image/png'),
        ]);

        $actions = DB::table('audit_logs')
            ->where('module', 'system_design')
            ->where('record_id', $design->id)
            ->orderBy('id')
            ->pluck('action')
            ->all();

        $this->assertContains('created', $actions);
        $this->assertContains('updated', $actions);
        $this->assertContains('design_uploaded', $actions);
        $this->assertNotEmpty(SystemDesignFile::where('system_design_id', $design->id)->first());
    }
}
