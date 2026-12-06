@extends('layouts.app')
@section('title', 'Laporan Akhir')
@section('heading', 'Laporan Akhir Aktivitas Karyawan')

@section('content')
    <div class="page-intro">
        <div>
            <h1>Laporan Akhir Aktivitas Karyawan</h1>
            <p>Rekap akhir aktivitas karyawan pada periode {{ $start }} s.d. {{ $end }}: kehadiran, aktivitas, dan kunjungan lapangan.</p>
        </div>
    </div>

    <section class="panel">
        <form class="toolbar module-filter-form" method="GET" action="{{ route('reports.final') }}">
            <label class="search-field">
                <span>Tanggal Mulai</span>
                <input type="date" name="start" value="{{ $start }}">
            </label>
            <label class="search-field">
                <span>Tanggal Akhir</span>
                <input type="date" name="end" value="{{ $end }}">
            </label>
            <div class="filter-actions">
                <button class="btn secondary" type="submit">Tampilkan</button>
                <a class="btn ghost" href="{{ route('reports.final') }}">Bulan Ini</a>
            </div>
        </form>
    </section>

    <div class="stat-grid">
        <div class="stat-card"><div class="stat-card-top"><span class="stat-card-label">Total Karyawan</span><span class="stat-icon blue">▦</span></div><strong>{{ number_format($summary['karyawan'], 0, ',', '.') }}</strong><small>Karyawan terdaftar.</small></div>
        <div class="stat-card"><div class="stat-card-top"><span class="stat-card-label">Total Aktivitas</span><span class="stat-icon green">✓</span></div><strong>{{ number_format($summary['aktivitas'], 0, ',', '.') }}</strong><small>Aktivitas tercatat pada periode.</small></div>
        <div class="stat-card"><div class="stat-card-top"><span class="stat-card-label">Aktivitas Selesai</span><span class="stat-icon green">✓</span></div><strong>{{ number_format($summary['aktivitas_selesai'], 0, ',', '.') }}</strong><small>Aktivitas berstatus Selesai.</small></div>
        <div class="stat-card"><div class="stat-card-top"><span class="stat-card-label">Total Kunjungan</span><span class="stat-icon amber">⌖</span></div><strong>{{ number_format($summary['kunjungan'], 0, ',', '.') }}</strong><small>Laporan kunjungan yang sudah diajukan.</small></div>
        <div class="stat-card"><div class="stat-card-top"><span class="stat-card-label">Total Hari Hadir</span><span class="stat-icon blue">◷</span></div><strong>{{ number_format($summary['hadir'], 0, ',', '.') }}</strong><small>Jumlah hari Hadir pada periode.</small></div>
        <div class="stat-card"><div class="stat-card-top"><span class="stat-card-label">Rata-rata Progres</span><span class="stat-icon amber">=</span></div><strong>{{ number_format($summary['rata_progres'], 1, ',', '.') }}%</strong><small>Rata-rata progres seluruh aktivitas.</small></div>
    </div>

    <section class="panel">
        <div class="panel-head">
            <div><h2>Rekap per Karyawan</h2><p>Ringkasan akhir tiap karyawan pada periode {{ $start }} s.d. {{ $end }}.</p></div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Karyawan</th><th>Departemen</th><th>Jabatan</th><th>Hadir</th><th>Izin/Sakit</th><th>Alpha</th><th>Aktivitas</th><th>Selesai</th><th>Kunjungan</th><th>Rata-rata Progres</th><th>Status Akhir</th></tr></thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr>
                            <td class="strong">{{ $row['karyawan'] }}</td>
                            <td>{{ $row['departemen'] }}</td>
                            <td>{{ $row['jabatan'] }}</td>
                            <td>{{ $row['hadir'] }}</td>
                            <td>{{ $row['izin_sakit'] }}</td>
                            <td>{{ $row['alpha'] }}</td>
                            <td>{{ $row['aktivitas'] }}</td>
                            <td>{{ $row['aktivitas_selesai'] }}</td>
                            <td>{{ $row['kunjungan'] }}</td>
                            <td>{{ number_format($row['rata_progres'], 1, ',', '.') }}%</td>
                            <td><span class="final-status {{ $row['status_akhir'] === 'Selesai' ? 'done' : 'pending' }}">{{ $row['status_akhir'] }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="11" class="empty">Belum ada data karyawan pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <div><h2>Rincian Aktivitas</h2><p>Aktivitas terbaru pada periode (maksimal 100 baris).</p></div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Tanggal</th><th>Karyawan</th><th>Aktivitas</th><th>Progres</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse($detail as $item)
                        <tr>
                            <td>{{ $item->activity_date }}</td>
                            <td class="strong">{{ $item->name }}</td>
                            <td>{{ $item->title }}</td>
                            <td>{{ (int) $item->progress }}%</td>
                            <td>{{ $item->status }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="empty">Belum ada aktivitas pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <div class="notice">
        <strong>Cara membaca laporan</strong>
        <p>Status Akhir dihitung dari rata-rata progres aktivitas karyawan: 100% berarti Selesai, di atas 0% berarti Berjalan, 0% berarti Belum dimulai. Kunjungan dihitung dari laporan kunjungan yang sudah diajukan (bukan Draft yang belum dikirim, bukan Ditolak). Foto dan koordinat kunjungan dapat dilihat pada menu Laporan Kunjungan.</p>
    </div>
@endsection
