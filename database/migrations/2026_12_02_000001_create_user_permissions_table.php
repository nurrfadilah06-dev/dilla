<?php

use App\Support\MenuAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_permissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('permission', 120);
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('granted_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'permission']);
            $table->index('permission');
        });

        // Pertahankan perilaku lama: akun yang sudah ada memperoleh hak default
        // sesuai peran pada config/simlji.php. Setelah itu default-deny.
        $now = now();
        DB::table('users')->orderBy('id')->select('id', 'role')->get()->each(function (object $user) use ($now): void {
            foreach (MenuAccess::defaultKeysForRole($user->role) as $permission) {
                DB::table('user_permissions')->insertOrIgnore([
                    'user_id' => $user->id,
                    'permission' => $permission,
                    'granted_by' => null,
                    'granted_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_permissions');
    }
};