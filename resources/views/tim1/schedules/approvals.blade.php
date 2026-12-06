@extends('layouts.app')
@section('title', 'Persetujuan Jadwal')
@section('heading', 'Persetujuan Jadwal')

@section('content')
    <div class="page-intro">
        <div>
            <h1>Antrean Persetujuan Jadwal</h1>
            <p>Hanya pengajuan berstatus <strong>Menunggu Persetujuan</strong>. Pengajuan yang Anda buat sendiri, atau jadwal untuk karyawan yang tertaut dengan akun Anda, tidak dapat Anda putuskan.</p>
        </div>
        <a class="btn ghost" href="{{ route('tim1.schedules.index') }}">← Manajemen Jadwal</a>
    </div>

    <div class="stat-grid three">
        <div class="stat-card">
            <div class="stat-card-top">
                <span class="stat-card-label">Perlu Keputusan Anda</span>
                <span class="stat-icon amber">◷</span>
            </div>
            <strong>{{ $decidableCount }}</strong>
            <small>Pengajuan yang boleh Anda setujui/tolak</small>
        </div>
        <div class="stat-card">
            <div class="stat-card-top">
                <span class="stat-card-label">Menunggu Pihak Lain</span>
                <span class="stat-icon">↷</span>
            </div>
            <strong>{{ $otherCount }}</strong>
            <small>Pengajuan sendiri atau wewenang atasan lain</small>
        </div>
        <div class="stat-card">
            <div class="stat-card-top">
                <span class="stat-card-label">Anda Setujui (7 Hari)</span>
                <span class="stat-icon green">✓</span>
            </div>
            <strong>{{ $decidedCount }}</strong>
            <small>Keputusan yang tercatat atas nama Anda</small>
        </div>
    </div>

    <section class="panel">
        <div class="panel-head">
            <div>
                <h2>Daftar Pengajuan Menunggu</h2>
                <p>{{ $schedules->total() }} pengajuan · SLA pemeriksaan {{ $slaHours }} jam</p>
            </div>
        </div>

        <form class="toolbar module-filter-form" method="GET" action="{{ route('tim1.schedules.approvals') }}">
            <label class="search-field">
                <span>Cari</span>
                <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Nama/kode karyawan, jenis, lokasi...">
            </label>
            <label class="search-field">
                <span>Tanggal Jadwal Dari</span>
                <input type="date" name="tanggal_mulai" value="{{ $filters['tanggal_mulai'] }}">
            </label>
            <label class="search-field">
                <span>Tanggal Jadwal Sampai</span>
                <input type="date" name="tanggal_akhir" value="{{ $filters['tanggal_akhir'] }}">
            </label>
            <label class="search-field">
                <span>Kewenangan</span>
                <select name="kewenangan">
                    <option value="">Semua pengajuan</option>
                    <option value="bisa" @selected($filters['kewenangan'] === 'bisa')>Bisa saya putuskan</option>
                    <option value="lain" @selected($filters['kewenangan'] === 'lain')>Menunggu pihak lain</option>
                </select>
            </label>
            <button class="btn secondary" type="submit">Terapkan Filter</button>
            <a class="btn ghost" href="{{ route('tim1.schedules.approvals') }}">Reset</a>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Karyawan</th>
                        <th>Waktu Jadwal</th>
                        <th>Jenis & Lokasi</th>
                        <th>Diajukan Oleh</th>
                        <th>Menunggu</th>
                        <th>Kewenangan</th>
                        <th class="actions-col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($schedules as $schedule)
                        @php
                            $canDecide = auth()->user()->can('approve', $schedule);
                            $waitingHours = (int) ($schedule->created_at?->diffInHours(now()) ?? 0);
                            $overdue = $waitingHours >= $slaHours;
                        @endphp
                        <tr>
                            <td>
                                <div class="strong">{{ $schedule->employee?->name ?? '—' }}</div>
                                <small class="muted">{{ $schedule->employee?->employee_code }}</small>
                            </td>
                            <td>
                                <div class="strong">{{ $schedule->start_at->format('d/m/Y H:i') }} → {{ $schedule->end_at->format('d/m/Y H:i') }}</div>
                                <small class="muted">{{ number_format($schedule->durationMinutes() / 60, 1) }} jam</small>
                            </td>
                            <td>
                                <div>{{ $schedule->work_type ?: 'Penugasan Fleksibel' }}</div>
                                <small class="muted">{{ $schedule->location ?: '—' }}</small>
                            </td>
                            <td>
                                <div>{{ $schedule->requester?->name ?? 'Sistem' }}</div>
                                <small class="muted">{{ $schedule->created_at?->format('d/m/Y H:i') }}</small>
                            </td>
                            <td>
                                <span class="status {{ $overdue ? 'terlambat' : 'menunggu' }}">{{ $waitingHours }} jam</span>
                                @if($overdue)
                                    <div><small style="color: var(--red); font-weight: 600;">Melewati SLA {{ $slaHours }} jam</small></div>
                                @endif
                            </td>
                            <td>
                                <span class="status {{ $canDecide ? 'selesai' : 'draft' }}">
                                    {{ $canDecide ? 'Bisa diputuskan' : 'Pihak lain' }}
                                </span>
                            </td>
                            <td>
                                <div class="row-actions">
                                    <a href="{{ route('tim1.schedules.approvals.show', $schedule) }}">Periksa</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="empty">Tidak ada pengajuan yang menunggu persetujuan.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="pagination">
            @include('components.pagination', ['paginator' => $schedules])
        </div>
    </section>
@endsection