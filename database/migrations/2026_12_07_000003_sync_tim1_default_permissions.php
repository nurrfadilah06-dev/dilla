<?php

use App\Support\MenuAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TIM1_PREFIXES = [
        'menu:tim1_schedules',
        'action:tim1_schedules.',
        'menu:tim1_schedule_approvals',
        'action:tim1_schedule_approvals.',
        'menu:tim1_visits',
        'action:tim1_visits.',
        'menu:tim1_payroll',
        'action:tim1_payroll.',
    ];

    public function up(): void
    {
        $now = now();

        DB::table('users')->orderBy('id')->select('id', 'role')->get()->each(function (object $user) use ($now): void {
            $inserted = false;

            foreach (MenuAccess::defaultKeysForRole($user->role) as $permission) {
                $isTim1 = false;
                foreach (self::TIM1_PREFIXES as $prefix) {
                    if (str_starts_with($permission, $prefix)) {
                        $isTim1 = true;
                        break;
                    }
                }

                if (! $isTim1) {
                    continue;
                }

                DB::table('user_permissions')->insertOrIgnore([
                    'user_id' => $user->id,
                    'permission' => $permission,
                    'granted_by' => null,
                    'granted_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $inserted = true;
            }

            if ($inserted) {
                Cache::forget('user_permissions:' . $user->id);
            }
        });
    }

    public function down(): void
    {
        // Tidak menghapus izin secara otomatis pada rollback agar penyesuaian admin tidak hilang.
    }
};
