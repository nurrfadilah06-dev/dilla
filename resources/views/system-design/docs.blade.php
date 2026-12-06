@extends('layouts.app')
@section('title', 'Dokumentasi Rancangan Sistem')
@section('heading', 'Rancangan Sistem')

@section('content')
    <div class="page-intro">
        <div>
            <h1>Rancangan Sistem SIM-LJI</h1>
            <p>Dokumentasi hidup yang dibaca dari konfigurasi modul, katalog otorisasi, route, dan skema database aktual.</p>
        </div>
        <a class="btn secondary" href="{{ route('system-design.index') }}">← Kembali ke Perancangan</a>
    </div>

    <div class="stat-grid">
        <div class="stat-card"><div class="stat-card-top"><span class="stat-card-label">Modul</span><span class="stat-icon blue">▦</span></div><strong>{{ count($modules) }}</strong><small>Modul pada config/simlji.php.</small></div>
        <div class="stat-card"><div class="stat-card-top"><span class="stat-card-label">Kelompok otorisasi</span><span class="stat-icon green">⚿</span></div><strong>{{ count($groups) }}</strong><small>Kelompok menu pada katalog.</small></div>
        <div class="stat-card"><div class="stat-card-top"><span class="stat-card-label">Tabel database</span><span class="stat-icon amber">▣</span></div><strong>{{ count($tables) }}</strong><small>Dibaca dari skema aktif.</small></div>
        <div class="stat-card"><div class="stat-card-top"><span class="stat-card-label">Route penting</span><span class="stat-icon red">⇢</span></div><strong>{{ count($routes) }}</strong><small>Route web yang terdaftar.</small></div>
    </div>

    <section class="panel">
        <div class="panel-head">
            <div><h2>1. Daftar Modul, Peran, dan Batas Akses</h2><p>Sumber: config/simlji.php. Hak per akun dapat dipersempit/diperluas melalui Manajemen Otorisasi.</p></div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Slug</th><th>Modul</th><th>Tabel</th><th>Peran default</th><th>Alur status</th></tr></thead>
                <tbody>
                    @foreach($modules as $module)
                        <tr>
                            <td><code>{{ $module['key'] }}</code></td>
                            <td class="strong">{{ $module['title'] }}</td>
                            <td><code>{{ $module['table'] ?? '—' }}</code></td>
                            <td>
                                @foreach($module['roles'] as $role)
                                    <span class="role-tag">{{ str_replace('_', ' ', $role) }}</span>
                                @endforeach
                            </td>
                            <td>
                                @if($module['workflow'])
                                    {{ $module['workflow']['draft_status'] ?? 'Draft' }}
                                    →
                                    {{ $module['workflow']['pending_status'] ?? '(langsung)' }}
                                    →
                                    {{ $module['workflow']['approved_status'] ?? 'Disetujui' }}
                                    → {{ $module['workflow']['paid_status'] ?? 'Dibayar' }}
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="notice">
            <strong>Mitra Kerja Sama</strong>
            <p>Modul Mitra Kerja Sama sudah tersedia pada menu Mitra Kerja Sama: data mitra, kontak, dan status tercatat di sana, dan laporan mitra terisi dari data tersebut. Mitra tetap dibedakan dari klien, pemasok/vendor, dan kreditur.</p>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <div><h2>2. Alur Proses Utama</h2><p>Alur utama aplikasi dari pencatatan sampai penyelesaian.</p></div>
        </div>
        <div class="flow-grid">
            <div class="flow-card">
                <h3>Penggajian</h3>
                <div class="flow-line"><span>Data Karyawan</span><i>→</i><span>Draft Payroll</span><i>→</i><span>Komponen Gaji</span><i>→</i><span>Persetujuan Direktur</span><i>→</i><span>Dibayar</span></div>
                <p>Rincian tunjangan/insentif per alasan masih dalam pengembangan.</p>
            </div>
            <div class="flow-card">
                <h3>Pesanan sampai Piutang</h3>
                <div class="flow-line"><span>Klien</span><i>→</i><span>Pesanan Multi-item</span><i>→</i><span>Kontrak</span><i>→</i><span>Invoice</span><i>→</i><span>DP/Cicilan</span><i>→</i><span>Piutang/Lunas</span></div>
                <p>Detail item pesanan, transaksi pembayaran invoice, dan menu piutang tersedia pada modul terkait.</p>
            </div>
            <div class="flow-card">
                <h3>Pengeluaran & Utang</h3>
                <div class="flow-line"><span>Ajukan</span><i>→</i><span>Persetujuan</span><i>→</i><span>Dibayar / Diutang</span><i>→</i><span>Cicilan</span><i>→</i><span>Lunas</span></div>
                <p>Utang uang/barang dibuat otomatis saat pengeluaran diutang dan disetujui.</p>
            </div>
            <div class="flow-card">
                <h3>Mitra Kerja Sama</h3>
                <div class="flow-line"><span>Catat Mitra</span><i>→</i><span>Kontak & Periode</span><i>→</i><span>Dokumen MoU/PKS</span><i>→</i><span>PIC & Status</span><i>→</i><span>Tindak Lanjut</span></div>
                <p>Modul Mitra Kerja Sama sudah tersedia pada menu Mitra Kerja Sama.</p>
            </div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <div><h2>3. Relasi Database / ERD Ringkas</h2><p>Nama tabel dan kolom penting dari skema aktif. Relasi utama ditulis di bawah tabel.</p></div>
        </div>
        <div class="schema-grid">
            @foreach($tables as $table => $columns)
                <div class="schema-card">
                    <strong>{{ $table }}</strong>
                    <div class="schema-columns">
                        @foreach($columns as $column)
                            <span>{{ $column }}</span>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
        <div class="notice">
            <strong>Relasi kunci</strong>
            <p><code>users.employee_id → employees.id</code> · <code>orders.client_id → clients.id</code> · <code>invoices.client_id/order_id</code> · <code>payrolls.employee_id</code> · <code>attendances/activities.employee_id</code> · <code>expenses.debt_module/debt_id → money_debts/goods_debts</code> · <code>debt_payments.money_debt_id/goods_debt_id</code> · <code>user_permissions.user_id → users.id</code>.</p>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <div><h2>4. Definisi Status dan Transisi</h2><p>Status persetujuan, pembayaran, dan penerimaan tidak boleh dicampur.</p></div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Entitas</th><th>Transisi yang diperbolehkan</th><th>Catatan</th></tr></thead>
                <tbody>
                    @foreach($statusFlows as $entity => $flow)
                        <tr>
                            <td class="strong">{{ $entity }}</td>
                            <td>{{ $flow['alur'] }}</td>
                            <td>{{ $flow['catatan'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <div><h2>5. Katalog Otorisasi</h2><p>Menu dan tindakan yang diperiksa backend. Hak default mengikuti peran, lalu dapat diubah per akun.</p></div>
        </div>
        <div class="auth-groups compact">
            @foreach($groups as $group)
                <div class="auth-group compact">
                    <div class="panel-head"><div><h3>{{ $group['label'] }}</h3><p>{{ count($group['items']) }} menu</p></div></div>
                    <div class="auth-menu-list">
                        @foreach($group['items'] as $item)
                            <div class="auth-menu-item compact">
                                <div class="auth-menu-main">
                                    <span class="auth-menu-icon">{{ $item['icon'] }}</span>
                                    <span class="auth-menu-copy"><strong>{{ $item['label'] }}</strong><small>{{ $item['menu_permission'] }}</small></span>
                                </div>
                                @if(!empty($item['actions']))
                                    <div class="auth-actions">
                                        @foreach($item['actions'] as $action)
                                            <span class="auth-action static">{{ $action['label'] }} <em>{{ $action['permission'] }}</em></span>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <div><h2>6. Route/API Penting dan Aturan</h2><p>Route terdaftar beserta pemeriksaan backend.</p></div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Metode</th><th>URI</th><th>Nama Route</th></tr></thead>
                <tbody>
                    @foreach($routes as $route)
                        <tr>
                            <td><code>{{ $route['methods'] }}</code></td>
                            <td><code>{{ $route['uri'] }}</code></td>
                            <td>{{ $route['name'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="notice">
            <strong>Aturan validasi & perhitungan</strong>
            <p>Nominal uang divalidasi server-side (minimal 0, tidak melebihi sisa). Nomor otomatis memakai pola <code>PREFIX-YYYY-NNN</code>. Pesanan, gaji, dan utang barang dihitung di server. File disimpan privat dengan nama acak dan diunduh melalui route berizin. Perubahan multi-tabel memakai transaksi database dan audit trail.</p>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <div><h2>7. Riwayat Revisi Rancangan</h2><p>Diperbarui setiap implementasi berubah.</p></div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Tanggal</th><th>Versi</th><th>Pembuat</th><th>Perubahan</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach($revisionHistory as $revision)
                        <tr>
                            <td>{{ $revision['tanggal'] }}</td>
                            <td class="strong">{{ $revision['versi'] }}</td>
                            <td>{{ $revision['pembuat'] }}</td>
                            <td>{{ $revision['perubahan'] }}</td>
                            <td>{{ $revision['status'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endsection