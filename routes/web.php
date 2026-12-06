<?php

use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\AuthorizationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DebtHubController;
use App\Http\Controllers\FinalReportController;
use App\Http\Controllers\FinanceDebtController;
use App\Http\Controllers\ModuleController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfitLossController;
use App\Http\Controllers\ReceivableController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SystemDesignController;
use App\Http\Controllers\UserManagementController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:5,1');

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::get('/', DashboardController::class)->name('dashboard');

    // Alias lama: /laporan-laba-rugi kini dialihkan ke tab Laba/Rugi di
    // Pusat Laporan Terpadu agar hanya ada satu halaman dan satu filter.
    Route::get('/laporan-laba-rugi', [ProfitLossController::class, 'index'])
        ->middleware('menu.access:reports')
        ->name('profit-loss');

    // Tim 2 — piutang klien (aging + tindak lanjut penagihan).
    Route::middleware(['role:super_admin,director,finance,operations', 'menu.access:piutang'])
        ->group(function (): void {
            Route::get('/piutang', [ReceivableController::class, 'index'])->name('piutang');
            Route::post('/piutang/tindak-lanjut/{invoice}', [ReceivableController::class, 'storeFollowup'])
                ->whereNumber('invoice')
                ->name('piutang.followup');
        });

    // Pusat Utang Terpadu (menggabungkan Utang Uang & Utang Barang sebagai Jenis Utang).
    Route::prefix('utang')->name('debts.')->group(function (): void {
        Route::get('/', [DebtHubController::class, 'index'])->name('index');
        Route::get('/buat', [DebtHubController::class, 'create'])->name('create');
        Route::post('/', [DebtHubController::class, 'store'])->name('store');
    });

    // Tim 4 — pusat laporan terpadu dan laporan akhir.
    Route::middleware('menu.access:reports')->group(function (): void {
        Route::get('/laporan', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/laporan/ekspor', [ReportController::class, 'export'])->name('reports.export');
    });
    Route::get('/laporan-akhir', [FinalReportController::class, 'index'])
        ->middleware('menu.access:final_report')
        ->name('reports.final');

    // Tim 4 + PRD Modul Perancang Sistem — proyek perancangan pesanan
    // klien (hak akses per proyek, desain UI/UX, arsip source code)
    // beserta dokumentasi hidup rancangan sistem di sub-halaman.
    Route::middleware('menu.access:system_design')->prefix('rancangan-sistem')->name('system-design.')->group(function (): void {
        Route::get('/', [SystemDesignController::class, 'index'])->name('index');
        Route::get('/dokumentasi', [SystemDesignController::class, 'docs'])->name('docs');
        Route::get('/buat', [SystemDesignController::class, 'create'])->name('create');
        Route::post('/', [SystemDesignController::class, 'store'])->name('store');
        Route::get('/{design}', [SystemDesignController::class, 'show'])->whereNumber('design')->name('show');
        Route::get('/{design}/ubah', [SystemDesignController::class, 'edit'])->whereNumber('design')->name('edit');
        Route::put('/{design}', [SystemDesignController::class, 'update'])->whereNumber('design')->name('update');
        Route::delete('/{design}', [SystemDesignController::class, 'destroy'])->whereNumber('design')->name('destroy');
        Route::get('/{design}/akses', [SystemDesignController::class, 'editAccess'])->whereNumber('design')->name('access.edit');
        Route::put('/{design}/akses', [SystemDesignController::class, 'updateAccess'])->whereNumber('design')->name('access.update');
        Route::post('/{design}/desain', [SystemDesignController::class, 'storeDesign'])->whereNumber('design')->name('design.store');
        Route::post('/{design}/backup', [SystemDesignController::class, 'storeBackup'])->whereNumber('design')->name('backup.store');
        Route::get('/file/{file}/unduh', [SystemDesignController::class, 'download'])->whereNumber('file')->name('file.download');
        Route::get('/file/{file}/pratinjau', [SystemDesignController::class, 'preview'])->whereNumber('file')->name('file.preview');
        Route::delete('/file/{file}', [SystemDesignController::class, 'destroyFile'])->whereNumber('file')->name('file.destroy');
    });

    // Tim 4 — Manajemen Otorisasi per akun. Hanya Super Admin.
    Route::middleware(['role:super_admin', 'menu.access:authorization'])
        ->prefix('manajemen-otorisasi')
        ->name('authorization.')
        ->group(function (): void {
            Route::get('/', [AuthorizationController::class, 'index'])->name('index');
            Route::get('/{user}/atur', [AuthorizationController::class, 'edit'])->name('edit');
            Route::put('/{user}', [AuthorizationController::class, 'update'])->name('update');
            Route::post('/{user}/reset', [AuthorizationController::class, 'reset'])->name('reset');
        });

    Route::middleware('role:super_admin')->prefix('pengguna')->name('users.')->group(function (): void {
        Route::get('/', [UserManagementController::class, 'index'])->name('index');
        Route::get('/buat', [UserManagementController::class, 'create'])->name('create');
        Route::post('/', [UserManagementController::class, 'store'])->name('store');
        Route::get('/{user}/ubah', [UserManagementController::class, 'edit'])->name('edit');
        Route::put('/{user}', [UserManagementController::class, 'update'])->name('update');
    });

    // Modul CRUD. Hak menu diperiksa backend berdasarkan {module}.
    Route::middleware('menu.access')->group(function (): void {
        Route::get('/modul/{module}/{id}/file', [ModuleController::class, 'download'])->name('modules.file');
        Route::get('/modul/{module}', [ModuleController::class, 'index'])->name('modules.index');
        Route::get('/modul/{module}/buat', [ModuleController::class, 'create'])->name('modules.create');
        Route::post('/modul/{module}', [ModuleController::class, 'store'])->name('modules.store');
        Route::get('/modul/{module}/{id}/ubah', [ModuleController::class, 'edit'])->name('modules.edit');
        Route::put('/modul/{module}/{id}', [ModuleController::class, 'update'])->name('modules.update');
        Route::delete('/modul/{module}/{id}', [ModuleController::class, 'destroy'])->name('modules.destroy');
    });

    // Tim 2 — buat invoice dari pesanan. Rute statis didaftarkan
    // sebelum pola dinamis agar tidak tertukar dengan {module}/{id}.
    Route::get('/modul/invoices/dari-pesanan/{order}', [ModuleController::class, 'createFromOrder'])
        ->whereNumber('order')
        ->middleware('menu.access:invoices')
        ->name('invoices.from-order');

    // Tim 2 — riwayat, detail invoice, tindak lanjut mitra.
    Route::get('/modul/{module}/{id}/riwayat', [ModuleController::class, 'history'])
        ->whereNumber('id')
        ->middleware('menu.access')
        ->name('modules.history');
    Route::get('/modul/invoices/{id}/detail', [ModuleController::class, 'showInvoice'])
        ->whereNumber('id')
        ->middleware('menu.access:invoices')
        ->name('invoices.detail');
    Route::get('/modul/invoices/{id}/cetak', [ModuleController::class, 'printInvoice'])
        ->whereNumber('id')
        ->middleware('menu.access:invoices')
        ->name('invoices.print');
    Route::post('/modul/partners/{partner}/tindak-lanjut', [ModuleController::class, 'partnerFollowup'])
        ->whereNumber('partner')
        ->middleware('menu.access:partners')
        ->name('partners.followup');

    // Tim 2 — lampiran polimorfik (privat; hak akses diperiksa controller).
    Route::post('/lampiran/{type}/{id}', [AttachmentController::class, 'store'])
        ->whereNumber('id')
        ->name('attachments.store');
    Route::get('/lampiran/{attachment}', [AttachmentController::class, 'download'])
        ->whereNumber('attachment')
        ->name('attachments.download');
    Route::delete('/lampiran/{attachment}', [AttachmentController::class, 'destroy'])
        ->whereNumber('attachment')
        ->name('attachments.destroy');
});

Route::middleware(['auth'])->group(function (): void {
    Route::post('/modul/{module}/{id}/ajukan', [ModuleController::class, 'submit'])
        ->whereNumber('id')
        ->middleware('menu.access')
        ->name('modules.submit');
    Route::post('/modul/{module}/{id}/setujui', [ModuleController::class, 'approve'])
        ->whereNumber('id')
        ->middleware('menu.access')
        ->name('modules.approve');
    Route::post('/modul/{module}/{id}/bayar', [ModuleController::class, 'pay'])
        ->whereNumber('id')
        ->middleware('menu.access')
        ->name('modules.pay');
    Route::post('/modul/{module}/{id}/kembalikan', [ModuleController::class, 'returnToDraft'])
        ->whereNumber('id')
        ->middleware('menu.access')
        ->name('modules.return');
    Route::post('/modul/{module}/{id}/batalkan', [ModuleController::class, 'cancel'])
        ->whereNumber('id')
        ->middleware('menu.access')
        ->name('modules.cancel');
    Route::get('/modul/{module}/{id}/bayar-utang', [FinanceDebtController::class, 'createPayment'])
        ->whereNumber('id')
        ->middleware('menu.access')
        ->name('debts.payment.create');
    Route::post('/modul/{module}/{id}/bayar-utang', [FinanceDebtController::class, 'storePayment'])
        ->whereNumber('id')
        ->middleware('menu.access')
        ->name('debts.payment.store');
    Route::get('/modul/activities/{id}/progres', [ModuleController::class, 'editProgress'])
        ->whereNumber('id')
        ->middleware('menu.access:activities')
        ->name('activities.progress.edit');
    Route::put('/modul/activities/{id}/progres', [ModuleController::class, 'updateProgress'])
        ->whereNumber('id')
        ->middleware('menu.access:activities')
        ->name('activities.progress.update');
});

Route::get('/bukti-pembayaran-utang/{payment}', [FinanceDebtController::class, 'downloadProof'])
    ->middleware(['auth'])
    ->whereNumber('payment')
    ->name('debts.payment.file');

Route::middleware('auth')->prefix('akun')->name('profile.')->group(function (): void {
    Route::get('/kata-sandi', [ProfileController::class, 'editPassword'])->name('password.edit');
    Route::put('/kata-sandi', [ProfileController::class, 'updatePassword'])->middleware('throttle:6,1')->name('password.update');
});

Route::middleware(['auth', 'role:staff', 'menu.access:attendances'])->group(function (): void {
    Route::post('/absensi/masuk', [AttendanceController::class, 'clockIn'])
        ->middleware('throttle:10,1')
        ->name('attendance.clock-in');
    Route::post('/absensi/pulang', [AttendanceController::class, 'clockOut'])
        ->middleware('throttle:10,1')
        ->name('attendance.clock-out');
    Route::post('/absensi/pengajuan', [AttendanceController::class, 'submitLeaveRequest'])
        ->name('attendance.leave-request');
});

Route::middleware(['auth', 'role:hr,super_admin', 'menu.access:payrolls'])->group(function (): void {
    Route::post('/modul/payrolls/generate-batch', [ModuleController::class, 'generateBatchPayroll'])
        ->name('payrolls.generate-batch');
});

Route::middleware(['auth', 'role:hr,super_admin', 'menu.access:attendances'])->group(function (): void {
    Route::get('/modul/attendances/{id}/correction', [AttendanceController::class, 'editCorrection'])
        ->whereNumber('id')
        ->name('attendance.correction.edit');
    Route::put('/modul/attendances/{id}/correction', [AttendanceController::class, 'correct'])
        ->whereNumber('id')
        ->name('attendance.correction.update');
    Route::post('/absensi/pengajuan/{id}/setujui', [AttendanceController::class, 'approveLeaveRequest'])
        ->whereNumber('id')
        ->name('attendance.leave-approve');
    Route::post('/absensi/pengajuan/{id}/tolak', [AttendanceController::class, 'rejectLeaveRequest'])
        ->whereNumber('id')
        ->name('attendance.leave-reject');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/modul/payrolls/{id}/slip', [ModuleController::class, 'payslip'])
        ->whereNumber('id')
        ->name('payrolls.slip');
});

Route::middleware(['auth', 'role:super_admin'])->prefix('pengaturan/absensi')->name('settings.attendance.')->group(function (): void {
    Route::post('/libur', [AttendanceController::class, 'storeHoliday'])->name('holidays.store');
    Route::delete('/libur/{id}', [AttendanceController::class, 'destroyHoliday'])->name('holidays.destroy');
});

Route::middleware(['auth', 'role:super_admin'])->prefix('pengaturan')->name('settings.')->group(function (): void {
    Route::get('/absensi', [AttendanceController::class, 'editSettings'])
        ->name('attendance');
    Route::put('/absensi', [AttendanceController::class, 'updateSettings'])
        ->name('attendance.update');
});

// TIM 1 — Antrean Persetujuan Jadwal (halaman terpisah dari manajemen jadwal)
Route::middleware(['auth', 'menu.access:tim1_schedule_approvals'])->group(function (): void {
    Route::get('/persetujuan-jadwal', [\App\Http\Controllers\Tim1\ScheduleController::class, 'approvals'])
        ->name('tim1.schedules.approvals');
    Route::get('/persetujuan-jadwal/{schedule}', [\App\Http\Controllers\Tim1\ScheduleController::class, 'approvalShow'])
        ->whereNumber('schedule')->name('tim1.schedules.approvals.show');
});

// TIM 1 — Jadwal Kerja Fleksibel
Route::middleware(['auth'])->prefix('jadwal-kerja')->name('tim1.schedules.')->group(function (): void {
    Route::middleware('menu.access:tim1_schedules')->group(function (): void {
        Route::get('/', [\App\Http\Controllers\Tim1\ScheduleController::class, 'index'])->name('index');
        Route::get('/buat', [\App\Http\Controllers\Tim1\ScheduleController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\Tim1\ScheduleController::class, 'store'])->name('store');
        Route::get('/{schedule}', [\App\Http\Controllers\Tim1\ScheduleController::class, 'show'])->whereNumber('schedule')->name('show');
        Route::get('/{schedule}/ubah', [\App\Http\Controllers\Tim1\ScheduleController::class, 'edit'])->whereNumber('schedule')->name('edit');
        Route::put('/{schedule}', [\App\Http\Controllers\Tim1\ScheduleController::class, 'update'])->whereNumber('schedule')->name('update');
        Route::post('/{schedule}/ajukan', [\App\Http\Controllers\Tim1\ScheduleController::class, 'submit'])->whereNumber('schedule')->name('submit');
        Route::post('/{schedule}/batalkan', [\App\Http\Controllers\Tim1\ScheduleController::class, 'cancel'])->whereNumber('schedule')->name('cancel');
        Route::post('/{schedule}/selesai', [\App\Http\Controllers\Tim1\ScheduleController::class, 'complete'])->whereNumber('schedule')->name('complete');
    });
    Route::middleware('menu.access:tim1_schedule_approvals')->group(function (): void {
        Route::post('/{schedule}/setujui', [\App\Http\Controllers\Tim1\ScheduleController::class, 'approve'])->whereNumber('schedule')->name('approve');
        Route::post('/{schedule}/tolak', [\App\Http\Controllers\Tim1\ScheduleController::class, 'reject'])->whereNumber('schedule')->name('reject');
    });
});

// TIM 1 — Laporan Kunjungan
Route::middleware(['auth', 'menu.access:tim1_visits'])->prefix('laporan-kunjungan')->name('tim1.visits.')->group(function (): void {
    Route::get('/', [\App\Http\Controllers\Tim1\VisitReportController::class, 'index'])->name('index');
    Route::get('/buat', [\App\Http\Controllers\Tim1\VisitReportController::class, 'create'])->name('create');
    Route::post('/', [\App\Http\Controllers\Tim1\VisitReportController::class, 'store'])->name('store');
    Route::post('/resolve-lokasi', [\App\Http\Controllers\Tim1\VisitReportController::class, 'resolveLocation'])
        ->middleware('throttle:20,1')
        ->name('resolve-location');
    Route::get('/{report}', [\App\Http\Controllers\Tim1\VisitReportController::class, 'show'])->whereNumber('report')->name('show');
    Route::get('/{report}/ubah', [\App\Http\Controllers\Tim1\VisitReportController::class, 'edit'])->whereNumber('report')->name('edit');
    Route::put('/{report}', [\App\Http\Controllers\Tim1\VisitReportController::class, 'update'])->whereNumber('report')->name('update');
    Route::post('/{report}/ajukan', [\App\Http\Controllers\Tim1\VisitReportController::class, 'submit'])->whereNumber('report')->name('submit');
    Route::post('/{report}/periksa', [\App\Http\Controllers\Tim1\VisitReportController::class, 'review'])->whereNumber('report')->name('review');
    Route::get('/foto/{photo}/unduh', [\App\Http\Controllers\Tim1\VisitReportController::class, 'downloadPhoto'])->whereNumber('photo')->name('photo.download');
    Route::delete('/{report}/foto/{photo}', [\App\Http\Controllers\Tim1\VisitReportController::class, 'destroyPhoto'])->whereNumber('report')->whereNumber('photo')->name('photo.destroy');
});

// TIM 1 — Penggajian: persetujuan Direktur dan pembayaran Finance
Route::middleware('auth')->prefix('penggajian')->name('tim1.payroll.')->group(function (): void {
    Route::middleware('menu.access:tim1_payroll')->group(function (): void {
        Route::get('/', [\App\Http\Controllers\Tim1\PayrollController::class, 'index'])->name('index');
        Route::get('/buat', [\App\Http\Controllers\Tim1\PayrollController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\Tim1\PayrollController::class, 'store'])->name('store');
        Route::post('/generate-batch', [\App\Http\Controllers\Tim1\PayrollController::class, 'generateBatch'])->name('generate-batch');
        Route::get('/{payroll}', [\App\Http\Controllers\Tim1\PayrollController::class, 'show'])->whereNumber('payroll')->name('show');
        Route::get('/{payroll}/rincian', [\App\Http\Controllers\Tim1\PayrollController::class, 'editItems'])->whereNumber('payroll')->name('items.edit');
        Route::put('/{payroll}/rincian', [\App\Http\Controllers\Tim1\PayrollController::class, 'updateItems'])->whereNumber('payroll')->name('items.update');
        Route::post('/{payroll}/ajukan', [\App\Http\Controllers\Tim1\PayrollController::class, 'submit'])->whereNumber('payroll')->name('submit');
        Route::post('/{payroll}/setujui', [\App\Http\Controllers\Tim1\PayrollController::class, 'approve'])->whereNumber('payroll')->name('approve');
        Route::post('/{payroll}/tolak', [\App\Http\Controllers\Tim1\PayrollController::class, 'reject'])->whereNumber('payroll')->name('reject');
        Route::post('/{payroll}/kembalikan', [\App\Http\Controllers\Tim1\PayrollController::class, 'returnToDraft'])->whereNumber('payroll')->name('return');
        Route::post('/{payroll}/bayar', [\App\Http\Controllers\Tim1\PayrollController::class, 'pay'])->whereNumber('payroll')->name('pay');
    });
    Route::get('/{payroll}/slip', [\App\Http\Controllers\Tim1\PayrollController::class, 'slip'])->whereNumber('payroll')->name('slip');
});
