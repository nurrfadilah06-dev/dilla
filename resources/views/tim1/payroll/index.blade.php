@extends('layouts.app')
@section('title', auth()->user()->role === 'director' ? 'Persetujuan Slip Gaji' : 'Penggajian')
@section('heading', auth()->user()->role === 'director' ? 'Persetujuan Slip Gaji' : 'Penggajian')

@section('content')
    @php
        $user = auth()->user();
        $isDirector = $user->role === 'director';
        $isFinance = $user->role === 'finance';
        $canCreate = $user->can('create', \App\Models\Payroll::class);
    @endphp

    <div class="page-intro">
        <div>
            <h1>{{ $isDirector ? 'Persetujuan Slip Gaji Direktur' : ($isFinance ? 'Pembayaran Gaji Finance' : 'Manajemen Penggajian') }}</h1>
            <p>
                @if($isDirector)
                    Periksa rincian gaji pokok, tunjangan, insentif, dan potongan sebelum menerbitkan slip gaji resmi.
                @elseif($isFinance)
                    Lihat payroll yang telah disetujui Direktur dan catat bukti pembayaran gaji.
                @elseif($user->role === 'staff')
                    Daftar slip gaji resmi Anda yang telah disetujui Direktur.
                @else
                    Susun payroll otomatis dari gaji pokok karyawan, lengkapi rincian komponen, dan ajukan ke Direktur.
                @endif
            </p>
        </div>
        @if($canCreate)
            <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                <form method="POST" action="{{ route('tim1.payroll.generate-batch') }}" style="display: inline-flex; gap: 6px; align-items: center;"
                      onsubmit="return confirm('Buat draft payroll massal untuk semua karyawan aktif pada periode terpilih?')">
                    @csrf
                    <x-month-picker id="batch-period" name="period"
                                    :value="$filters['periode'] ?: now()->format('Y-m')"
                                    label="Pilih periode generate massal" />
                    <button class="btn secondary" type="submit">⚡ Generate Massal</button>
                </form>
                <a class="btn primary" href="{{ route('tim1.payroll.create') }}">＋ Buat Payroll</a>
            </div>
        @endif
    </div>

    @if($user->role !== 'staff')
        <div class="stat-grid three">
            <div class="stat-card">
                <div class="stat-card-top">
                    <span class="stat-card-label">Menunggu Persetujuan Direktur</span>
                    <span class="stat-icon amber">◷</span>
                </div>
                <strong>{{ $pendingDirectorCount }}</strong>
                <small>Siap diperiksa Direktur</small>
            </div>
            <div class="stat-card">
                <div class="stat-card-top">
                    <span class="stat-card-label">Disetujui (Siap Dibayar)</span>
                    <span class="stat-icon">✓</span>
                </div>
                <strong>{{ $approvedReadyPayCount }}</strong>
                <small>Menunggu pencatatan Finance</small>
            </div>
            <div class="stat-card">
                <div class="stat-card-top">
                    <span class="stat-card-label">Draft / Perlu Revisi</span>
                    <span class="stat-icon green">✎</span>
                </div>
                <strong>{{ $draftCount }}</strong>
                <small>Dikelola HR sebelum diajukan</small>
            </div>
        </div>
    @endif

    <section class="panel">
        <div class="panel-head">
            <div>
                <h2>Daftar Penggajian</h2>
                <p>{{ $payrolls->total() }} data ditemukan</p>
            </div>
        </div>

        <form class="toolbar module-filter-form" method="GET" action="{{ route('tim1.payroll.index') }}">
            <label class="search-field">
                <span>Cari Karyawan</span>
                <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Nama, kode, atau departemen...">
            </label>
            <div class="search-field">
                <span>Periode</span>
                <x-month-picker id="filter-periode" name="periode"
                                :value="$filters['periode']"
                                :allow-empty="true"
                                label="Filter periode penggajian" />
            </div>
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
                <a class="btn ghost" href="{{ route('tim1.payroll.index') }}">Reset</a>
            </div>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Karyawan</th>
                        <th>Periode</th>
                        <th>Gaji Pokok</th>
                        <th>Tunjangan</th>
                        <th>Insentif</th>
                        <th>Potongan</th>
                        <th>Gaji Bersih</th>
                        <th>Status</th>
                        <th class="actions-col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($payrolls as $payroll)
                        <tr>
                            <td>
                                <div class="strong">{{ $payroll->employee?->name ?? '—' }}</div>
                                <small class="muted">{{ $payroll->employee?->employee_code }} · {{ $payroll->employee?->position ?: '—' }}</small>
                            </td>
                            <td>{{ $payroll->payroll_period }}</td>
                            <td>Rp {{ number_format((float) $payroll->basic_salary, 0, ',', '.') }}</td>
                            <td>Rp {{ number_format((float) ($payroll->allowance ?? 0), 0, ',', '.') }}</td>
                            <td>Rp {{ number_format((float) ($payroll->total_incentive ?? 0), 0, ',', '.') }}</td>
                            <td style="color: #b91c1c;">- Rp {{ number_format((float) ($payroll->deduction ?? 0), 0, ',', '.') }}</td>
                            <td class="strong">Rp {{ number_format((float) $payroll->net_salary, 0, ',', '.') }}</td>
                            <td>
                                <span class="status {{ \Illuminate\Support\Str::slug($payroll->status) }}">{{ $payroll->status }}</span>
                            </td>
                            <td>
                                <div class="row-actions">
                                    <a href="{{ route('tim1.payroll.show', $payroll) }}">
                                        {{ $isDirector && $payroll->status === config('tim1.payroll.pending_status') ? 'Periksa & Putuskan' : 'Detail' }}
                                    </a>
                                    @can('editItems', $payroll)
                                        <a href="{{ route('tim1.payroll.items.edit', $payroll) }}">Rincian</a>
                                    @endcan
                                    @can('viewSlip', $payroll)
                                        <a class="table-link" href="{{ route('tim1.payroll.slip', $payroll) }}" target="_blank">📄 Slip</a>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="empty">Belum ada data penggajian yang sesuai filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="pagination">
            @include('components.pagination', ['paginator' => $payrolls])
        </div>
    </section>
@endsection
