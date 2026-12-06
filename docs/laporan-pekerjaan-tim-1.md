# Laporan Pekerjaan TIM 1 — SIM-LJI
## HR, Data Karyawan, Penggajian, Absensi, Jadwal Kerja Fleksibel, dan Laporan Karyawan

---

## 1. Ringkasan Pekerjaan
Implementasi seluruh ruang lingkup **TIM 1** pada aplikasi **SIM-LJI (PT Liny Jaya Informatika)** telah diselesaikan secara menyeluruh pada lapisan database, model, policy otorisasi, service layer, controller, antarmuka Blade/JavaScript, automated test, regression test, serta build aset produksi Vite.

Fokus utama implementasi meliputi:
- Penguatan integrasi Data Karyawan dengan Penggajian dan Akun Pengguna (`users.employee_id` nullable aman untuk admin).
- Penggajian otomatis berbasis snapshot gaji pokok, rincian komponen tunjangan/insentif/potongan beserta keterangan, perhitungan server-side, persetujuan slip gaji oleh Direktur, pencatatan pembayaran oleh Finance, dan pengamanan slip gaji.
- Manajemen Jadwal Kerja Fleksibel (pagi, siang, sore, malam, dini hari, lintas pergantian tanggal) beserta pencegahan overlap, mekanisme revisi, dan jejak riwayat perubahan.
- Integrasi jadwal fleksibel dengan `clock-in`, `clock-out` lintas tanggal, API presensi real-time, koreksi absensi, serta pembaruan scheduler ALPA otomatis berbasis jadwal efektif individual.
- Pengembangan modul Laporan Aktivitas & Kunjungan dengan dukungan pelapor tanpa `employee_id` (Admin/Super Admin), unggah banyak foto privat, pengambilan titik koordinat GPS (Browser Geolocation API tanpa koordinat palsu), alur pemeriksaan atasan, serta filter dan rekap.

---

## 2. Kondisi Awal Proyek
Pada awal audit (branch `qa-logo-activity`, commit `6f8d952` + perubahan lokal awal TIM 1):
- **Sudah tersedia pada basis kode:** CRUD 12 modul pada `ModuleController`, autentikasi & RBAC dasar (`EnsureRole`), integrasi akun otomatis karyawan (`EmployeeAccountService`), absensi mandiri & API real-time (`AttendanceController`, `AttendanceApiController`), pengaturan jam kerja & hari libur (`attendance_settings`, `company_holidays`), serta scheduler `attendance:mark-absent`.
- **Sudah terdapat fondasi parsial TIM 1 belum selesai:** `config/tim1.php`, 4 migration awal (`2026_12_02` s/d `2026_12_05`), deklarasi route `tim1.schedules.*`, `tim1.visits.*`, `tim1.payroll.*` di `routes/web.php`, tautan navigasi di `resources/views/layouts/app.blade.php`, serta penyesuaian awal pada `ModuleController`.
- **Belum tersedia saat audit awal:** Seluruh controller `App\Http\Controllers\Tim1\*` (route sudah menunjuk ke controller yang belum ada), model dan policy TIM 1, service layer TIM 1, seluruh view `resources/views/tim1/*`, integrasi clock-in/clock-out lintas tanggal & jadwal fleksibel pada `AttendanceController`, `AttendanceApiController`, dan `MarkAbsentEmployees`.

---

## 3. Temuan Audit
1. **Payroll:**
   - Tabel `payrolls` awal tidak memiliki nama Direktur penyetuju sebagai snapshot (`approved_by_name`) maupun kolom khusus penolakan Direktur (`rejected_by`, `rejected_by_name`, `rejected_at`, `rejection_reason`).
   - `config/simlji.php` pada alur lama `/modul/payrolls` masih mencantumkan Finance sebagai checker untuk menjaga kompatibilitas test lama (`PayrollActionLabelTest`, `QaFindingsFixTest`), sedangkan `ModuleController` sudah mengarahkan `approve` ke Direktur dan `pay` ke Finance.
2. **Jadwal Fleksibel & Absensi:**
   - `AttendanceController::clockIn` dan `AttendanceController::clockOut` masih menggunakan jadwal reguler perusahaan dan mencari absensi pulang berdasarkan tanggal kalender hari ini (`whereDate('attendance_date', $now->toDateString())`), sehingga shift lintas tanggal gagal clock-out pada hari berikutnya.
   - `AttendanceApiController` juga belum membaca jadwal kerja fleksibel dan belum mencari absensi terbuka lintas tanggal saat `type = out`.
   - `MarkAbsentEmployees` masih mengevaluasi jam akhir reguler secara seragam untuk seluruh karyawan.
   - `attendance_settings` belum memiliki kolom konfigurasi batas awal clock-in, batas akhir clock-in, grace period ALPA, durasi kerja wajib opsional, dan kebijakan hari libur.
   - `employee_work_schedules` belum memiliki kolom revisi (`revision_of_id`), otorisasi hari libur (`is_holiday_authorized`), pembatalan terstruktur, serta tabel riwayat status terpisah.
3. **Laporan Kunjungan:**
   - Belum ada controller, service, policy, dan antarmuka untuk tabel `activity_reports` dan `activity_photos`, serta kolom `title` dan `submitted_at` pada `activity_reports`.

---

## 4. Fitur yang Dikembangkan
1. **Penggajian Otomatis & Persetujuan Direktur (`/penggajian` — `tim1.payroll.*`):**
   - Pembuatan payroll dengan snapshot `employees.base_salary` otomatis dan generate massal.
   - Editor rincian komponen jamak untuk `Tunjangan`, `Insentif`, dan `Potongan` lengkap dengan nominal, periode, dan keterangan/alasan.
   - Perhitungan total & gaji bersih (`gross_salary`, `net_salary`) 100% di backend.
   - Halaman pemeriksaan & keputusan Direktur (Setujui, Tolak wajib alasan, Kembalikan ke Draft) beserta riwayat keputusan (`payroll_approvals`).
   - Pencatatan pembayaran oleh Finance (`paid_at`, `payment_method`, `payment_reference`) tanpa dapat mengubah komponen gaji.
   - Pembaruan tampilan slip gaji resmi (`modules/payrolls/slip.blade.php`) menampilkan rincian tunjangan, insentif, potongan, keterangan (atau `"Keterangan belum tersedia"` untuk data lama), otorisasi Direktur, dan info pembayaran Finance.
2. **Manajemen Jadwal Kerja Fleksibel (`/jadwal-kerja` — `tim1.schedules.*`):**
   - Form pengajuan karyawan dan penetapan langsung oleh Admin/HR dengan dukungan tanggal & waktu lengkap (`datetime-local`) termasuk lintas tanggal.
   - Kalender ringkas 14 hari, daftar jadwal dengan filter karyawan, periode, status, dan pencarian.
   - Validasi waktu selesai > waktu mulai, batas durasi, pencegahan karyawan nonaktif, pencegahan overlap lintas tanggal dengan `lockForUpdate()`, pencegahan self-approval, mekanisme revisi eksplisit jadwal disetujui, serta riwayat perubahan status (`work_schedule_histories`).
3. **Integrasi Absensi & ALPA Individual:**
   - Penentuan jadwal efektif (Jadwal Fleksibel Disetujui > Jadwal Reguler Perusahaan > Hari Libur).
   - Clock-in berbasis jendela waktu jadwal efektif + perhitungan keterlambatan (`late_minutes`).
   - Clock-out mencari absensi terbuka lintas tanggal dan menghitung durasi kerja (`worked_minutes`).
   - Penetapan ALPA otomatis per karyawan dengan pengecualian shift berlangsung, pending SLA, shift lintas tanggal, dan hari libur sesuai otorisasi.
4. **Laporan Aktivitas & Kunjungan (`/laporan-kunjungan` — `tim1.visits.*`):**
   - Mendukung pelapor Karyawan, Admin/HR, Operations, maupun Super Admin (baik dengan maupun tanpa `employee_id`).
   - Formulir responsif mobile-first dengan seluruh field kunjungan, tombol **AMBIL TITIK LOKASI** (Browser Geolocation API), fallback input manual/penanganan penolakan GPS, tautan Google Maps, serta unggah & preview banyak foto yang disimpan privat di disk `local`.
   - Alur pemeriksaan atasan (`Diajukan`, `Perlu Revisi`, `Disetujui`, `Ditolak`), filter lengkap, dan ringkasan statistik laporan.

---

## 5. Fitur yang Diperbaiki
- `AttendanceController::clockIn` & `clockOut`: diperbaiki agar memakai `AttendanceService` dengan jadwal fleksibel individual dan pencarian shift terbuka lintas tanggal.
- `AttendanceController::submitLeaveRequest`: diperbaiki agar mengenali hari kerja berdasarkan jadwal efektif (termasuk jadwal fleksibel).
- `AttendanceController::correct`: ditambahkan dukungan koreksi shift lintas tanggal (`cross_midnight`), pengisian `check_in_at`, `check_out_at`, `worked_minutes`, dan `updated_by`.
- `AttendanceController::updateSettings`: ditambahkan penyimpanan konfigurasi kebijakan jadwal fleksibel & ALPA.
- `AttendanceApiController::record`: diperbaiki agar sinkronisasi API real-time membaca jadwal fleksibel disetujui dan mendukung `out` lintas tanggal.
- `MarkAbsentEmployees`: diperbaiki dari pemeriksaan jadwal reguler tunggal menjadi evaluasi individual per karyawan melalui `AttendanceService::markAbsentForMoment`.
- `ModuleController`: disempurnakan agar `/modul/payrolls` mengisi otomatis gaji pokok di form, menghitung `gross_salary`, memuat item & approval pada slip gaji, dan tetap kompatibel dengan test lama.

---

## 6. Daftar Migration
1. `2026_12_02_000001_create_tim1_payroll_details.php` (Batch 2 — menambah kolom approval/payment pada `payrolls`, membuat `payroll_items` & `payroll_approvals`, backfill aman data lama).
2. `2026_12_03_000001_create_tim1_work_schedules.php` (Batch 2 — membuat `employee_work_schedules`).
3. `2026_12_04_000001_create_tim1_attendance_timeline.php` (Batch 2 — menambah kolom timestamp/schedule pada `attendances`, membuat `attendance_clock_events`, backfill aman).
4. `2026_12_05_000001_create_tim1_visit_reports.php` (Batch 2 — membuat `activity_reports` & `activity_photos`).
5. `2026_12_06_000001_enhance_tim1_tables.php` (Batch 3 — menambah `approved_by_name`, `rejected_*` pada `payrolls`; `approver_name` pada `payroll_approvals`; `submitted_at`, `reviewed_*`, `cancelled_*`, `revision_of_id`, `is_holiday_authorized` pada `employee_work_schedules`; tabel baru `work_schedule_histories`; kolom kebijakan fleksibel/ALPA pada `attendance_settings`; kolom `title` & `submitted_at` pada `activity_reports`).
6. `2026_12_07_000001_add_location_address_to_activity_reports.php` (Batch 4 — alamat lokasi kunjungan).
7. `2026_12_07_000002_add_location_maps_url_to_activity_reports.php` (Batch 5 — tautan peta lokasi kunjungan).

Seluruh **12 migration** telah dijalankan dengan `php artisan migrate` (Batch 1–5, status `Ran`), tanpa `migrate:fresh` maupun `db:wipe`.

---

## 7. Struktur Database
- **`payrolls`**: `id`, `employee_id`, `payroll_period`, `basic_salary`, `allowance`, `total_incentive`, `deduction`, `gross_salary`, `net_salary`, `currency`, `status`, `submitted_at`, `approved_by`, `approved_by_name`, `approved_at`, `approval_note`, `rejected_by`, `rejected_by_name`, `rejected_at`, `rejection_reason`, `return_note`, `paid_at`, `paid_by`, `payment_method`, `payment_reference`, timestamps. Unique: `(employee_id, payroll_period)`.
- **`payroll_items`**: `id`, `payroll_id`, `component_type` (`allowance`|`incentive`|`deduction`), `code`, `name`, `amount`, `note`, `period`, `sort_order`, timestamps. Unique: `(payroll_id, code)`.
- **`payroll_approvals`**: `id`, `payroll_id`, `stage`, `approver_id`, `approver_name`, `decision`, `note`, `decided_at`, timestamps.
- **`employee_work_schedules`**: `id`, `employee_id`, `schedule_date`, `start_at`, `end_at`, `kind` (`request`|`admin`), `status`, `work_type`, `reason`, `location`, `responsible_person`, `notes`, `requested_by`, `submitted_at`, `approved_by`, `approved_at`, `reviewed_by`, `reviewed_at`, `rejection_reason`, `cancelled_by`, `cancelled_at`, `cancel_reason`, `change_note`, `revision_of_id`, `is_holiday_authorized`, timestamps.
- **`work_schedule_histories`**: `id`, `schedule_id`, `action`, `from_status`, `to_status`, `actor_id`, `actor_name`, `note`, `snapshot` (JSON), timestamps.
- **`attendance_settings`**: ditambah `early_clock_in_minutes`, `late_clock_in_limit_minutes`, `alpha_grace_minutes`, `required_work_minutes`, `holiday_work_policy`.
- **`attendances`**: ditambah `schedule_id`, `scheduled_start_at`, `scheduled_end_at`, `check_in_at`, `check_out_at`, `late_minutes`, `worked_minutes`, `source`, `is_auto_alpha`, `alpha_marked_at`, `updated_by`.
- **`attendance_clock_events`**: `id`, `employee_id`, `attendance_date`, `event_type`, `event_at`, `source`, `source_event_id`, timestamps.
- **`activity_reports`**: `id`, `user_id`, `employee_id` (nullable), `activity_id` (nullable), `report_type`, `title`, `report_date`, `visit_time`, `visited_name`, `company_name`, `phone`, `purpose`, `result`, `discussion`, `follow_up`, `notes`, `latitude`, `longitude`, `location_accuracy_m`, `location_recorded_at`, `location_source`, `location_note`, `submitted_at`, `status`, `reviewed_by`, `reviewed_at`, `review_note`, timestamps.
- **`activity_photos`**: `id`, `activity_report_id`, `path`, `original_name`, `mime`, `size`, `taken_at`, `latitude`, `longitude`, `sort_order`, timestamps.

---

## 8. Relasi Model
- `Employee`: `hasOne(User)`, `hasMany(Attendance)`, `hasMany(Payroll)`, `hasMany(EmployeeWorkSchedule)`, `hasMany(ActivityReport)`.
- `User`: `belongsTo(Employee)`, `hasMany(ActivityReport)`.
- `Payroll`: `belongsTo(Employee)`, `hasMany(PayrollItem)`, `hasMany(PayrollApproval)`, `belongsTo(User, 'approved_by')`, `belongsTo(User, 'rejected_by')`, `belongsTo(User, 'paid_by')`.
- `PayrollItem`: `belongsTo(Payroll)`.
- `PayrollApproval`: `belongsTo(Payroll)`, `belongsTo(User, 'approver_id')`.
- `EmployeeWorkSchedule`: `belongsTo(Employee)`, `belongsTo(User, 'requested_by'|'approved_by'|'reviewed_by'|'cancelled_by')`, `belongsTo(self, 'revision_of_id')`, `hasMany(WorkScheduleHistory)`, `hasOne(Attendance, 'schedule_id')`.
- `WorkScheduleHistory`: `belongsTo(EmployeeWorkSchedule, 'schedule_id')`, `belongsTo(User, 'actor_id')`.
- `Attendance`: `belongsTo(Employee)`, `belongsTo(EmployeeWorkSchedule, 'schedule_id')`, `belongsTo(User, 'updated_by')`.
- `AttendanceClockEvent`: `belongsTo(Employee)`.
- `ActivityReport`: `belongsTo(User)`, `belongsTo(Employee)`, `belongsTo(User, 'reviewed_by')`, `hasMany(ActivityPhoto, 'activity_report_id')`.
- `ActivityPhoto`: `belongsTo(ActivityReport, 'activity_report_id')`.

---

## 9. Route Baru
- **Penggajian (`tim1.payroll.*`, prefix `/penggajian`):**
  - `GET /penggajian` (`index`), `GET /penggajian/buat` (`create`), `POST /penggajian` (`store`), `POST /penggajian/generate-batch` (`generate-batch`), `GET /penggajian/{payroll}` (`show`), `GET /penggajian/{payroll}/rincian` (`items.edit`), `PUT /penggajian/{payroll}/rincian` (`items.update`), `POST /penggajian/{payroll}/ajukan` (`submit`), `POST /penggajian/{payroll}/setujui` (`approve`), `POST /penggajian/{payroll}/tolak` (`reject`), `POST /penggajian/{payroll}/kembalikan` (`return`), `POST /penggajian/{payroll}/bayar` (`pay`), `GET /penggajian/{payroll}/slip` (`slip`).
- **Jadwal Kerja Fleksibel (`tim1.schedules.*`, prefix `/jadwal-kerja`):**
  - `GET /jadwal-kerja` (`index`), `GET /jadwal-kerja/buat` (`create`), `POST /jadwal-kerja` (`store`), `GET /jadwal-kerja/{schedule}` (`show`), `GET /jadwal-kerja/{schedule}/ubah` (`edit`), `PUT /jadwal-kerja/{schedule}` (`update`), `POST /jadwal-kerja/{schedule}/ajukan` (`submit`), `POST /jadwal-kerja/{schedule}/setujui` (`approve`), `POST /jadwal-kerja/{schedule}/tolak` (`reject`), `POST /jadwal-kerja/{schedule}/batalkan` (`cancel`), `POST /jadwal-kerja/{schedule}/selesai` (`complete`).
- **Laporan Kunjungan (`tim1.visits.*`, prefix `/laporan-kunjungan`):**
  - `GET /laporan-kunjungan` (`index`), `GET /laporan-kunjungan/buat` (`create`), `POST /laporan-kunjungan` (`store`), `GET /laporan-kunjungan/{report}` (`show`), `GET /laporan-kunjungan/{report}/ubah` (`edit`), `PUT /laporan-kunjungan/{report}` (`update`), `POST /laporan-kunjungan/{report}/ajukan` (`submit`), `POST /laporan-kunjungan/{report}/periksa` (`review`), `GET /laporan-kunjungan/foto/{photo}/unduh` (`photo.download`), `DELETE /laporan-kunjungan/{report}/foto/{photo}` (`photo.destroy`).

---

## 10. Controller Baru / Berubah
- **Baru:**
  - `app/Http/Controllers/Tim1/PayrollController.php`
  - `app/Http/Controllers/Tim1/ScheduleController.php`
  - `app/Http/Controllers/Tim1/VisitReportController.php`
- **Berubah:**
  - `app/Http/Controllers/AttendanceController.php`
  - `app/Http/Controllers/Api/AttendanceApiController.php`
  - `app/Http/Controllers/ModuleController.php`

---

## 11. Service Baru / Berubah
- **Baru (`app/Services/Tim1/`):**
  - `PayrollService.php`
  - `WorkScheduleService.php`
  - `AttendanceService.php`
  - `VisitReportService.php`
- **Tetap dipertahankan:** `app/Services/EmployeeAccountService.php`

---

## 12. Perubahan Frontend
- **View Baru:**
  - `resources/views/tim1/payroll/index.blade.php`
  - `resources/views/tim1/payroll/create.blade.php`
  - `resources/views/tim1/payroll/items.blade.php`
  - `resources/views/tim1/payroll/show.blade.php`
  - `resources/views/tim1/schedules/index.blade.php`
  - `resources/views/tim1/schedules/form.blade.php`
  - `resources/views/tim1/schedules/show.blade.php`
  - `resources/views/tim1/visits/index.blade.php`
  - `resources/views/tim1/visits/form.blade.php`
  - `resources/views/tim1/visits/show.blade.php`
- **View Diperbarui:**
  - `resources/views/layouts/app.blade.php` (akses menu sidebar termasuk Direktur pada Laporan Kunjungan)
  - `resources/views/modules/payrolls/slip.blade.php` (rincian item tunjangan/insentif/potongan, tanda tangan Direktur & info Finance)
  - `resources/views/modules/form.blade.php` (auto-fill gaji pokok dari data karyawan)
  - `resources/views/modules/index.blade.php` (tautan Detail & Alur TIM 1 pada Data Gaji)
  - `resources/views/modules/attendances/index.blade.php` (jadwal efektif hari ini, tombol Absen Masuk/Pulang, penanda shift lintas tanggal & durasi kerja)
  - `resources/views/modules/attendance-correction.blade.php` (opsi koreksi lintas tanggal)
  - `resources/views/settings/attendance.blade.php` (konfigurasi batas awal/akhir clock-in, grace ALPA, durasi wajib opsional, kebijakan hari libur)

---

## 13. Perubahan Otorisasi
- Didaftarkan 3 Laravel Policy di `AppServiceProvider`:
  - `PayrollPolicy`: membatasi pembuatan/revisi ke maker (`hr`, `super_admin`), persetujuan/penolakan/return HANYA ke `director` (dengan larangan self-approval), pencatatan pembayaran HANYA ke `finance`, serta slip gaji karyawan hanya untuk milik sendiri setelah disetujui Direktur.
  - `WorkSchedulePolicy`: karyawan hanya melihat/mengelola pengajuan miliknya; persetujuan/penolakan dilarang untuk pembuat pengajuan (`requested_by`) atau karyawan yang sama; revisi jadwal Disetujui khusus `hr`/`super_admin`.
  - `VisitReportPolicy`: pelapor bisa mengelola laporan berstatus `Draft`/`Perlu Revisi`; reviewer (`operations`, `hr`, `director`, `super_admin`) tidak boleh memeriksa laporan buatannya sendiri; unduhan/preview foto hanya untuk pembuat laporan atau reviewer berwenang.

---

## 14. Mekanisme Payroll
1. HR memilih karyawan dan periode (`YYYY-MM`) atau menjalankan Generate Massal.
2. Backend mengambil `employees.base_salary` sebagai snapshot ke `payrolls.basic_salary`. Perubahan `employees.base_salary` berikutnya tidak mengubah payroll yang sudah tersimpan.
3. HR menambahkan rincian `allowance`, `incentive`, dan `deduction` dengan nama, nominal, periode, dan keterangan ke `payroll_items`.
4. Backend menghitung:
   `gross_salary = basic_salary + allowance + total_incentive`
   `net_salary = gross_salary - deduction`
5. Unique constraint `(employee_id, payroll_period)` dan pengecekan transaksional mencegah payroll ganda.
6. Data historis tanpa catatan item/keterangan tetap dipertahankan dan menampilkan `"Keterangan belum tersedia"`.

---

## 15. Workflow Persetujuan Direktur
1. HR membuat `Draft` -> mengajukan ke Direktur (`Menunggu Persetujuan Direktur`).
2. Direktur membuka halaman detail/persetujuan slip gaji, memeriksa gaji pokok, rincian tunjangan beserta alasan, rincian insentif beserta alasan, potongan, serta gaji bersih.
3. Direktur dapat:
   - **Menyetujui** -> status `Disetujui Direktur`, menyimpan `approved_by`, `approved_by_name`, `approved_at`, `approval_note`.
   - **Menolak** (wajib isi alasan) -> status `Ditolak Direktur`, menyimpan `rejected_by`, `rejected_by_name`, `rejected_at`, `rejection_reason`. HR dapat memperbaiki komponen lalu mengajukan ulang.
   - **Mengembalikan ke Draft** (wajib isi alasan) -> status `Draft`.
4. Setiap aksi dicatat di `payroll_approvals` dan `audit_logs`. HR, Finance, dan Super Admin diblokir dari aksi persetujuan Direktur.

---

## 16. Mekanisme Pembayaran oleh Finance
- Finance hanya dapat melihat payroll berstatus `Disetujui Direktur` (atau status kompatibilitas `Disetujui`) dan `Dibayar`.
- Pada status disetujui, Finance mencatat `paid_at`, `payment_method`, dan `payment_reference` -> status menjadi `Dibayar`.
- Finance tidak dapat mengubah gaji pokok atau komponen gaji.

---

## 17. Sistem Laporan Kunjungan
- Mendukung jenis laporan `kunjungan` dan `pekerjaan`.
- Menggunakan `user_id` sebagai pembuat laporan dan `employee_id` nullable sehingga Admin/HR/Super Admin tanpa data karyawan tetap dapat membuat laporan.
- Menyimpan tanggal, jam, pelapor, nama orang dikunjungi, perusahaan/instansi, nomor HP, tujuan, pembahasan, hasil, tindak lanjut, keterangan, status (`Draft`, `Diajukan`, `Perlu Revisi`, `Disetujui`, `Ditolak`), dan metadata pemeriksaan atasan.

---

## 18. Mekanisme Unggah Banyak Foto
- Mendukung unggah banyak foto sekaligus (`photos[]`) hingga `config('tim1.visit.max_photos')` (default 10), divalidasi MIME (`jpg,jpeg,png,webp`) dan ukuran maksimal (`2048` KB).
- File disimpan pada disk `local` (`storage/app/private/visit-reports/{report_id}/{uuid}.{ext}`), terpisah dari direktori publik, dan diakses melalui endpoint berotorisasi `tim1.visits.photo.download` (preview inline atau download).
- Foto dapat dihapus saat laporan masih berstatus `Draft` atau `Perlu Revisi` melalui `tim1.visits.photo.destroy`.

---

## 19. Mekanisme GPS
- Form menyediakan tombol **AMBIL TITIK LOKASI** yang memicu Browser Geolocation API (`navigator.geolocation.getCurrentPosition`).
- Menyimpan `latitude`, `longitude`, `location_accuracy_m`, `location_recorded_at`, `location_source` (`gps` | `manual` | `unavailable`), dan `location_note`.
- Jika izin ditolak atau GPS tidak tersedia, form menampilkan pesan kendala secara jelas dan tidak pernah mengisi koordinat palsu; pengguna dapat mengisi koordinat atau keterangan lokasi secara manual.
- Detail laporan menampilkan tautan langsung ke Google Maps bila koordinat tersedia.

---

## 20. Sistem Jadwal Kerja Fleksibel
- Mendukung penugasan fleksibel individual di waktu kapan pun (pagi, siang, sore, malam, dini hari, dan lintas pergantian tanggal) melalui `start_at` dan `end_at` bertipe `datetime`.
- Dua jalur pembuatan:
  1. Pengajuan karyawan (`Draft` -> `Menunggu Persetujuan` -> `Disetujui`/`Ditolak`/`Dibatalkan`).
  2. Penetapan langsung oleh Admin/HR (`kind = admin`, langsung `Disetujui`).
- Jadwal `Disetujui` tidak dapat ditimpa langsung; perubahan dilakukan melalui mekanisme revisi eksplisit (`reviseApproved`) yang membatalkan jadwal lama dengan alasan revisi, membuat jadwal revisi tertaut (`revision_of_id`), dan mencatat ke `work_schedule_histories`.
- Pengecekan bentrok (`hasOverlap`) memakai locking transaksi pada rentang `start_at < newEnd AND end_at > newStart`.

---

## 21. Perubahan Logika Clock-In dan Clock-Out
- **Clock-In (`AttendanceService::webClockIn` & `AttendanceApiController`):**
  1. Identitas karyawan diambil dari akun login (web) atau kode/id terautentikasi API.
  2. Membaca jadwal efektif melalui `WorkScheduleService::resolveEffectiveScheduleForMoment` (prioritas jadwal fleksibel disetujui > reguler).
  3. Memeriksa jendela clock-in (`start_at - early_clock_in_minutes` s/d `late_clock_in_limit_minutes` atau `end_at`).
  4. Menghitung `late_minutes` dan status `Hadir`/`Terlambat`, menyimpan `attendance_date = start_at->toDateString()`, `schedule_id`, `scheduled_start_at`, `scheduled_end_at`, `check_in_at`, serta mencatat event di `attendance_clock_events`.
- **Clock-Out (`AttendanceService::webClockOut` & `AttendanceApiController`):**
  - Mencari absensi terbuka (`check_in`/`check_in_at` ada dan `check_out`/`check_out_at` masih null) tanpa terkunci pada tanggal kalender hari ini, sehingga shift lintas tanggal (mis. masuk 1 Des 20:00, pulang 2 Des 04:00) memperbarui record 1 Des dan menghitung `worked_minutes`.

---

## 22. Perubahan Scheduler ALPA
- `MarkAbsentEmployees` memanggil `AttendanceService::markAbsentForMoment(now())` yang mengevaluasi tiap karyawan aktif secara individual:
  - Mengecek `join_date`, jadwal fleksibel kemarin yang melintasi tengah malam, jadwal fleksibel hari ini, pengajuan pending, hari libur perusahaan, dan jadwal reguler.
  - Tidak menetapkan ALPA sebelum `end_at + alpha_grace_minutes` terlewati.
  - Tidak menetapkan ALPA jika karyawan sudah clock-in (termasuk belum clock-out).
  - Tidak membuat ALPA palsu pada tanggal berikutnya bagi shift yang melintasi tengah malam.
  - Menunda ALPA saat ada pengajuan jadwal `Menunggu Persetujuan` dalam batas SLA (`config('tim1.schedule.review_sla_hours')` = 24 jam) dan otomatis menyelesaikan pengajuan yang melewati SLA agar tidak dipakai menunda ALPA tanpa batas.
  - Bersifat idempotent dengan transaksi + `lockForUpdate()` + unique constraint.

---

## 23. Pengujian yang Dijalankan (verifikasi terakhir 2026-12-02)
1. `php artisan test` — seluruh 24 suite (13 suite regression lama + 11 suite tambahan TIM 1).
2. `npm run build` — build aset produksi Vite.
3. `php artisan migrate:status` — status seluruh migration.
4. `php artisan route:list --name=tim1` — keberadaan rute TIM 1.

---

## 24. Hasil Pengujian Aktual
- **`php artisan test`**: **144 passed (869 assertions)**, 0 failed, durasi **38,35s** — dijalankan dan diamati langsung pada 2026-12-02.
- Suite tambahan TIM 1 yang ikut terverifikasi: `Tim1EmployeeAndPayrollTest` (5), `Tim1FlexibleScheduleAndAttendanceTest` (5), `Tim1VisitReportTest` (3), `ScheduleApprovalQueueTest` (9), `ScheduleApprovalVisibilityTest` (3), `ScheduleCalendarTest` (7), `VisitLocationLinkTest` (13), `MapsLinkResolverTest` (7), `PayrollPeriodPickerTest` (3), `AutoCodeGenerationTest` (4), `WebClockDisabledTest` (3), `LeaveRequestDisabledTest` (3).
- Seluruh suite regression lama tetap lulus, termasuk `AttendanceSelfServiceTest` (12), `ModuleAccessTest` (14), `ProductionReadinessAuditTest` (7), dan `SidebarNavigationTest` (1).
- **`npm run build`**: berhasil dalam **490ms** — `public/build/manifest.json`, `app-WFf1L2tr.css` (56,18 kB), `app-KjbEeo-x.js` (59,31 kB).
- **`php artisan migrate:status`**: seluruh **12 migration** berstatus **Ran** (Batch 1–5).
- **`php artisan route:list`**: 80 route terdaftar, termasuk seluruh rute `tim1.*`.
- **Live visual smoke test** (2026-12-02, Chromium headed, `DISPLAY=:0`, 1440×900): login akun demo → `/jadwal-kerja`, `/laporan-kunjungan`, `/penggajian` semuanya **HTTP 200**, judul halaman benar, **0 console error**, **0 request gagal**. Bukti: `~/Documents/OpenCode-Rulldev-ZettBOT/playwright-output/tim1-{jadwal,kunjungan,penggajian}.png`.

---

## 25. Masalah yang Ditemukan
1. Pada eksekusi awal test SLA pengajuan pending (`Tim1FlexibleScheduleAndAttendanceTest`), `assertDatabaseHas` gagal karena SQLite menyimpan kolom `date` cast Eloquent sebagai `'2026-12-07 00:00:00'`.
2. Nilai default `alpha_grace_minutes` di `config/tim1.php` bernilai `60`, sementara perilaku reguler terverifikasi pada test lama mengharapkan ALPA reguler dapat ditetapkan setelah `weekday_end_time` (`16:30`) pada `17:00`.
3. Sidebar `Laporan Kunjungan` sebelumnya belum menyertakan role `director` yang merupakan `reviewer_roles`.

---

## 26. Bug yang Sudah Diperbaiki
1. Menyesuaikan query pengecekan tanggal pada test SLA dengan `whereDate('schedule_date', '2026-12-07')`.
2. Menjadikan `attendance_settings.alpha_grace_minutes` configurable di database dengan default `0` (agar perilaku reguler terverifikasi tetap konsisten dan dapat diubah Super Admin kapan saja di `/pengaturan/absensi`).
3. Menambahkan `director` (via `config('tim1.visit.reviewer_roles')`) ke visibilitas tautan `Laporan Kunjungan` di `resources/views/layouts/app.blade.php`.

---

## 27. Bug yang Belum Diselesaikan
- Tidak ada bug terbuka pada ruang lingkup TIM 1 yang menghambat fungsi atau pengujian.
- Catatan kebijakan perusahaan yang belum diputuskan manajemen tetap menggunakan default konfigurasi aman (dapat diubah tanpa ubah kode di `config/tim1.php` maupun `/pengaturan/absensi`): `min_hours = 1`, `max_hours = 12`, `review_sla_hours = 24`, `early_clock_in_minutes = 120`, `late_clock_in_limit_minutes = null`, `alpha_grace_minutes = 0`, `required_work_minutes = null`, `holiday_work_policy = authorized_only`.
- Kebijakan operasional yang berlaku saat ini: absen masuk/pulang **hanya dari aplikasi presensi via API** (`tim1.attendance.web_clock_enabled = false`, env `ATTENDANCE_WEB_CLOCK_ENABLED`) dan pengajuan izin/sakit web dinonaktifkan default (`leave_request_enabled = false`, env `ATTENDANCE_LEAVE_REQUEST_ENABLED`). Keduanya dapat diaktifkan melalui env tanpa mengubah kode; diuji oleh `WebClockDisabledTest` dan `LeaveRequestDisabledTest`.
- Risiko residual: kalkulasi gaji di `PayrollService` menggunakan `round((float) …, 2)` karena ekstensi PHP `bcmath` tidak terpasang di environment ini. Semua nilai disimpan `DECIMAL(15,2)` dan test pembulatan lulus, tetapi untuk nominal sangat besar disarankan migrasi ke aritmetika integer sen atau mengaktifkan `bcmath`. Ini bukan bug yang menggagalkan fungsi saat ini.

---

## 28. Catatan Integrasi Tim 4
- Seluruh pengecekan hak akses modul TIM 1 saat ini diimplementasikan menggunakan:
  - Konfigurasi role pada `config/tim1.php` dan `User::hasRole(...)`.
  - Middleware `auth` & `role:*`.
  - Laravel Policy (`PayrollPolicy`, `WorkSchedulePolicy`, `VisitReportPolicy`) yang didaftarkan melalui `Gate::policy(...)` di `AppServiceProvider`.
- Tidak ada tabel permission duplikat yang dibuat. Saat modul Otorisasi Fleksibel TIM 4 aktif, TIM 4 dapat menghubungkan permission check ke `Policy` / `Gate::before` atau `User::hasPermission` tanpa mengubah struktur tabel atau business logic TIM 1.
- Perlu diperhatikan pemisahan kewenangan bisnis tetap wajib dipertahankan di backend meski menu dibuka:
  - Pembuat tidak dapat menyetujui pengajuan jadwal atau laporan miliknya sendiri.
  - Hanya Direktur yang boleh menyetujui/menolak slip gaji (`PayrollPolicy::approve`).
  - Hanya Finance yang boleh mencatat pembayaran (`PayrollPolicy::pay`).

---

## 29. Petunjuk Menjalankan Fitur
1. Pastikan migrasi terbaru sudah berjalan:
   ```bash
   php artisan migrate
   ```
2. Build aset frontend:
   ```bash
   npm install
   npm run build
   php artisan view:clear
   php artisan optimize:clear
   ```
3. Jalankan aplikasi pengembangan:
   ```bash
   php artisan serve --host=127.0.0.1 --port=8002
   ```
4. Pastikan scheduler cron aktif untuk evaluasi ALPA otomatis & SLA jadwal pending:
   ```cron
   * * * * * cd /path/to/projek_magang_fix && php artisan schedule:run >> /dev/null 2>&1
   ```
5. Akses fitur melalui menu sidebar:
   - **Data Karyawan**: `/modul/employees`
   - **Penggajian (TIM 1) & Persetujuan Direktur**: `/penggajian`
   - **Absensi**: `/modul/attendances`
   - **Jadwal Kerja Fleksibel**: `/jadwal-kerja`
   - **Laporan Kunjungan & Aktivitas**: `/laporan-kunjungan`
   - **Pengaturan Kebijakan Jam Kerja & Fleksibel**: `/pengaturan/absensi`
