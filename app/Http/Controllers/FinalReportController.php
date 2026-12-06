<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Laporan Akhir Aktivitas Karyawan.
 *
 * Rekap akhir aktivitas karyawan pada satu periode: kehadiran, aktivitas,
 * dan kunjungan lapangan. Semua angka dihitung dari data yang benar-benar
 * tercatat (absensi, aktivitas, laporan kunjungan); tidak ada angka karangan.
 */
class FinalReportController extends Controller
{
    public function index(Request $request)
    {
        [$start, $end] = $this->filters($request);

        $employees = DB::table('employees')
            ->select('id', 'name', 'department', 'position')
            ->orderBy('name')
            ->get();

        $attendance = DB::table('attendances')
            ->whereBetween('attendance_date', [$start, $end])
            ->select(
                'employee_id',
                DB::raw("SUM(CASE WHEN status = 'Hadir' THEN 1 ELSE 0 END) as hadir"),
                DB::raw("SUM(CASE WHEN status IN ('Izin', 'Sakit') THEN 1 ELSE 0 END) as izin_sakit"),
                DB::raw("SUM(CASE WHEN status = 'Alpha' THEN 1 ELSE 0 END) as alpha"),
            )
            ->groupBy('employee_id')
            ->get()
            ->keyBy('employee_id');

        $activities = DB::table('activities')
            ->whereBetween('activity_date', [$start, $end])
            ->select(
                'employee_id',
                DB::raw('COUNT(*) as aktivitas'),
                DB::raw("SUM(CASE WHEN status = 'Selesai' THEN 1 ELSE 0 END) as selesai"),
                DB::raw('COALESCE(ROUND(AVG(progress), 1), 0) as rata_progres'),
            )
            ->groupBy('employee_id')
            ->get()
            ->keyBy('employee_id');

        // Kunjungan dihitung dari laporan kunjungan yang sudah diajukan
        // (bukan Draft yang belum dikirim, bukan Ditolak).
        $visits = DB::table('activity_reports')
            ->where('report_type', 'kunjungan')
            ->whereNotIn('status', ['Draft', 'Ditolak'])
            ->whereBetween('report_date', [$start, $end])
            ->select('employee_id', DB::raw('COUNT(*) as kunjungan'))
            ->groupBy('employee_id')
            ->get()
            ->keyBy('employee_id');

        $rows = $employees->map(function ($employee) use ($attendance, $activities, $visits): array {
            $att = $attendance->get($employee->id);
            $act = $activities->get($employee->id);
            $vis = $visits->get($employee->id);
            $jumlahAktivitas = (int) ($act->aktivitas ?? 0);
            $rataProgres = (float) ($act->rata_progres ?? 0);

            $statusAkhir = 'Belum ada aktivitas';
            if ($jumlahAktivitas > 0) {
                $statusAkhir = $rataProgres >= 100 ? 'Selesai' : ($rataProgres > 0 ? 'Berjalan' : 'Belum dimulai');
            }

            return [
                'karyawan' => $employee->name,
                'departemen' => $employee->department ?: '—',
                'jabatan' => $employee->position ?: '—',
                'hadir' => (int) ($att->hadir ?? 0),
                'izin_sakit' => (int) ($att->izin_sakit ?? 0),
                'alpha' => (int) ($att->alpha ?? 0),
                'aktivitas' => $jumlahAktivitas,
                'aktivitas_selesai' => (int) ($act->selesai ?? 0),
                'kunjungan' => (int) ($vis->kunjungan ?? 0),
                'rata_progres' => $rataProgres,
                'status_akhir' => $statusAkhir,
            ];
        })->all();

        $totalAktivitas = (int) DB::table('activities')
            ->whereBetween('activity_date', [$start, $end])->count();
        $aktivitasSelesai = (int) DB::table('activities')
            ->where('status', 'Selesai')
            ->whereBetween('activity_date', [$start, $end])->count();
        $totalKunjungan = (int) DB::table('activity_reports')
            ->where('report_type', 'kunjungan')
            ->whereNotIn('status', ['Draft', 'Ditolak'])
            ->whereBetween('report_date', [$start, $end])->count();
        $totalHadir = (int) DB::table('attendances')
            ->where('status', 'Hadir')
            ->whereBetween('attendance_date', [$start, $end])->count();
        $rataProgresKeseluruhan = (float) DB::table('activities')
            ->whereBetween('activity_date', [$start, $end])->avg('progress');

        $summary = [
            'karyawan' => count($rows),
            'aktivitas' => $totalAktivitas,
            'aktivitas_selesai' => $aktivitasSelesai,
            'kunjungan' => $totalKunjungan,
            'hadir' => $totalHadir,
            'rata_progres' => $rataProgresKeseluruhan,
        ];

        $detail = DB::table('activities')
            ->join('employees', 'employees.id', '=', 'activities.employee_id')
            ->whereBetween('activities.activity_date', [$start, $end])
            ->select('activities.activity_date', 'activities.title', 'employees.name', 'activities.progress', 'activities.status')
            ->orderByDesc('activities.activity_date')
            ->orderByDesc('activities.id')
            ->limit(100)
            ->get();

        return view('reports.final', compact('start', 'end', 'summary', 'rows', 'detail'));
    }

    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'start' => ['nullable', 'date_format:Y-m-d'],
            'end' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $start = $validated['start'] ?? now()->startOfMonth()->toDateString();
        $end = $validated['end'] ?? now()->endOfMonth()->toDateString();
        if ($end < $start) {
            throw ValidationException::withMessages([
                'end' => 'Tanggal akhir harus sama dengan atau setelah tanggal mulai.',
            ]);
        }

        return [$start, $end];
    }
}
