# TIM 4 — Manajemen Otorisasi, Rancangan Sistem, Laporan & QA

Dokumen serah terima implementasi revisi Tim 4 dan integrasinya dengan revisi Tim 3 pada SIM-LJI.

## Ringkasan yang diselesaikan

### A. Manajemen Otorisasi fleksibel per akun
- Menu baru **Manajemen Otorisasi** (`/manajemen-otorisasi`) hanya untuk Super Admin.
- Admin dapat mencari akun berdasarkan nama/email, memfilter peran/status, lalu mencentang menu dan tindakan pada halaman akun.
- Katalog izin terpusat:
  - `config/simlji.php` → daftar modul, peran default, workflow.
  - `config/otorisasi.php` → kelompok menu, menu sistem, label tindakan, dan peran default tindakan.
- Modul baru otomatis masuk katalog selama memiliki `title` dan `table` di `config/simlji.php`. Tidak perlu menulis ulang checkbox di banyak tempat.
- Hak default peran dipertahankan saat akun dibuat. Migration mengisi hak default untuk akun lama, lalu sistem memakai prinsip **default-deny**.
- Pemeriksaan backend:
  - `App\Http\Middleware\EnsureMenuAccess` (alias `menu.access`) memeriksa hak menu berdasarkan `{module}` atau nama menu sistem.
  - `App\Support\MenuAccess::allowsAction()` memeriksa tindakan penting (Tambah, Ubah, Hapus, Ajukan, Setujui, Bayar, Kembalikan, Batalkan, Unduh, Ekspor).
  - `ModuleController` dan `FinanceDebtController` memanggil pemeriksaan aksi ini. Menyembunyikan menu di sidebar saja tidak cukup.
- Sidebar membaca `MenuAccess::allowsMenu()`, sehingga menu yang tidak dicentang hilang dari navigasi dan URL langsung tetap ditolak.
- Cache hak akses per akun dibersihkan saat penyimpanan, sehingga perubahan berlaku pada permintaan berikutnya.
- Audit trail `audit_logs` modul `authorization`:
  - `permissions_updated` — daftar izin sebelum/sesudah, izin ditambah/dihapus, Admin pelaku, waktu, IP.
  - `permissions_reset_to_role` — pengembalian ke default peran.
  - `permissions_reset_by_role_change` — reset otomatis ketika peran akun diubah.
- Pengaman: akun tidak dapat mengubah hak aksesnya sendiri; halaman hanya dapat dibuka Super Admin; perubahan peran mengembalikan hak ke default peran baru.

### B. Menu Rancangan Sistem
- Route `/rancangan-sistem`, dibaca dari kondisi aktual:
  - daftar modul, tabel, peran default, dan alur status dari `config/simlji.php`;
  - katalog menu/tindakan otorisasi;
  - tabel dan kolom database dari skema aktif;
  - route penting dari router Laravel;
  - alur proses utama, definisi status, relasi kunci, dan riwayat revisi.
- Mitra Kerja Sama sudah ditulis sebagai modul milik Tim 2 dengan slug `partners`. Begitu Tim 2 menambahkan konfigurasinya, menu dan laporan mitra otomatis tersedia.

### C. Menu Laporan Terpadu
- Route `/laporan` dengan jenis laporan: ringkasan, penjualan, penerimaan kas, piutang, pengeluaran, utang, penggajian, karyawan/aktivitas, dan mitra.
- Filter periode mulai/akhir dan jenis laporan.
- Ekspor CSV melalui `/laporan/ekspor` dengan izin `action:reports.export`.
- Definisi angka dipisahkan: nilai ditagihkan, kas diterima, piutang, biaya diakui, gaji, dan utang tidak dijumlahkan sembarangan.
- Laporan menandai keterbatasan data Tim 1/Tim 2 secara jujur (mis. DP/cicilan belum dapat dirinci).

### D. Laporan Akhir
- Route `/laporan-akhir` menampilkan status tiap tim, fitur selesai/belum, hasil QA aktual, daftar migration, kontrak integrasi, dan risiko terbuka.
- Isi dapat diperbarui melalui `config/laporan_akhir.php`.
- Tidak menulis “lulus” untuk pengujian yang belum dijalankan.

### E. Integrasi dan QA lintas tim
- Tim 3 terintegrasi:
  - `expenses`, `expense_categories`, `money_debts`, dan `goods_debts` masuk katalog otorisasi.
  - Aksi `Bayar / Tandai Dibayar`, `Bayar/Cicil` utang, `Batalkan`, dan `Unduh Bukti` diperiksa backend.
  - Route `modules.cancel`, `debts.payment.create`, `debts.payment.store`, dan `debts.payment.file` memakai izin menu/tindakan.
  - Role bisnis Tim 3 tetap berlaku: `finance`/`super_admin` untuk pembayaran utang; `operations` hanya membuat/mengajukan pengeluaran.
- Kontrak integrasi untuk Tim 1/Tim 2:
  - tambahkan modul di `config/simlji.php`;
  - daftarkan aksi pada `config/otorisasi.php` bila perlu label/peran default khusus;
  - gunakan `middleware('menu.access')` pada route modul;
  - panggil `MenuAccess::allowsAction()` untuk tindakan penting;
  - catat audit trail.

## Migration baru
- `2026_12_02_000001_create_user_permissions_table.php`
  - tabel `user_permissions` (`user_id`, `permission`, `granted_by`, `granted_at`, unique `user_id+permission`);
  - mengisi hak default untuk seluruh akun yang sudah ada.

Migration lama tidak diubah. Jalankan:

```bash
php artisan migrate
php artisan optimize:clear
```

## File yang dibuat/diubah
- `config/otorisasi.php` (baru) — katalog kelompok, menu sistem, label tindakan.
- `config/laporan_akhir.php` (baru) — isi Laporan Akhir.
- `app/Support/MenuAccess.php` (baru) — katalog, hak default, cache, sinkronisasi, audit helper.
- `app/Http/Middleware/EnsureMenuAccess.php` (baru).
- `bootstrap/app.php` — alias `menu.access`.
- `database/migrations/2026_12_02_000001_create_user_permissions_table.php` (baru).
- `app/Models/User.php` — seeding hak default saat akun dibuat, reset saat peran berubah, audit reset.
- `app/Http/Controllers/AuthorizationController.php` (baru).
- `app/Http/Controllers/ReportController.php` (baru).
- `app/Http/Controllers/FinalReportController.php` (baru).
- `app/Http/Controllers/SystemDesignController.php` (baru).
- `routes/web.php` — route Tim 4 dan middleware otorisasi.
- `resources/views/authorization/*`, `resources/views/reports/*`, `resources/views/system-design/*` (baru).
- `resources/views/layouts/app.blade.php` — sidebar berbasis hak menu + menu Tim 4.
- `app/Http/Controllers/ModuleController.php` — pemeriksaan aksi pada CRUD/workflow/unduhan.
- `app/Http/Controllers/FinanceDebtController.php` — pemeriksaan aksi pembayaran/unduh bukti utang.
- `resources/css/app.css` — tampilan otorisasi, laporan, rancangan.
- `tests/Feature/Team4AuthorizationTest.php` (baru).
- `docs/tim4-otorisasi-laporan-qa.md` (dokumen ini).

## Hasil pengujian
```text
php artisan test
Tests: 71 passed (456 assertions)
```

Tambahan Tim 4:
```text
php artisan test --filter=Team4AuthorizationTest
Tests: 9 passed (46 assertions)
```

Bukti visual dan hasil pengujian UI tersedia di `docs/bukti-tim4/` (buka `index.html`).

Skenario yang diuji:
- hak default tersimpan saat akun dibuat;
- menu yang tidak dicentang hilang dari sidebar dan URL langsung ditolak backend;
- izin menu dapat diberikan kepada akun;
- izin tindakan terpisah dari izin menu (mencabut Setujui membuat approval 403 meskipun role finance);
- izin pembayaran utang Tim 3 diperiksa backend;
- halaman otorisasi hanya Super Admin dan akun tidak dapat mengubah hak akses sendiri;
- perubahan peran mengembalikan hak ke default peran baru;
- laporan, ekspor CSV, Rancangan Sistem, dan Laporan Akhir dapat dibuka;
- laporan membutuhkan izin menu.

## Catatan/risiko terbuka
- QA end-to-end penuh belum dapat dinyatakan lulus karena modul Tim 1 dan Tim 2 belum selesai.
- Laporan penerimaan/piutang masih memakai status invoice; rincian DP/cicilan menunggu tabel transaksi pembayaran invoice dari Tim 2.
- Laporan Mitra masih kosong sampai modul Tim 2 tersedia.
- Ekspor baru CSV; PDF/Excel belum dibuat.
- `Jatuh Tempo` utang masih manual (risiko warisan Tim 3).
- Super Admin selalu memiliki seluruh izin (bypass) agar tidak terkunci; perubahan hak Super Admin lain tetap diaudit.
- Jika `config:cache` dipakai saat deploy, jalankan ulang `php artisan config:cache` setelah mengubah `config/otorisasi.php` atau `config/simlji.php`.