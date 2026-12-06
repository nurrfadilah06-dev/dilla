<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Alias lama untuk Laporan Laba/Rugi.
 *
 * Sebelumnya laporan ini punya halaman sendiri (/laporan-laba-rugi) dengan
 * filter tanggal dan tombol cetak terpisah, padahal isinya sama persis dengan
 * tab Laba/Rugi di Pusat Laporan Terpadu. Keduanya memakai
 * ProfitLossReportService yang sama, sehingga pengguna melihat dua kontrol
 * filter untuk satu data.
 *
 * Halaman mandiri kini dihapus dan dialihkan ke tab Laba/Rugi agar hanya ada
 * satu sumber tampilan. Parameter start/end/print diteruskan supaya tautan
 * lama, bookmark, dan tombol cetak tetap menghasilkan laporan yang benar.
 */
class ProfitLossController extends Controller
{
    public function index(Request $request): RedirectResponse
    {
        $filters = $request->validate([
            'start' => ['nullable', 'date_format:Y-m-d'],
            'end' => ['nullable', 'date_format:Y-m-d'],
            'print' => ['sometimes', 'boolean'],
        ]);

        $start = $filters['start'] ?? now()->startOfMonth()->toDateString();
        $end = $filters['end'] ?? now()->endOfMonth()->toDateString();

        if ($end < $start) {
            throw ValidationException::withMessages([
                'end' => 'Tanggal akhir harus sama dengan atau setelah tanggal mulai.',
            ]);
        }

        $query = [
            'type' => 'laba-rugi',
            'start' => $start,
            'end' => $end,
        ];

        if ($request->boolean('print')) {
            $query['print'] = 1;
        }

        return redirect()->route('reports.index', $query);
    }
}
