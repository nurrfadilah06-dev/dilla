# Matriks Authority / Hak Akses SIM-LJI

Ringkasan ini mengikuti implementasi pada `config/simlji.php`, `routes/web.php`, `app/Http/Middleware/EnsureRole.php`, dan pembatasan di `ModuleController`, `AttendanceController`, `UserManagementController`, serta `DashboardController`.

Keterangan simbol:

| Simbol | Arti |
|---|---|
| ✔ | Akses penuh sesuai aturan modul (termasuk approval bila relevan) |
| ✎ | Hanya input/ubah pada status Draft (maker) |
| ◐ | Hanya dapat memperbarui progres & status aktivitas milik sendiri |
| 👁 | Lihat saja / hanya data diri sendiri (staff) |
| — | Tidak memiliki akses (403) |

## Matriks modul

| Modul | Super Admin | Director | HR | Finance | Operations | Staff |
|---|---|---|---|---|---|---|
| Data Karyawan | ✔ | ✔ | ✔ | — | — | 👁 |
| Data Absensi | ✔ | ✔ | ✔ | — | — | 👁 |
| Aktivitas Karyawan | ✔ | ✔ | ✔ | — | ✔ | ◐ |
| Data Gaji / Penggajian | ✔ | 👁 | ✎ | ✔ | — | 👁 |
| Data Klien | ✔ | ✔ | — | ✔ | ✔ | — |
| Pemesanan / Penjualan | ✔ | ✔ | — | ✔ | ✔ | — |
| Arsip Kontrak | ✔ | ✔ | — | ✔ | ✔ | — |
| Inventaris Perusahaan | ✔ | ✔ | — | — | ✔ | — |
| Legalitas Perusahaan | ✔ | ✔ | — | — | — | — |
| Invoice | ✔ | ✔ | — | ✔ | — | — |
| Pengeluaran Perusahaan | ✔ | 👁 | — | ✔ | ✎ | — |
| Laporan Laba/Rugi | ✔ | ✔ | — | ✔ | — | — |
| Pengguna Sistem (`/pengguna`) | ✔ | — | — | — | — | — |
| Pengaturan jam kerja (`/pengaturan/absensi`) | ✔ | — | — | — | — | — |

## Fase 1: alur maker-checker (Penggajian & Pengeluaran)

| Tahap | Penggajian | Pengeluaran |
|---|---|---|
| Input / ubah (Draft) | HR, Super Admin | Operations, Super Admin |
| Ajukan untuk persetujuan | — (langsung dari Draft) | Operations, Super Admin |
| Setujui | Finance, Super Admin | Finance, Super Admin |
| Tandai dibayar | Finance, Super Admin | Finance, Super Admin |
| Kembalikan ke Draft | Finance, Super Admin | Finance, Super Admin |

Alur status: `Draft → [Menunggu Persetujuan] → Disetujui → Dibayar`.
Setelah keluar dari Draft, data **terkunci dari edit**; perubahan hanya melalui pengembalian ke Draft dengan alasan yang tersimpan di `audit_logs`. Pembatalan (`Dibatalkan`) belum termasuk fase ini.

## Ringkasan per role

### 1. Super Admin
- Hak penuh pada **seluruh modul** dan halaman administrasi.
- Satu-satunya yang dapat **membuat/mengubah akun** (role, status aktif, tautan karyawan, password) melalui menu **Pengguna Sistem**.
- Satu-satunya yang dapat mengubah **Pengaturan jam kerja absensi**.
- Dapat melakukan **koreksi absensi** dan **menyetujui/menolak pengajuan izin/sakit** (bersama HR).
- Dapat menjalankan seluruh tahap maker-checker Penggajian/Pengeluaran (input, ajukan, setujui, bayar, kembalikan).
- Sistem menjaga minimal satu Super Admin aktif; akun sendiri tidak boleh dinonaktifkan/diubah perannya.
- Dashboard menampilkan seluruh kartu ringkasan dan tren pesanan.

### 2. Director (Direktur)
- Akses **baca/tulis modul bisnis**, termasuk Legalitas Perusahaan dan Laporan Laba/Rugi.
- Khusus **Penggajian dan Pengeluaran: lihat saja** — persetujuan dan pembayaran dipegang Finance.
- Dashboard menampilkan seluruh ringkasan manajerial.
- **Tidak** memiliki akses Pengguna Sistem, Pengaturan, maupun aksi workflow absensi (koreksi/approval).

### 3. HR
- Fokus pada SDM: **Karyawan, Absensi, Aktivitas Karyawan, Penggajian**.
- Penggajian: **input/ubah Draft**; tidak dapat menyetujui atau menandai pembayaran.
- Dapat **koreksi absensi** dan **menyetujui/menolak pengajuan izin/sakit**.
- Dashboard: total karyawan, kehadiran hari ini, aktivitas berjalan, dan ringkasan penggajian.
- **Tidak** memiliki akses klien, pesanan, kontrak, invoice, pengeluaran, aset, legalitas, laba/rugi, pengguna, dan pengaturan.

### 4. Finance (Keuangan)
- Fokus keuangan: **Penggajian, Klien, Pesanan, Kontrak, Invoice, Pengeluaran, Laporan Laba/Rugi**.
- Penggajian & Pengeluaran: **menyetujui, menandai dibayar, dan mengembalikan ke Draft**; tidak mengubah nominal/isi data (maker-checker).
- Dashboard: ringkasan klien/pesanan, tren nilai pesanan, invoice, pengeluaran, dan laba/rugi.
- **Tidak** memiliki akses karyawan, absensi, aktivitas, aset, legalitas, pengguna, dan pengaturan.

### 5. Operations (Operasional)
- Fokus operasional: **Aktivitas Karyawan, Klien, Pesanan, Kontrak, Inventaris, Pengeluaran**.
- Pengeluaran: **input/ubah Draft dan mengajukan**; tidak dapat menyetujui atau membayar.
- Dashboard: aktivitas berjalan, klien, pesanan, aset, dan pengeluaran.
- **Tidak** memiliki akses penggajian, invoice, legalitas, laba/rugi, absensi, data karyawan (mentah), pengguna, dan pengaturan.

### 6. Staff (Karyawan)
- Akses **hanya data diri sendiri**. Read-only pada Karyawan, Absensi, dan Penggajian.
- Pada **Aktivitas Karyawan**, dapat memperbarui **progres (%) dan status** miliknya sendiri melalui halaman *Ubah Progres* atau form *Ubah* pada aktivitas miliknya. Keduanya hanya menampilkan progres & status; field lain (karyawan, judul, deskripsi, tanggal) dikunci dan diabaikan server.
- Wajib memiliki `employee_id` yang tertaut ke data karyawan; jika belum, akses ditolak (403).
- Dapat melakukan **absen masuk/pulang** dan **mengajukan izin/sakit**, bukan menyetujui.
- Tidak dapat membuat atau menghapus data melalui modul mana pun.
- Dashboard khusus: jumlah absensi bulan ini dan aktivitas yang belum selesai miliknya.

## Aturan pembatasan lintas role

1. **Staff selalu *scoped*.** `ModuleController::scopedQuery` membatasi baris ke `employee_id` miliknya. Staff tidak dapat `create/store/destroy`. Form `edit/update` hanya dibuka untuk **aktivitas miliknya**, dan server hanya menyimpan `progress` & `status`; modul lain tetap ditolak 403.
2. **Absensi tidak diedit lewat halaman modul.** CRUD absensi lewat `/modul/attendances` diblokir; gunakan halaman absensi (clock in/out, pengajuan, koreksi oleh HR/Super Admin) agar jejak audit tersimpan.
3. **Catatan keuangan tidak dihapus.** `payrolls`, `invoices`, dan `expenses` tidak bisa dihapus oleh role apa pun — koreksi melalui status/prosedur pembatalan.
4. **Maker-checker Penggajian/Pengeluaran.** Hanya maker (HR/Operations) yang dapat membuat dan mengubah data selama berstatus Draft. Finance hanya dapat menyetujui, membayar, atau mengembalikan ke Draft. Setiap transisi dicatat di `audit_logs` dengan aksi `submitted`, `approved`, `paid`, atau `returned` (beserta alasan).
5. **Aksi workflow absensi:** clock in/out dan pengajuan izin hanya staff; persetujuan/penolakan dan koreksi hanya HR + Super Admin.
6. **Manajemen akun & pengaturan hanya Super Admin**, dengan pengaman minimal satu Super Admin aktif dan larangan mengubah status/role akun sendiri.
7. **Unduh lampiran** (kontrak, legalitas, invoice) tersedia bagi role yang memiliki akses modul terkait.
8. **Progres aktivitas staff.** Staff hanya boleh mengubah `progress` dan `status` aktivitas miliknya, baik lewat halaman `activities.progress.*` maupun form `modules.update`. Server mengabaikan field lain. Perubahan dicatat di `audit_logs` dengan aksi `progress_updated` (halaman progres) atau `updated` (form edit).

> Catatan: semua pemeriksaan dilakukan di server melalui middleware `role:` dan `hasRole()` pada controller. Matriks ini menggambarkan kondisi kode saat dokumentasi dibuat; review ulang bila kebijakan perusahaan berubah.

## Lapisan tambahan: otorisasi per akun (Tim 4)

Sejak revisi Tim 4, akses akun ditentukan oleh **dua lapisan**:

1. **Hak menu/tindakan per akun** pada tabel `user_permissions`, diatur melalui menu **Manajemen Otorisasi** (Super Admin).
   - `menu:<slug>` menentukan menu/halaman yang boleh dibuka.
   - `action:<slug>.<aksi>` menentukan tindakan penting (Tambah, Ubah, Hapus, Ajukan, Setujui, Bayar, Kembalikan, Batalkan, Unduh, Ekspor).
   - Middleware `menu.access` dan `MenuAccess::allowsAction()` menolak akses langsung walaupun menu disembunyikan.
2. **Aturan peran bisnis** pada matriks di atas tetap berlaku. Hak menu tidak dapat melewati `hasRole()`, maker-checker, persetujuan Direktur, atau pembatasan data staff.

Saat akun dibuat, hak default diberikan sesuai peran pada `config/simlji.php` dan `config/otorisasi.php`; setelah itu berlaku **default-deny** untuk menu yang tidak dicentang. Migration `2026_12_02_000001_create_user_permissions_table.php` mengisi hak default akun lama. Perubahan peran mengembalikan hak ke default peran baru dan dicatat di `audit_logs`.

Halaman **Rancangan Sistem** menampilkan katalog otorisasi aktual. Halaman **Laporan Terpadu** dan **Laporan Akhir** juga memerlukan izin menu masing-masing. Detail implementasi dan pengujian ada di `docs/tim4-otorisasi-laporan-qa.md`.

## Mitra Kerja Sama, Klien, Penjualan & Penagihan (tambahan)

Modul baru berikut memakai otorisasi akses di server. Role yang berwenang: **Super Admin, Director, Finance, Operations**; **HR** dan **Staff** ditolak (403). Cakupan (baris data) tidak dibatasi per-pemilik untuk role berwenang.

| Modul | Super Admin | Director | HR | Finance | Operations | Staff |
|---|---|---|---|---|---|---|
| Mitra Kerja Sama (`partners`) | Akses penuh | Akses penuh | - | Akses penuh | Akses penuh | - |
| Data Klien (`clients`) | Akses penuh | Akses penuh | - | Akses penuh | Akses penuh | - |
| Produk (`products`) | Akses penuh | Akses penuh | - | Akses penuh | Akses penuh | - |
| Pemesanan / Penjualan multi-produk (`orders` + `order_items`) | Akses penuh | Akses penuh | - | Akses penuh | Akses penuh | - |
| Arsip Kontrak (`contracts`) | Akses penuh | Akses penuh | - | Akses penuh | Akses penuh | - |
| Invoice (`invoices`) | Akses penuh | Akses penuh | - | Akses penuh | Akses penuh | - |
| Transaksi Pembayaran (`payments`) | Akses penuh | Akses penuh | - | Akses penuh | Akses penuh | - |
| Piutang (`/piutang`, baca saja) | Akses penuh | Akses penuh | - | Akses penuh | Akses penuh | - |

Catatan implementasi:

- **Mitra Kerja Sama** (`partners`) adalah entitas terpisah dari **Data Klien** (`clients`).
- **Pesanan multi-produk**: `orders` memiliki baris `order_items`; `orders.total_amount` dihitung ulang di server dari `SUM(order_items.total)`. Kompatibilitas single-produk lama tetap diterima (kirim `quantity` + `unit_price`, disintesis menjadi satu item). Kolom `orders.quantity`/`unit_price` tetap terisi (agregat) untuk kompatibilitas.
- **Transaksi Pembayaran** (`payments`): pembayaran per invoice, boleh parsial; `payment_number` otomatis (`PAY-YYYY-NNN`); setiap perubahan memicu perhitungan ulang `invoices.amount_paid` dan status (`Terbayar` bila lunas, kembali `Terkirim` bila tidak, tidak mengubah `Draft`/`Dibatalkan`). **Catatan keuangan tidak dihapus** untuk `invoices`; `payments` boleh dikoreksi/dihapus dengan perhitungan ulang.
- **Piutang**: halaman `/piutang` membaca invoice belum lunas (`total_amount - amount_paid > 0`, selain `Draft`/`Dibatalkan`) dengan aging (belum jatuh tempo; 1-30; 31-60; 61-90; >90 hari). Tidak ada tabel tersendiri. **Update**: status invoice kini `Draft, Terkirim, Sebagian Dibayar, Lunas, Jatuh Tempo, Dibatalkan`; filter piutang; riwayat tindak lanjut penagihan `collection_followups`; `POST /piutang/tindak-lanjut/{invoice}`.

## Update spesifikasi penuh (TIM 2)

**A. Kode klien otomatis** — `clients.client_code` **dibuat sistem** `CL-YYYY-NNNN`, unik, **read-only**, tidak dapat diisi/diubah pengguna, **tidak berubah saat edit**, **atomik** (`GET_LOCK` advisory + `DB::transaction` + `lockForUpdate` + retry). Reset per tahun.

**B. Pesanan multi-produk/jasa** — `order_items` + master `products`. Tiap baris: produk/jasa, **deskripsi**, kuantitas, harga satuan, **diskon**, subtotal. Order-level **diskon pesanan, PPN %, biaya tambahan**; total **dihitung server**. `order_number` auto. **Tanggal mulai pengerjaan, target selesai, tanggal selesai aktual** + **durasi** data; **progres %** + status; **perubahan status dicatat** `order_status_history` + `audit_logs`. **Lampiran** `attachments` (banyak file, nama/tipe/ukuran/pengunggah/waktu, privat + kontrol akses).

**C. Skema pembayaran** — `payment_scheme` **Tunai (Cash) / Kredit (Termin)** + `payment_terms`, `dp_amount`/`dp_percent` pada pesanan & invoice; **dipisah dari metode** `payment_method`. Kredit + **DP** + pembayaran berikutnya sampai lunas.

**D. Invoice & transaksi pembayaran** — **`GET /modul/invoices/dari-pesanan/{order}`** membuat invoice & `invoice_items`, menyalin klien/no pesanan/item/subtotal/pajak/total + `payment_scheme`; **beberapa pembayaran per invoice**; tiap transaksi tanggal/nominal/metode/nomor bukti/**penerima/pencatat `recorded_by`**/keterangan + **`payment_type` DP/Cicilan/Pelunasan**; **DP = transaksi pertama**; total pembayaran & sisa otomatis; **status `Draft, Terkirim, Sebagian Dibayar, Lunas, Jatuh Tempo, Dibatalkan`**; **validasi tidak melebihi sisa** (`simlji_payment.allow_overpayment` default `false`).

**E. Mitra Kerja Sama (`partners`)** — **menu tersendiri**, tidak digabung Klien. Data + **PIC internal**, **tanggal mulai/berakhir**, status **`Calon Mitra/Aktif/Tidak Aktif/Berakhir/Dihentikan`**, **riwayat perubahan status `partner_status_history`** (tanggal+pengguna+alasan), **riwayat/tindak lanjut `partner_followups`**, **dokumen `attachments`** (MoU/PKS/... privat + kontrol akses), **pencarian+filter** (nama, bidang, PIC, status, periode), **relasi Mitra↔Klien `client_id` terkontrol**, **dipisah dari pemasok/vendor & utang** (`is_vendor`/`is_creditor` flag, bukan role campuran).

**Lampiran** - tabel `attachments` polimorfik + `AttachmentController`, privat, role-gated; `POST/DELETE /lampiran/...`, `GET /lampiran/{id}`.

## Update penuntasan

- **Durasi pengerjaan**: `orders.duration_days` dihitung server dari `start_date`→`actual_end_date`, ditampilkan kolom.
- **Riwayat**: halaman `GET /modul/{orders|partners|invoices}/{id}/riwayat` (`modules.history`) menampilkan perubahan status, tindak lanjut, + `audit_logs`.
- **Jatuh Tempo otomatis**: `php artisan invoices:mark-overdue` (Laravel Scheduler harian) menandai invoice lewat tempo & belum lunas; tetap bisa manual.
- **DP wajib pertama**: `payment_type=DP` harus transaksi pertama pada invoice.
- **Lampiran**: UI terpadu `components.attachments` untuk pesanan/kontrak/invoice/mitra.

## Penuntasan akhir

- **Invoice read-only**: `GET /modul/invoices/{id}/detail` (`modules.invoice`) item + pembayaran + sisa + tindak lanjut.
- **Pemasok/Vendor** (modul terpisah) **dihapus**. Mitra `is_vendor` flag tetap. **Kreditur dihapus → Utang**: modul `utang` + `creditor_id`; opsional `partner_id`; `is_creditor` mitra. **Piutang (klien berutang ke kita) tetap terpisah.**
- **Otorisasi granular read/write/delete per modul**: `config/simlji_permissions.php` + `read_roles/write_roles/delete_roles`; `ModuleController::definition($module,$ability)`. `read`=lihat, `write`=tambah/ubah, `delete`=hapus. Default `roles`. Server-side.

## Integrasi Tim 2 + Tim 3 + Tim 4

Setelah integrasi, katalog otorisasi Tim 4 menjadi sumber otorisasi untuk
seluruh modul. Modul Tim 2 (`partners`, `products`, `orders`, `payments`,
`utang`) dan menu sistem `piutang` terdaftar pada `config/otorisasi.php`
sehingga otomatis muncul di Manajemen Otorisasi dan sidebar. Modul
`expenses` memakai field gabungan: kategori terkelola, penerima, PIC,
kewajiban, bukti (Tim 3) serta `partner_id`/`creditor_id` (Tim 2). Kolom
legacy `expenses.category` tetap disimpan untuk laporan/kompatibilitas dan
diisi otomatis dari kategori terkelola (tidak wajib di form). `utang`
(master kreditur Tim 2) berdampingan dengan `money_debts`/`goods_debts`
(transaksi utang + cicilan Tim 3).
