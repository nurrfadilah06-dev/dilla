@extends('layouts.app')
@section('title', 'Invoice ' . $invoice->invoice_number)
@section('heading', 'Invoice')

@section('content')
    <div class="page-intro">
        <div><h1>Invoice {{ $invoice->invoice_number }}</h1><p>Halaman read-only.</p></div>
        <div>
            <a class="btn secondary" href="{{ route('modules.index', 'invoices') }}">Kembali</a>
            <a class="btn secondary" href="{{ route('modules.history', ['invoices', $invoice->id]) }}">Riwayat</a>
            <a class="btn primary" href="{{ route('invoices.print', $invoice->id) }}" target="_blank" rel="noopener">🖶 Cetak / PDF</a>
            <a class="btn secondary" href="{{ route('modules.edit', ['invoices', $invoice->id]) }}">Ubah</a>
        </div>
    </div>

    <section class="panel" style="margin-bottom:16px">
        <div class="panel-body">
        <div class="form-grid">
            <div class="field"><label>Klien</label><div>{{ $client->company_name ?? '—' }}</div></div>
            <div class="field"><label>Nomor Pesanan</label><div>{{ $order->order_number ?? '—' }}</div></div>
            <div class="field"><label>Tanggal Terbit</label><div>{{ \Carbon\Carbon::parse($invoice->issue_date)->format('d/m/Y') }}</div></div>
            <div class="field"><label>Jatuh Tempo</label><div>{{ $invoice->due_date ? \Carbon\Carbon::parse($invoice->due_date)->format('d/m/Y') : '—' }}</div></div>
            <div class="field"><label>Status</label><span class="status {{ \Illuminate\Support\Str::slug($invoice->status) }}">{{ $invoice->status }}</span></div>
            <div class="field"><label>Skema Pembayaran</label><div>{{ $invoice->payment_scheme }}{{ $invoice->payment_terms ? ' · '.$invoice->payment_terms : '' }}</div></div>
        </div>
        </div>
    </section>

    <section class="panel" style="margin-bottom:16px">
        <div class="panel-head"><div><h2>Item</h2></div></div>
        <div class="table-wrap"><table>
            <thead><tr><th>Produk/Jasa</th><th>Deskripsi</th><th>Satuan</th><th>Qty</th><th>Harga</th><th>Diskon</th><th>Subtotal</th></tr></thead>
            <tbody>
                @forelse($items as $it)
                    <tr><td>{{ $it->product_name }}</td><td>{{ $it->description ?: '—' }}</td><td>{{ $it->unit ?: '—' }}</td><td>{{ rtrim(rtrim(number_format($it->quantity,3,',','.'),'0'),',') }}</td><td>Rp {{ number_format($it->unit_price,0,',','.') }}</td><td>Rp {{ number_format($it->discount,0,',','.') }}</td><td class="strong">Rp {{ number_format($it->total,0,',','.') }}</td></tr>
                @empty
                    <tr><td colspan="7" class="empty">Tidak ada item.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>

    <section class="panel" style="margin-bottom:16px">
        <div class="panel-head"><div><h2>Ringkasan</h2></div></div>
        <div class="panel-body">
        <div class="form-grid">
            <div class="field"><label>Subtotal</label><div>Rp {{ number_format($invoice->subtotal,0,',','.') }}</div></div>
            <div class="field"><label>Pajak</label><div>Rp {{ number_format($invoice->tax_amount,0,',','.') }}</div></div>
            <div class="field"><label>Total Tagihan</label><div class="strong">Rp {{ number_format($total,0,',','.') }}</div></div>
            <div class="field"><label>Total Pembayaran</label><div class="strong">Rp {{ number_format($paid,0,',','.') }}</div></div>
            <div class="field"><label>Sisa Piutang</label><div class="strong" style="color:#b91c1c">Rp {{ number_format($outstanding,0,',','.') }}</div></div>
        </div>
        </div>
    </section>

    <section class="panel" style="margin-bottom:16px">
        <div class="panel-head"><div><h2>Transaksi Pembayaran</h2></div></div>
        <div class="table-wrap"><table>
            <thead><tr><th>Nomor</th><th>Tanggal</th><th>Jenis</th><th>Metode</th><th>Nominal</th><th>Referensi</th><th>Pencatat</th></tr></thead>
            <tbody>
                @forelse($payments as $p)
                    <tr><td>{{ $p->payment_number }}</td><td>{{ \Carbon\Carbon::parse($p->payment_date)->format('d/m/Y') }}</td><td>{{ $p->payment_type }}{{ $p->is_dp ? ' (DP)' : '' }}</td><td>{{ $p->payment_method ?: '—' }}</td><td class="strong">Rp {{ number_format($p->amount,0,',','.') }}</td><td>{{ $p->reference ?: '—' }}</td><td>{{ $p->recorded_by && isset($userNames[$p->recorded_by]) ? $userNames[$p->recorded_by] : '—' }}</td></tr>
                @empty
                    <tr><td colspan="7" class="empty">Belum ada pembayaran.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>

    <section class="panel">
        <div class="panel-head"><div><h2>Tindak Lanjut Penagihan</h2></div></div>
        <div class="table-wrap"><table>
            <thead><tr><th>Tanggal</th><th>Petugas</th><th>Hasil</th><th>Status</th></tr></thead>
            <tbody>
                @forelse($followups as $f)
                    <tr><td>{{ \Carbon\Carbon::parse($f->contacted_at)->format('d/m/Y H:i') }}</td><td>{{ $f->officer_name ?: '—' }}</td><td>{{ \Illuminate\Support\Str::limit($f->result ?? '',60) ?: '—' }}</td><td>{{ $f->status_penagihan ?: '—' }}</td></tr>
                @empty
                    <tr><td colspan="4" class="empty">Belum ada tindak lanjut.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>
@endsection
