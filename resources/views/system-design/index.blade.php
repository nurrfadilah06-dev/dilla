@extends('layouts.app')
@section('title', 'Rancangan Sistem')
@section('heading', 'Rancangan Sistem')

@section('content')
    <div class="page-intro">
        <div>
            <h1>Perancangan Sistem</h1>
            <p>Pusat kolaborasi proyek pesanan klien: spesifikasi, desain UI/UX, dan arsip source code. Anda hanya melihat perancangan yang ditugaskan kepada Anda.</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a class="btn secondary" href="{{ route('system-design.docs') }}">Dokumentasi Sistem</a>
            <a class="btn primary" href="{{ route('system-design.create') }}">+ Buat Perancangan</a>
        </div>
    </div>

    <div class="stat-grid">
        <div class="stat-card"><div class="stat-card-top"><span class="stat-card-label">Perancangan saya</span><span class="stat-icon blue">⌘</span></div><strong>{{ $stats['total'] }}</strong><small>Proyek yang dapat Anda akses.</small></div>
        <div class="stat-card"><div class="stat-card-top"><span class="stat-card-label">File desain UI/UX</span><span class="stat-icon green">▣</span></div><strong>{{ $stats['desain'] }}</strong><small>File dan tautan desain pada proyek Anda.</small></div>
        <div class="stat-card"><div class="stat-card-top"><span class="stat-card-label">Source code / backup</span><span class="stat-icon amber">⇤</span></div><strong>{{ $stats['backup'] }}</strong><small>Arsip dan repositori yang tersimpan.</small></div>
    </div>

    <section class="panel">
        <div class="panel-head">
            <div><h2>Daftar Perancangan</h2><p>Super Admin melihat semua proyek; pengguna lain hanya melihat proyek yang ditugaskan.</p></div>
        </div>
        @if($designs->isEmpty())
            <div class="panel-body">
                <p class="empty">Belum ada perancangan yang dapat Anda akses. Buat perancangan baru atau minta Admin menugaskan Anda ke sebuah proyek.</p>
            </div>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Judul Aplikasi</th><th>Pesanan Sumber</th><th>Klien</th><th>Modul</th><th>Desain</th><th>Backup</th><th>Terakhir diperbarui</th><th></th></tr></thead>
                    <tbody>
                        @foreach($designs as $design)
                            <tr>
                                <td class="strong">{{ $design->title }}</td>
                                <td>{{ $design->order?->order_number ?? '—' }}</td>
                                <td>{{ $design->client_info ?? '—' }}</td>
                                <td>{{ count($design->modules ?? []) }} modul</td>
                                <td>{{ $design->design_files_count }}</td>
                                <td>{{ $design->backup_files_count }}</td>
                                <td>{{ $design->updated_at->format('d M Y H:i') }}</td>
                                <td><a class="btn btn-sm secondary" href="{{ route('system-design.show', $design) }}">Buka</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
