<?php

/*
|--------------------------------------------------------------------------
| Katalog Otorisasi Terpusat
|--------------------------------------------------------------------------
|
| Seluruh menu dan tindakan penting didaftarkan di sini. Halaman Manajemen
| Otorisasi, sidebar, dan pemeriksaan backend membaca katalog yang sama agar
| penambahan menu baru tidak perlu mengubah daftar checkbox di banyak tempat.
|
| Modul baru cukup ditambahkan pada config/simlji.php. Selama slug modul
| memiliki "table" dan "title", modul tersebut otomatis masuk katalog. Jika
| perlu kelompok/aksi khusus, tambahkan entri pada "modules" di bawah.
|
*/

return [
    'super_role' => 'super_admin',

    'groups' => [
        'hr' => ['label' => 'HR & Absensi', 'order' => 10],
        'mitra' => ['label' => 'Mitra & Klien', 'order' => 20],
        'penjualan' => ['label' => 'Penjualan & Kontrak', 'order' => 30],
        'keuangan' => ['label' => 'Keuangan, Pengeluaran & Utang', 'order' => 40],
        'operasional' => ['label' => 'Operasional & Aset', 'order' => 50],
        'laporan' => ['label' => 'Laporan & Analisis', 'order' => 60],
        'sistem' => ['label' => 'Rancangan & Pengaturan Sistem', 'order' => 70],
    ],

    /*
    | Kelompok menu untuk setiap modul. Modul yang tidak terdaftar otomatis
    | masuk kelompok "operasional" agar tetap dapat diotorisasi.
    */
    'modules' => [
        'employees' => ['group' => 'hr', 'icon' => '♙'],
        'attendances' => ['group' => 'hr', 'icon' => '◷'],
        'payrolls' => ['group' => 'hr', 'icon' => 'Rp'],
        'activities' => ['group' => 'hr', 'icon' => '☷'],
        'clients' => ['group' => 'mitra', 'icon' => '♧'],
        // Slug ini disiapkan untuk modul mitra. Begitu config/simlji.php memuat
        // "partners", menu otomatis muncul di katalog tanpa ubah kode.
        'partners' => ['group' => 'mitra', 'icon' => '♢'],
        'products' => ['group' => 'penjualan', 'icon' => '▥'],
        'orders' => ['group' => 'penjualan', 'icon' => '▤'],
        'contracts' => ['group' => 'penjualan', 'icon' => '▣'],
        'invoices' => ['group' => 'keuangan', 'icon' => '▧'],
        'payments' => ['group' => 'keuangan', 'icon' => 'Rp'],
        'utang' => ['group' => 'keuangan', 'icon' => '⇤'],
        'expenses' => ['group' => 'keuangan', 'icon' => '↗'],
        'expense_categories' => ['group' => 'keuangan', 'icon' => '◈'],
        'money_debts' => ['group' => 'keuangan', 'icon' => '⇤'],
        'goods_debts' => ['group' => 'keuangan', 'icon' => '▣'],
        'assets' => ['group' => 'operasional', 'icon' => '▦'],
        'asset_categories' => ['group' => 'operasional', 'icon' => '▦'],
        'legal_documents' => ['group' => 'operasional', 'icon' => '⌑'],
    ],

    /*
    | Menu sistem yang bukan modul CRUD.
    | "route" diisi nama route Laravel; "roles" menjadi hak default per peran
    | saat akun dibuat/diubah perannya. Hak tersebut tetap dapat diubah per
    | akun melalui Manajemen Otorisasi.
    */
    'system' => [
        'reports' => [
            'label' => 'Laporan Terpadu',
            'group' => 'laporan',
            'route' => 'reports.index',
            'active' => 'reports.*',
            'icon' => '◫',
            'roles' => ['super_admin', 'director', 'finance'],
            'actions' => [
                'export' => ['label' => 'Ekspor Laporan', 'roles' => ['super_admin', 'director', 'finance']],
            ],
        ],
        'final_report' => [
            'label' => 'Laporan Akhir',
            'group' => 'laporan',
            'route' => 'reports.final',
            'active' => 'reports.final',
            'icon' => '◎',
            'roles' => ['super_admin', 'director', 'finance'],
        ],
        // Menu 'profit-loss' sudah dihapus: halaman mandiri /laporan-laba-rugi
        // kini dialihkan ke tab Laba/Rugi di Pusat Laporan Terpadu.
        // Pemegang hak lama tetap dilayani lewat padanan di MenuAccess.
        // Daftar piutang klien beserta aging dan tindak lanjut.
        'piutang' => [
            'label' => 'Piutang',
            'group' => 'keuangan',
            'route' => 'piutang',
            'active' => 'piutang',
            'icon' => 'P',
            'roles' => ['super_admin', 'director', 'finance', 'operations'],
        ],
        'system_design' => [
            'label' => 'Rancangan Sistem',
            'group' => 'sistem',
            'route' => 'system-design.index',
            'active' => 'system-design.*',
            'icon' => '⌘',
            // PRD Modul Perancang Sistem: analis, UI/UX, dan programmer
            // ikut memakai menu ini; isolasi per proyek diatur di dalam
            // modul (tabel system_design_user), bukan di sini.
            'roles' => ['super_admin', 'director', 'hr', 'finance', 'operations', 'staff'],
        ],
        'authorization' => [
            'label' => 'Manajemen Otorisasi',
            'group' => 'sistem',
            'route' => 'authorization.index',
            'active' => 'authorization.*',
            'icon' => '⚿',
            'roles' => ['super_admin'],
        ],
        'users' => [
            'label' => 'Pengguna Sistem',
            'group' => 'sistem',
            'route' => 'users.index',
            'active' => 'users.*',
            'icon' => '♙',
            'roles' => ['super_admin'],
        ],
        'settings' => [
            'label' => 'Pengaturan',
            'group' => 'sistem',
            'route' => 'settings.attendance',
            'active' => 'settings.*',
            'icon' => '⚙',
            'roles' => ['super_admin'],
        ],
        'tim1_schedules' => [
            'label' => 'Jadwal Kerja',
            'group' => 'hr',
            'route' => 'tim1.schedules.index',
            'active' => 'tim1.schedules.*',
            'icon' => '◴',
            'roles' => ['super_admin', 'director', 'hr', 'operations', 'staff'],
            'actions' => [
                'create' => ['label' => 'Buat Jadwal', 'roles' => ['hr', 'super_admin', 'operations', 'staff']],
                'update' => ['label' => 'Ubah / Revisi', 'roles' => ['hr', 'super_admin', 'operations', 'staff']],
                'submit' => ['label' => 'Ajukan', 'roles' => ['hr', 'super_admin', 'operations', 'staff']],
                'cancel' => ['label' => 'Batalkan', 'roles' => ['hr', 'super_admin', 'operations', 'staff']],
                'complete' => ['label' => 'Tandai Selesai', 'roles' => ['operations', 'hr', 'super_admin']],
            ],
        ],
        'tim1_schedule_approvals' => [
            'label' => 'Persetujuan Jadwal',
            'group' => 'operasional',
            'route' => 'tim1.schedules.approvals',
            'active' => 'tim1.schedules.approvals*',
            'icon' => '✓',
            'roles' => ['operations', 'hr', 'super_admin'],
            'actions' => [
                'approve' => ['label' => 'Setujui', 'roles' => ['operations', 'hr', 'super_admin']],
                'reject' => ['label' => 'Tolak', 'roles' => ['operations', 'hr', 'super_admin']],
            ],
        ],
        'tim1_visits' => [
            'label' => 'Laporan Kunjungan',
            'group' => 'operasional',
            'route' => 'tim1.visits.index',
            'active' => 'tim1.visits.*',
            'icon' => '⌖',
            'roles' => ['staff', 'hr', 'operations', 'director', 'super_admin'],
            'actions' => [
                'create' => ['label' => 'Buat Laporan', 'roles' => ['staff', 'hr', 'operations', 'super_admin']],
                'update' => ['label' => 'Ubah Laporan', 'roles' => ['staff', 'hr', 'operations', 'super_admin']],
                'submit' => ['label' => 'Ajukan', 'roles' => ['staff', 'hr', 'operations', 'super_admin']],
                'review' => ['label' => 'Periksa / Setujui', 'roles' => ['operations', 'hr', 'director', 'super_admin']],
            ],
        ],
        'tim1_payroll' => [
            'label' => 'Penggajian',
            'group' => 'hr',
            'route' => 'tim1.payroll.index',
            'active' => 'tim1.payroll.*',
            'icon' => 'Rp',
            'roles' => ['super_admin', 'director', 'hr', 'finance', 'staff'],
            'actions' => [
                'create' => ['label' => 'Buat Draft / Batch', 'roles' => ['hr', 'super_admin']],
                'update' => ['label' => 'Ubah Rincian', 'roles' => ['hr', 'super_admin']],
                'submit' => ['label' => 'Ajukan', 'roles' => ['hr', 'super_admin']],
                'approve' => ['label' => 'Setujui', 'roles' => ['director']],
                'reject' => ['label' => 'Tolak', 'roles' => ['director']],
                'return' => ['label' => 'Kembalikan ke Draft', 'roles' => ['director']],
                'pay' => ['label' => 'Bayar / Tandai Dibayar', 'roles' => ['finance']],
            ],
        ],
    ],

    /*
    | Label tindakan penting. Tindakan ini sengaja terpisah dari hak menu:
    | akun dapat diberi akses melihat menu Gaji tanpa otomatis berhak
    | menyetujui slip gaji.
    */
    'action_labels' => [
        'create' => 'Tambah',
        'update' => 'Ubah',
        'delete' => 'Hapus',
        'submit' => 'Ajukan',
        'approve' => 'Setujui',
        'pay' => 'Bayar / Tandai Dibayar',
        'return' => 'Kembalikan ke Draft',
        'cancel' => 'Batalkan',
        'download' => 'Unduh Lampiran',
        'export' => 'Ekspor',
    ],
];