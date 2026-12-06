@extends('layouts.app')
@section('title', 'Laporan Terpadu')
@section('heading', 'Laporan Terpadu')

@section('content')
    @php($canExport = \App\Support\MenuAccess::allowsAction(auth()->user(), 'reports', 'export'))
    @php($isPrint = $isPrint ?? false)
    <div class="page-intro no-print">
        <div>
            <h1>Pusat Laporan Terpadu</h1>
            <p>Laporan operasional dan keuangan dengan sumber data yang dipisahkan agar tidak terjadi penghitungan ganda.</p>
        </div>
        <div class="page-actions">
            @if($canExport)
                <a class="btn secondary" href="{{ route('reports.export', ['type' => $type, 'start' => $start, 'end' => $end]) }}">⇩ Ekspor CSV</a>
                @if(\App\Services\ReportExportService::xlsxAvailable())
                    <a class="btn secondary" href="{{ route('reports.export', ['type' => $type, 'start' => $start, 'end' => $end, 'format' => 'xlsx']) }}">⇩ Ekspor Excel</a>
                @endif
                @if(\App\Services\ReportExportService::pdfAvailable())
                    <a class="btn secondary" href="{{ route('reports.export', ['type' => $type, 'start' => $start, 'end' => $end, 'format' => 'pdf']) }}">⇩ Ekspor PDF</a>
                @endif
            @endif
            @if($type === 'laba-rugi')
                <a class="btn primary print-button"
                   href="{{ route('reports.index', ['type' => $type, 'start' => $start, 'end' => $end, 'print' => 1]) }}"
                   target="_blank" rel="noopener">Cetak / Simpan PDF</a>
            @endif
        </div>
    </div>

    <section class="panel no-print">
        <form class="toolbar module-filter-form" method="GET" action="{{ route('reports.index') }}">
            <label class="search-field">
                <span>Jenis Laporan</span>
                <select name="type">
                    @foreach($types as $key => $label)
                        <option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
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
                <a class="btn ghost" href="{{ route('reports.index') }}">Bulan Ini</a>
            </div>
        </form>
    </section>

    <div class="stat-grid report-summary no-print">
        <div class="stat-card">
            <div class="stat-card-top"><span class="stat-card-label">Nilai Ditagihkan (Invoice)</span><span class="stat-icon blue">▧</span></div>
            <strong>Rp {{ number_format($summary['invoiced'], 0, ',', '.') }}</strong>
            <small>{{ number_format($summary['invoicedCount'], 0, ',', '.') }} invoice terbit, tanpa yang dibatalkan.</small>
        </div>
        <div class="stat-card">
            <div class="stat-card-top"><span class="stat-card-label">Kas Diterima</span><span class="stat-icon green">✓</span></div>
            <strong>Rp {{ number_format($summary['received'], 0, ',', '.') }}</strong>
            <small>{{ number_format($summary['receivedCount'], 0, ',', '.') }} transaksi pembayaran pada periode.</small>
        </div>
        <div class="stat-card">
            <div class="stat-card-top"><span class="stat-card-label">Piutang Berjalan</span><span class="stat-icon amber">◷</span></div>
            <strong>Rp {{ number_format($summary['receivable'], 0, ',', '.') }}</strong>
            <small>{{ number_format($summary['receivableCount'], 0, ',', '.') }} invoice belum lunas pada periode laporan.</small>
        </div>
        <div class="stat-card">
            <div class="stat-card-top"><span class="stat-card-label">Sisa Utang</span><span class="stat-icon red">⇤</span></div>
            <strong>Rp {{ number_format($summary['debts'], 0, ',', '.') }}</strong>
            <small>Utang uang + barang yang tercatat pada periode, belum lunas.</small>
        </div>
    </div>

    <div class="stat-grid report-summary-secondary no-print">
        <div class="stat-card">
            <div class="stat-card-top"><span class="stat-card-label">Laba/Rugi Manajerial</span><span class="stat-icon {{ $summary['surplus'] < 0 ? 'red' : 'green' }}">₪</span></div>
            <strong>Rp {{ number_format($summary['surplus'], 0, ',', '.') }}</strong>
            <small>Pendapatan Selesai − beban operasional − payroll.</small>
        </div>
        <div class="stat-card">
            <div class="stat-card-top"><span class="stat-card-label">Nilai Penjualan</span><span class="stat-icon blue">▤</span></div>
            <strong>Rp {{ number_format($summary['orderValue'], 0, ',', '.') }}</strong>
            <small>{{ number_format($summary['orders'], 0, ',', '.') }} dokumen pesanan pada periode.</small>
        </div>
        <div class="stat-card">
            <div class="stat-card-top"><span class="stat-card-label">Pengeluaran Diakui</span><span class="stat-icon amber">↗</span></div>
            <strong>Rp {{ number_format($summary['expenses'], 0, ',', '.') }}</strong>
            <small>Disetujui/dibayar pada periode, dari {{ number_format($summary['expensesCount'], 0, ',', '.') }} pengeluaran.</small>
        </div>
        <div class="stat-card">
            <div class="stat-card-top"><span class="stat-card-label">Gaji Disetujui/Dibayar</span><span class="stat-icon green">Rp</span></div>
            <strong>Rp {{ number_format($summary['payroll'], 0, ',', '.') }}</strong>
            <small>Periode {{ $summary['period'] }}. Disetujui belum berarti dibayar.</small>
        </div>
    </div>

    {{-- Header khusus cetak: tampil hanya pada media print agar hasil PDF
         memiliki identitas dokumen, bukan hanya tabel tanpa judul. --}}
    <div class="print-header">
        <h2>PT LINY JAYA INFORMATIKA</h2>
        <p>{{ strtoupper($report['title']) }}</p>
        <div class="print-meta">
            <span>Periode: {{ \Carbon\Carbon::parse($start)->format('d/m/Y') }} s/d {{ \Carbon\Carbon::parse($end)->format('d/m/Y') }}</span>
            <span>Dicetak: {{ now()->translatedFormat('d F Y H:i') }}</span>
        </div>
    </div>

    <div class="report-meta">
        <div>
            <strong>{{ $report['title'] }}</strong>
            <span>Periode {{ $start }} s.d. {{ $end }} · {{ count($report['rows']) }} baris ditampilkan (maksimal 300 per laporan)</span>
        </div>
        <div class="report-meta-total">
            <span>Pengeluaran disetujui/dibayar</span>
            <strong>Rp {{ number_format($summary['expenses'], 0, ',', '.') }}</strong>
            <span>Gaji disetujui/dibayar</span>
            <strong>Rp {{ number_format($summary['payroll'], 0, ',', '.') }}</strong>
        </div>
    </div>

    <section class="panel">
        <div class="panel-head">
            <div>
                <h2>{{ $report['title'] }}</h2>
                <p>{{ $report['note'] }}</p>
            </div>
        </div>

        <div class="report-tabs">
            @foreach($types as $key => $label)
                <a class="report-tab {{ $type === $key ? 'active' : '' }}"
                   href="{{ route('reports.index', ['type' => $key, 'start' => $start, 'end' => $end]) }}">{{ $label }}</a>
            @endforeach
        </div>

        @if(!empty($report['totals'] ?? []))
            <div class="stat-grid {{ count($report['totals']) === 3 ? 'three' : '' }}">
                @foreach($report['totals'] as $total)
                    <div class="stat-card">
                        <div class="stat-card-top"><span class="stat-card-label">{{ $total['label'] }}</span></div>
                        <strong>{{ $total['display'] }}</strong>
                        @if(!empty($total['note']))<small>{{ $total['note'] }}</small>@endif
                    </div>
                @endforeach
            </div>
            <p class="report-totals-note">Total dihitung dari seluruh data pada periode, bukan hanya {{ count($report['rows']) }} baris yang ditampilkan di bawah.</p>
        @endif

        @if($type === 'laba-rugi' && !empty($profitLoss))
            @include('reports.partials.profit-loss', $profitLoss)
        @else
            <div class="table-wrap report-table">
                <table>
                    <thead>
                        <tr>
                            @foreach($report['columns'] as $column)
                                <th class="{{ !empty($column['money']) ? 'text-right' : '' }}">{{ $column['label'] }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($report['rows'] as $row)
                            @php($isDetail = str_starts_with((string) ($row['komponen'] ?? ''), '└'))
                            <tr class="{{ $isDetail ? 'report-detail-row' : '' }}">
                                @foreach($report['columns'] as $column)
                                    @php($value = $row[$column['key']] ?? '—')
                                    <td class="{{ !empty($column['money']) ? 'text-right strong' : '' }}">
                                        @if(!empty($column['money']))
                                            Rp {{ number_format((float) $value, 0, ',', '.') }}
                                        @else
                                            {{ $value === '' || $value === null ? '—' : $value }}
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($report['columns']) }}" class="empty">Belum ada data pada periode/filter ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($type === 'ringkasan')
                <p class="report-totals-note">
                    Baris bertanda └ adalah rincian dari kartu di atasnya. Kartu dan tabel memakai angka yang sama;
                    klik tab laporan terkait untuk melihat daftar transaksinya.
                </p>
                <div class="notice">
                    <strong>Cara membaca angka</strong>
                    <p>Nilai ditagihkan, kas diterima, piutang, biaya diakui, dan utang adalah lima hal berbeda. Jangan menjumlahkannya bersamaan. Untuk laba/rugi resmi, buka tab <a href="{{ route('reports.index', ['type' => 'laba-rugi', 'start' => $start, 'end' => $end]) }}">Laporan Laba/Rugi</a> yang sudah memiliki definisi biaya operasional dan payroll.</p>
                </div>
            @endif
        @endif
    </section>

    <div class="notice no-print">
        <strong>Status ketersediaan data</strong>
        <p>Laporan ini hanya menampilkan data yang benar-benar tercatat pada periode yang dipilih; rincian yang belum ada tidak ditampilkan sebagai angka.</p>
    </div>

    @if($isPrint)
        <script>window.addEventListener('load', () => window.print());</script>
    @endif
@endsection