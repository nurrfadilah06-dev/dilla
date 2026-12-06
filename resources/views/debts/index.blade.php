@extends('layouts.app')
@section('title', 'Utang')
@section('heading', 'Utang')

@section('content')
    @php
        $rupiah = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
        $statuses = ['Belum Dibayar', 'Dibayar Sebagian', 'Lunas', 'Jatuh Tempo', 'Dibatalkan'];
    @endphp

    <div class="page-intro">
        <div>
            <h1>Utang Perusahaan</h1>
            <p>Kelola seluruh kewajiban Utang Uang dan Utang Barang dalam satu daftar berdasarkan jenis utang.</p>
        </div>
        <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
            @if($canMaster)
                <a class="btn secondary" href="{{ route('modules.index', 'utang') }}">Master Kreditur</a>
            @endif
            @if($canCreate)
                <a class="btn primary" href="{{ route('debts.create', ['jenis' => $filters['jenis'] ?: null]) }}">＋ Tambah Utang</a>
            @endif
        </div>
    </div>

    <div class="stat-grid">
        <div class="stat-card">
            <div class="stat-card-top"><span class="stat-card-label">Total Sisa Utang</span><span class="stat-icon red">⇤</span></div>
            <strong class="text-danger">{{ $rupiah($summary['total_remaining']) }}</strong>
            <small>Gabungan Utang Uang &amp; Utang Barang</small>
        </div>
        <div class="stat-card">
            <div class="stat-card-top"><span class="stat-card-label">Sisa Utang Uang</span><span class="stat-icon">Rp</span></div>
            <strong>{{ $rupiah($summary['money_remaining']) }}</strong>
            <small>Pinjaman / kewajiban tunai</small>
        </div>
        <div class="stat-card">
            <div class="stat-card-top"><span class="stat-card-label">Sisa Utang Barang</span><span class="stat-icon">▣</span></div>
            <strong>{{ $rupiah($summary['goods_remaining']) }}</strong>
            <small>Pembelian barang belum lunas</small>
        </div>
        <div class="stat-card">
            <div class="stat-card-top"><span class="stat-card-label">Utang Aktif</span><span class="stat-icon">#</span></div>
            <strong>{{ number_format($summary['unpaid_count']) }}</strong>
            <small>Belum lunas / dibayar sebagian</small>
        </div>
    </div>

    <section class="panel">
        <div class="panel-head">
            <div>
                <h2>Daftar Utang</h2>
                <p>{{ $rows->total() }} data ditemukan</p>
            </div>
        </div>

        <form class="toolbar module-filter-form" method="GET" action="{{ route('debts.index') }}">
            <label class="search-field">
                <span>Cari data</span>
                <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Nomor, kreditur, pemasok, barang...">
            </label>
            <label class="search-field">
                <span>Jenis Utang</span>
                <select name="jenis">
                    <option value="">Semua Jenis</option>
                    <option value="money_debts" @selected($filters['jenis'] === 'money_debts')>Utang Uang</option>
                    <option value="goods_debts" @selected($filters['jenis'] === 'goods_debts')>Utang Barang</option>
                </select>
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
            <label class="search-field">
                <span>Dari Tanggal</span>
                <input type="date" name="tanggal_mulai" value="{{ $filters['tanggal_mulai'] }}">
            </label>
            <label class="search-field">
                <span>Sampai Tanggal</span>
                <input type="date" name="tanggal_akhir" value="{{ $filters['tanggal_akhir'] }}">
                @error('tanggal_akhir')<small class="field-error">{{ $message }}</small>@enderror
            </label>
            <div class="filter-actions">
                <button class="btn secondary" type="submit">Terapkan Filter</button>
                <a class="btn ghost" href="{{ route('debts.index') }}">Reset</a>
            </div>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Jenis Utang</th>
                        <th>Nomor Utang</th>
                        <th>Kreditur / Pemasok</th>
                        <th>Rincian / Barang</th>
                        <th>Tanggal</th>
                        <th>Jatuh Tempo</th>
                        <th>Total Nilai</th>
                        <th>Dibayar</th>
                        <th>Sisa</th>
                        <th>Status</th>
                        <th>Bukti</th>
                        <th class="actions-col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr>
                            <td>
                                <span class="status {{ $row['debt_type'] === 'money_debts' ? 'proses' : 'terkirim' }}">
                                    {{ $row['type_label'] }}
                                </span>
                            </td>
                            <td class="strong">{{ $row['debt_number'] }}</td>
                            <td>{{ $row['party'] }}</td>
                            <td>{{ \Illuminate\Support\Str::limit($row['detail'], 60) }}</td>
                            <td>{{ $row['date'] ? \Carbon\Carbon::parse($row['date'])->format('d/m/Y') : '—' }}</td>
                            <td>{{ $row['due_date'] ? \Carbon\Carbon::parse($row['due_date'])->format('d/m/Y') : '—' }}</td>
                            <td class="strong">{{ $rupiah($row['total_amount']) }}</td>
                            <td>{{ $rupiah($row['paid_amount']) }}</td>
                            <td class="strong">{{ $rupiah($row['remaining_amount']) }}</td>
                            <td>
                                <span class="status {{ \Illuminate\Support\Str::slug($row['status']) }}">{{ $row['status'] }}</span>
                            </td>
                            <td>
                                @if($row['has_file'] && $row['can_download'])
                                    <a class="table-link" href="{{ route('modules.file', [$row['debt_type'], $row['id']]) }}">Unduh file ↗</a>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                            <td>
                                <div class="row-actions">
                                    @if($row['can_edit'])
                                        <a href="{{ route('modules.edit', [$row['debt_type'], $row['id'], 'from' => 'utang']) }}">Ubah</a>
                                    @endif
                                    @if($row['can_pay'])
                                        <a href="{{ route('debts.payment.create', [$row['debt_type'], $row['id'], 'from' => 'utang']) }}">Bayar/Cicil</a>
                                    @endif
                                    @if(! $row['can_edit'] && ! $row['can_pay'])
                                        <span class="muted">Hanya lihat</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="12" class="empty">
                                Belum ada data utang pada filter ini.
                                @if($canCreate)
                                    Gunakan tombol <strong>Tambah Utang</strong> di atas untuk mencatat Utang Uang atau Utang Barang.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="pagination">
            @include('components.pagination', ['paginator' => $rows])
        </div>
    </section>
@endsection
