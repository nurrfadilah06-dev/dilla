<?php

use App\Support\MenuAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Menu Rancangan Sistem kini dipakai juga oleh peran non-admin
     * (analis, UI/UX, programmer) sesuai PRD Modul Perancang Sistem.
     * Beri izin menu:system_design kepada akun yang sudah ada berdasarkan
     * peran default terbaru di config/otorisasi.php.
     */
    public function up(): void
    {
        $now = now();

        DB::table('users')->orderBy('id')->select('id', 'role')->get()->each(function (object $user) use ($now): void {
            if (! in_array('menu:system_design', MenuAccess::defaultKeysForRole($user->role), true)) {
                return;
            }

            DB::table('user_permissions')->insertOrIgnore([
                'user_id' => $user->id,
                'permission' => 'menu:system_design',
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
        // Tidak menghapus izin secara otomatis pada rollback agar penyesuaian admin tidak hilang.
    }
};
