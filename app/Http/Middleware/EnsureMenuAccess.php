<?php

namespace App\Http\Middleware;

use App\Support\MenuAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pemeriksaan hak menu di backend.
 *
 * Pemakaian:
 *   ->middleware('menu.access')                 // ambil {module} dari route
 *   ->middleware('menu.access:reports')         // menu sistem eksplisit
 *
 * Padanan hak menu lama (mis. menu:profit-loss untuk menu:reports) ditangani
 * terpusat di MenuAccess::allowsMenu(), bukan di middleware ini.
 */
class EnsureMenuAccess
{
    public function handle(Request $request, Closure $next, ?string $menu = null): Response
    {
        $user = $request->user();
        abort_unless($user, 403, 'Anda tidak memiliki hak akses untuk halaman ini.');

        $key = $menu ?: $request->route('module');
        abort_if(blank($key), 403, 'Menu tidak dikenali.');

        abort_unless(
            MenuAccess::allowsMenu($user, (string) $key),
            403,
            'Anda tidak memiliki hak akses ke menu ini. Hubungi Admin melalui Manajemen Otorisasi.'
        );

        return $next($request);
    }
}
