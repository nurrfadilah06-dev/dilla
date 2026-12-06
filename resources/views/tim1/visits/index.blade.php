@extends('layouts.app')
@section('title', 'Laporan Aktivitas & Kunjungan')
@section('heading', 'Laporan Aktivitas & Kunjungan')

@section('content')
    <div class="page-intro">
        <div>
            <h1>Laporan Aktivitas & Kunjungan</h1>
            <p>Catat laporan pekerjaan dan kunjungan lapangan lengkap dengan foto, koordinat GPS, serta pemeriksaan atasan.</p>
        </div>
        @can('create', \App\Models\ActivityReport::class)
            <a class="btn primary" href="{{ route('tim1.visits.create') }}">＋ Buat Laporan Baru</a>
        @endcan
    </div>

    <div class="stat-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(175px, 1fr)); gap: 14px; margin-bottom: 20px;">
        <div class="stat-card">
            <span class="stat-card-label">Total Laporan</span>
            <strong>{{ $summary['total'] }}</strong>
            <small>Sesuai filter aktif</small>
        </div>
        <div class="stat-card">
            <span class="stat-card-label">Laporan Kunjungan</span>
            <strong>{{ $summary['kunjungan'] }}</strong>
            <small>Kunjungan klien / lapangan</small>
        </div>
        <div class="stat-card">
            <span class="stat-card-label">Menunggu Persetujuan</span>
            <strong>{{ $summary['diajukan'] }}</strong>
            <small>Status Diajukan</small>
        </div>
        <div class="stat-card">
            <span class="stat-card-label">Disetujui</span>
            <strong style="color: var(--green);">{{ $summary['disetujui'] }}</strong>
            <small>Laporan terverifikasi</small>
        </div>
        <div class="stat-card">
            <span class="stat-card-label">Perlu Revisi</span>
            <strong style="color: var(--amber);">{{ $summary['revisi'] }}</strong>
            <small>Menunggu perbaikan pelapor</small>
        </div>
    </div>

    <section class="panel">
        <div class="panel-head">
            <div>
                <h2>Daftar Laporan</h2>
                <p>{{ $reports->total() }} laporan ditemukan</p>
            </div>
        </div>

        <form class="toolbar module-filter-form" method="GET" action="{{ route('tim1.visits.index') }}">
            <label class="search-field">
                <span>Kata Kunci</span>
                <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Tujuan, hasil, nama...">
            </label>
            <label class="search-field">
                <span>Jenis</span>
                <select name="report_type">
                    <option value="">Semua Jenis</option>
                    <option value="kunjungan" @selected($filters['report_type'] === 'kunjungan')>Kunjungan</option>
                    <option value="pekerjaan" @selected($filters['report_type'] === 'pekerjaan')>Pekerjaan</option>
                </select>
            </label>
            <label class="search-field">
                <span>Periode</span>
                <input type="month" name="periode" value="{{ $filters['periode'] }}">
            </label>
            <label class="search-field">
                <span>Tanggal Mulai</span>
                <input type="date" name="tanggal_mulai" value="{{ $filters['tanggal_mulai'] }}">
            </label>
            <label class="search-field">
                <span>Tanggal Akhir</span>
                <input type="date" name="tanggal_akhir" value="{{ $filters['tanggal_akhir'] }}">
            </label>
            @if($isReviewer)
                <label class="search-field">
                    <span>Nama Pelapor</span>
                    <input type="search" name="pelapor" value="{{ $filters['pelapor'] }}" placeholder="Cari pelapor...">
                </label>
            @endif
            <label class="search-field">
                <span>Orang Dikunjungi</span>
                <input type="search" name="visited_name" value="{{ $filters['visited_name'] }}" placeholder="Nama pihak dikunjungi...">
            </label>
            <label class="search-field">
                <span>Perusahaan/Instansi</span>
                <input type="search" name="company_name" value="{{ $filters['company_name'] }}" placeholder="Nama perusahaan...">
            </label>
            <label class="search-field">
                <span>Status</span>
                <select name="status">
                    <option value="">Semua Status</option>
                    @foreach($statuses as $st)
                        <option value="{{ $st }}" @selected($filters['status'] === $st)>{{ $st }}</option>
                    @endforeach
                </select>
            </label>
            <div class="filter-actions">
                <button class="btn secondary" type="submit">Terapkan Filter</button>
                <a class="btn ghost" href="{{ route('tim1.visits.index') }}">Reset</a>
            </div>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Tanggal & Jam</th>
                        <th>Pelapor</th>
                        <th>Jenis & Pihak Dikunjungi</th>
                        <th>Tujuan / Hasil</th>
                        <th>Foto & GPS</th>
                        <th>Status</th>
                        <th class="actions-col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($reports as $report)
                        <tr>
                            <td>
                                <div class="strong">{{ $report->report_date?->format('d/m/Y') }}</div>
                                <small class="muted">{{ $report->visit_time ? substr($report->visit_time, 0, 5) : '—' }}</small>
                            </td>
                            <td>
                                <div class="strong">{{ $report->user?->name ?? '—' }}</div>
                                <small class="muted">{{ $report->employee ? $report->employee->employee_code : ucfirst(str_replace('_', ' ', $report->user?->role ?? '')) }}</small>
                            </td>
                            <td>
                                <div><span class="status">{{ ucfirst($report->report_type) }}</span> {{ $report->visited_name }}</div>
                                <small class="muted">
                                    {{ $report->company_name ?: '—' }}
                                    @if($report->phone) · {{ $report->phone }} @endif
                                </small>
                            </td>
                            <td>
                                <div>{{ \Illuminate\Support\Str::limit($report->purpose ?: ($report->title ?: '—'), 50) }}</div>
                                <small class="muted">{{ \Illuminate\Support\Str::limit($report->result ?: '—', 55) }}</small>
                            </td>
                            <td>
                                <div>{{ $report->photos->count() }} foto</div>
                                @if($report->hasCoordinates())
                                    <a class="table-link" href="{{ $report->googleMapsUrl() }}" target="_blank" rel="noopener">📍 Peta GPS</a>
                                @else
                                    <small class="muted">Tanpa GPS</small>
                                @endif
                            </td>
                            <td><span class="status {{ \Illuminate\Support\Str::slug($report->status) }}">{{ $report->status }}</span></td>
                            <td>
                                <div class="row-actions">
                                    <a href="{{ route('tim1.visits.show', $report) }}">Detail</a>
                                    @can('update', $report)
                                        <a href="{{ route('tim1.visits.edit', $report) }}">Ubah</a>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty">Belum ada laporan aktivitas atau kunjungan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="pagination">
            @include('components.pagination', ['paginator' => $reports])
        </div>
    </section>
@endsection
