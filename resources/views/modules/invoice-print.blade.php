<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Invoice {{ $invoice->invoice_number }} · PT Liny Jaya Informatika</title>
    @php
        $rupiah = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
        $tgl = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d/m/Y') : '—';
        $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',');
        $statusColor = match ($invoice->status) {
            'Lunas' => ['bg' => '#dcfce7', 'fg' => '#15803d', 'bd' => '#86efac'],
            'Dibatalkan' => ['bg' => '#fee2e2', 'fg' => '#b91c1c', 'bd' => '#fca5a5'],
            'Draft' => ['bg' => '#f1f5f9', 'fg' => '#475569', 'bd' => '#cbd5e1'],
            'Jatuh Tempo' => ['bg' => '#fef3c7', 'fg' => '#b45309', 'bd' => '#fcd34d'],
            'Sebagian Dibayar' => ['bg' => '#e0e7ff', 'fg' => '#4338ca', 'bd' => '#c7d2fe'],
            default => ['bg' => '#dbeafe', 'fg' => '#1d4ed8', 'bd' => '#bfdbfe'],
        };
    @endphp
    <style>
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body {
            font-family: 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            color: #1e293b;
            background: #eef2f7;
            font-size: 13px;
            line-height: 1.5;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .toolbar {
            position: sticky; top: 0; z-index: 10;
            display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;
            padding: 12px 20px; background: #0f172a; color: #fff;
        }
        .toolbar span { font-size: 12px; color: #94a3b8; }
        .toolbar .actions { display: flex; gap: 8px; flex-wrap: wrap; }
        .btn {
            display: inline-block; padding: 8px 16px; border-radius: 8px; border: 1px solid transparent;
            font-size: 13px; font-weight: 600; cursor: pointer; text-decoration: none; line-height: 1.2;
        }
        .btn-primary { background: #2563eb; color: #fff; }
        .btn-secondary { background: transparent; color: #e2e8f0; border-color: #475569; }
        .page {
            max-width: 820px; margin: 24px auto; background: #fff; padding: 40px;
            border-radius: 10px; box-shadow: 0 8px 30px rgba(15, 23, 42, .12);
        }
        .doc-header {
            display: flex; justify-content: space-between; align-items: flex-start; gap: 20px;
            padding-bottom: 20px; border-bottom: 2px solid #0f172a; flex-wrap: wrap;
        }
        .brand { display: flex; align-items: center; gap: 14px; }
        .brand img { width: 54px; height: 54px; object-fit: contain; }
        .brand h1 { margin: 0; font-size: 17px; letter-spacing: .4px; color: #0f172a; }
        .brand p { margin: 2px 0 0; font-size: 11px; color: #64748b; }
        .doc-title { text-align: right; }
        .doc-title .label {
            display: inline-block; padding: 4px 12px; border-radius: 6px;
            font-size: 11px; font-weight: 700; letter-spacing: 1.5px;
            background: {{ $statusColor['bg'] }}; color: {{ $statusColor['fg'] }};
            border: 1px solid {{ $statusColor['bd'] }};
        }
        .doc-title h2 { margin: 8px 0 0; font-size: 24px; letter-spacing: 2px; color: #0f172a; }
        .doc-title .number { margin: 2px 0 0; font-size: 13px; font-weight: 700; color: #334155; }
        .meta-grid {
            display: grid; grid-template-columns: 1fr 1fr; gap: 20px;
            padding: 20px 0; border-bottom: 1px solid #e2e8f0;
        }
        .meta-grid h3 {
            margin: 0 0 6px; font-size: 10px; letter-spacing: 1.2px; text-transform: uppercase; color: #94a3b8;
        }
        .meta-grid p { margin: 0; font-size: 13px; }
        .meta-grid .strong { font-weight: 700; color: #0f172a; }
        .meta-grid .muted { color: #64748b; font-size: 12px; }
        .items-wrap { width: 100%; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 22px; font-size: 12px; table-layout: fixed; }
        table.items thead th {
            background: #0f172a; color: #fff; padding: 9px 10px; text-align: left;
            font-size: 10px; letter-spacing: .8px; text-transform: uppercase; font-weight: 600;
            overflow-wrap: break-word;
        }
        table.items tbody td { padding: 9px 10px; border-bottom: 1px solid #e2e8f0; vertical-align: top; overflow-wrap: break-word; }
        table.items tbody tr:nth-child(even) { background: #f8fafc; }
        .num { text-align: right; white-space: nowrap; }
        .center { text-align: center; }
        .empty-row { text-align: center; color: #94a3b8; font-style: italic; padding: 18px !important; }
        .summary-wrap { display: flex; justify-content: flex-end; margin-top: 20px; }
        table.summary { width: 320px; border-collapse: collapse; font-size: 12.5px; }
        table.summary td { padding: 6px 10px; }
        table.summary td.label { color: #64748b; }
        table.summary td.value { text-align: right; white-space: nowrap; font-weight: 600; }
        table.summary tr.total td {
            border-top: 2px solid #0f172a; padding-top: 10px; font-size: 14px; font-weight: 800; color: #0f172a;
        }
        table.summary tr.paid td.value { color: #15803d; }
        table.summary tr.outstanding td.value { color: #b91c1c; font-size: 14px; }
        .terms { margin-top: 24px; padding: 14px 16px; background: #f8fafc; border-left: 3px solid #2563eb; border-radius: 4px; font-size: 12px; color: #475569; }
        .terms strong { color: #0f172a; }
        .signatures { display: flex; justify-content: space-between; gap: 40px; margin-top: 46px; }
        .signatures div { flex: 1; text-align: center; font-size: 12px; color: #475569; }
        .signatures .line { margin-top: 60px; border-top: 1px solid #94a3b8; padding-top: 6px; font-weight: 700; color: #0f172a; }
        .doc-footer {
            margin-top: 32px; padding-top: 14px; border-top: 1px solid #e2e8f0;
            font-size: 10px; color: #94a3b8; text-align: center;
        }
        @media print {
            @page { size: A4; margin: 14mm; }
            body { background: #fff; font-size: 11.5px; }
            .toolbar, .no-print { display: none !important; }
            .page {
                max-width: 100%; margin: 0; padding: 0; border-radius: 0; box-shadow: none;
            }
            table.items { page-break-inside: auto; }
            table.items tr { page-break-inside: avoid; }
            .signatures { page-break-inside: avoid; }
        }
        @media (max-width: 640px) {
            .page { margin: 0; border-radius: 0; padding: 20px; }
            .meta-grid { grid-template-columns: 1fr; gap: 14px; }
            .doc-title { text-align: left; }
            .summary-wrap { justify-content: stretch; }
            table.summary { width: 100%; }
            /* Tabel item tetap punya lebar minimum agar angka tidak terpotong;
               gulir horizontal di dalam kartu, bukan pada seluruh halaman. */
            .items-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
            table.items { min-width: 720px; }
        }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <span>Pratinjau cetak — gunakan “Cetak / Simpan PDF”, lalu pilih <em>Simpan sebagai PDF</em> pada dialog cetak.</span>
        <div class="actions">
            <button type="button" class="btn btn-primary" onclick="window.print()">🖶 Cetak / Simpan PDF</button>
            <a class="btn btn-secondary" href="{{ route('invoices.detail', $invoice->id) }}">← Kembali ke detail</a>
        </div>
    </div>

    <main class="page">
        <header class="doc-header">
            <div class="brand">
                <img src="{{ asset('assets/logo.webp') }}" alt="Logo PT Liny Jaya Informatika">
                <div>
                    <h1>PT LINY JAYA INFORMATIKA</h1>
                    <p>Teknologi Informasi &amp; Layanan Digital</p>
                    <p>Makassar, Sulawesi Selatan · sim.sistemlji.com</p>
                </div>
            </div>
            <div class="doc-title">
                <span class="label">{{ strtoupper($invoice->status) }}</span>
                <h2>INVOICE</h2>
                <p class="number">{{ $invoice->invoice_number }}</p>
            </div>
        </header>

        <section class="meta-grid">
            <div>
                <h3>Ditagihkan kepada</h3>
                <p class="strong">{{ $client->company_name ?? '—' }}</p>
                @if(! empty($client->contact_name))
                    <p class="muted">Up. {{ $client->contact_name }}</p>
                @endif
                @if(! empty($client->address))
                    <p class="muted">{{ $client->address }}</p>
                @endif
                @if(! empty($client->phone) || ! empty($client->email))
                    <p class="muted">{{ collect([$client->phone, $client->email])->filter()->implode(' · ') }}</p>
                @endif
            </div>
            <div>
                <h3>Detail Dokumen</h3>
                <p><span class="muted">Tanggal Terbit:</span> <strong>{{ $tgl($invoice->issue_date) }}</strong></p>
                <p><span class="muted">Jatuh Tempo:</span> <strong>{{ $tgl($invoice->due_date) }}</strong></p>
                @if(! empty($order))
                    <p><span class="muted">No. Pesanan:</span> {{ $order->order_number }}</p>
                @endif
                @if(! empty($invoice->payment_scheme))
                    <p><span class="muted">Skema:</span> {{ $invoice->payment_scheme }}{{ $invoice->payment_terms ? ' · ' . $invoice->payment_terms : '' }}</p>
                @endif
            </div>
        </section>

        <div class="items-wrap">
        <table class="items">
            <thead>
                <tr>
                    <th style="width:46px">No</th>
                    <th style="width:23%">Produk / Jasa</th>
                    <th>Deskripsi</th>
                    <th class="center" style="width:42px">Qty</th>
                    <th class="center" style="width:64px">Satuan</th>
                    <th class="num" style="width:100px">Harga</th>
                    <th class="num" style="width:80px">Diskon</th>
                    <th class="num" style="width:108px">Subtotal</th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $index => $it)
                    <tr>
                        <td class="center">{{ $index + 1 }}</td>
                        <td><strong>{{ $it->product_name }}</strong></td>
                        <td>{{ $it->description ?: '—' }}</td>
                        <td class="center">{{ $qty($it->quantity) }}</td>
                        <td class="center">{{ $it->unit ?: '—' }}</td>
                        <td class="num">{{ $rupiah($it->unit_price) }}</td>
                        <td class="num">{{ $rupiah($it->discount ?? 0) }}</td>
                        <td class="num"><strong>{{ $rupiah($it->total) }}</strong></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="empty-row">Belum ada rincian item untuk invoice ini.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        </div>

        <div class="summary-wrap">
            <table class="summary">
                <tr>
                    <td class="label">Subtotal</td>
                    <td class="value">{{ $rupiah($subtotal) }}</td>
                </tr>
                <tr>
                    <td class="label">Pajak</td>
                    <td class="value">{{ $rupiah($tax) }}</td>
                </tr>
                <tr class="total">
                    <td>Total Tagihan</td>
                    <td class="value">{{ $rupiah($total) }}</td>
                </tr>
                <tr class="paid">
                    <td class="label">Sudah Dibayar</td>
                    <td class="value">{{ $rupiah($paid) }}</td>
                </tr>
                <tr class="outstanding">
                    <td><strong>Sisa Tagihan</strong></td>
                    <td class="value">{{ $rupiah($outstanding) }}</td>
                </tr>
            </table>
        </div>

        <div class="terms">
            <strong>Ketentuan pembayaran:</strong>
            Pembayaran dilakukan paling lambat <strong>{{ $tgl($invoice->due_date) }}</strong>
            melalui transfer ke rekening resmi PT Liny Jaya Informatika.
            Cantumkan nomor invoice <strong>{{ $invoice->invoice_number }}</strong> pada berita transfer.
            @if($outstanding <= 0.005)
                <br><strong>Status: LUNAS.</strong> Terima kasih atas pembayaran Anda.
            @endif
        </div>

        <div class="signatures">
            <div>
                <div>Diterbitkan oleh,</div>
                <div class="line">Bagian Keuangan</div>
            </div>
            <div>
                <div>Diterima oleh,</div>
                <div class="line">{{ $client->company_name ?? 'Klien' }}</div>
            </div>
        </div>

        <footer class="doc-footer">
            Dokumen ini diterbitkan secara elektronik oleh Sistem Informasi Manajemen PT Liny Jaya Informatika (SIM-LJI)
            dan sah tanpa tanda tangan basah bila disertai verifikasi data sistem.
        </footer>
    </main>
</body>
</html>
