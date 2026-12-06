# SIM-LJI — Repositori Review Gabungan Tim 3 + Tim 4

Repo ini adalah **salinan review** dari:
`nurfadilahhndyni-glitch/sim-lji-revisi-tim-3`

Tujuannya agar hasil Revisi **Tim 3** dan **Tim 4** bisa diperiksa dulu tanpa mengubah repositori utama. Repo asli tidak tersentuh.

## Isi revisi

### Tim 3 — Pengeluaran, Keuangan & Utang
- Kategori pengeluaran yang dapat dikelola.
- Pengeluaran dengan penanggung jawab, penerima/vendor, metode, status kewajiban, dan bukti privat.
- Utang uang dan utang barang dengan nomor otomatis.
- Pembayaran/cicilan utang sebagai transaksi terpisah dan perhitungan sisa.
- Pembatalan transaksi dengan alasan dan audit trail.
- Dokumentasi: `docs/tim3-pengeluaran-utang.md`.

### Tim 4 — Otorisasi, Rancangan Sistem, Laporan & QA
- **Manajemen Otorisasi per akun**: centang menu dan tindakan, default-deny, pemeriksaan backend.
- Sidebar mengikuti hak akses akun.
- Audit trail perubahan hak akses.
- Menu **Rancangan Sistem**.
- Menu **Laporan Terpadu** + ekspor CSV.
- Menu **Laporan Akhir**.
- Integrasi hak akses untuk seluruh modul Tim 3.
- Dokumentasi: `docs/tim4-otorisasi-laporan-qa.md`.
- Bukti pengujian: `docs/bukti-tim4/`.

## Hasil pengujian

```text
php artisan test
71 passed, 456 assertions
```

Uji UI juga dilakukan:
- akun finance yang hak menu Klien-nya dicabut tidak melihat menu Klien;
- URL langsung `/modul/clients` ditolak **403**;
- laporan, rancangan sistem, dan laporan akhir tetap dapat dibuka sesuai izin.

Screenshot: buka folder **`docs/bukti-tim4/`**. Untuk galeri lokal, buka `docs/bukti-tim4/index.html` setelah clone.

## Cara menjalankan

```bash
composer install
cp .env.example .env
php artisan key:generate
# sesuaikan database pada .env
php artisan migrate --seed
npm install
npm run build
php artisan serve
```

Akun demo (setelah `--seed`):
- Super Admin: `admin@sim-lji.local` / `ChangeMe!2026`
- Finance: `keuangan@demo.sim-lji.local` / `DemoSIMLJI#2026`

## Setelah disetujui

1. Merge perubahan ke proyek utama.
2. Jalankan migration baru:
   ```bash
   php artisan migrate
   php artisan optimize:clear
   npm run build
   ```
3. Buka **Manajemen Otorisasi** sebagai Super Admin dan periksa hak tiap akun.

## Catatan

- Repo ini adalah **fork** dari repo asli, sehingga riwayat Git dan perubahan Tim 3 tetap terbaca.
- Modul Tim 1 dan Tim 2 belum selesai; QA end-to-end penuh belum dinyatakan lulus.
- Jangan merge sebelum hasil dicek dan disetujui pemilik proyek.