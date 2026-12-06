@extends('layouts.app')
@section('title', 'Detail Penggajian · ' . ($payroll->employee?->name ?? 'Karyawan'))
@section('heading', 'Detail Penggajian')

@section('content')
    @php
        $allowances = $payroll->items->where('component_type', 'allowance');
        $incentives = $payroll->items->where('component_type', 'incentive');
        $deductions = $payroll->items->where('component_type', 'deduction');
    @endphp

    <div class="page-intro">
        <div>
            <h1>Detail Penggajian — {{ $payroll->employee?->name }}</h1>
            <p>
                Kode: <strong>{{ $payroll->employee?->employee_code }}</strong> ·
                Departemen: <strong>{{ $payroll->employee?->department ?: '—' }}</strong> ·
                Jabatan: <strong>{{ $payroll->employee?->position ?: '—' }}</strong> ·
                Periode: <strong>{{ $payroll->payroll_period }}</strong>
            </p>
        </div>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <a class="btn secondary" href="{{ route('tim1.payroll.index') }}">← Kembali</a>
            @can('editItems', $payroll)
                <a class="btn secondary" href="{{ route('tim1.payroll.items.edit', $payroll) }}">✎ Ubah Rincian Komponen</a>
            @endcan
            @can('viewSlip', $payroll)
                <a class="btn primary" href="{{ route('tim1.payroll.slip', $payroll) }}" target="_blank">📄 Lihat Slip Gaji</a>
            @endcan
        </div>
    </div>

    <div class="stat-grid">
        <div class="stat-card">
            <span class="stat-card-label">Gaji Pokok (Snapshot)</span>
            <strong style="font-size: 20px;">Rp {{ number_format((float) $payroll->basic_salary, 0, ',', '.') }}</strong>
            <small>Terkunci saat payroll dibuat</small>
        </div>
        <div class="stat-card">
            <span class="stat-card-label">Tunjangan + Insentif</span>
            <strong style="font-size: 20px;">Rp {{ number_format((float) ($payroll->allowance ?? 0) + (float) ($payroll->total_incentive ?? 0), 0, ',', '.') }}</strong>
            <small>Tunjangan Rp {{ number_format((float) ($payroll->allowance ?? 0), 0, ',', '.') }} · Insentif Rp {{ number_format((float) ($payroll->total_incentive ?? 0), 0, ',', '.') }}</small>
        </div>
        <div class="stat-card">
            <span class="stat-card-label">Total Potongan</span>
            <strong style="font-size: 20px; color: var(--red);">- Rp {{ number_format((float) ($payroll->deduction ?? 0), 0, ',', '.') }}</strong>
            <small>{{ $deductions->count() }} rincian potongan</small>
        </div>
        <div class="stat-card">
            <span class="stat-card-label">Gaji Bersih (Net Salary)</span>
            <strong style="font-size: 20px; color: var(--green);">Rp {{ number_format((float) $payroll->net_salary, 0, ',', '.') }}</strong>
            <small><span class="status {{ \Illuminate\Support\Str::slug($payroll->status) }}">{{ $payroll->status }}</span></small>
        </div>
    </div>

    @if($payroll->status === config('tim1.payroll.rejected_status', 'Ditolak Direktur') && $payroll->rejection_reason)
        <div class="alert error" style="margin-bottom: 18px;">
            <span class="alert-symbol">!</span>
            <span><strong>Ditolak Direktur ({{ $payroll->rejected_by_name ?: ($payroll->rejectedByUser?->name ?? 'Direktur') }}):</strong> {{ $payroll->rejection_reason }}</span>
        </div>
    @endif

    @if($payroll->return_note && $payroll->status === 'Draft')
        <div class="alert error" style="margin-bottom: 18px;">
            <span class="alert-symbol">!</span>
            <span><strong>Catatan Pengembalian:</strong> {{ $payroll->return_note }}</span>
        </div>
    @endif

    <section class="panel">
        <div class="panel-head">
            <div>
                <h2>Rincian Tunjangan, Insentif, dan Potongan</h2>
                <p>Seluruh alasan komponen ditampilkan untuk transparansi pemeriksaan Direktur.</p>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Jenis</th>
                        <th>Nama Komponen</th>
                        <th>Periode</th>
                        <th>Nominal</th>
                        <th>Keterangan / Alasan</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><span class="status aktif">Gaji Pokok</span></td>
                        <td class="strong">Gaji Pokok Karyawan</td>
                        <td>{{ $payroll->payroll_period }}</td>
                        <td class="strong">Rp {{ number_format((float) $payroll->basic_salary, 0, ',', '.') }}</td>
                        <td>Diambil otomatis dari Data Karyawan</td>
                    </tr>
                    @foreach($allowances as $item)
                        <tr>
                            <td><span class="status disetujui">Tunjangan</span></td>
                            <td>{{ $item->name }}</td>
                            <td>{{ $item->period ?: $payroll->payroll_period }}</td>
                            <td class="strong">Rp {{ number_format((float) $item->amount, 0, ',', '.') }}</td>
                            <td>{{ $item->note ?: 'Keterangan belum tersedia' }}</td>
                        </tr>
                    @endforeach
                    @foreach($incentives as $item)
                        <tr>
                            <td><span class="status hadir">Insentif</span></td>
                            <td>{{ $item->name }}</td>
                            <td>{{ $item->period ?: $payroll->payroll_period }}</td>
                            <td class="strong">Rp {{ number_format((float) $item->amount, 0, ',', '.') }}</td>
                            <td>{{ $item->note ?: 'Keterangan belum tersedia' }}</td>
                        </tr>
                    @endforeach
                    @foreach($deductions as $item)
                        <tr>
                            <td><span class="status alpha">Potongan</span></td>
                            <td>{{ $item->name }}</td>
                            <td>{{ $item->period ?: $payroll->payroll_period }}</td>
                            <td class="strong" style="color: var(--red);">- Rp {{ number_format((float) $item->amount, 0, ',', '.') }}</td>
                            <td>{{ $item->note ?: 'Keterangan belum tersedia' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    {{-- Aksi HR: Ajukan ke Direktur --}}
    @can('submit', $payroll)
        <section class="panel" style="padding: 18px 22px;">
            <h2 style="margin: 0 0 6px; font-size: 15px;">Ajukan ke Direktur</h2>
            <p style="margin: 0 0 12px; color: var(--muted); font-size: 12px;">Pastikan rincian tunjangan, insentif, dan potongan sudah lengkap sebelum dikirim untuk persetujuan slip gaji oleh Direktur.</p>
            <form method="POST" action="{{ route('tim1.payroll.submit', $payroll) }}">
                @csrf
                <button class="btn primary" type="submit">Kirim untuk Persetujuan Direktur</button>
            </form>
        </section>
    @endcan

    {{-- Aksi Direktur: Setujui / Tolak / Kembalikan --}}
    @can('approve', $payroll)
        <section class="panel" style="padding: 18px 22px;">
            <h2 style="margin: 0 0 6px; font-size: 15px;">Keputusan Persetujuan Slip Gaji (Direktur)</h2>
            <p style="margin: 0 0 14px; color: var(--muted); font-size: 12px;">Hanya Direktur yang dapat menyetujui atau menolak slip gaji. Penolakan wajib disertai alasan.</p>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px;">
                <form method="POST" action="{{ route('tim1.payroll.approve', $payroll) }}" style="border: 1px solid #cce7d8; background: #f4fbf7; padding: 14px; border-radius: 10px;">
                    @csrf
                    <label class="field" style="margin-bottom: 10px;">
                        <span>Catatan Persetujuan (opsional)</span>
                        <textarea name="approval_note" rows="2" maxlength="1000" placeholder="Catatan persetujuan Direktur..."></textarea>
                    </label>
                    <button class="btn primary" type="submit">✓ Setujui Slip Gaji</button>
                </form>

                <form method="POST" action="{{ route('tim1.payroll.reject', $payroll) }}" style="border: 1px solid #f5cccc; background: #fff7f7; padding: 14px; border-radius: 10px;">
                    @csrf
                    <label class="field" style="margin-bottom: 10px;">
                        <span>Alasan Penolakan <em>*</em></span>
                        <textarea name="reason" rows="2" maxlength="1000" required placeholder="Wajib isi alasan penolakan agar HR dapat memperbaiki..."></textarea>
                    </label>
                    <button class="btn danger" type="submit">✕ Tolak Slip Gaji</button>
                </form>
            </div>
        </section>
    @endcan

    @can('returnToDraft', $payroll)
        <section class="panel" style="padding: 18px 22px;">
            <form method="POST" action="{{ route('tim1.payroll.return', $payroll) }}" style="display: flex; gap: 10px; align-items: end; flex-wrap: wrap;">
                @csrf
                <label class="field" style="flex: 1; min-width: 260px;">
                    <span>Kembalikan ke Draft (Alasan Wajib)</span>
                    <input type="text" name="reason" required maxlength="1000" placeholder="Contoh: Perlu penyesuaian komponen tunjangan">
                </label>
                <button class="btn secondary" type="submit">↩ Kembalikan ke Draft</button>
            </form>
        </section>
    @endcan

    {{-- Aksi Finance: Catat Pembayaran --}}
    @can('pay', $payroll)
        <section class="panel" style="padding: 18px 22px;">
            <h2 style="margin: 0 0 6px; font-size: 15px;">Pencatatan Pembayaran Gaji (Finance)</h2>
            <p style="margin: 0 0 14px; color: var(--muted); font-size: 12px;">Slip gaji telah disetujui Direktur. Finance mencatat tanggal, metode, dan referensi pembayaran tanpa mengubah komponen gaji.</p>
            <form method="POST" action="{{ route('tim1.payroll.pay', $payroll) }}" class="form-grid">
                @csrf
                <label class="field">
                    <span>Tanggal Pembayaran <em>*</em></span>
                    <input type="date" name="paid_at" value="{{ old('paid_at', now()->toDateString()) }}" required>
                </label>
                <label class="field">
                    <span>Metode Pembayaran</span>
                    <select name="payment_method">
                        <option value="">Pilih metode</option>
                        @foreach(['Transfer', 'Tunai', 'Cek', 'Lainnya'] as $method)
                            <option value="{{ $method }}">{{ $method }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field wide">
                    <span>Referensi Transaksi / Nomor Bukti</span>
                    <input type="text" name="payment_reference" maxlength="80" placeholder="Misal: TRF-202612-001">
                </label>
                <div class="form-actions" style="grid-column: 1 / -1;">
                    <button class="btn primary" type="submit">✓ Catat Sudah Dibayar</button>
                </div>
            </form>
        </section>
    @endcan

    {{-- Info Pembayaran & Riwayat Persetujuan --}}
    <section class="panel">
        <div class="panel-head">
            <div>
                <h2>Riwayat Persetujuan & Pembayaran</h2>
                <p>Jejak keputusan Direktur dan pencatatan Finance.</p>
            </div>
        </div>
        @if($payroll->paid_at || $payroll->approved_at)
            <div style="padding: 12px 20px; border-bottom: 1px solid var(--line); display: flex; gap: 24px; flex-wrap: wrap; font-size: 12px;">
                @if($payroll->approved_at)
                    <div><strong>Disetujui Direktur:</strong> {{ $payroll->approved_by_name ?: ($payroll->approvedByUser?->name ?? 'Direktur') }} ({{ $payroll->approved_at->format('d/m/Y H:i') }})</div>
                @endif
                @if($payroll->paid_at)
                    <div><strong>Dibayar Finance:</strong> {{ $payroll->paidByUser?->name ?? 'Finance' }} pada {{ $payroll->paid_at->format('d/m/Y') }} @if($payroll->payment_method) · {{ $payroll->payment_method }} @endif @if($payroll->payment_reference) · Ref: {{ $payroll->payment_reference }} @endif</div>
                @endif
            </div>
        @endif
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Tahap</th>
                        <th>Keputusan</th>
                        <th>Oleh</th>
                        <th>Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($payroll->approvals as $log)
                        <tr>
                            <td>{{ $log->decided_at ? $log->decided_at->format('d/m/Y H:i') : '—' }}</td>
                            <td>{{ $log->stage }}</td>
                            <td><span class="status">{{ $log->decision }}</span></td>
                            <td>{{ $log->approver_name ?: ($log->approver?->name ?? '—') }}</td>
                            <td>{{ $log->note ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="empty">Belum ada riwayat keputusan atau pembayaran.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
