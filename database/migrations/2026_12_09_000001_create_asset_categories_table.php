<?php

use App\Support\MenuAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kategori Inventaris menjadi master yang dikelola sendiri (seperti
     * Kategori Pengeluaran): form tambah/ubah aset kini memakai dropdown
     * dari tabel asset_categories, bukan ketik bebas.
     *
     * Kolom teks `assets.category` dipertahankan dan tetap disinkronkan
     * dari nama kategori terpilih (lihat ModuleController::prepareData),
     * supaya filter, pencarian, dan laporan yang membaca kolom tersebut
     * tidak berubah.
     */
    public function up(): void
    {
        Schema::create('asset_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->foreignId('asset_category_id')->nullable()->after('category')
                ->constrained('asset_categories')->nullOnDelete();
        });

        // Pindahkan kategori teks yang sudah ada ke master baru, supaya
        // aset lama tetap terkategori dan dropdown langsung terisi.
        $names = DB::table('assets')->whereNotNull('category')
            ->distinct()->orderBy('category')->pluck('category');
        foreach ($names as $name) {
            $name = trim((string) $name);
            if ($name === '') {
                continue;
            }

            $id = DB::table('asset_categories')->where('name', $name)->value('id');
            if ($id === null) {
                $id = DB::table('asset_categories')->insertGetId([
                    'name' => $name,
                    'description' => null,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('assets')->where('category', $name)
                ->update(['asset_category_id' => $id]);
        }

        // Beri izin menu Kategori Aset kepada akun yang sudah ada, sesuai
        // peran default modul (super_admin, director, operations).
        $now = now();
        DB::table('users')->orderBy('id')->select('id', 'role')->get()->each(function (object $user) use ($now): void {
            if (! in_array('menu:asset_categories', MenuAccess::defaultKeysForRole($user->role), true)) {
                return;
            }

            DB::table('user_permissions')->insertOrIgnore([
                'user_id' => $user->id,
                'permission' => 'menu:asset_categories',
                'granted_by' => null,
                'granted_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            Cache::forget('user_permissions:' . $user->id);
        });
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropForeign(['asset_category_id']);
            $table->dropColumn('asset_category_id');
        });

        Schema::dropIfExists('asset_categories');
    }
};
