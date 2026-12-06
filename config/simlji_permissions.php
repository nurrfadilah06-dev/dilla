<?php

// Otorisasi granular per modul. Opsional; bila kunci tidak ada, `roles` modul dipakai.
// `read` = boleh lihat; `write` = boleh tambah/ubah; `delete` = boleh hapus.
// Pemeriksaan tetap di server. Contoh diset di sini; `write`/`delete` default = `roles`.

return [
    // Contoh: pisahkan baca vs tulis. (read-only role bisa ditambah per modul.)
    // 'invoices' => ['read' => ['super_admin','director','finance','operations'], 'write' => ['super_admin','finance'], 'delete' => ['super_admin']],
    // 'payments' => ['read' => ['super_admin','director','finance','operations'], 'write' => ['super_admin','finance'], 'delete' => ['super_admin']],
    // 'piutang' tidak ada; lihat ReceivableController::ROLES.
];
