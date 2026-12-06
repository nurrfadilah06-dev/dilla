@extends('layouts.app')
@section('title', 'Piutang')
@section('heading', 'Piutang')

@section('content')
    @php
        $labels = ['belum_jatuh_tempo'=>'Belum Jatuh Tempo','jatuh_tempo'=>'Jatuh Tempo','terlambat'=>'Terlambat','sebagian_dibayar'=>'Sebagian Dibayar','lunas'=>'Lunas'];
        $rupiah = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    @endphp

    <div class="page-intro">
        <div>
            <h1>Piutang</h1>
            <p>Sisa tagihan invoice + aging + riwayat tindak lanjut penagihan. Saldo dihitung dari total invoice dikurangi pembayaran (tidak ada penyimpanan ganda).</p>
        </div>
        <a class="btn primary" href="{{ route('modules.index', 'payments') }}">+ Catat Pembayaran</a>
    </div>

    {{-- KPI ringkasan --}}
    <div class="stat-grid">
        <div class="stat-card">
            <div class="stat-card-top"><span class="stat-card-label">Total Piutang</span><span class="stat-icon">Rp</span></div>
            <strong>{{ $rupiah($grandTotal) }}</strong>
            <small>sisa tagihan belum lunas</small>
        </div>
        <div class="stat-card">
            <div class="stat-card-top"><span class="stat-card-label">Invoice Belum Lunas</span><span class="stat-icon">#</span></div>
            <strong>{{ $count }}</strong>
            <small>{{ $shownCount }} tampil pada filter ini</small>
        </div>
        <div class="stat-card">
            <div class="stat-card-top"><span class="stat-card-label">Terlambat</span><span class="stat-icon red">!</span></div>
            <strong class="text-danger">{{ $rupiah($overdueTotal) }}</strong>
            <small>melewati jatuh tempo</small>
        </div>
        <div class="stat-card">
            <div class="stat-card-top"><span class="stat-card-label">Invoice Terlambat</span><span class="stat-icon red">#</span></div>
            <strong class="text-danger">{{ $overdueCount }}</strong>
            <small>aging &gt; 0 hari</small>
        </div>
    </div>

    {{-- Filter --}}
    <section class="panel panel-filter">
        <form class="toolbar module-filter-form" method="GET" action="{{ route('piutang') }}">
            <label class="search-field">
                <span>Filter status piutang</span>
                <select name="filter">
                    <option value="">Semua</option>
                    @foreach($labels as $k=>$v)
                        <option value="{{ $k }}" @selected(($filter ?? '')===$k)>{{ $v }}</option>
                    @endforeach
                </select>
            </label>
            <div class="filter-actions">
                <button class="btn secondary" type="submit">Terapkan</button>
                <a class="btn ghost" href="{{ route('piutang') }}">Reset</a>
            </div>
        </form>
    </section>

    {{-- Aging --}}
    <section class="panel">
        <div class="panel-head"><div><h2>Aging Piutang</h2><p>Kelompokkan sisa piutang berdasarkan umur jatuh tempo.</p></div></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Bucket</th><th class="num">Jumlah</th><th class="num">Total</th></tr></thead>
                <tbody>
                    @foreach($buckets as $b)
                        <tr>
                            <td>{{ $b['label'] }}</td>
                            <td class="num">{{ $b['count'] }}</td>
                            <td class="num strong">{{ $rupiah($b['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr><td class="strong">Total</td><td class="num strong">{{ $count }}</td><td class="num strong">{{ $rupiah($grandTotal) }}</td></tr>
                </tfoot>
            </table>
        </div>
    </section>

    {{-- Daftar --}}
    <section class="panel">
        <div class="panel-head">
            <div><h2>Daftar Piutang</h2><p>{{ $shownCount }} invoice pada filter ini</p></div>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Invoice</th><th>Klien</th><th>Terbit</th><th>Jatuh Tempo</th><th>Status</th>
                        <th class="num">Total</th><th class="num">Terbayar</th><th class="num">Sisa</th><th class="num">Umur</th><th>Penagihan</th><th class="actions-col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $row)
                        <tr>
                            <td><a class="table-link" href="{{ route('invoices.detail', $row['id']) }}">{{ $row['invoice_number'] }}</a></td>
                            <td>{{ $row['client_name'] }}</td>
                            <td>{{ $row['issue_date'] ? \Carbon\Carbon::parse($row['issue_date'])->format('d/m/Y') : '—' }}</td>
                            <td>{{ $row['due_date'] ? \Carbon\Carbon::parse($row['due_date'])->format('d/m/Y') : '—' }}</td>
                            <td><span class="status {{ \Illuminate\Support\Str::slug($row['status']) }}">{{ $row['status'] }}</span></td>
                            <td class="num">{{ $rupiah($row['total']) }}</td>
                            <td class="num">{{ $rupiah($row['paid']) }}</td>
                            <td class="num strong">{{ $rupiah($row['outstanding']) }}</td>
                            <td class="num">{{ $row['overdue_days'] > 0 ? $row['overdue_days'].' hari' : '—' }}</td>
                            <td>{{ $row['status_penagihan'] ?: '—' }}</td>
                            <td class="actions-col">
                                <div class="row-actions">
                                    <a href="{{ route('invoices.detail', $row['id']) }}">Detail</a>
                                    <details class="followup-details">
                                        <summary class="link-primary">Tindak lanjut</summary>
                                        <form class="followup-form" method="POST" action="{{ route('piutang.followup', $row['id']) }}">
                                            @csrf
                                            <div class="field"><label>Tanggal kontak</label><input type="date" name="contacted_at" value="{{ now()->toDateString() }}"></div>
                                            <div class="field"><label>Metode</label><input type="text" name="contact_method" placeholder="Telepon/WhatsApp/Email"></div>
                                            <div class="field"><label>Kontak klien</label><input type="text" name="contact_person"></div>
                                            <div class="field"><label>Status penagihan</label><input type="text" name="status_penagihan" placeholder="Janji Bayar/Terlambat/Lunas"></div>
                                            <div class="field wide"><label>Hasil</label><textarea name="result" rows="2"></textarea></div>
                                            <div class="field"><label>Rencana tindak lanjut</label><input type="text" name="next_action_note"></div>
                                            <div class="field"><label>Tanggal tindak lanjut</label><input type="date" name="next_action_at"></div>
                                            <div class="form-actions"><button class="btn primary btn-sm" type="submit">Simpan</button></div>
                                        </form>
                                    </details>
                                    <a href="{{ route('modules.history', ['invoices', $row['id']]) }}">Riwayat</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="11" class="empty">
                            @if(($filter ?? '')==='') Tidak ada piutang. Semua invoice sudah lunas.
                            @else Tidak ada invoice pada filter ini. @endif
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
