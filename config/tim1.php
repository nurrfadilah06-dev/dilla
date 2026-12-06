<?php

return [
    /*
     * Kebijakan TIM 1. Nilai di bawah adalah DEFAULT DEVELOPMENT.
     * Item yang ditandai "perlu keputusan" harus disepakati perusahaan
     * sebelum produksi; jangan mengubah kode untuk mengubah kebijakan.
     */
    'payroll' => [
        'maker_roles' => ['hr', 'super_admin'],
        'approver_roles' => ['director'],
        'payer_roles' => ['finance'],
        'currency' => 'IDR',
        'draft_status' => 'Draft',
        'pending_status' => 'Menunggu Persetujuan Direktur',
        'approved_status' => 'Disetujui Direktur',
        'rejected_status' => 'Ditolak Direktur',
        'paid_status' => 'Dibayar',
        'legacy_approved_statuses' => ['Disetujui', 'Disetujui Direktur'],
        'editable_statuses' => ['Draft', 'Ditolak Direktur'],
        'component_types' => ['allowance', 'incentive', 'deduction'],
    ],

    'schedule' => [
        'creator_roles' => ['hr', 'super_admin', 'operations', 'staff'],
        'admin_roles' => ['hr', 'super_admin'],
        'approver_roles' => ['operations', 'hr', 'super_admin'],
        'statuses' => ['Draft', 'Menunggu Persetujuan', 'Disetujui', 'Ditolak', 'Dibatalkan', 'Selesai'],
        'pending_status' => 'Menunggu Persetujuan',
        'approved_status' => 'Disetujui',
        'rejected_status' => 'Ditolak',
        'cancelled_status' => 'Dibatalkan',
        'completed_status' => 'Selesai',
        'min_hours' => 1,      // perlu keputusan perusahaan
        'max_hours' => 12,     // perlu keputusan perusahaan
        'review_sla_hours' => 24, // perlu keputusan perusahaan: pengajuan pending tidak boleh menunda ALPA tanpa batas
    ],

    'attendance' => [
        'alpha_grace_minutes' => 60, // perlu keputusan perusahaan: batas setelah jadwal berakhir
        'self_clock_roles' => ['staff'],
        // Web hanya untuk rekap; absen masuk/pulang hanya dari aplikasi presensi (GPS) via API.
        'web_clock_enabled' => (bool) env('ATTENDANCE_WEB_CLOCK_ENABLED', false),
        // Pengajuan izin/sakit dari web; aplikasi presensi hanya mencatat masuk/pulang.
        'leave_request_enabled' => (bool) env('ATTENDANCE_LEAVE_REQUEST_ENABLED', false),
        'clock_source_web' => 'web',
        'clock_source_api' => 'api',
    ],

    'visit' => [
        'creator_roles' => ['staff', 'hr', 'operations', 'super_admin'],
        'reviewer_roles' => ['operations', 'hr', 'director', 'super_admin'],
        'statuses' => ['Draft', 'Diajukan', 'Perlu Revisi', 'Disetujui', 'Ditolak'],
        'pending_status' => 'Diajukan',
        'revision_status' => 'Perlu Revisi',
        'approved_status' => 'Disetujui',
        'rejected_status' => 'Ditolak',
        'max_photos' => 10,
        'max_photo_kb' => 2048,
        'allowed_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'gps_max_accuracy_m' => 100, // perlu keputusan perusahaan
        'photo_disk' => 'local',
    ],
];
