<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Katalog dan pemeriksaan otorisasi terpusat.
 *
 * Sumber kebenaran katalog ada di config/simlji.php (daftar modul) dan
 * config/otorisasi.php (kelompok, menu sistem, dan label tindakan).
 */
class MenuAccess
{
    public const PERMISSION_MENU_PREFIX = 'menu:';
    public const PERMISSION_ACTION_PREFIX = 'action:';

    /** Kunci-kunci tindakan yang tidak perlu ditampilkan sebagai checkbox. */
    private const HIDDEN_ACTIONS = ['view'];

    /** Modul yang memiliki lampiran privat. */
    private const ATTACHMENT_MODULES = [
        'contracts', 'legal_documents', 'invoices', 'expenses', 'money_debts', 'goods_debts',
    ];

    /**
     * Menu lama yang sudah digabung ke menu lain.
     *
     * Setelah duplikasi dihapus, hak menu lama tetap diterima sebagai padanan
     * agar akun yang sudah ada tidak kehilangan akses. Katalog tetap hanya
     * memuat menu pengganti, sehingga tidak ada dua centang untuk satu fungsi.
     *
     * - payrolls     -> tim1_payroll  (Data Gaji lama vs Penggajian Tim 1)
     * - profit-loss  -> reports       (halaman mandiri vs tab Laporan Terpadu)
     * - money_debts  -> utang         (Utang Uang lama vs Pusat Utang Terpadu)
     * - goods_debts  -> utang         (Utang Barang lama vs Pusat Utang Terpadu)
     */
    private const MENU_ALIASES = [
        'tim1_payroll' => ['payrolls'],
        'payrolls' => ['tim1_payroll'],
        'reports' => ['profit-loss'],
        'profit-loss' => ['reports'],
        'utang' => ['money_debts', 'goods_debts'],
    ];

    /**
     * Padanan izin lama -> izin resmi pengganti.
     *
     * Dipakai saat menyimpan otorisasi: izin lama yang masih dipegang akun
     * dipertahankan selama izin penggantinya juga diberikan, dan ikut dicabut
     * bila admin mencabut izin penggantinya. Dengan begitu tidak ada akun yang
     * kehilangan akses secara senyap hanya karena menunya dirapikan.
     */
    private const LEGACY_PERMISSION_MAP = [
        'menu:payrolls' => 'menu:tim1_payroll',
        'action:payrolls.create' => 'action:tim1_payroll.create',
        'action:payrolls.update' => 'action:tim1_payroll.update',
        'action:payrolls.submit' => 'action:tim1_payroll.submit',
        'action:payrolls.approve' => 'action:tim1_payroll.approve',
        'action:payrolls.reject' => 'action:tim1_payroll.reject',
        'action:payrolls.return' => 'action:tim1_payroll.return',
        'action:payrolls.pay' => 'action:tim1_payroll.pay',
        'menu:profit-loss' => 'menu:reports',
    ];

    private static ?array $catalogCache = null;

    public static function isSuper(?User $user): bool
    {
        return $user !== null && $user->role === config('otorisasi.super_role', 'super_admin');
    }

    /**
     * Katalog lengkap: kelompok -> daftar menu -> daftar tindakan.
     */
    public static function catalog(): array
    {
        if (self::$catalogCache !== null) {
            return self::$catalogCache;
        }

        $items = [];

        // Modul yang sudah digantikan menu lain tidak lagi muncul di katalog
        // otorisasi, supaya tidak ada dua centang hak untuk satu fungsi.
        // - payrolls    : digantikan menu sistem tim1_payroll
        // - profit-loss : digantikan menu sistem reports
        //
        // money_debts & goods_debts SENGAJA tetap ada: keduanya bukan menu
        // terpisah, melainkan komponen Pusat Utang (/utang) yang memakai izin
        // tindakan granular sendiri (mis. action:money_debts.pay).
        $mergedModules = ['payrolls', 'profit-loss'];

        foreach (config('simlji', []) as $key => $definition) {
            $key = (string) $key;
            if (! is_array($definition) || empty($definition['title']) || empty($definition['table'])) {
                continue;
            }
            if (in_array($key, $mergedModules, true)) {
                continue;
            }

            $items[] = self::moduleItem($key, $definition);
        }

        foreach (config('otorisasi.system', []) as $key => $definition) {
            $items[] = self::systemItem((string) $key, $definition);
        }

        $groups = [];
        foreach (config('otorisasi.groups', []) as $groupKey => $group) {
            $groups[$groupKey] = [
                'key' => $groupKey,
                'label' => $group['label'] ?? ucfirst($groupKey),
                'order' => $group['order'] ?? 999,
                'items' => [],
            ];
        }

        foreach ($items as $item) {
            $groupKey = $item['group'];
            if (! isset($groups[$groupKey])) {
                $groups[$groupKey] = [
                    'key' => $groupKey,
                    'label' => config("otorisasi.groups.$groupKey.label", ucfirst($groupKey)),
                    'order' => config("otorisasi.groups.$groupKey.order", 999),
                    'items' => [],
                ];
            }
            $groups[$groupKey]['items'][] = $item;
        }

        uasort($groups, fn (array $a, array $b): int => $a['order'] <=> $b['order']);
        foreach ($groups as &$group) {
            usort($group['items'], fn (array $a, array $b): int => strcmp($a['label'], $b['label']));
        }
        unset($group);

        return self::$catalogCache = array_values(array_filter($groups, fn (array $g): bool => $g['items'] !== []));
    }

    private static function moduleItem(string $key, array $definition): array
    {
        $meta = config("otorisasi.modules.$key", []);
        $roles = array_values($definition['roles'] ?? []);
        $workflow = $definition['workflow'] ?? null;
        $actions = [];
        $actionDefinitions = [];

        if ($key !== 'attendances') {
            $makerRoles = $workflow['maker_roles'] ?? $roles;
            $editorRoles = $key === 'activities' ? $roles : array_values(array_diff($roles, ['staff']));

            $actionDefinitions['create'] = array_values(array_diff($makerRoles, ['staff']));
            $actionDefinitions['update'] = $editorRoles;
            $actionDefinitions['delete'] = array_values(array_diff($roles, ['staff']));
        }

        if (is_array($workflow)) {
            if (! empty($workflow['pending_status'])) {
                $actionDefinitions['submit'] = $workflow['maker_roles'] ?? [];
            }
            $actionDefinitions['approve'] = $workflow['checker_roles'] ?? [];
            $actionDefinitions['pay'] = $workflow['checker_roles'] ?? [];
            $actionDefinitions['return'] = $workflow['checker_roles'] ?? [];
            if (! empty($definition['cancelable_statuses'])) {
                $actionDefinitions['cancel'] = $workflow['checker_roles'] ?? [];
            }
        }

        // Pembayaran utang uang/barang dicatat pada modul terkait.
        if (in_array($key, ['money_debts', 'goods_debts'], true)) {
            $actionDefinitions['pay'] = ['super_admin', 'finance'];
        }

        if (in_array($key, self::ATTACHMENT_MODULES, true)) {
            $actionDefinitions['download'] = $roles;
        }

        foreach ($actionDefinitions as $action => $actionRoles) {
            if (! in_array($action, self::HIDDEN_ACTIONS, true) && ! empty($actionRoles)) {
                $actions[$action] = self::actionDefinition($key, $action, $actionRoles);
            }
        }

        return [
            'type' => 'module',
            'key' => $key,
            'label' => $definition['title'],
            'group' => $meta['group'] ?? 'operasional',
            'icon' => $meta['icon'] ?? '▦',
            'url' => url('/modul/' . $key),
            'route_name' => 'modules.index',
            'route_params' => [$key],
            'active' => 'modul/' . $key . '*',
            'roles' => $roles,
            'menu_permission' => self::PERMISSION_MENU_PREFIX . $key,
            'actions' => $actions,
        ];
    }

    private static function systemItem(string $key, array $definition): array
    {
        $roles = array_values($definition['roles'] ?? []);
        $actions = [];
        foreach (($definition['actions'] ?? []) as $action => $actionDefinition) {
            $actions[$action] = self::actionDefinition(
                $key,
                $action,
                array_values($actionDefinition['roles'] ?? $roles),
                $actionDefinition['label'] ?? null
            );
        }

        return [
            'type' => 'system',
            'key' => $key,
            'label' => $definition['label'] ?? $key,
            'group' => $definition['group'] ?? 'sistem',
            'icon' => $definition['icon'] ?? '▦',
            'url' => null,
            'route_name' => $definition['route'] ?? null,
            'route_params' => [],
            'active' => $definition['active'] ?? null,
            'roles' => $roles,
            'menu_permission' => self::PERMISSION_MENU_PREFIX . $key,
            'actions' => $actions,
        ];
    }

    private static function actionDefinition(string $key, string $action, array $roles, ?string $label = null): array
    {
        return [
            'key' => $action,
            'label' => $label ?? config("otorisasi.action_labels.$action", ucfirst($action)),
            'permission' => self::PERMISSION_ACTION_PREFIX . $key . '.' . $action,
            'roles' => $roles,
        ];
    }

    /**
     * Semua menu (diratakan) untuk kebutuhan lookup.
     */
    public static function items(): array
    {
        $items = [];
        foreach (self::catalog() as $group) {
            foreach ($group['items'] as $item) {
                $items[$item['key']] = $item;
            }
        }

        return $items;
    }

    public static function item(string $key): ?array
    {
        return self::items()[$key] ?? null;
    }

    public static function allPermissionKeys(): array
    {
        $keys = [];
        foreach (self::items() as $item) {
            $keys[] = $item['menu_permission'];
            foreach ($item['actions'] as $action) {
                $keys[] = $action['permission'];
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * Hak default berdasarkan peran. Dipakai saat akun dibuat atau perannya
     * diubah agar perilaku lama (config roles) tetap berjalan.
     */
    public static function defaultKeysForRole(?string $role): array
    {
        if ($role === null || $role === '') {
            return [];
        }

        $keys = [];
        foreach (self::items() as $item) {
            if (in_array($role, $item['roles'], true)) {
                $keys[] = $item['menu_permission'];
            }
            foreach ($item['actions'] as $action) {
                if (in_array($role, $action['roles'], true)) {
                    $keys[] = $action['permission'];
                }
            }
        }

        return array_values(array_unique($keys));
    }

    public static function permissions(User $user): array
    {
        if (self::isSuper($user)) {
            return self::allPermissionKeys();
        }

        return Cache::remember(self::cacheKey($user), now()->addMinutes(30), function () use ($user): array {
            try {
                return DB::table('user_permissions')
                    ->where('user_id', $user->id)
                    ->pluck('permission')
                    ->all();
            } catch (QueryException) {
                return [];
            }
        });
    }

    public static function allowsMenu(User $user, string $menuKey): bool
    {
        if (self::isSuper($user)) {
            return true;
        }

        $permissions = self::permissions($user);
        if (in_array(self::PERMISSION_MENU_PREFIX . $menuKey, $permissions, true)) {
            return true;
        }

        // Hormati hak menu lama yang sudah digabung ke menu ini.
        foreach (self::MENU_ALIASES[$menuKey] ?? [] as $alias) {
            if (in_array(self::PERMISSION_MENU_PREFIX . $alias, $permissions, true)) {
                return true;
            }
        }

        return false;
    }

    public static function allowsAction(User $user, string $menuKey, string $action): bool
    {
        if (self::isSuper($user)) {
            return true;
        }

        $item = self::item($menuKey);
        if ($item === null || ! isset($item['actions'][$action])) {
            // Modul/tindakan yang belum terdaftar tetap mengikuti hak menu
            // agar integrasi modul baru tidak langsung terkunci.
            return self::allowsMenu($user, $menuKey);
        }

        if (! self::allowsMenu($user, $menuKey)) {
            return false;
        }

        $actionPermission = self::PERMISSION_ACTION_PREFIX . $menuKey . '.' . $action;
        $permissions = self::permissions($user);

        if (in_array($actionPermission, $permissions, true)) {
            return true;
        }

        // Hormati izin tindakan lama yang sudah digabung ke menu ini
        // (mis. action:payrolls.create untuk action:tim1_payroll.create).
        foreach (self::LEGACY_PERMISSION_MAP as $legacy => $canonical) {
            if ($canonical === $actionPermission && in_array($legacy, $permissions, true)) {
                return true;
            }
        }

        return false;
    }

    public static function hasMenuPermission(User $user, string $permission): bool
    {
        return in_array($permission, self::permissions($user), true);
    }

    /**
     * Daftar izin yang harus tampil tercentang pada halaman otorisasi.
     *
     * Akun lama bisa hanya memegang izin versi lama (mis. menu:payrolls).
     * Izin penggantinya (menu:tim1_payroll) ditambahkan di sini agar kotak
     * centangnya tidak tampil kosong. Tanpa ini, admin yang membuka halaman
     * lalu menekan Simpan akan mencabut akses akun tanpa sadar.
     */
    public static function effectiveKeys(User $user): array
    {
        $keys = self::permissions($user);
        $lookup = array_fill_keys($keys, true);

        foreach (self::LEGACY_PERMISSION_MAP as $legacy => $canonical) {
            if (isset($lookup[$legacy])) {
                $lookup[$canonical] = true;
            }
        }

        return array_keys($lookup);
    }

    /**
     * Simpan hak akses akun. Hanya kunci yang ada pada katalog yang diterima.
     */
    public static function sync(User $user, array $keys, ?int $actorId = null): array
    {
        $allowed = self::allPermissionKeys();
        $before = DB::table('user_permissions')->where('user_id', $user->id)
            ->orderBy('permission')->pluck('permission')->all();
        $after = array_values(array_intersect(
            array_values(array_unique(array_filter($keys, 'is_string'))),
            $allowed
        ));

        // Izin lama yang sudah digabung ke menu lain: pertahankan bila izin
        // penggantinya masih diberikan, cabut bila admin mencabut penggantinya.
        // Ini mencegah pencabutan akses senyap saat katalog dirapikan.
        $afterLookup = array_fill_keys($after, true);
        foreach ($before as $legacy) {
            $canonical = self::LEGACY_PERMISSION_MAP[$legacy] ?? null;
            if ($canonical !== null && isset($afterLookup[$canonical])) {
                $after[] = $legacy;
            }
        }

        $after = array_values(array_unique($after));
        sort($after);

        DB::transaction(function () use ($user, $after, $actorId): void {
            DB::table('user_permissions')->where('user_id', $user->id)->delete();
            $now = now();
            foreach ($after as $permission) {
                DB::table('user_permissions')->insert([
                    'user_id' => $user->id,
                    'permission' => $permission,
                    'granted_by' => $actorId,
                    'granted_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });

        self::forget($user);

        return [$before, $after];
    }

    public static function syncRoleDefaults(User $user): void
    {
        $keys = self::defaultKeysForRole($user->role);
        $now = now();

        try {
            foreach ($keys as $permission) {
                DB::table('user_permissions')->insertOrIgnore([
                    'user_id' => $user->id,
                    'permission' => $permission,
                    'granted_by' => null,
                    'granted_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        } catch (QueryException) {
            // Tabel belum ada (mis. saat instalasi awal). Migration akan
            // mengisi hak default untuk akun yang sudah ada.
        }

        self::forget($user);
    }

    public static function resetToRoleDefaults(User $user): void
    {
        DB::table('user_permissions')->where('user_id', $user->id)->delete();
        self::forget($user);
        self::syncRoleDefaults($user);
    }

    public static function forget(User $user): void
    {
        Cache::forget(self::cacheKey($user));
    }

    private static function cacheKey(User $user): string
    {
        return 'user_permissions:' . $user->id;
    }

    /**
     * Ringkasan untuk halaman Manajemen Otorisasi.
     */
    public static function summary(User $user): array
    {
        $keys = self::permissions($user);
        $menus = 0;
        $actions = 0;
        foreach ($keys as $key) {
            if (str_starts_with($key, self::PERMISSION_MENU_PREFIX)) {
                $menus++;
            } elseif (str_starts_with($key, self::PERMISSION_ACTION_PREFIX)) {
                $actions++;
            }
        }

        return [
            'menus' => $menus,
            'actions' => $actions,
            'total' => count($keys),
        ];
    }
}