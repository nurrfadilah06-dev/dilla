@extends('layouts.app')
@section('title', 'Jadwal Kerja Fleksibel')
@section('heading', 'Jadwal Kerja Fleksibel')

@section('content')
    <div class="page-intro">
        <div>
            <h1>Manajemen Jadwal Kerja Fleksibel</h1>
            <p>Atur dan ajukan jadwal kerja sesuai kebutuhan penugasan, termasuk jadwal dini hari, sore, malam, dan lintas tanggal.</p>
        </div>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            @if(auth()->user()->hasRole(config('tim1.schedule.approver_roles', [])))
                <a class="btn secondary" href="{{ route('tim1.schedules.approvals') }}">
                    ✓ Antrean Persetujuan ({{ $pendingCount }})
                </a>
            @endif
            @can('create', \App\Models\EmployeeWorkSchedule::class)
                <a class="btn primary" href="{{ route('tim1.schedules.create') }}">
                    {{ $canCreateDirect ? '＋ Buat / Tetapkan Jadwal' : '＋ Ajukan Jadwal Fleksibel' }}
                </a>
            @endcan
        </div>
    </div>

    <div class="stat-grid two">
        <div class="stat-card">
            <div class="stat-card-top">
                <span class="stat-card-label">Menunggu Persetujuan</span>
                <span class="stat-icon amber">◷</span>
            </div>
            <strong>{{ $pendingCount }}</strong>
            <small>Pengajuan jadwal fleksibel belum diputuskan</small>
        </div>
        <div class="stat-card">
            <div class="stat-card-top">
                <span class="stat-card-label">Jadwal Disetujui</span>
                <span class="stat-icon green">✓</span>
            </div>
            <strong>{{ $approvedCount }}</strong>
            <small>Aktif menjadi acuan clock-in, clock-out & ALPA</small>
        </div>
    </div>

    {{-- Kalender bulanan --}}
    <section class="panel">
        <div class="panel-head" style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
            <div>
                <h2>Kalender Jadwal — {{ $calendarTitle }}</h2>
                <p>Jadwal fleksibel bersifat individual; hari tanpa jadwal khusus mengikuti jadwal reguler perusahaan.</p>
            </div>
            <div class="calendar-nav">
                <div class="calendar-view-toggle">
                    <a class="btn ghost {{ $calendarView === 'bulan' ? 'is-active' : '' }}" href="{{ $calendarUrls['month'] }}">Bulan</a>
                    <a class="btn ghost {{ $calendarView === 'minggu' ? 'is-active' : '' }}" href="{{ $calendarUrls['week'] }}">Minggu</a>
                </div>
                <a class="btn ghost" href="{{ $calendarUrls['prev'] }}"
                   aria-label="Periode sebelumnya" title="Periode sebelumnya">‹</a>
                <a class="btn ghost" href="{{ $calendarUrls['current'] }}">{{ $calendarView === 'minggu' ? 'Minggu ini' : 'Bulan ini' }}</a>
                <a class="btn ghost" href="{{ $calendarUrls['next'] }}"
                   aria-label="Periode berikutnya" title="Periode berikutnya">›</a>
            </div>
        </div>

        <div class="calendar-legend">
            <span><i class="calendar-dot is-disetujui"></i> Disetujui</span>
            <span><i class="calendar-dot is-menunggu"></i> Menunggu</span>
            <span><i class="calendar-dot is-selesai"></i> Selesai</span>
            <span><i class="calendar-dot is-ditolak"></i> Ditolak</span>
        </div>

        <div class="calendar-wrap">
            <div class="calendar-grid">
                @foreach(['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $weekday)
                    <div class="calendar-weekday">{{ $weekday }}</div>
                @endforeach

                @for($d = $calendarStart->copy(); $d->lte($calendarEnd); $d->addDay())
                    @php
                        $dayItems = $calendarItems->get($d->toDateString(), collect());
                        $inMonth = $d->month === $calendarMonth->month && $d->year === $calendarMonth->year;
                    @endphp
                    <div class="calendar-day {{ $d->isToday() ? 'is-today' : '' }} {{ $inMonth ? '' : 'is-outside' }}">
                        <div class="calendar-day-head">
                            <span>{{ $d->format('j') }}</span>
                            <span style="display: flex; align-items: center; gap: 4px;">
                                @if($d->isToday())<span class="calendar-today-tag">Hari ini</span>@endif
                                @can('create', \App\Models\EmployeeWorkSchedule::class)
                                    <a class="calendar-add"
                                       href="{{ route('tim1.schedules.create', ['tanggal' => $d->toDateString()]) }}"
                                       aria-label="Buat jadwal pada {{ $d->format('d/m/Y') }}"
                                       title="Buat jadwal pada {{ $d->format('d/m/Y') }}">＋</a>
                                @endcan
                            </span>
                        </div>

                        @forelse($dayItems->take(3) as $item)
                            <a class="calendar-event is-{{ \Illuminate\Support\Str::slug($item->status) }}"
                               href="{{ route('tim1.schedules.show', $item) }}"
                               title="{{ $item->start_at->format('H:i') }}–{{ $item->end_at->format('H:i') }} · {{ $item->employee?->name }}">
                                <strong>{{ $item->start_at->format('H:i') }}</strong> {{ $item->employee?->name }}
                            </a>
                        @empty
                            @if($inMonth)
                                <div class="calendar-empty">—</div>
                            @endif
                        @endforelse

                        @if($dayItems->count() > 3)
                            <div class="calendar-more">+{{ $dayItems->count() - 3 }} jadwal lain</div>
                        @endif
                    </div>
                @endfor
            </div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <div>
                <h2>Daftar Jadwal Kerja Fleksibel</h2>
                <p>{{ $schedules->total() }} data ditemukan</p>
            </div>
        </div>

        <form class="toolbar module-filter-form" method="GET" action="{{ route('tim1.schedules.index') }}">
            <input type="hidden" name="tampilan" value="{{ $calendarView }}">
            @if($calendarView === 'minggu')
                <input type="hidden" name="kalender_minggu" value="{{ $calendarWeekStart }}">
            @else
                <input type="hidden" name="kalender_bulan" value="{{ $calendarMonth->format('Y-m') }}">
            @endif
            <label class="search-field">
                <span>Cari</span>
                <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Jenis pekerjaan, lokasi, alasan...">
            </label>
            @if(! $isStaff)
                <label class="search-field">
                    <span>Karyawan</span>
                    <select name="employee_id">
                        <option value="">Semua Karyawan</option>
                        @foreach($employees as $emp)
                            <option value="{{ $emp->id }}" @selected((string) $filters['employee_id'] === (string) $emp->id)>{{ $emp->name }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <label class="search-field">
                <span>Dari Tanggal</span>
                <input type="date" name="tanggal_mulai" value="{{ $filters['tanggal_mulai'] }}">
            </label>
            <label class="search-field">
                <span>Sampai Tanggal</span>
                <input type="date" name="tanggal_akhir" value="{{ $filters['tanggal_akhir'] }}">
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
                <a class="btn ghost" href="{{ route('tim1.schedules.index') }}">Reset</a>
            </div>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Karyawan</th>
                        <th>Waktu Mulai – Selesai</th>
                        <th>Durasi</th>
                        <th>Jenis & Lokasi</th>
                        <th>Sumber</th>
                        <th>Status</th>
                        <th class="actions-col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($schedules as $schedule)
                        <tr>
                            <td>
                                <div class="strong">{{ $schedule->employee?->name ?? '—' }}</div>
                                <small class="muted">{{ $schedule->employee?->employee_code }}</small>
                            </td>
                            <td>
                                <div class="strong">{{ $schedule->start_at->format('d/m/Y H:i') }} → {{ $schedule->end_at->format('d/m/Y H:i') }}</div>
                                @if($schedule->crossesMidnight())
                                    <small style="color: var(--blue); font-weight: 600;">Lintas tanggal (+1 hari)</small>
                                @endif
                            </td>
                            <td>{{ number_format($schedule->durationMinutes() / 60, 1) }} jam</td>
                            <td>
                                <div>{{ $schedule->work_type ?: 'Penugasan Fleksibel' }}</div>
                                <small class="muted">{{ $schedule->location ?: '—' }}</small>
                            </td>
                            <td>{{ $schedule->kind === 'admin' ? 'Penetapan Admin/HR' : 'Pengajuan Karyawan' }}</td>
                            <td><span class="status {{ \Illuminate\Support\Str::slug($schedule->status) }}">{{ $schedule->status }}</span></td>
                            <td>
                                <div class="row-actions">
                                    <a href="{{ route('tim1.schedules.show', $schedule) }}">Detail</a>
                                    @can('update', $schedule)
                                        <a href="{{ route('tim1.schedules.edit', $schedule) }}">Ubah</a>
                                    @endcan
                                    @can('revise', $schedule)
                                        <a href="{{ route('tim1.schedules.edit', $schedule) }}">Revisi</a>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty">Belum ada jadwal kerja fleksibel.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="pagination">
            @include('components.pagination', ['paginator' => $schedules])
        </div>
    </section>
@endsection
