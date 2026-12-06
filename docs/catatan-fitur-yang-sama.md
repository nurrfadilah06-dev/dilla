# Catatan Fitur yang Sama Fungsinya — SIM-LJI

Tanggal: 2026-12-06

Catatan ini membantu menjawab: **"Fitur mana yang sebenarnya melakukan pekerjaan yang sama?"**
Dibuat dari pemeriksaan `routes/`, `app/Http/Controllers/`, `app/Services/`, `database/migrations/`,
`resources/views/`, dan `docs/`. Catatan ini **tidak mengubah kode aplikasi**.

---

## Ringkasan cepat

| No | Pasangan fitur | Kesimpulan | Singkatnya |
|---|---|---|---|
| 1 | Cicilan utang **manual** vs **otomatis dari pengeluaran** | ✅ **SUDAH DIPERBAIKI** | Sekarang lewat satu `DebtPaymentService` |
| 2 | Absen **web** vs **API** | ✅ **SUDAH DIPERBAIKI** | Penulisan absen lewat `insertClockIn()` / `updateClockOut()` |
| 3 | Upload **attachment generik** vs **komponen lampiran** | ✅ **SUDAH DIPERBAIKI** | Form edit Invoice/Kontrak kini hanya satu UI upload |
| 4 | Penggajian **`/modul/payrolls`** vs **`/penggajian`** | **SAMA**, sudah disatukan | Dua URL, satu logika di `PayrollService` |
| 5 | **Generate batch** & **slip gaji** (dua URL) | **SAMA** | Dua route memanggil satu method yang sama |
| 6 | **`/laporan-laba-rugi`** vs tab Laba/Rugi di `/laporan` | **SAMA**, sudah jadi alias | Halaman lama hanya me-redirect |
| 7 | Master **Utang** vs transaksi **Utang Uang/Barang** | **MIRIP**, beda konteks | Master = pihak, transaksi = pinjaman + cicilan |
| 8 | Tab **`/laporan`** vs halaman **`/piutang`**, **`/utang`**, dll. | **MIRIP**, beda konteks | Analitik vs operasional |
| 9 | Tindak lanjut **mitra** vs **piutang** | **MIRIP**, struktur sama | Field form hampir identik |
| 10 | **Laporan Akhir**: docs vs kode | **SATU fitur, dua definisi** | Docs menyebut status tim, kode merekap karyawan |

Legenda: **SAMA PERSIS** = sama-sama mengubah data yang sama.
**SAMA** = hasilnya sama, tapi lewat jalur/URL berbeda.
**MIRIP** = mirip di permukaan, tapi memang beda kebutuhan bisnis.

## Status perbaikan (6 Des 2026)

Tiga prioritas tinggi sudah dikerjakan dengan pendekatan **"satukan logika, jalur lama jadi alias"**:

| No | Perubahan | File |
|---|---|---|
| 1 | Logika cicilan utang (validasi, saldo, status, audit) dipindahkan ke satu service | `app/Services/DebtPaymentService.php`; `FinanceDebtController.php`; `ModuleController.php` |
| 2 | Penulisan absen masuk/pulang web & API dipanggil dari satu method | `app/Services/Tim1/AttendanceService.php` (`insertClockIn`, `updateClockOut`); `Api/AttendanceApiController.php` |
| 3 | Form edit Invoice/Kontrak hanya menampilkan satu upload; file lama disalin ke tabel `attachments`; URL `modules.file` jadi alias | `resources/views/modules/form.blade.php`; `database/migrations/2026_12_06_000001_import_legacy_attachments.php`; `ModuleController::download()` |

File asli sebelum perubahan ada di `C:\Users\ASUS\AppData\Local\Temp\opencode\sim-lji-backup-20261206\`
(diambil dari `projek-magang-1-main.zip` di folder Downloads).

---

## Penjelasan detail

### 1. Cicilan utang manual vs otomatis — **SAMA PERSIS** ⚠️ prioritas utama

- **Fitur A (manual):** menu pembayaran utang di `/debts/payment`
  → `app/Http/Controllers/FinanceDebtController.php:57` (`storePayment`)
- **Fitur B (otomatis):** tombol **Bayar** pada modul Pengeluaran
  → `app/Http/Controllers/ModuleController.php:1007` (`recordDebtPaymentFromExpense`)

**Yang sama — keduanya melakukan 4 hal ini:**
1. Menambah baris ke tabel `debt_payments`
2. Menambah `paid_amount` dan menghitung ulang `remaining_amount`
3. Mengubah status jadi `Lunas` / `Dibayar Sebagian`
4. Menulis `audit_logs` dengan aksi `payment_recorded`

**Yang beda:**

| Aspek | Manual | Otomatis (dari expense) |
|---|---|---|
| Pemicu | Finance isi form | Expense ber-`debt_id` dibayar |
| Validasi nominal | Ditolak kalau melebihi sisa utang | Dipotong ke sisa utang (`min`) |
| Bukti pembayaran | Wajib diunggah | Tidak ada |
| Metode | Dipilih user | Default `Transfer` |

**Kesimpulan:** Ini duplikat logika keuangan yang benar-benar aktif. Dokumentasi
`docs/tim3-pengeluaran-utang.md:19,64` berjanji "tidak ada input ganda", tetapi kode masih dua.
**Saran:** buat satu helper (mis. `recordDebtPayment()`) lalu panggil dari dua tempat.

---

### 2. Absen masuk/pulang: web vs API — **SAMA, beda kanal**

- **Web:** `routes/web.php:195-204` → `AttendanceService::webClockIn/webClockOut`
  (`app/Services/Tim1/AttendanceService.php:21,133`)
- **API:** `routes/api.php:14-20` → `app/Http/Controllers/Api/AttendanceApiController.php:42`
  (dipakai fingerprint/mobile)

**Yang sama:** menulis tabel `attendances` dan `attendance_clock_events`, menghitung
keterlambatan, mencatat jam masuk/pulang, dan menutup jadwal kerja.

**Yang beda:**

| Aturan | Web | API |
|---|---|---|
| Baris absen sudah ada | Ditolak, suruh hubungi HR | Baris **Alpha** ditimpa jadi check-in |
| Jendela waktu jadwal | Dicek | Tidak dicek |
| Status jalur | Default **nonaktif** (`config/tim1.php:43`) | Jalur produksi resmi |

**Kesimpulan:** Bukan dua menu yang bersaing, tapi dua implementasi dengan perilaku
berbeda. **Saran:** API memanggil method service yang sama dengan web, atau hapus jalur web
kalau sudah dipastikan tidak dipakai.

---

### 3. Upload dokumen Invoice/Kontrak — **SAMA, dua UI di satu halaman**

- **UI 1:** input `attachment` generik → `modules.file`
  (`resources/views/modules/form.blade.php:57-61`)
- **UI 2:** komponen lampiran → `attachments.store`
  (`resources/views/modules/form.blade.php:238-240`,
  `resources/views/components/attachments.blade.php:38`)

**Yang sama:** sama-sama upload PDF/JPG/PNG maks. 10 MB ke `Storage::disk('local')`,
menyimpan nama file, MIME, dan ukuran, serta bisa diunduh privat.

**Yang beda:** UI 1 menyimpan **satu** file langsung di kolom `file_path` baris invoice/kontrak.
UI 2 menyimpan **banyak** file di tabel `attachments` (bisa ada kategori/catatan) dengan izin role.

**Kesimpulan:** Untuk `invoices` dan `contracts`, pengguna melihat **dua kontrol upload untuk
dokumen yang sama**. **Saran:** pilih satu (disarankan `attachments` kalau butuh banyak file).

---

### 4. Penggajian lama vs baru — **SAMA, sudah disatukan**

- **Lama:** `/modul/payrolls/...` → `ModuleController`, workflow di `config/simlji.php:42-64`
  (penyetuju = Finance)
- **Baru:** `/penggajian/...` → `Tim1\PayrollController` + `app/Services/Tim1/PayrollService.php`
  (penyetuju = Direktur, pembayar = Finance, ada rincian `payroll_items`)

**Yang sama:** menyentuh tabel `payrolls` yang sama; membuat draft, edit, ajukan, setujui,
bayar, kembalikan, generate massal, dan slip.

**Kondisi sekarang:** `ModuleController` sudah jadi adapter yang mengalihkan ke controller/
service Tim 1 (`ModuleController.php:499-503, 540-542, 832-865, 903-907`).
Jadi **hanya ada satu perhitungan gaji**, bukan dua.

**Yang masih tersisa:** dua vocabulary status (`Disetujui` vs `Disetujui Direktur`),
dua slug izin (`payrolls` vs `tim1_payroll`, dipetakan di `app/Support/MenuAccess.php:29-47`),
dan method adapter. **Saran:** tandai route lama sebagai deprecated.

---

### 5. Generate batch & slip gaji — **SAMA, dua URL satu fungsi**

| Fungsi | URL lama | URL baru | Implementasi |
|---|---|---|---|
| Generate batch | `POST /modul/payrolls/generate-batch` (`routes/web.php:208`) | `POST /penggajian/generate-batch` (`routes/web.php:294`) | `PayrollService::generateBatch` |
| Slip gaji | `GET /modul/payrolls/{id}/slip` (`routes/web.php:229`) | `GET /penggajian/{payroll}/slip` (`routes/web.php:304`) | `Tim1\PayrollController::slip` |

Keduanya menghasilkan output yang sama persis (adapter ada di `ModuleController.php:2080-2109`).
Beda hanya middleware/izin. **Saran:** pertahankan satu URL, yang lain redirect.

---

### 6. Laporan Laba/Rugi — **SAMA, sudah diperbaiki**

- `/laporan-laba-rugi` → `ProfitLossController` (`app/Http/Controllers/ProfitLossController.php:9-21`)
- tab `?type=laba-rugi` di `/laporan` → `ReportController`

Keduanya dulu punya filter dan tombol cetak terpisah padahal memakai
`ProfitLossReportService` yang sama. Sekarang halaman mandiri **hanya redirect** ke tab,
dengan parameter `start`/`end`/`print` diteruskan agar bookmark lama tetap bekerja.
**Tidak perlu diubah lagi.**

---

### 7. Master Utang vs transaksi utang — **MIRIP, beda konteks**

- **Master:** modul `utang` (kode `UTG-...`), berisi pihak yang kita utangi
  → `config/simlji.php:203-221`
- **Transaksi:** `money_debts` (`UTU-...`) dan `goods_debts` (`UTB-...`), berisi nominal,
  cicilan, dan sisa utang → `database/migrations/2026_12_01_000003_create_debt_tables.php`

**Yang sama:** keduanya merepresentasikan "pihak yang kita utangi".
**Yang beda:** master hanya kontak; transaksi menyimpan uang/barang + cicilan.

**Masalah kecil:** kolom `due_amount` dan `credit_limit` di master **tidak pernah dipakai**
di kode `app/` maupun view ( hanya tampil sebagai format angka). Berisiko dianggap
sumber saldo kedua. **Saran:** hapus atau beri catatan "tidak dipakai".

---

### 8. Tab Laporan vs halaman operasional — **MIRIP, beda konteks**

- Tab `/laporan?type=piutang|utang|karyawan|penjualan` → `ReportController.php:25-35, 312-325`
- Halaman `/piutang` → `ReceivableController`, `/utang` → `DebtHubController`,
  `/penggajian` → `Tim1\PayrollController`

**Yang sama:** angka berasal dari tabel yang sama (`invoices`, `payments`, `money_debts`,
`goods_debts`, `payrolls`, `orders`).

**Yang beda:** halaman khusus bersifat **operasional** (input tindak lanjut, aging, form bayar),
sedangkan tab laporan bersifat **analitik/ekspor** dengan definisi sengaja dibedakan
(nilai ditagihkan ≠ kas diterima ≠ piutang ≠ biaya diakui).

**Kesimpulan:** Ini **bukan duplikat yang harus dihapus**. Yang perlu dijaga adalah
definisi angka agar tidak berbeda antar halaman.

---

### 9. Tindak lanjut mitra vs piutang — **MIRIP, struktur sama**

- `POST /modul/partners/{partner}/tindak-lanjut` → `ModuleController.php:1652-1671`
  (tabel `partner_followups`)
- `POST /piutang/tindak-lanjut/{invoice}` → `ReceivableController.php:145-178`
  (tabel `collection_followups`)

**Yang sama:** field `contacted_at`, `contact_method`, `officer_id/name`, `contact_person`,
`note`, `result`, `next_action_at`, `next_action_note` — Identik.
**Yang beda:** sasaran (mitra vs invoice) dan field tambahan `status_penagihan` di piutang.

**Saran:** bisa dibuat satu komponen/helper "tindak lanjut" bersama. Tidak mendesak.

---

### 10. "Laporan Akhir" — **satu fitur, dua definisi**

- Dokumentasi `docs/tim4-otorisasi-laporan-qa.md:43-46,75` menyebut Laporan Akhir berisi
  status tiap tim, QA, daftar migrasi, kontrak integrasi, dan risiko (dan menyebut
  `config/laporan_akhir.php`, yang **tidak ada** di repo).
- Implementasi `app/Http/Controllers/FinalReportController.php:9-123` actually merekap
  **aktivitas karyawan** (hadir, aktivitas, kunjungan, rata-rata progres).

**Kesimpulan:** Satu menu dengan dua makna. **Saran:** perbarui dokumentasi, atau buat
halaman terpisah kalau rekap status tim memang dibutuhkan.

---

## Fitur yang dulu sama, sudah dibersihkan

| Dulu | Sekarang | Bukti |
|---|---|---|
| Pemasok/Vendor + Rekonsiliasi Bank | Dihapus | `2026_12_03_000006_drop_vendor_rekonsiliasi_bank.php:14-26` |
| Kreditur | Diubah jadi Utang | `2026_12_03_000007_rename_kreditur_to_utang.php:19-27` |
| Rekonsiliasi manual di `payments` | Dihapus | `2026_12_09_000002_drop_payment_reconciliation.php:7-28` |
| Halaman Laba/Rugi mandiri | Jadi alias/tab | `config/otorisasi.php:85-87`, `MenuAccess.php:95` |
| Daftar utang uang & barang terpisah | Digabung ke `/utang` | `ModuleController.php:301-317, 505-509` |

---

## Urutan perbaikan yang disarankan

1. ~~Satukan pencatatan cicilan utang~~ — ✅ selesai 6 Des 2026.
2. ~~Pilih satu upload untuk Invoice/Kontrak~~ — ✅ selesai 6 Des 2026.
3. ~~Satukan implementasi absen web/API~~ — ✅ selesai 6 Des 2026 (penulisan data; aturan bisnis web/API sengaja tetap berbeda).
4. **Bersihkan route/slug legacy payroll** (No. 4 & 5) setelah tidak ada bookmark lama.
5. **Selaraskan dokumentasi Laporan Akhir dengan kode** (No. 10).
6. **Hapus/dokumentasikan field `due_amount` & `credit_limit`** (No. 7).

Catatan: pola `Draft → Ajukan → Setujui → Bayar` yang muncul di pengeluaran, jadwal,
kunjungan, izin/sakit, dan penggajian **bukan duplikat** — itu pola kerja yang sama
dengan pembuat/penyetuju berbeda, jadi tidak perlu disatukan.
