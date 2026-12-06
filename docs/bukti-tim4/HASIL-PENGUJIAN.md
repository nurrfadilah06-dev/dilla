# Hasil Pengujian UI Tim 4

Tanggal: 2026-12-02
Aplikasi: `http://127.0.0.1:8000`
Database: SQLite demo terpisah (`demo.sqlite`), bukan database produksi.
Browser: Google Chrome headless (Playwright).

## Hasil otomatis

```text
php artisan test
Tests: 71 passed (456 assertions)
```

Tim 4:

```text
php artisan test --filter=Team4AuthorizationTest
Tests: 9 passed (46 assertions)
```

## Skenario UI yang dijalankan

| No | Skenario | Hasil |
|---|---|---|
| 1 | Login Super Admin dan membuka dashboard | 200 / Lulus |
| 2 | Membuka Manajemen Otorisasi | 200 / Lulus |
| 3 | Membuka form hak akses akun Demo Keuangan | 200 / Lulus |
| 4 | Mencabut `menu:clients` dari Demo Keuangan lalu menyimpan | Berhasil, pesan sukses muncul |
| 5 | Login Finance: menu Data Klien hilang dari sidebar | Lulus |
| 6 | Finance membuka `/modul/clients` langsung | 403 / Lulus (ditolak backend) |
| 7 | Finance membuka `/laporan` | 200 / Lulus |
| 8 | Finance membuka Manajemen Otorisasi | Menu tidak tampil |
| 9 | Super Admin membuka Laporan Terpadu | 200 / Lulus |
| 10 | Super Admin membuka Laporan Piutang | 200 / Lulus |
| 11 | Super Admin membuka Rancangan Sistem | 200 / Lulus |
| 12 | Super Admin membuka Laporan Akhir | 200 / Lulus |
| 13 | Ekspor CSV laporan | 200, `text/csv; charset=UTF-8` |
| 14 | Hak akses Demo Keuangan dikembalikan setelah pengujian | Berhasil |

## Bukti visual

Buka `docs/bukti-tim4/index.html` di browser untuk melihat seluruh tangkapan layar.

File:
- `01-dashboard-super-admin.png`
- `02-manajemen-otorisasi-daftar.png`
- `03-atur-hak-akses-keuangan.png`
- `04-laporan-terpadu.png`
- `05-laporan-piutang.png`
- `06-rancangan-sistem.png`
- `07-laporan-akhir.png`
- `08-dashboard-finance.png`
- `09-finance-akses-ditolak.png`
- `10-laporan-sebagai-finance.png`

## Catatan

- Console error yang tercatat: satu 404 favicon dan satu 403 dari skenario uji akses langsung. Keduanya bukan kegagalan aplikasi.
- Pengujian memakai database demo agar data pengguna tidak berubah.
- Modul Tim 1 dan Tim 2 belum selesai sehingga QA end-to-end penuh belum dinyatakan lulus.