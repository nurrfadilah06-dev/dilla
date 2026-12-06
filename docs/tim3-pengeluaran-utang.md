# TIM 3 — Pengeluaran, Keuangan & Utang

Dokumen serah terima implementasi revisi Tim 3 sesuai `Dokumen Revisi & Pembagian Tugas SIM-LJI`.

## Ringkasan fitur

### A. Pengeluaran perusahaan
- Nomor pengeluaran otomatis dan alur `Draft → Menunggu Persetujuan → Disetujui → Dibayar` dipertahankan.
- Field baru: kategori yang dikelola (`expense_categories`), nama barang/jasa, penanggung jawab/pemohon, penerima/vendor lewat `payment_note`, akun/kas/rekening, nomor referensi/bukti, status kewajiban (`Dibayar Langsung`/`Diutang`), status pembayaran, serta lampiran bukti privat.
- Kategori dapat ditambahkan pengguna berwenang melalui menu **Kategori Pengeluaran** tanpa mengubah kode.
- Nama kategori hasil relasi disalin ke kolom `category` agar laporan laba/rugi lama tetap berjalan.
- Status persetujuan (`status`) dipisahkan dari status pembayaran (`payment_status`). Persetujuan mencatat `approved_by`/`approved_at`; pembayaran mencatat `paid_by`, `paid_at`, metode, referensi, akun, dan keterangan.

### B. Utang uang & utang barang
- Menu **Utang Uang** (`money_debts`) dan **Utang Barang** (`goods_debts`) dengan nomor otomatis `UTU-YYYY-NNN` / `UTB-YYYY-NNN`.
- Utang uang: kreditur, pokok, tanggal transaksi, jatuh tempo, tujuan, bukti, cicilan, sisa, status.
- Utang barang: pemasok, nama barang, spesifikasi, satuan, kuantitas, harga/unit, total nilai (dihitung server), tanggal diterima, jatuh tempo, bukti penerimaan, status penerimaan dan status pembayaran terpisah.
- Barang diterima belum dibayar dicatat sebagai kewajiban, bukan pengeluaran tunai.
- Setiap pembayaran/cicilan menjadi baris **transaksi terpisah** di `debt_payments` dan memperbarui `paid_amount`, `remaining_amount`, dan status secara transaksional.
- Status: `Belum Dibayar`, `Dibayar Sebagian`, `Lunas`, `Jatuh Tempo`, `Dibatalkan`.

### C. Pertanggungjawaban, otorisasi & audit
- `requested_by`, `approved_by`, `paid_by`, dan `recorded_by` dicatat untuk menelusuri pengaju/penyetuju/pembayar.
- Bukti transaksi disimpan privat di `storage/app/private/expenses` dan `storage/app/private/debts`; unduhan melalui route berizin.
- Catatan keuangan tidak bisa dihapus; koreksi menggunakan alur pembatalan/pengembalian dengan `audit_logs`.
- Akses di periksa di backend: `finance`/`super_admin` untuk pembayaran utang; `operations` hanya membuat/mengajukan pengeluaran.

## Migration baru
- `2026_12_01_000001_create_expense_categories_table.php`
- `2026_12_01_000002_add_finance_details_to_expenses_table.php`
- `2026_12_01_000003_create_debt_tables.php`
- `2026_12_01_000004_add_expense_recipient_pic_and_debt_link.php`

Migration lama tidak diubah. Jalankan `php artisan migrate`.

## File yang diubah/ditambah
- `config/simlji.php` — modul `expense_categories`, `money_debts`, `goods_debts`; perluasan field `expenses`.
- `app/Http/Controllers/ModuleController.php` — relasi, filter, actor, approval/payment details, penomoran, upload, computed total, daftar unduhan & pengecualian hapus.
- `app/Http/Controllers/FinanceDebtController.php` (baru) — form & penyimpanan cicilan/pelunasan, bukti, audit.
- `routes/web.php` — `debts.payment.create`, `debts.payment.store`, `debts.payment.file`.
- `resources/views/layouts/app.blade.php` — menu Kategori Pengeluaran, Utang Uang, Utang Barang.
- `resources/views/modules/index.blade.php` — label relasi kategori & aksi Bayar/Cicil.
- `resources/views/debts/payment.blade.php` (baru) — form pembayaran utang.
- `resources/views/modules/index.blade.php` — aksi Bayar/Cicil dan modal pembatalan transaksi dibayar.
- `routes/web.php` — route pembayaran utang dan pembatalan (`modules.cancel`).
- `resources/css/app.css` — warna status baru.
- `tests/Feature/Team3FinanceTest.php` (baru) — pengujian Tim 3.

## Hasil pengujian
`php artisan test` → **62 passed, 410 assertions** (sebelum Tim 3: 51 passed, 329 assertions; 11 pengujian khusus Tim 3).

Skenario yang diuji:
- kategori dikelola & dibatasi peran;
- pengeluaran menyimpan kategori, penanggung jawab, dan kewajiban;
- submit → approve → bayar mencatat penyetuju, pembayar, referensi, dan audit;
- nomor otomatis utang uang/barang dan sisa kewajiban;
- cicilan sebagian sampai lunas, transaksi terpisah, dan validasi kelebihan bayar;
- total nilai utang barang dihitung server-side;
- bukti disimpan privat dan unduhan hanya untuk `finance`/`super_admin`.

## Penutupan gap hasil audit dokumen
- **Penerima pembayaran/vendor** → kolom & field `recipient` ditambahkan.
- **Penanggung jawab** → kolom & field `pic_name` ditambahkan (terpisah dari `requested_by` yang mencatat pengaju).
- **Pengeluaran `Diutang`** → saat disetujui, sistem otomatis membuat catatan utang uang (tanpa `item_name`) atau utang barang (ada `item_name`), lalu menghubungkannya lewat `debt_module`/`debt_id`. Saat dibayar, pembayaran utang terkait otomatis dicatat, sehingga tidak ada input ganda.
- **Koreksi transaksi sudah dibayar** → aksi **Batalkan** dengan alasan wajib, status menjadi `Dibatalkan`, catatan utang terkait juga dibatalkan, dan seluruh perubahan tercatat di `audit_logs` tanpa menghapus riwayat.

## Catatan/risiko terbuka
- Status `Jatuh Tempo` belum diubah otomatis oleh scheduler; saat ini masih dapat dipilih/dikelola manual.
- Lampiran utang belum mendukung banyak file per transaksi (satu bukti per pembayaran).
- **Integrasi Tim 4 sudah tersedia:** menu `expenses`, `expense_categories`, `money_debts`, dan `goods_debts` terdaftar di katalog `config/otorisasi.php`. Aksi Bayar/Cicil, Batalkan, dan Unduh Bukti diperiksa backend melalui `MenuAccess::allowsAction()` pada `ModuleController` dan `FinanceDebtController`. Hak default mengikuti peran lama; Admin dapat menyesuaikan per akun melalui menu **Manajemen Otorisasi**. Lihat `docs/tim4-otorisasi-laporan-qa.md`.
- Laporan terpadu pengeluaran/utang sudah tersedia di menu **Laporan Terpadu** (Tim 4) dan memakai status transaksi yang sama; `Laporan Laba/Rugi` existing tidak diubah agar tidak terjadi penghitungan ganda.
