# Product Requirements Document (PRD)

Nama Fitur: Modul Perancang Sistem (System Designer)

Status: Draft / In Review

Versi: 1.0

## 1. Latar Belakang & Tujuan (Overview)

Dalam proses pengembangan perangkat lunak berbasis pesanan klien (custom software development), sering terjadi miskomunikasi antara kebutuhan klien, tim desain (UI/UX), dan tim pengembang (Programmer).

Modul Perancang Sistem hadir sebagai pusat kolaborasi terintegrasi untuk mendokumentasikan spesifikasi pesanan klien, mengelola aset desain UI/UX, hingga menyimpan hasil akhir (source code / backup). Selain itu, fitur ini menerapkan isolasi hak akses berbasis proyek agar setiap pengguna hanya dapat melihat dan mengelola perancangan yang menjadi tanggung jawabnya.

Tujuan Utama:

- Menyediakan satu sumber kebenaran (single source of truth) terkait spesifikasi aplikasi pesanan klien.
- Mempermudah alur serah terima (handover) pekerjaan dari klien/analis ke UI/UX, lalu ke Programmer.
- Menjamin keamanan dan kerahasiaan data proyek antar-pengguna melalui pembatasan hak akses berbasis penugasan.

## 2. Peran Pengguna (User Roles)

- Admin / Project Manager: Mengelola pembuatan proyek perancangan dan mengatur hak akses pengguna terhadap proyek tertentu.
- System Analyst / Perancang: Mendeskripsikan detail kebutuhan klien (judul, modul, spesifikasi).
- UI/UX Designer: Melihat spesifikasi klien dan mengunggah hasil desain antarmuka.
- Programmer / Developer: Mengakses spesifikasi dan desain UI/UX untuk pengembangan, serta mengunggah source code atau file backup.

## 3. Alur Kerja Sistem (System Workflow)

- Inisiasi & Akses: Admin menentukan pengguna mana saja yang memiliki akses ke dokumen perancangan tertentu (misal: User A hanya untuk Proyek 1, 2, 3; User B hanya untuk Proyek 3, 4, 5).
- Pendefinisian Kebutuhan: Perancang menginput judul aplikasi, daftar modul, dan deskripsi lengkap kebutuhan klien.
- Desain Antarmuka: Tim UI/UX merancang antarmuka berdasarkan deskripsi tersebut dan mengunggah file/tautan desain ke dalam sistem.
- Pengembangan & Arsip: Tim Programmer mengeksekusi pembangunan aplikasi dan mengunggah source code / file backup setelah selesai.

## 4. User Stories & Acceptance Criteria

### Epic 1: Manajemen Hak Akses Perancangan (Access Control)

User Story 1.1:

Sebagai Admin, saya ingin menetapkan hak akses perancangan proyek secara spesifik kepada setiap pengguna, sehingga pengguna hanya dapat melihat dan mengelola proyek yang ditugaskan kepada mereka.

Acceptance Criteria:

- Sistem menyediakan fitur pemilihan pengguna (user assignment) pada setiap dokumen perancangan.
- Jika User A hanya diberi akses ke Perancangan 1, 2, 3 dan User B ke Perancangan 3, 4, 5:
  - User A dapat melihat, membuka, dan mengelola Perancangan 1, 2, 3.
  - User A tidak dapat melihat Perancangan 4, 5 di daftar proyek maupun mengaksesnya melalui URL langsung (direct link harus menghasilkan status 403 Forbidden atau dialihkan).
  - User B dapat melihat dan mengelola Perancangan 3, 4, 5, namun tidak dapat melihat Perancangan 1, 2.
  - Baik User A maupun User B sama-sama dapat melihat dan berkolaborasi pada Perancangan 3.

### Epic 2: Pendokumentasian Kebutuhan Klien

User Story 2.1:

Sebagai Perancang Sistem, saya ingin mencatat judul aplikasi, daftar modul, dan deskripsi detail kebutuhan klien ke dalam sistem, sehingga seluruh tim memahami ruang lingkup aplikasi yang dipesan.

Acceptance Criteria:

- Pengguna yang memiliki akses dapat membuat/mengedit formulir perancangan yang mencakup minimal:
  - Judul Aplikasi (Text input, wajib diisi).
  - Informasi Klien (Text input).
  - Daftar Modul (Dynamic list atau rich text yang memuat nama modul dan rincian fungsinya).
  - Catatan/Spesifikasi Tambahan (Rich text editor).
- Sistem menyimpan riwayat perubahan atau menampilkan waktu pembaruan terakhir (last updated).

### Epic 3: Pengelolaan Desain UI/UX

User Story 3.1:

Sebagai UI/UX Designer, saya ingin melihat deskripsi kebutuhan klien dan mengunggah hasil desain UI/UX ke dalam dokumen perancangan terkait, sehingga programmer memiliki acuan visual yang jelas.

Acceptance Criteria:

- UI/UX Designer dapat membaca seluruh spesifikasi modul yang telah diinput sebelumnya pada proyek yang mereka miliki aksesnya.
- Tersedia fitur unggah (upload) dokumen desain (mendukung format seperti .fig, .pdf, .zip, .png, .jpg) dan/atau input tautan eksternal (seperti link Figma/Adobe XD).
- File yang telah diunggah dapat diunduh atau dipratinjau (preview) oleh pengguna lain yang memiliki akses ke proyek tersebut.

### Epic 4: Eksekusi & Penyimpanan Source Code (Programmer)

User Story 4.1:

Sebagai Programmer, saya ingin mengakses spesifikasi klien serta desain UI/UX dalam satu tempat, dan mengunggah source code atau file backup setelah aplikasi selesai dibuat, sehingga hasil akhir proyek terdokumentasi dengan aman.

Acceptance Criteria:

- Programmer dapat melihat deskripsi kebutuhan dan mengunduh/melihat desain UI/UX pada proyek yang ditugaskan.
- Tersedia bagian khusus unggah Source Code / Backup (mendukung format arsip seperti .zip, .rar, .tar.gz, atau tautan repositori Git).
- Sistem mencatat informasi pengunggah (uploaded by), tanggal unggah, dan keterangan versi/catatan rilis pada setiap file backup yang disimpan.
- Pengguna tanpa hak akses pada proyek tersebut tidak dapat melihat maupun mengunduh source code yang tersimpan.

## 5. Kebutuhan Non-Fungsional (Non-Functional Requirements)

- Keamanan (Security): Validasi hak akses wajib dilakukan di sisi server (backend authorization), bukan sekadar menyembunyikan tampilan di antarmuka (frontend).
- Kapasitas Unggah (File Upload): Sistem mendukung unggahan file berukuran besar (misalnya hingga 500 MB atau terintegrasi dengan cloud storage seperti AWS S3 / Google Cloud Storage) untuk mengakomodasi file desain dan source code.
- Audit Log: Sistem mencatat aktivitas penting (siapa yang mengubah spesifikasi, mengunggah desain, atau mengunggah backup).
