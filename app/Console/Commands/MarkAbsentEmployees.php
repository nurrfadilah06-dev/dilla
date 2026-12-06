<?php

namespace App\Console\Commands;

use App\Services\Tim1\AttendanceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MarkAbsentEmployees extends Command
{
    protected $signature = 'attendance:mark-absent';

    protected $description = 'Mark scheduled employees without attendance as Alpha based on individual effective schedules';

    public function handle(AttendanceService $attendanceService): int
    {
        $settings = DB::table('attendance_settings')->where('id', 1)->first();
        if (! $settings) {
            $this->error('Pengaturan jam kerja belum tersedia.');

            return self::FAILURE;
        }

        $now = now();
        $result = $attendanceService->markAbsentForMoment($now);

        if ($result['skipped_holiday'] && $result['marked'] === 0 && $result['holiday_message']) {
            $this->info($result['holiday_message']);

            return self::SUCCESS;
        }

        if ($result['waiting_regular_end'] && $result['marked'] === 0) {
            $this->info('Belum melewati batas waktu akhir jam kerja reguler.');
        }

        if ($result['pending_skipped'] > 0) {
            $this->info("{$result['pending_skipped']} karyawan ditunda penetapan Alpha karena pengajuan jadwal masih menunggu verifikasi.");
        }

        if ($result['expired_pending'] > 0) {
            $this->info("{$result['expired_pending']} pengajuan jadwal melewati batas SLA verifikasi.");
        }

        $this->info("Absensi Alpha ditetapkan untuk {$result['marked']} karyawan.");

        return self::SUCCESS;
    }
}
