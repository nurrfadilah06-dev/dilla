<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\MenuAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Manajemen Otorisasi Fleksibel per akun.
 *
 * Admin berwenang memilih akun, mencentang menu dan tindakan yang boleh
 * diakses, lalu menyimpan. Pemeriksaan sebenarnya dilakukan di middleware
 * menu.access dan MenuAccess::allowsAction pada controller.
 */
class AuthorizationController extends Controller
{
    private const ROLES = ['super_admin', 'director', 'hr', 'finance', 'operations', 'staff'];

    public function index(Request $request)
    {
        $rules = [
            'q' => ['nullable', 'string', 'max:150'],
            'role' => ['nullable', Rule::in(self::ROLES)],
            'is_active' => ['nullable', Rule::in(['0', '1'])],
        ];
        $validator = Validator::make($request->query(), $rules);

        if ($validator->fails()) {
            return redirect()->route('authorization.index')
                ->withErrors($validator)
                ->withInput($request->query());
        }

        $validated = $validator->validated();
        $search = trim((string) ($validated['q'] ?? ''));
        $roleFilter = (string) ($validated['role'] ?? '');
        $activeFilter = (string) ($validated['is_active'] ?? '');

        $query = User::with('employee')->orderBy('name');

        if ($search !== '') {
            $query->where(function ($searchQuery) use ($search): void {
                $searchQuery->where('users.name', 'like', '%' . $search . '%')
                    ->orWhere('users.email', 'like', '%' . $search . '%');
            });
        }
        if ($roleFilter !== '') {
            $query->where('users.role', $roleFilter);
        }
        if ($activeFilter !== '') {
            $query->where('users.is_active', $activeFilter === '1');
        }

        $users = $query->paginate(15)->withQueryString();

        $summaries = [];
        foreach ($users as $user) {
            $summaries[$user->id] = MenuAccess::summary($user);
        }

        return view('authorization.index', compact(
            'users',
            'summaries',
            'search',
            'roleFilter',
            'activeFilter'
        ) + ['roles' => self::ROLES]);
    }

    public function edit(User $user)
    {
        $catalog = MenuAccess::catalog();
        // effectiveKeys(): izin lama yang sudah digabung ke menu pengganti ikut
        // ditampilkan tercentang agar menyimpan halaman ini tidak mencabut akses.
        $selected = MenuAccess::effectiveKeys($user);
        $selectedLookup = array_fill_keys($selected, true);
        $summary = MenuAccess::summary($user);
        $defaultKeys = MenuAccess::defaultKeysForRole($user->role);
        $isSelf = $user->id === auth()->id();

        return view('authorization.edit', compact(
            'user',
            'catalog',
            'selectedLookup',
            'summary',
            'defaultKeys',
            'isSelf'
        ));
    }

    public function update(Request $request, User $user)
    {
        abort_if($user->id === auth()->id(), 422, 'Anda tidak dapat mengubah hak akses akun sendiri. Minta Super Admin lain melakukan perubahan.');

        $validator = Validator::make($request->all(), [
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'max:120'],
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $submitted = $validator->validated()['permissions'] ?? [];
        [$before, $after] = MenuAccess::sync($user, $submitted, auth()->id());

        $added = array_values(array_diff($after, $before));
        $removed = array_values(array_diff($before, $after));

        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'module' => 'authorization',
            'action' => 'permissions_updated',
            'record_id' => $user->id,
            'before_data' => json_encode(['permissions' => $before]),
            'after_data' => json_encode([
                'permissions' => $after,
                'added' => $added,
                'removed' => $removed,
            ]),
            'ip_address' => $request->ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('authorization.edit', $user)
            ->with('success', 'Hak akses ' . $user->name . ' berhasil diperbarui. Perubahan berlaku pada permintaan berikutnya.');
    }

    public function reset(Request $request, User $user)
    {
        abort_if($user->id === auth()->id(), 422, 'Anda tidak dapat mengubah hak akses akun sendiri.');

        $before = DB::table('user_permissions')->where('user_id', $user->id)
            ->orderBy('permission')->pluck('permission')->all();
        MenuAccess::resetToRoleDefaults($user);
        $after = DB::table('user_permissions')->where('user_id', $user->id)
            ->orderBy('permission')->pluck('permission')->all();

        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'module' => 'authorization',
            'action' => 'permissions_reset_to_role',
            'record_id' => $user->id,
            'before_data' => json_encode(['permissions' => $before]),
            'after_data' => json_encode(['permissions' => $after, 'role' => $user->role]),
            'ip_address' => $request->ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('authorization.edit', $user)
            ->with('success', 'Hak akses dikembalikan ke default peran ' . str_replace('_', ' ', $user->role) . '.');
    }
}