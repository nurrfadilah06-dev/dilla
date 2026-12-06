<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\MenuAccess;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Data demonstrasi SIM-LJI.
 *
 * Seeder ini hanya berjalan pada local/testing/staging dan hanya melakukan
 * upsert pada record yang memiliki kode/email demo khusus. Tidak menghapus
 * atau mereset data lain yang sudah ada.
 */
class DemoDataSeeder extends Seeder
{
    private string $demoPassword = 'password';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing', 'staging'])) {
            $this->command?->warn('DemoDataSeeder dilewati: environment bukan local/testing/staging.');

            return;
        }

        DB::transaction(function (): void {
            $now = now();
            $today = $now->copy()->startOfDay();

            // 1. Karyawan contoh.
            $employeeRows = [
                ['employee_code' => 'DEMO-KRY-001', 'name' => 'Siti Rahmawati', 'email' => 'siti.rahmawati@demo.sim-lji.local', 'phone' => '000000000101', 'department' => 'HR & Umum', 'position' => 'HR Officer', 'employment_status' => 'Tetap', 'join_date' => '2023-02-13', 'base_salary' => 6500000],
                ['employee_code' => 'DEMO-KRY-002', 'name' => 'Andi Pratama', 'email' => 'andi.pratama@demo.sim-lji.local', 'phone' => '000000000102', 'department' => 'Operasional', 'position' => 'Project Manager', 'employment_status' => 'Tetap', 'join_date' => '2022-08-01', 'base_salary' => 9000000],
                ['employee_code' => 'DEMO-KRY-003', 'name' => 'Nurul Aisyah', 'email' => 'nurul.aisyah@demo.sim-lji.local', 'phone' => '000000000103', 'department' => 'Keuangan', 'position' => 'Finance Officer', 'employment_status' => 'Tetap', 'join_date' => '2023-06-05', 'base_salary' => 7000000],
                ['employee_code' => 'DEMO-KRY-004', 'name' => 'Fajar Ramadhan', 'email' => 'fajar.ramadhan@demo.sim-lji.local', 'phone' => '000000000104', 'department' => 'Teknologi Informasi', 'position' => 'Web Developer', 'employment_status' => 'Tetap', 'join_date' => '2024-01-15', 'base_salary' => 8000000],
                ['employee_code' => 'DEMO-KRY-005', 'name' => 'Muhammad Rizky', 'email' => 'muhammad.rizky@demo.sim-lji.local', 'phone' => '000000000105', 'department' => 'Operasional', 'position' => 'Field Technician', 'employment_status' => 'Kontrak', 'join_date' => '2024-04-01', 'base_salary' => 6800000],
                ['employee_code' => 'DEMO-KRY-006', 'name' => 'Dewi Kartika', 'email' => 'dewi.kartika@demo.sim-lji.local', 'phone' => '000000000106', 'department' => 'Administrasi', 'position' => 'Admin Officer', 'employment_status' => 'Tetap', 'join_date' => '2023-11-20', 'base_salary' => 5500000],
                ['employee_code' => 'DEMO-KRY-007', 'name' => 'Ahmad Fauzan', 'email' => 'ahmad.fauzan@demo.sim-lji.local', 'phone' => '000000000107', 'department' => 'Pemasaran', 'position' => 'Account Executive', 'employment_status' => 'Kontrak', 'join_date' => '2025-01-06', 'base_salary' => 7000000],
                ['employee_code' => 'DEMO-KRY-008', 'name' => 'Rina Puspita', 'email' => 'rina.puspita@demo.sim-lji.local', 'phone' => '000000000108', 'department' => 'Operasional', 'position' => 'UI Designer', 'employment_status' => 'Magang', 'join_date' => '2026-08-03', 'base_salary' => 3500000],
            ];

            $employees = [];
            foreach ($employeeRows as $row) {
                $employees[$row['employee_code']] = $this->upsert(
                    'employees',
                    ['employee_code' => $row['employee_code']],
                    $row
                );
            }

            // 2. Akun contoh untuk mencoba hak akses tiap role.
            $demoUsers = [
                ['name' => 'Demo Direktur', 'email' => 'direktur@gmail.com', 'role' => 'director', 'employee_id' => null],
                ['name' => 'Demo HR', 'email' => 'hr@gmail.com', 'role' => 'hr', 'employee_id' => null],
                ['name' => 'Demo Keuangan', 'email' => 'keuangan@gmail.com', 'role' => 'finance', 'employee_id' => null],
                ['name' => 'Demo Operasional', 'email' => 'operasional@gmail.com', 'role' => 'operations', 'employee_id' => null],
                ['name' => 'Demo Karyawan', 'email' => 'staff@gmail.com', 'role' => 'staff', 'employee_id' => $employees['DEMO-KRY-004']],
            ];

            $demoUserIds = [];
            foreach ($demoUsers as $user) {
                $demoUserIds[] = $this->upsert('users', ['email' => $user['email']], $user + [
                    'password' => Hash::make($this->demoPassword),
                    'email_verified_at' => $now,
                    'is_active' => true,
                ]);
            }

            // Upsert di atas melewati model event, jadi hak default peran
            // disinkronkan eksplisit agar akun demo langsung dapat dipakai.
            User::whereIn('id', $demoUserIds)->get()->each(
                fn (User $user) => MenuAccess::syncRoleDefaults($user)
            );

            // 3. Klien contoh.
            $clientRows = [
                ['client_code' => 'DEMO-KLN-001', 'company_name' => 'PT Cakrawala Digital Nusantara', 'contact_name' => 'Rizal Akbar', 'email' => 'rizal@cakrawala-demo.local', 'phone' => '000000000201', 'address' => 'Panakkukang, Makassar, Sulawesi Selatan', 'status' => 'Aktif'],
                ['client_code' => 'DEMO-KLN-002', 'company_name' => 'CV Sulawesi Karya Mandiri', 'contact_name' => 'Maya Salsabila', 'email' => 'maya@sulawesi-karya.invalid', 'phone' => '000000000202', 'address' => 'Rappocini, Makassar, Sulawesi Selatan', 'status' => 'Aktif'],
                ['client_code' => 'DEMO-KLN-003', 'company_name' => 'PT Bahari Logistik Timur', 'contact_name' => 'Arman Saputra', 'email' => 'arman@bahari-logistik.invalid', 'phone' => '000000000203', 'address' => 'Kota Makassar, Sulawesi Selatan', 'status' => 'Aktif'],
                ['client_code' => 'DEMO-KLN-004', 'company_name' => 'Koperasi Sejahtera Bersama', 'contact_name' => 'Indah Permata', 'email' => 'indah@sejahtera-demo.invalid', 'phone' => '000000000204', 'address' => 'Gowa, Sulawesi Selatan', 'status' => 'Prospek'],
                ['client_code' => 'DEMO-KLN-005', 'company_name' => 'PT Pilar Teknologi Indonesia', 'contact_name' => 'Dimas Kurniawan', 'email' => 'dimas@pilar-teknologi.invalid', 'phone' => '000000000205', 'address' => 'Jakarta Selatan, DKI Jakarta', 'status' => 'Aktif'],
                ['client_code' => 'DEMO-KLN-006', 'company_name' => 'CV Mitra Niaga Sejati', 'contact_name' => 'Fitri Handayani', 'email' => 'fitri@mitra-niaga.invalid', 'phone' => '000000000206', 'address' => 'Maros, Sulawesi Selatan', 'status' => 'Nonaktif'],
            ];

            $clients = [];
            foreach ($clientRows as $row) {
                $clients[$row['client_code']] = $this->upsert(
                    'clients',
                    ['client_code' => $row['client_code']],
                    $row
                );
            }

            // 4. Pesanan selama enam bulan agar grafik dashboard terisi.
            $orderRows = [
                ['order_number' => 'DEMO-ORD-2026-001', 'client' => 'DEMO-KLN-001', 'months_ago' => 5, 'day' => 5, 'description' => 'Pengembangan website profil perusahaan (data demonstrasi).', 'quantity' => 1, 'unit_price' => 18500000, 'status' => 'Selesai'],
                ['order_number' => 'DEMO-ORD-2026-002', 'client' => 'DEMO-KLN-002', 'months_ago' => 4, 'day' => 10, 'description' => 'Pemeliharaan aplikasi internal dan dukungan teknis (data demonstrasi).', 'quantity' => 3, 'unit_price' => 3500000, 'status' => 'Selesai'],
                ['order_number' => 'DEMO-ORD-2026-003', 'client' => 'DEMO-KLN-003', 'months_ago' => 4, 'day' => 21, 'description' => 'Implementasi dashboard pemantauan operasional (data demonstrasi).', 'quantity' => 1, 'unit_price' => 27500000, 'status' => 'Selesai'],
                ['order_number' => 'DEMO-ORD-2026-004', 'client' => 'DEMO-KLN-005', 'months_ago' => 3, 'day' => 8, 'description' => 'Pengadaan dan konfigurasi perangkat jaringan (data demonstrasi).', 'quantity' => 5, 'unit_price' => 4200000, 'status' => 'Selesai'],
                ['order_number' => 'DEMO-ORD-2026-005', 'client' => 'DEMO-KLN-001', 'months_ago' => 2, 'day' => 12, 'description' => 'Pembuatan modul laporan dan ekspor data (data demonstrasi).', 'quantity' => 2, 'unit_price' => 7800000, 'status' => 'Selesai'],
                ['order_number' => 'DEMO-ORD-2026-006', 'client' => 'DEMO-KLN-004', 'months_ago' => 2, 'day' => 20, 'description' => 'Analisis kebutuhan sistem informasi koperasi (data demonstrasi).', 'quantity' => 1, 'unit_price' => 9500000, 'status' => 'Penawaran'],
                ['order_number' => 'DEMO-ORD-2026-007', 'client' => 'DEMO-KLN-002', 'months_ago' => 1, 'day' => 7, 'description' => 'Pembaruan antarmuka aplikasi layanan pelanggan (data demonstrasi).', 'quantity' => 1, 'unit_price' => 16500000, 'status' => 'Diproses'],
                ['order_number' => 'DEMO-ORD-2026-008', 'client' => 'DEMO-KLN-005', 'months_ago' => 1, 'day' => 18, 'description' => 'Integrasi API dan sinkronisasi data (data demonstrasi).', 'quantity' => 2, 'unit_price' => 6200000, 'status' => 'Disetujui'],
                ['order_number' => 'DEMO-ORD-2026-009', 'client' => 'DEMO-KLN-003', 'months_ago' => 0, 'day' => 4, 'description' => 'Layanan dukungan infrastruktur TI bulanan (data demonstrasi).', 'quantity' => 1, 'unit_price' => 12500000, 'status' => 'Selesai'],
                ['order_number' => 'DEMO-ORD-2026-010', 'client' => 'DEMO-KLN-001', 'months_ago' => 0, 'day' => 11, 'description' => 'Pengembangan fitur manajemen dokumen (data demonstrasi).', 'quantity' => 1, 'unit_price' => 22000000, 'status' => 'Menunggu'],
            ];

            $orders = [];
            $orderDates = [];
            foreach ($orderRows as $row) {
                $orderDate = $this->monthDate((int) $row['months_ago'], (int) $row['day']);
                $quantity = (float) $row['quantity'];
                $unitPrice = (float) $row['unit_price'];
                $orders[$row['order_number']] = $this->upsert(
                    'orders',
                    ['order_number' => $row['order_number']],
                    [
                        'client_id' => $clients[$row['client']],
                        'order_date' => $orderDate,
                        'description' => $row['description'],
                        'quantity' => $quantity,
                        'unit_price' => $unitPrice,
                        'total_amount' => round($quantity * $unitPrice, 2),
                        'status' => $row['status'],
                    ]
                );
                $orderDates[$row['order_number']] = $orderDate;
                // Item pesanan dibuat di sini (bukan hanya oleh backfill
                // migrasi), karena pada migrate:fresh --seed pesanan baru
                // dibuat setelah migrasi berjalan sehingga backfill tidak
                // melihatnya. Tanpa item ini, rantai produk -> pesanan ->
                // invoice putus pada database yang di-seed dari nol.
                $this->upsert('order_items', ['order_id' => $orders[$row['order_number']]], [
                    'product_id' => null,
                    'product_name' => $row['description'] !== '' ? Str::limit($row['description'], 180, '') : 'Item pesanan',
                    'unit' => null,
                    'quantity' => $quantity > 0 ? $quantity : 1,
                    'unit_price' => $unitPrice,
                    'total' => round($quantity * $unitPrice, 2),
                ]);
            }

            // 4b. Master produk dari layanan yang dipakai pesanan, supaya modul
            // Produk terisi dari sumber yang sama dengan Pemesanan dan item
            // pesanan tertaut ke produk (bukan hanya nama bebas).
            $productRows = [
                ['product_code' => 'DEMO-PRD-001', 'order' => 'DEMO-ORD-2026-001', 'name' => 'Pengembangan Website Profil Perusahaan', 'category' => 'Layanan Digital', 'unit' => 'Paket', 'price' => 18500000, 'description' => 'Pengembangan website profil perusahaan (data demonstrasi).'],
                ['product_code' => 'DEMO-PRD-002', 'order' => 'DEMO-ORD-2026-002', 'name' => 'Pemeliharaan Aplikasi Internal', 'category' => 'Layanan Digital', 'unit' => 'Paket', 'price' => 3500000, 'description' => 'Pemeliharaan aplikasi internal dan dukungan teknis (data demonstrasi).'],
                ['product_code' => 'DEMO-PRD-003', 'order' => 'DEMO-ORD-2026-003', 'name' => 'Implementasi Dashboard Pemantauan', 'category' => 'Layanan Digital', 'unit' => 'Paket', 'price' => 27500000, 'description' => 'Implementasi dashboard pemantauan operasional (data demonstrasi).'],
                ['product_code' => 'DEMO-PRD-004', 'order' => 'DEMO-ORD-2026-004', 'name' => 'Pengadaan dan Konfigurasi Perangkat Jaringan', 'category' => 'Perangkat', 'unit' => 'Paket', 'price' => 4200000, 'description' => 'Pengadaan dan konfigurasi perangkat jaringan (data demonstrasi).'],
                ['product_code' => 'DEMO-PRD-005', 'order' => 'DEMO-ORD-2026-005', 'name' => 'Pembuatan Modul Laporan dan Ekspor Data', 'category' => 'Layanan Digital', 'unit' => 'Paket', 'price' => 7800000, 'description' => 'Pembuatan modul laporan dan ekspor data (data demonstrasi).'],
                ['product_code' => 'DEMO-PRD-006', 'order' => 'DEMO-ORD-2026-006', 'name' => 'Analisis Kebutuhan Sistem Informasi', 'category' => 'Layanan Digital', 'unit' => 'Paket', 'price' => 9500000, 'description' => 'Analisis kebutuhan sistem informasi koperasi (data demonstrasi).'],
                ['product_code' => 'DEMO-PRD-007', 'order' => 'DEMO-ORD-2026-007', 'name' => 'Pembaruan Antarmuka Aplikasi', 'category' => 'Layanan Digital', 'unit' => 'Paket', 'price' => 16500000, 'description' => 'Pembaruan antarmuka aplikasi layanan pelanggan (data demonstrasi).'],
                ['product_code' => 'DEMO-PRD-008', 'order' => 'DEMO-ORD-2026-008', 'name' => 'Integrasi API dan Sinkronisasi Data', 'category' => 'Layanan Digital', 'unit' => 'Paket', 'price' => 6200000, 'description' => 'Integrasi API dan sinkronisasi data (data demonstrasi).'],
                ['product_code' => 'DEMO-PRD-009', 'order' => 'DEMO-ORD-2026-009', 'name' => 'Layanan Dukungan Infrastruktur TI', 'category' => 'Layanan Digital', 'unit' => 'Paket', 'price' => 12500000, 'description' => 'Layanan dukungan infrastruktur TI bulanan (data demonstrasi).'],
                ['product_code' => 'DEMO-PRD-010', 'order' => 'DEMO-ORD-2026-010', 'name' => 'Pengembangan Fitur Manajemen Dokumen', 'category' => 'Layanan Digital', 'unit' => 'Paket', 'price' => 22000000, 'description' => 'Pengembangan fitur manajemen dokumen (data demonstrasi).'],
            ];
            foreach ($productRows as $row) {
                $productId = $this->upsert('products', ['product_code' => $row['product_code']], [
                    'name' => $row['name'],
                    'category' => $row['category'],
                    'unit' => $row['unit'],
                    'price' => $row['price'],
                    'status' => 'Aktif',
                    'description' => $row['description'],
                ]);
                DB::table('order_items')
                    ->where('order_id', $orders[$row['order']])
                    ->update(['product_id' => $productId, 'product_name' => $row['name'], 'updated_at' => now()]);
            }

            // 5. Kontrak, termasuk kontrak yang akan segera berakhir untuk kartu dashboard.
            $contractRows = [
                ['contract_number' => 'DEMO-KTR-001/2026', 'client' => 'DEMO-KLN-001', 'title' => 'Kontrak Pemeliharaan Website', 'start_offset' => -180, 'end_offset' => 15, 'contract_value' => 24000000, 'status' => 'Aktif', 'notes' => 'Contoh kontrak demonstrasi; berakhir dalam sekitar dua minggu.'],
                ['contract_number' => 'DEMO-KTR-002/2026', 'client' => 'DEMO-KLN-002', 'title' => 'Kontrak Dukungan Aplikasi', 'start_offset' => -120, 'end_offset' => 24, 'contract_value' => 18000000, 'status' => 'Aktif', 'notes' => 'Contoh kontrak demonstrasi; perlu ditinjau sebelum perpanjangan.'],
                ['contract_number' => 'DEMO-KTR-003/2026', 'client' => 'DEMO-KLN-003', 'title' => 'Kontrak Implementasi Sistem', 'start_offset' => -60, 'end_offset' => 305, 'contract_value' => 67500000, 'status' => 'Aktif', 'notes' => 'Kontrak aktif contoh.'],
                ['contract_number' => 'DEMO-KTR-004/2026', 'client' => 'DEMO-KLN-005', 'title' => 'Perjanjian Pengadaan Perangkat', 'start_offset' => -30, 'end_offset' => null, 'contract_value' => 21000000, 'status' => 'Draft', 'notes' => 'Draft contoh yang menunggu persetujuan.'],
                ['contract_number' => 'DEMO-KTR-005/2025', 'client' => 'DEMO-KLN-006', 'title' => 'Kontrak Layanan Lama', 'start_offset' => -420, 'end_offset' => -35, 'contract_value' => 12000000, 'status' => 'Berakhir', 'notes' => 'Contoh kontrak yang sudah berakhir.'],
            ];

            foreach ($contractRows as $row) {
                $this->upsert('contracts', ['contract_number' => $row['contract_number']], [
                    'client_id' => $clients[$row['client']],
                    'title' => $row['title'],
                    'start_date' => $today->copy()->addDays($row['start_offset'])->toDateString(),
                    'end_date' => $row['end_offset'] === null ? null : $today->copy()->addDays($row['end_offset'])->toDateString(),
                    'contract_value' => $row['contract_value'],
                    'status' => $row['status'],
                    'notes' => $row['notes'],
                    'file_path' => null,
                    'file_name' => null,
                    'file_mime' => null,
                    'file_size' => null,
                ]);
            }

            // 6. Inventaris dan legalitas.
            // Master Kategori Aset dipakai dropdown form aset, supaya
            // kategori tidak lagi diketik bebas.
            $assetCategoryRows = [
                ['name' => 'Perangkat IT', 'description' => 'Laptop, komputer, dan perangkat TI lainnya (data demonstrasi).'],
                ['name' => 'Peralatan Kantor', 'description' => 'Printer, proyektor, dan peralatan kantor (data demonstrasi).'],
                ['name' => 'Jaringan', 'description' => 'Router, switch, dan perangkat jaringan (data demonstrasi).'],
                ['name' => 'Furnitur', 'description' => 'Meja, kursi, dan furnitur kantor (data demonstrasi).'],
            ];
            $assetCategories = [];
            foreach ($assetCategoryRows as $row) {
                $assetCategories[$row['name']] = $this->upsert('asset_categories', ['name' => $row['name']], $row + ['is_active' => true]);
            }

            $assetRows = [
                ['asset_code' => 'DEMO-AST-001', 'name' => 'Laptop Operasional 01', 'category' => 'Perangkat IT', 'acquisition_date' => '2024-02-12', 'acquisition_cost' => 12500000, 'asset_condition' => 'Baik', 'assigned_to' => 'Fajar Ramadhan', 'status' => 'Dipakai'],
                ['asset_code' => 'DEMO-AST-002', 'name' => 'Laptop Operasional 02', 'category' => 'Perangkat IT', 'acquisition_date' => '2024-04-18', 'acquisition_cost' => 11800000, 'asset_condition' => 'Baik', 'assigned_to' => 'Rina Puspita', 'status' => 'Dipakai'],
                ['asset_code' => 'DEMO-AST-003', 'name' => 'Printer Kantor', 'category' => 'Peralatan Kantor', 'acquisition_date' => '2023-08-10', 'acquisition_cost' => 3200000, 'asset_condition' => 'Perlu Perbaikan', 'assigned_to' => 'Dewi Kartika', 'status' => 'Dipakai'],
                ['asset_code' => 'DEMO-AST-004', 'name' => 'Router Utama', 'category' => 'Jaringan', 'acquisition_date' => '2025-01-20', 'acquisition_cost' => 4500000, 'asset_condition' => 'Baik', 'assigned_to' => 'Muhammad Rizky', 'status' => 'Dipakai'],
                ['asset_code' => 'DEMO-AST-005', 'name' => 'Proyektor Ruang Rapat', 'category' => 'Peralatan Kantor', 'acquisition_date' => '2023-10-04', 'acquisition_cost' => 6800000, 'asset_condition' => 'Baik', 'assigned_to' => null, 'status' => 'Tersedia'],
                ['asset_code' => 'DEMO-AST-006', 'name' => 'Switch Jaringan 24 Port', 'category' => 'Jaringan', 'acquisition_date' => '2024-07-15', 'acquisition_cost' => 5600000, 'asset_condition' => 'Baik', 'assigned_to' => 'Muhammad Rizky', 'status' => 'Dipakai'],
                ['asset_code' => 'DEMO-AST-007', 'name' => 'Kursi Kerja Ergonomis', 'category' => 'Furnitur', 'acquisition_date' => '2022-11-01', 'acquisition_cost' => 1750000, 'asset_condition' => 'Rusak', 'assigned_to' => null, 'status' => 'Dihapuskan'],
            ];
            foreach ($assetRows as $row) {
                $this->upsert('assets', ['asset_code' => $row['asset_code']], $row + [
                    'asset_category_id' => $assetCategories[$row['category']] ?? null,
                ]);
            }

            $legalRows = [
                ['document_name' => 'DEMO - Nomor Induk Berusaha', 'document_number' => 'DEMO-NIB-2026-001', 'issuer' => 'OSS (contoh)', 'issued_at' => $today->copy()->subYears(2)->toDateString(), 'expires_at' => $today->copy()->addYears(2)->toDateString(), 'status' => 'Berlaku', 'notes' => 'Data demonstrasi, bukan dokumen legal perusahaan.'],
                ['document_name' => 'DEMO - Sertifikat Standar', 'document_number' => 'DEMO-STD-2026-002', 'issuer' => 'Instansi penerbit (contoh)', 'issued_at' => $today->copy()->subYear()->toDateString(), 'expires_at' => $today->copy()->addDays(20)->toDateString(), 'status' => 'Segera Berakhir', 'notes' => 'Data demonstrasi untuk contoh pengingat masa berlaku.'],
                ['document_name' => 'DEMO - Perjanjian Sewa Kantor', 'document_number' => 'DEMO-SEWA-2025-003', 'issuer' => 'Pihak penyedia (contoh)', 'issued_at' => $today->copy()->subYears(2)->toDateString(), 'expires_at' => $today->copy()->subDays(30)->toDateString(), 'status' => 'Kedaluwarsa', 'notes' => 'Data demonstrasi untuk contoh status kedaluwarsa.'],
                ['document_name' => 'DEMO - Dokumen Kebijakan Internal', 'document_number' => 'DEMO-POL-2026-004', 'issuer' => 'Manajemen (contoh)', 'issued_at' => $today->copy()->subMonths(4)->toDateString(), 'expires_at' => null, 'status' => 'Berlaku', 'notes' => 'Contoh dokumen internal tanpa tanggal kedaluwarsa.'],
            ];
            foreach ($legalRows as $row) {
                $this->upsert('legal_documents', ['document_number' => $row['document_number']], $row + [
                    'file_path' => null,
                    'file_name' => null,
                    'file_mime' => null,
                    'file_size' => null,
                ]);
            }

            // 7. Invoice yang terhubung dengan klien dan pesanan contoh.
            $invoiceRows = [
                ['invoice_number' => 'DEMO-INV-001/2026', 'order' => 'DEMO-ORD-2026-001', 'client' => 'DEMO-KLN-001', 'months_ago' => 5, 'subtotal' => 18500000, 'tax' => 2035000, 'status' => 'Lunas'],
                ['invoice_number' => 'DEMO-INV-002/2026', 'order' => 'DEMO-ORD-2026-002', 'client' => 'DEMO-KLN-002', 'months_ago' => 4, 'subtotal' => 10500000, 'tax' => 1155000, 'status' => 'Lunas'],
                ['invoice_number' => 'DEMO-INV-003/2026', 'order' => 'DEMO-ORD-2026-003', 'client' => 'DEMO-KLN-003', 'months_ago' => 4, 'subtotal' => 27500000, 'tax' => 3025000, 'status' => 'Lunas'],
                ['invoice_number' => 'DEMO-INV-004/2026', 'order' => 'DEMO-ORD-2026-004', 'client' => 'DEMO-KLN-005', 'months_ago' => 3, 'subtotal' => 21000000, 'tax' => 2310000, 'status' => 'Lunas'],
                ['invoice_number' => 'DEMO-INV-005/2026', 'order' => 'DEMO-ORD-2026-005', 'client' => 'DEMO-KLN-001', 'months_ago' => 2, 'subtotal' => 15600000, 'tax' => 1716000, 'status' => 'Jatuh Tempo'],
                ['invoice_number' => 'DEMO-INV-006/2026', 'order' => 'DEMO-ORD-2026-007', 'client' => 'DEMO-KLN-002', 'months_ago' => 1, 'subtotal' => 16500000, 'tax' => 1815000, 'status' => 'Jatuh Tempo'],
                ['invoice_number' => 'DEMO-INV-007/2026', 'order' => 'DEMO-ORD-2026-009', 'client' => 'DEMO-KLN-003', 'months_ago' => 0, 'subtotal' => 12500000, 'tax' => 1375000, 'status' => 'Terkirim'],
                ['invoice_number' => 'DEMO-INV-008/2026', 'order' => 'DEMO-ORD-2026-010', 'client' => 'DEMO-KLN-001', 'months_ago' => 0, 'subtotal' => 22000000, 'tax' => 2420000, 'status' => 'Draft'],
            ];
            $invoices = [];
            foreach ($invoiceRows as $row) {
                $issueDate = $this->dateFrom($orderDates[$row['order']], 2);
                $isPaid = $row['status'] === 'Lunas';
                $invoices[$row['invoice_number']] = $this->upsert('invoices', ['invoice_number' => $row['invoice_number']], [
                    'client_id' => $clients[$row['client']],
                    'order_id' => $orders[$row['order']],
                    'issue_date' => $issueDate,
                    'due_date' => $this->dateFrom($issueDate, 14),
                    'subtotal' => $row['subtotal'],
                    'tax_amount' => $row['tax'],
                    'total_amount' => $row['subtotal'] + $row['tax'],
                    'status' => $row['status'],
                    'paid_at' => $isPaid ? $this->dateFrom($issueDate, 10) : null,
                    'file_path' => null,
                    'file_name' => null,
                    'file_mime' => null,
                    'file_size' => null,
                ]);
            }

            // 7b. Pembayaran tercatat untuk invoice yang lunas, supaya label
            // Lunas selalu didukung catatan pembayaran (jumlah terbayar =
            // total tagihan, sisa 0). Tanpa baris ini, Terbayar/Lunas
            // tampil Rp 0 di modul Invoice, Pembayaran, dan Piutang.
            $adminId = DB::table('users')->where('email', 'admin@gmail.com')->value('id');
            $paidInvoices = DB::table('invoices')
                ->whereIn('invoice_number', ['DEMO-INV-001/2026', 'DEMO-INV-002/2026', 'DEMO-INV-003/2026', 'DEMO-INV-004/2026'])
                ->orderBy('invoice_number')
                ->get(['id', 'invoice_number', 'total_amount', 'paid_at']);
            foreach ($paidInvoices as $index => $invoice) {
                $this->upsert('payments', ['payment_number' => sprintf('DEMO-PAY-%03d/2026', $index + 1)], [
                    'invoice_id' => $invoice->id,
                    'payment_date' => $invoice->paid_at ?? $today->toDateString(),
                    'amount' => (float) $invoice->total_amount,
                    'payment_method' => 'Transfer',
                    'reference' => 'DEMO-TRF-' . sprintf('%03d', $index + 1),
                    'notes' => 'Pelunasan demo untuk ' . $invoice->invoice_number . ' (data demonstrasi).',
                    'recorded_by' => $adminId,
                    'payment_type' => 'Pelunasan',
                    'is_dp' => false,
                ]);
                DB::table('invoices')->where('id', $invoice->id)->update([
                    'amount_paid' => (float) $invoice->total_amount,
                    'status' => 'Lunas',
                    'paid_at' => $invoice->paid_at,
                    'updated_at' => now(),
                ]);
            }

            // 7c. Rincian invoice dari item pesanan, supaya invoice menampilkan
            // produk yang sama dengan pesanan asalnya.
            foreach ($invoices as $invoiceId) {
                $orderId = DB::table('invoices')->where('id', $invoiceId)->value('order_id');
                if (! $orderId) {
                    continue;
                }
                foreach (DB::table('order_items')->where('order_id', $orderId)->get() as $item) {
                    $this->upsert('invoice_items', [
                        'invoice_id' => $invoiceId,
                        'product_id' => $item->product_id,
                        'product_name' => $item->product_name,
                    ], [
                        'order_item_id' => $item->id,
                        'item_type' => 'Produk',
                        'description' => null,
                        'unit' => $item->unit,
                        'quantity' => (float) $item->quantity,
                        'unit_price' => (float) $item->unit_price,
                        'discount' => 0,
                        'total' => (float) $item->total,
                    ]);
                }
            }

            // 8a. Master kategori pengeluaran dari sumber yang sama dengan yang
            // dipakai modul Pengeluaran, supaya master tidak kosong padahal
            // pengeluaran menampilkan nama kategori.
            $categoryRows = [
                ['name' => 'Operasional Kantor', 'description' => 'Biaya operasional kantor sehari-hari (data demonstrasi).'],
                ['name' => 'Transportasi', 'description' => 'Biaya transportasi dan perjalanan (data demonstrasi).'],
                ['name' => 'Infrastruktur TI', 'description' => 'Biaya infrastruktur dan perangkat TI (data demonstrasi).'],
                ['name' => 'Langganan Software', 'description' => 'Biaya langganan perangkat lunak (data demonstrasi).'],
                ['name' => 'Pemeliharaan', 'description' => 'Biaya pemeliharaan perangkat dan fasilitas (data demonstrasi).'],
                ['name' => 'Konsumsi Rapat', 'description' => 'Biaya konsumsi rapat dan koordinasi (data demonstrasi).'],
                ['name' => 'Perjalanan Dinas', 'description' => 'Biaya perjalanan dinas (data demonstrasi).'],
                ['name' => 'Pelatihan', 'description' => 'Biaya pelatihan internal (data demonstrasi).'],
            ];
            $categories = [];
            foreach ($categoryRows as $row) {
                $categories[$row['name']] = $this->upsert('expense_categories', ['name' => $row['name']], $row + ['is_active' => true]);
            }

            // 8. Pengeluaran, termasuk status yang tampil pada dashboard dan laporan.
            $expenseRows = [
                ['expense_number' => 'DEMO-EXP-001/2026', 'days_ago' => 2, 'category' => 'Operasional Kantor', 'description' => 'Pembelian alat tulis kantor (data demonstrasi).', 'amount' => 1250000, 'payment_method' => 'Transfer', 'status' => 'Menunggu Persetujuan'],
                ['expense_number' => 'DEMO-EXP-002/2026', 'days_ago' => 4, 'category' => 'Transportasi', 'description' => 'Transportasi kunjungan klien (data demonstrasi).', 'amount' => 850000, 'payment_method' => 'Tunai', 'status' => 'Draft'],
                ['expense_number' => 'DEMO-EXP-003/2026', 'days_ago' => 7, 'category' => 'Infrastruktur TI', 'description' => 'Pembelian kabel dan perangkat jaringan (data demonstrasi).', 'amount' => 2750000, 'payment_method' => 'Transfer', 'status' => 'Disetujui'],
                ['expense_number' => 'DEMO-EXP-004/2026', 'days_ago' => 11, 'category' => 'Langganan Software', 'description' => 'Perpanjangan lisensi software kerja (data demonstrasi).', 'amount' => 1800000, 'payment_method' => 'Kartu', 'status' => 'Dibayar'],
                ['expense_number' => 'DEMO-EXP-005/2026', 'days_ago' => 15, 'category' => 'Pemeliharaan', 'description' => 'Pemeliharaan perangkat kantor (data demonstrasi).', 'amount' => 2200000, 'payment_method' => 'Transfer', 'status' => 'Disetujui'],
                ['expense_number' => 'DEMO-EXP-006/2026', 'days_ago' => 21, 'category' => 'Konsumsi Rapat', 'description' => 'Konsumsi rapat koordinasi (data demonstrasi).', 'amount' => 675000, 'payment_method' => 'Tunai', 'status' => 'Dibayar'],
                ['expense_number' => 'DEMO-EXP-007/2026', 'days_ago' => 35, 'category' => 'Perjalanan Dinas', 'description' => 'Perjalanan dinas tim operasional (data demonstrasi).', 'amount' => 3400000, 'payment_method' => 'Transfer', 'status' => 'Dibayar'],
                ['expense_number' => 'DEMO-EXP-008/2026', 'days_ago' => 46, 'category' => 'Pelatihan', 'description' => 'Pelatihan internal tim (data demonstrasi).', 'amount' => 1500000, 'payment_method' => 'Transfer', 'status' => 'Dibatalkan'],
            ];
            foreach ($expenseRows as $row) {
                $this->upsert('expenses', ['expense_number' => $row['expense_number']], [
                    'expense_date' => $today->copy()->subDays($row['days_ago'])->toDateString(),
                    'expense_category_id' => $categories[$row['category']] ?? null,
                    'category' => $row['category'],
                    'description' => $row['description'],
                    'amount' => $row['amount'],
                    'payment_method' => $row['payment_method'],
                    'status' => $row['status'],
                ]);
            }

            // 9. Riwayat absensi bulan berjalan, hanya untuk karyawan demo.
            $day = $today->copy()->startOfMonth();
            while ($day->lte($today)) {
                if ($day->isWeekday()) {
                    foreach (array_values($employees) as $index => $employeeId) {
                        $pattern = ((int) $day->format('j') + $index) % 17;
                        $status = match (true) {
                            $pattern === 0 => 'Izin',
                            $pattern === 1 => 'Sakit',
                            $pattern === 2 => 'Terlambat',
                            $pattern === 3 => 'Alpha',
                            default => 'Hadir',
                        };
                        $isAbsent = in_array($status, ['Izin', 'Sakit', 'Alpha'], true);
                        $checkOutPending = $day->isSameDay($today)
                            && now()->lt($today->copy()->setTime(17, 2));

                        $this->upsert('attendances', [
                            'employee_id' => $employeeId,
                            'attendance_date' => $day->toDateString(),
                        ], [
                            'check_in' => $isAbsent ? null : ($status === 'Terlambat' ? '09:12:00' : '08:05:00'),
                            'check_out' => $isAbsent || $checkOutPending ? null : '17:02:00',
                            'status' => $status,
                            'notes' => $status === 'Hadir' ? null : 'Contoh catatan absensi demonstrasi.',
                        ]);
                    }
                }

                $day->addDay();
            }

            // 10. Aktivitas tim yang menunjukkan variasi progres dan status.
            $activityRows = [
                ['employee' => 'DEMO-KRY-001', 'days_ago' => 1, 'title' => 'Pembaruan data administrasi karyawan', 'description' => 'Memeriksa dan memperbarui data administrasi karyawan contoh.', 'progress' => 100, 'status' => 'Selesai'],
                ['employee' => 'DEMO-KRY-001', 'days_ago' => 3, 'title' => 'Penyusunan jadwal evaluasi bulanan', 'description' => 'Menyusun jadwal evaluasi dan kebutuhan tim.', 'progress' => 65, 'status' => 'Proses'],
                ['employee' => 'DEMO-KRY-002', 'days_ago' => 2, 'title' => 'Koordinasi proyek klien', 'description' => 'Koordinasi pekerjaan dan pembagian tugas tim proyek.', 'progress' => 75, 'status' => 'Proses'],
                ['employee' => 'DEMO-KRY-002', 'days_ago' => 8, 'title' => 'Pemeriksaan hasil pekerjaan lapangan', 'description' => 'Pemeriksaan hasil pekerjaan operasional.', 'progress' => 100, 'status' => 'Selesai'],
                ['employee' => 'DEMO-KRY-003', 'days_ago' => 1, 'title' => 'Verifikasi invoice demonstrasi', 'description' => 'Mencocokkan catatan invoice dan status pembayaran contoh.', 'progress' => 80, 'status' => 'Proses'],
                ['employee' => 'DEMO-KRY-003', 'days_ago' => 6, 'title' => 'Pemeriksaan pengeluaran bulanan', 'description' => 'Meninjau bukti dan kategori pengeluaran contoh.', 'progress' => 100, 'status' => 'Selesai'],
                ['employee' => 'DEMO-KRY-004', 'days_ago' => 1, 'title' => 'Pengembangan modul dashboard', 'description' => 'Melanjutkan pengembangan komponen dashboard aplikasi.', 'progress' => 70, 'status' => 'Proses'],
                ['employee' => 'DEMO-KRY-004', 'days_ago' => 5, 'title' => 'Perbaikan validasi formulir', 'description' => 'Melakukan pengujian validasi formulir pada aplikasi.', 'progress' => 100, 'status' => 'Selesai'],
                ['employee' => 'DEMO-KRY-005', 'days_ago' => 2, 'title' => 'Pengecekan perangkat jaringan', 'description' => 'Pemeriksaan perangkat jaringan pada lokasi kerja contoh.', 'progress' => 45, 'status' => 'Proses'],
                ['employee' => 'DEMO-KRY-006', 'days_ago' => 4, 'title' => 'Digitalisasi arsip dokumen', 'description' => 'Mengelompokkan arsip administrasi contoh.', 'progress' => 30, 'status' => 'Proses'],
                ['employee' => 'DEMO-KRY-007', 'days_ago' => 3, 'title' => 'Tindak lanjut calon klien', 'description' => 'Menyiapkan tindak lanjut penawaran layanan contoh.', 'progress' => 20, 'status' => 'Belum Dimulai'],
                ['employee' => 'DEMO-KRY-008', 'days_ago' => 1, 'title' => 'Penyempurnaan desain antarmuka', 'description' => 'Merapikan komponen antarmuka dan konsistensi tampilan.', 'progress' => 55, 'status' => 'Proses'],
                ['employee' => 'DEMO-KRY-008', 'days_ago' => 9, 'title' => 'Review desain halaman login', 'description' => 'Mengumpulkan dan menerapkan masukan desain.', 'progress' => 100, 'status' => 'Selesai'],
            ];
            foreach ($activityRows as $index => $row) {
                $identity = [
                    'employee_id' => $employees[$row['employee']],
                    'title' => '[DEMO] '.$row['title'],
                ];
                $this->upsert('activities', $identity, [
                    'activity_date' => $today->copy()->subDays($row['days_ago'])->toDateString(),
                    'description' => $row['description'],
                    'progress' => $row['progress'],
                    'status' => $row['status'],
                ]);
            }

            // 11. Penggajian untuk tiga periode terakhir.
            foreach ($employeeRows as $employeeRow) {
                $employeeId = $employees[$employeeRow['employee_code']];
                for ($monthsAgo = 2; $monthsAgo >= 0; $monthsAgo--) {
                    $periodDate = $now->copy()->subMonthsNoOverflow($monthsAgo);
                    $period = $periodDate->format('Y-m');
                    $basic = (float) $employeeRow['base_salary'];
                    $allowance = $monthsAgo === 0 ? 350000 : 500000;
                    $deduction = $monthsAgo === 0 ? 0 : 100000;
                    $status = $monthsAgo === 0 ? 'Disetujui' : 'Dibayar';
                    $this->upsert('payrolls', [
                        'employee_id' => $employeeId,
                        'payroll_period' => $period,
                    ], [
                        'basic_salary' => $basic,
                        'allowance' => $allowance,
                        'deduction' => $deduction,
                        'net_salary' => $basic + $allowance - $deduction,
                        'status' => $status,
                        'paid_at' => $monthsAgo === 0 ? null : $periodDate->copy()->endOfMonth()->toDateString(),
                    ]);
                }
            }

            // 12. Hari libur nasional demo (tanggal tetap) supaya daftar hari
            // libur di Pengaturan tidak kosong dan perhitungan kehadiran
            // mengenalinya. Form tambah hari libur tetap tersedia untuk
            // libur tambahan/cuti bersama.
            foreach ([
                ['holiday_date' => '2026-01-01', 'description' => 'Tahun Baru Masehi'],
                ['holiday_date' => '2026-05-01', 'description' => 'Hari Buruh Internasional'],
                ['holiday_date' => '2026-06-01', 'description' => 'Hari Lahir Pancasila'],
                ['holiday_date' => '2026-08-17', 'description' => 'Hari Kemerdekaan Republik Indonesia'],
                ['holiday_date' => '2026-12-25', 'description' => 'Hari Raya Natal'],
            ] as $holiday) {
                $this->upsert('company_holidays', ['holiday_date' => $holiday['holiday_date']], $holiday);
            }

            // 13. Utang demo: satu jatuh tempo (menunjukkan perhitungan status
            // otomatis dari tanggal jatuh tempo) dan satu dibayar sebagian.
            // Status 'Jatuh Tempo' di bawah konsisten dengan yang dihasilkan
            // perintah debts:mark-overdue untuk utang yang lewat jatuh tempo
            // dan masih bersisa.
            $this->upsert('money_debts', ['debt_number' => 'DEMO-UTU-001/2026'], [
                'creditor' => 'CV Dana Bersama (contoh)',
                'principal' => 12000000,
                'transaction_date' => $today->copy()->subDays(40)->toDateString(),
                'due_date' => $today->copy()->subDays(10)->toDateString(),
                'paid_amount' => 0,
                'remaining_amount' => 12000000,
                'status' => 'Jatuh Tempo',
                'purpose' => 'Pinjaman operasional (data demonstrasi).',
                'requested_by' => $adminId,
            ]);
            $partialDebtId = $this->upsert('money_debts', ['debt_number' => 'DEMO-UTU-002/2026'], [
                'creditor' => 'Bank Demo Sejahtera (contoh)',
                'principal' => 20000000,
                'transaction_date' => $today->copy()->subDays(20)->toDateString(),
                'due_date' => $today->copy()->addDays(30)->toDateString(),
                'paid_amount' => 5000000,
                'remaining_amount' => 15000000,
                'status' => 'Dibayar Sebagian',
                'purpose' => 'Pembelian perangkat (data demonstrasi).',
                'requested_by' => $adminId,
            ]);
            $this->upsert('debt_payments', [
                'money_debt_id' => $partialDebtId,
                'payment_date' => $today->copy()->subDays(5)->toDateString(),
                'amount' => 5000000,
            ], [
                'method' => 'Transfer',
                'note' => 'Cicilan pertama (data demonstrasi).',
                'recorded_by' => $adminId,
            ]);

            // 14. Jadwal kerja, mitra, dan laporan kunjungan contoh untuk
            // modul yang sebelumnya kosong: Jadwal Kerja, Persetujuan
            // Jadwal (membaca tabel yang sama dengan Jadwal Kerja),
            // Mitra Kerja Sama, dan Laporan Kunjungan. Tanggal memakai
            // offset dari hari ini supaya kalender bulan berjalan terisi
            // dan ringkasan menunggu/disetujui cocok dengan datanya.
            $userIds = [];
            foreach (['admin@gmail.com', 'direktur@gmail.com', 'hr@gmail.com', 'keuangan@gmail.com', 'operasional@gmail.com', 'staff@gmail.com'] as $email) {
                $userIds[$email] = DB::table('users')->where('email', $email)->value('id');
            }
            $hrUserId = $userIds['hr@gmail.com'];
            $opsUserId = $userIds['operasional@gmail.com'];
            $staffUserId = $userIds['staff@gmail.com'];
            $directorUserId = $userIds['direktur@gmail.com'];
            $dayDate = fn (int $offset): string => $today->copy()->addDays($offset)->toDateString();
            $dayTime = fn (int $offset, string $time): string => $today->copy()->addDays($offset)->toDateString().' '.$time;

            $scheduleRows = [
                ['employee' => 'DEMO-KRY-004', 'offset' => 1, 'start' => '18:00:00', 'end' => '21:00:00', 'kind' => 'request', 'status' => 'Menunggu Persetujuan', 'work_type' => 'Lembur Pengembangan', 'reason' => 'Melanjutkan pengembangan modul dashboard yang tenggatnya awal minggu depan.', 'location' => 'Kantor PT LJI, Makassar', 'responsible' => 'Andi Pratama', 'requested_by' => $staffUserId, 'submitted' => 0, 'approved_by' => null, 'approved' => null, 'reviewed_by' => null, 'reviewed' => null, 'rejection' => null, 'cancelled_by' => null, 'cancelled' => null, 'cancel_reason' => null],
                ['employee' => 'DEMO-KRY-005', 'offset' => 4, 'start' => '08:00:00', 'end' => '16:00:00', 'kind' => 'request', 'status' => 'Disetujui', 'work_type' => 'Kunjungan Lapangan', 'reason' => 'Instalasi perangkat jaringan di lokasi PT Bahari Logistik Timur.', 'location' => 'PT Bahari Logistik Timur, Makassar', 'responsible' => 'Andi Pratama', 'requested_by' => $opsUserId, 'submitted' => -1, 'approved_by' => $adminId, 'approved' => 0, 'reviewed_by' => null, 'reviewed' => null, 'rejection' => null, 'cancelled_by' => null, 'cancelled' => null, 'cancel_reason' => null],
                ['employee' => 'DEMO-KRY-002', 'offset' => 5, 'start' => '09:00:00', 'end' => '12:00:00', 'kind' => 'admin', 'status' => 'Disetujui', 'work_type' => 'Rapat Koordinasi Proyek', 'reason' => 'Koordinasi mingguan tim proyek dengan klien.', 'location' => 'Ruang Rapat PT LJI', 'responsible' => 'Andi Pratama', 'requested_by' => $hrUserId, 'submitted' => -2, 'approved_by' => $adminId, 'approved' => -1, 'reviewed_by' => null, 'reviewed' => null, 'rejection' => null, 'cancelled_by' => null, 'cancelled' => null, 'cancel_reason' => null],
                ['employee' => 'DEMO-KRY-008', 'offset' => -1, 'start' => '08:00:00', 'end' => '17:00:00', 'kind' => 'request', 'status' => 'Selesai', 'work_type' => 'Kerja Remote Desain', 'reason' => 'Penyempurnaan desain antarmuka aplikasi layanan pelanggan.', 'location' => 'Remote (rumah)', 'responsible' => 'Andi Pratama', 'requested_by' => $hrUserId, 'submitted' => -3, 'approved_by' => $adminId, 'approved' => -2, 'reviewed_by' => null, 'reviewed' => null, 'rejection' => null, 'cancelled_by' => null, 'cancelled' => null, 'cancel_reason' => null],
                ['employee' => 'DEMO-KRY-007', 'offset' => 6, 'start' => '10:00:00', 'end' => '12:00:00', 'kind' => 'request', 'status' => 'Ditolak', 'work_type' => 'Presentasi Penawaran', 'reason' => 'Presentasi penawaran layanan ke Koperasi Sejahtera Bersama.', 'location' => 'Koperasi Sejahtera Bersama, Gowa', 'responsible' => 'Ahmad Fauzan', 'requested_by' => $opsUserId, 'submitted' => -1, 'approved_by' => null, 'approved' => null, 'reviewed_by' => $adminId, 'reviewed' => 0, 'rejection' => 'Jadwal bentrok dengan kunjungan lapangan tim operasional. Silakan ajukan tanggal lain.', 'cancelled_by' => null, 'cancelled' => null, 'cancel_reason' => null],
                ['employee' => 'DEMO-KRY-006', 'offset' => 7, 'start' => '13:00:00', 'end' => '17:00:00', 'kind' => 'request', 'status' => 'Draft', 'work_type' => 'Lembur Administrasi', 'reason' => 'Digitalisasi arsip dokumen administrasi.', 'location' => 'Kantor PT LJI, Makassar', 'responsible' => 'Dewi Kartika', 'requested_by' => $hrUserId, 'submitted' => null, 'approved_by' => null, 'approved' => null, 'reviewed_by' => null, 'reviewed' => null, 'rejection' => null, 'cancelled_by' => null, 'cancelled' => null, 'cancel_reason' => null],
                ['employee' => 'DEMO-KRY-003', 'offset' => 8, 'start' => '08:00:00', 'end' => '17:00:00', 'kind' => 'request', 'status' => 'Dibatalkan', 'work_type' => 'Verifikasi Keuangan', 'reason' => 'Memeriksa invoice dan pengeluaran akhir bulan.', 'location' => 'Kantor PT LJI, Makassar', 'responsible' => 'Nurul Aisyah', 'requested_by' => $hrUserId, 'submitted' => -1, 'approved_by' => null, 'approved' => null, 'reviewed_by' => null, 'reviewed' => null, 'rejection' => null, 'cancelled_by' => $hrUserId, 'cancelled' => 0, 'cancel_reason' => 'Dijadwalkan ulang ke minggu berikutnya karena ada pemeriksaan internal.'],
            ];
            foreach ($scheduleRows as $row) {
                $this->upsert('employee_work_schedules', [
                    'employee_id' => $employees[$row['employee']],
                    'schedule_date' => $dayDate($row['offset']),
                    'start_at' => $dayTime($row['offset'], $row['start']),
                ], [
                    'end_at' => $dayTime($row['offset'], $row['end']),
                    'kind' => $row['kind'],
                    'status' => $row['status'],
                    'work_type' => $row['work_type'],
                    'reason' => $row['reason'],
                    'location' => $row['location'],
                    'responsible_person' => $row['responsible'],
                    'notes' => 'Contoh jadwal kerja demonstrasi.',
                    'requested_by' => $row['requested_by'],
                    'submitted_at' => $row['submitted'] === null ? null : $dayTime($row['submitted'], '09:00:00'),
                    'approved_by' => $row['approved_by'],
                    'approved_at' => $row['approved'] === null ? null : $dayTime($row['approved'], '10:00:00'),
                    'reviewed_by' => $row['reviewed_by'],
                    'reviewed_at' => $row['reviewed'] === null ? null : $dayTime($row['reviewed'], '11:00:00'),
                    'rejection_reason' => $row['rejection'],
                    'cancelled_by' => $row['cancelled_by'],
                    'cancelled_at' => $row['cancelled'] === null ? null : $dayTime($row['cancelled'], '12:00:00'),
                    'cancel_reason' => $row['cancel_reason'],
                ]);
            }

            // 14b. Mitra kerja sama contoh: dua aktif, satu calon mitra,
            // satu berakhir; satu mitra juga pemasok dan satu tertaut ke
            // klien yang sudah ada supaya relasi Mitra <-> Klien terisi.
            $partnerRows = [
                ['partner_code' => 'DEMO-MTR-001', 'name' => 'PT Solusi Jaringan Nusantara', 'type' => 'Teknologi', 'contact_name' => 'Budi Santoso', 'email' => 'budi@solusi-jaringan-demo.local', 'phone' => '000000000301', 'address' => 'Panakkukang, Makassar, Sulawesi Selatan', 'npwp' => '00.000.000.0-000.000', 'start' => '2026-01-15', 'end' => '2026-12-31', 'internal_pic' => 'Andi Pratama', 'client' => 'DEMO-KLN-001', 'is_vendor' => false, 'is_creditor' => false, 'status' => 'Aktif', 'notes' => 'Mitra teknologi untuk implementasi jaringan (data demonstrasi).'],
                ['partner_code' => 'DEMO-MTR-002', 'name' => 'CV Karya Bersama Printing', 'type' => 'Jasa', 'contact_name' => 'Siti Aminah', 'email' => 'siti@karya-bersama-demo.local', 'phone' => '000000000302', 'address' => 'Rappocini, Makassar, Sulawesi Selatan', 'npwp' => null, 'start' => '2026-03-01', 'end' => '2027-02-28', 'internal_pic' => 'Dewi Kartika', 'client' => null, 'is_vendor' => false, 'is_creditor' => false, 'status' => 'Aktif', 'notes' => 'Mitra jasa percetakan dan kebutuhan kantor (data demonstrasi).'],
                ['partner_code' => 'DEMO-MTR-003', 'name' => 'Universitas Hasanuddin', 'type' => 'Pendidikan', 'contact_name' => 'Dr. Ahmad Yani', 'email' => 'ahmad.yani@unhas-demo.local', 'phone' => '000000000303', 'address' => 'Tamalanrea, Makassar, Sulawesi Selatan', 'npwp' => null, 'start' => null, 'end' => null, 'internal_pic' => 'Siti Rahmawati', 'client' => null, 'is_vendor' => false, 'is_creditor' => false, 'status' => 'Calon Mitra', 'notes' => 'Calon mitra pendidikan; penjajakan kerja sama magang (data demonstrasi).'],
                ['partner_code' => 'DEMO-MTR-004', 'name' => 'PT Global Sarana Teknologi', 'type' => 'Produk', 'contact_name' => 'Hendra Gunawan', 'email' => 'hendra@global-sarana-demo.local', 'phone' => '000000000304', 'address' => 'Jakarta Selatan, DKI Jakarta', 'npwp' => '00.000.000.0-000.001', 'start' => '2025-06-01', 'end' => '2026-06-30', 'internal_pic' => 'Andi Pratama', 'client' => 'DEMO-KLN-005', 'is_vendor' => true, 'is_creditor' => false, 'status' => 'Berakhir', 'notes' => 'Mitra produk yang masa kerja samanya sudah berakhir; juga pemasok perangkat (data demonstrasi).'],
            ];
            foreach ($partnerRows as $row) {
                $this->upsert('partners', ['partner_code' => $row['partner_code']], [
                    'name' => $row['name'],
                    'type' => $row['type'],
                    'contact_name' => $row['contact_name'],
                    'email' => $row['email'],
                    'phone' => $row['phone'],
                    'address' => $row['address'],
                    'npwp' => $row['npwp'],
                    'start_date' => $row['start'],
                    'end_date' => $row['end'],
                    'internal_pic' => $row['internal_pic'],
                    'client_id' => $row['client'] === null ? null : $clients[$row['client']],
                    'is_vendor' => $row['is_vendor'],
                    'is_creditor' => $row['is_creditor'],
                    'status' => $row['status'],
                    'notes' => $row['notes'],
                ]);
            }

            // 14c. Laporan kunjungan contoh ke klien dan mitra yang sudah
            // ada; status bervariasi (Diajukan, Disetujui, Perlu Revisi,
            // Ditolak, Draft) supaya ringkasan di halaman terisi. Titik
            // GPS memakai koordinat sekitar Makassar (data demonstrasi).
            $visitRows = [
                ['user' => $staffUserId, 'employee' => 'DEMO-KRY-004', 'offset' => -1, 'time' => '10:00:00', 'visited' => 'Rizal Akbar', 'company' => 'PT Cakrawala Digital Nusantara', 'phone' => '000000000201', 'title' => 'Kunjungan koordinasi pengembangan website', 'purpose' => 'Koordinasi lanjutan pengembangan website profil perusahaan.', 'result' => 'Disepakati revisi halaman layanan dan jadwal serah terima.', 'discussion' => 'Klien meminta penambahan halaman portofolio dan perbaikan tampilan di ponsel.', 'follow_up' => 'Kirim draf revisi paling lambat 5 Desember 2026.', 'lat' => -5.1390, 'lng' => 119.4445, 'status' => 'Disetujui', 'reviewed_by' => $opsUserId, 'reviewed' => 0, 'review_note' => null, 'submitted' => -1],
                ['user' => $staffUserId, 'employee' => 'DEMO-KRY-004', 'offset' => 0, 'time' => '09:00:00', 'visited' => 'Arman Saputra', 'company' => 'PT Bahari Logistik Timur', 'phone' => '000000000203', 'title' => 'Survei lokasi instalasi perangkat jaringan', 'purpose' => 'Survei lokasi dan kebutuhan instalasi perangkat jaringan.', 'result' => 'Lokasi siap; dibutuhkan 2 unit switch dan 40 meter kabel.', 'discussion' => 'Ruang server sudah tersedia; jalur kabel melewati plafon lantai satu.', 'follow_up' => 'Siapkan perangkat sebelum kunjungan instalasi 7 Desember 2026.', 'lat' => -5.1523, 'lng' => 119.4210, 'status' => 'Diajukan', 'reviewed_by' => null, 'reviewed' => null, 'review_note' => null, 'submitted' => 0],
                ['user' => $opsUserId, 'employee' => 'DEMO-KRY-005', 'offset' => -5, 'time' => '13:00:00', 'visited' => 'Maya Salsabila', 'company' => 'CV Sulawesi Karya Mandiri', 'phone' => '000000000202', 'title' => 'Tindak lanjut pemeliharaan aplikasi internal', 'purpose' => 'Menindaklanjuti pemeliharaan aplikasi internal dan dukungan teknis.', 'result' => 'Ditemukan 2 bug minor; dijadwalkan perbaikan minggu depan.', 'discussion' => 'Bug pada ekspor laporan dan tampilan daftar pengguna.', 'follow_up' => 'Perbaiki bug dan uji ulang bersama pengguna.', 'lat' => -5.1612, 'lng' => 119.4350, 'status' => 'Disetujui', 'reviewed_by' => $hrUserId, 'reviewed' => -4, 'review_note' => null, 'submitted' => -5],
                ['user' => $opsUserId, 'employee' => 'DEMO-KRY-007', 'offset' => -7, 'time' => '10:30:00', 'visited' => 'Indah Permata', 'company' => 'Koperasi Sejahtera Bersama', 'phone' => '000000000204', 'title' => 'Presentasi analisis kebutuhan sistem informasi', 'purpose' => 'Mempresentasikan hasil analisis kebutuhan sistem informasi koperasi.', 'result' => 'Koperasi meminta penawaran tertulis sebelum memutuskan.', 'discussion' => 'Koperasi membutuhkan modul simpan pinjam dan laporan anggota.', 'follow_up' => 'Kirim penawaran tertulis paling lambat 5 Desember 2026.', 'lat' => -5.1310, 'lng' => 119.4100, 'status' => 'Perlu Revisi', 'reviewed_by' => $directorUserId, 'reviewed' => -6, 'review_note' => 'Lengkapi hasil diskusi dan rencana tindak lanjut sebelum diajukan ulang.', 'submitted' => -7],
                ['user' => $hrUserId, 'employee' => 'DEMO-KRY-006', 'offset' => -8, 'time' => '14:00:00', 'visited' => 'Dimas Kurniawan', 'company' => 'PT Pilar Teknologi Indonesia', 'phone' => '000000000205', 'title' => 'Pengiriman perangkat dan konfigurasi awal', 'purpose' => 'Mengantar perangkat dan melakukan konfigurasi awal di lokasi klien.', 'result' => 'Perangkat terpasang; konfigurasi belum selesai karena akses jaringan belum siap.', 'discussion' => 'Akses jaringan dari pihak klien dijadwalkan minggu depan.', 'follow_up' => 'Jadwalkan kunjungan lanjutan setelah akses jaringan siap.', 'lat' => -5.1488, 'lng' => 119.4500, 'status' => 'Ditolak', 'reviewed_by' => $opsUserId, 'reviewed' => -7, 'review_note' => 'Laporan tidak sesuai format kunjungan; mohon ajukan ulang dengan foto lokasi.', 'submitted' => -8],
                ['user' => $hrUserId, 'employee' => 'DEMO-KRY-008', 'offset' => -2, 'time' => '11:00:00', 'visited' => 'Budi Santoso', 'company' => 'PT Solusi Jaringan Nusantara', 'phone' => '000000000301', 'title' => 'Koordinasi jadwal implementasi dashboard', 'purpose' => 'Koordinasi jadwal implementasi dashboard pemantauan operasional.', 'result' => 'Jadwal implementasi disepakati mulai 8 Desember 2026.', 'discussion' => 'Mitra menyiapkan tim dan akses ke lingkungan pengujian.', 'follow_up' => 'Konfirmasi ulang jadwal sehari sebelum pelaksanaan.', 'lat' => -5.1555, 'lng' => 119.4280, 'status' => 'Draft', 'reviewed_by' => null, 'reviewed' => null, 'review_note' => null, 'submitted' => null],
            ];
            foreach ($visitRows as $row) {
                $this->upsert('activity_reports', [
                    'user_id' => $row['user'],
                    'report_date' => $dayDate($row['offset']),
                    'visited_name' => $row['visited'],
                ], [
                    'employee_id' => $employees[$row['employee']],
                    'activity_id' => null,
                    'report_type' => 'kunjungan',
                    'title' => $row['title'],
                    'visit_time' => $row['time'],
                    'company_name' => $row['company'],
                    'phone' => $row['phone'],
                    'purpose' => $row['purpose'],
                    'result' => $row['result'],
                    'discussion' => $row['discussion'],
                    'follow_up' => $row['follow_up'],
                    'notes' => 'Laporan kunjungan contoh (data demonstrasi).',
                    'latitude' => $row['lat'],
                    'longitude' => $row['lng'],
                    'location_accuracy_m' => 15,
                    'location_recorded_at' => $dayTime($row['offset'], $row['time']),
                    'location_source' => 'gps',
                    'status' => $row['status'],
                    'reviewed_by' => $row['reviewed_by'],
                    'reviewed_at' => $row['reviewed'] === null ? null : $dayTime($row['reviewed'], '14:00:00'),
                    'review_note' => $row['review_note'],
                    'submitted_at' => $row['submitted'] === null ? null : $dayTime($row['submitted'], '16:00:00'),
                ]);
            }

            // 15. Perancangan sistem contoh (PRD Modul Perancang Sistem):
            // 5 proyek dengan penugasan akses mengikuti skenario PRD —
            // User A (staff@gmail.com) mengakses Perancangan 1, 2, 3;
            // User B (operasional@gmail.com) mengakses Perancangan 3, 4, 5;
            // keduanya berkolaborasi pada Perancangan 3. Super Admin
            // melihat semuanya. Sertakan contoh file desain dan backup.
            $designRows = [
                ['title' => 'Aplikasi Layanan Pelanggan PT Cakrawala Digital', 'client' => 'PT Cakrawala Digital Nusantara — Rizal Akbar', 'modules' => [
                    ['name' => 'Manajemen Tiket Layanan', 'description' => 'Buat, lacak, dan tutup tiket keluhan pelanggan.'],
                    ['name' => 'Basis Pengetahuan', 'description' => 'Artikel bantuan yang dapat dicari pelanggan.'],
                    ['name' => 'Laporan Kepuasan', 'description' => 'Survei kepuasan dan rekap bulanan.'],
                ], 'spec' => 'Aplikasi web layanan pelanggan: pelanggan membuat tiket, tim support menindaklanjuti, dan manajemen memantau SLA. Teknologi: Laravel + MySQL.'],
                ['title' => 'Sistem Inventaris Gudang CV Sulawesi Karya Mandiri', 'client' => 'CV Sulawesi Karya Mandiri — Maya Salsabila', 'modules' => [
                    ['name' => 'Stok Barang', 'description' => 'Pencatatan stok masuk, keluar, dan opname.'],
                    ['name' => 'Peringatan Stok Minimum', 'description' => 'Notifikasi saat stok di bawah batas.'],
                ], 'spec' => 'Sistem inventaris gudang dengan pencatatan stok real-time dan laporan opname bulanan.'],
                ['title' => 'Aplikasi Kasir & Stok Koperasi Sejahtera Bersama', 'client' => 'Koperasi Sejahtera Bersama — Indah Permata', 'modules' => [
                    ['name' => 'Kasir', 'description' => 'Transaksi penjualan dan cetak struk.'],
                    ['name' => 'Simpan Pinjam', 'description' => 'Pencatatan simpanan dan pinjaman anggota.'],
                    ['name' => 'Laporan Anggota', 'description' => 'Laporan transaksi dan SHU per anggota.'],
                ], 'spec' => 'Aplikasi kasir dan stok untuk koperasi, termasuk modul simpan pinjam anggota.'],
                ['title' => 'Portal Pendaftaran Pelatihan PT Pilar Teknologi', 'client' => 'PT Pilar Teknologi Indonesia — Dimas Kurniawan', 'modules' => [
                    ['name' => 'Katalog Pelatihan', 'description' => 'Daftar pelatihan, jadwal, dan kuota peserta.'],
                    ['name' => 'Pendaftaran & Pembayaran', 'description' => 'Pendaftaran peserta dan konfirmasi pembayaran.'],
                    ['name' => 'Sertifikat', 'description' => 'Penerbitan sertifikat digital setelah pelatihan.'],
                ], 'spec' => 'Portal pendaftaran pelatihan daring dengan pembayaran dan sertifikat digital.'],
                ['title' => 'Sistem Penjadwalan Teknisi PT Bahari Logistik Timur', 'client' => 'PT Bahari Logistik Timur — Arman Saputra', 'modules' => [
                    ['name' => 'Jadwal Teknisi', 'description' => 'Penjadwalan kunjungan teknisi ke lokasi klien.'],
                    ['name' => 'Pelacakan Kunjungan', 'description' => 'Check-in lokasi dan laporan hasil kunjungan.'],
                ], 'spec' => 'Sistem penjadwalan teknisi lapangan dengan pelacakan kunjungan dan laporan hasil.'],
            ];
            $designIds = [];
            foreach ($designRows as $i => $row) {
                $designIds[$i + 1] = $this->upsert('system_designs', [
                    'title' => $row['title'],
                ], [
                    'client_info' => $row['client'],
                    'modules' => json_encode($row['modules']),
                    'specifications' => $row['spec'],
                    'created_by' => $adminId,
                ]);
            }
            $designAssignments = [
                1 => [$staffUserId],
                2 => [$staffUserId],
                3 => [$staffUserId, $opsUserId],
                4 => [$opsUserId],
                5 => [$opsUserId],
            ];
            foreach ($designAssignments as $number => $ids) {
                $ids[] = $adminId;
                foreach (array_unique(array_filter($ids)) as $userId) {
                    DB::table('system_design_user')->insertOrIgnore([
                        'system_design_id' => $designIds[$number],
                        'user_id' => $userId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
            $seedDesignFile = function (int $designId, string $kind, array $values) use ($now): void {
                $identity = ['system_design_id' => $designId, 'kind' => $kind];
                if (! empty($values['original_name'])) {
                    $identity['original_name'] = $values['original_name'];
                } elseif (! empty($values['external_url'])) {
                    $identity['external_url'] = $values['external_url'];
                }
                $exists = DB::table('system_design_files')->where($identity)->exists();
                if (! $exists) {
                    DB::table('system_design_files')->insert($identity + $values + [
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            };
            // Contoh aset Perancangan 1: tautan Figma, satu file PDF contoh,
            // dan backup berupa tautan repositori Git berversi.
            $seedDesignFile($designIds[1], 'design', [
                'file_path' => null,
                'original_name' => null,
                'mime' => null,
                'size' => null,
                'external_url' => 'https://www.figma.com/design/demo-layanan-pelanggan',
                'version' => null,
                'release_notes' => null,
                'uploaded_by' => $staffUserId,
            ]);
            $demoPdfPath = 'system-designs/' . $designIds[1] . '/contoh-desain-layanan-pelanggan.pdf';
            if (! Storage::disk('local')->exists($demoPdfPath)) {
                Storage::disk('local')->put($demoPdfPath, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R >>\nendobj\n4 0 obj\n<< /Length 44 >>\nstream\nBT /F1 24 Tf 100 700 Td (Contoh Desain) Tj ET\nendstream\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n");
            }
            $seedDesignFile($designIds[1], 'design', [
                'file_path' => $demoPdfPath,
                'original_name' => 'contoh-desain-layanan-pelanggan.pdf',
                'mime' => 'application/pdf',
                'size' => Storage::disk('local')->size($demoPdfPath),
                'external_url' => null,
                'version' => null,
                'release_notes' => null,
                'uploaded_by' => $staffUserId,
            ]);
            $seedDesignFile($designIds[1], 'backup', [
                'file_path' => null,
                'original_name' => null,
                'mime' => null,
                'size' => null,
                'external_url' => 'https://github.com/demo/layanan-pelanggan',
                'version' => 'v1.0.0',
                'release_notes' => 'Rilis awal — modul tiket layanan dan basis pengetahuan selesai.',
                'uploaded_by' => $opsUserId,
            ]);
            // Contoh aset Perancangan 3: tautan Figma dan satu arsip zip contoh.
            $seedDesignFile($designIds[3], 'design', [
                'file_path' => null,
                'original_name' => null,
                'mime' => null,
                'size' => null,
                'external_url' => 'https://www.figma.com/design/demo-kasir-koperasi',
                'version' => null,
                'release_notes' => null,
                'uploaded_by' => $opsUserId,
            ]);
            $demoZipPath = 'system-designs/' . $designIds[3] . '/contoh-source-code-kasir.zip';
            if (! Storage::disk('local')->exists($demoZipPath)) {
                $tmpZip = tempnam(sys_get_temp_dir(), 'demo-zip');
                $zip = new \ZipArchive();
                $zip->open($tmpZip, \ZipArchive::OVERWRITE);
                $zip->addFromString('README.txt', "Contoh arsip source code (data demonstrasi).\n");
                $zip->close();
                Storage::disk('local')->put($demoZipPath, file_get_contents($tmpZip));
                @unlink($tmpZip);
            }
            $seedDesignFile($designIds[3], 'backup', [
                'file_path' => $demoZipPath,
                'original_name' => 'contoh-source-code-kasir.zip',
                'mime' => 'application/zip',
                'size' => Storage::disk('local')->size($demoZipPath),
                'external_url' => null,
                'version' => 'v0.9.0',
                'release_notes' => 'Paket demo — modul kasir dan simpan pinjam.',
                'uploaded_by' => $staffUserId,
            ]);

            $this->command?->info('Data dummy SIM-LJI berhasil dibuat/diperbarui tanpa menghapus data lain.');
        });
    }

    /** Upsert berdasarkan identitas stabil dan kembalikan primary key. */
    private function upsert(string $table, array $identity, array $values): int
    {
        $existingId = DB::table($table)->where($identity)->value('id');
        $attributes = $values + ['updated_at' => now()];

        if ($existingId !== null) {
            DB::table($table)->where('id', $existingId)->update($attributes);

            return (int) $existingId;
        }

        return (int) DB::table($table)->insertGetId($identity + $attributes + ['created_at' => now()]);
    }

    private function monthDate(int $monthsAgo, int $day): string
    {
        return now()->copy()->subMonthsNoOverflow($monthsAgo)->startOfMonth()->addDays($day - 1)->toDateString();
    }

    private function dateFrom(string $date, int $days): string
    {
        return Carbon::parse($date)->addDays($days)->toDateString();
    }
}
