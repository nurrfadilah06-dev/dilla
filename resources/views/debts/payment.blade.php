@extends('layouts.app')
@section('title', 'Catat Pembayaran ' . $info['label'])
@section('heading', 'Catat Pembayaran ' . $info['label'])

@section('content')
    <div class="page-intro">
        <div>
            <h1>Catat Pembayaran {{ $info['label'] }}</h1>
            <p>Setiap cicilan atau pelunasan dicatat sebagai transaksi terpisah dan mengubah sisa kewajiban secara otomatis.</p>
        </div>
        {{-- Halaman daftar utang lama sudah tidak ada; kembali selalu ke Pusat Utang. --}}
        <a class="btn secondary" href="{{ route('debts.index', ['jenis' => $module]) }}">← Kembali</a>
    </div>

    <section class="panel form-panel">
        <div class="notice">
            <strong>Ringkasan {{ $info['label'] }}</strong>
            <p>
                Nomor: <strong>{{ $row->debt_number }}</strong> ·
                {{ $module === 'money_debts' ? 'Kreditur: ' . $row->creditor : 'Pemasok: ' . $row->supplier }} ·
                Total kewajiban: <strong>Rp {{ number_format((float) ($module === 'money_debts' ? $row->principal : $row->total_value), 0, ',', '.') }}</strong> ·
                Sudah dibayar: <strong>Rp {{ number_format((float) $row->paid_amount, 0, ',', '.') }}</strong> ·
                <strong>Sisa: Rp {{ number_format((float) $row->remaining_amount, 0, ',', '.') }}</strong>
            </p>
        </div>

        @if($errors->any())
            <div class="alert error"><span class="alert-symbol">!</span><span>{{ $errors->first() }}</span></div>
        @endif

        <form method="POST" action="{{ route('debts.payment.store', [$module, $row->id]) }}" enctype="multipart/form-data" class="form-grid">
            @csrf
            <div class="field">
                <label for="amount">Nominal Pembayaran</label>
                <input id="amount" name="amount" type="number" min="0.01" max="{{ $row->remaining_amount }}" step="0.01" value="{{ old('amount') }}" required>
                <small>Maksimal sisa kewajiban: Rp {{ number_format((float) $row->remaining_amount, 0, ',', '.') }}</small>
            </div>
            <div class="field">
                <label for="payment_date">Tanggal Pembayaran</label>
                <input id="payment_date" name="payment_date" type="date" value="{{ old('payment_date', now()->toDateString()) }}" required>
            </div>
            <div class="field">
                <label for="method">Metode Pembayaran</label>
                <select id="method" name="method" required>
                    <option value="Tunai" @selected(old('method') === 'Tunai')>Tunai</option>
                    <option value="Transfer" @selected(old('method') === 'Transfer')>Transfer</option>
                </select>
            </div>
            <div class="field">
                <label for="reference">Nomor Referensi/Bukti</label>
                <input id="reference" name="reference" type="text" maxlength="120" value="{{ old('reference') }}" placeholder="Misal: TRF-2026-001">
            </div>
            <div class="field wide">
                <label for="note">Keterangan</label>
                <textarea id="note" name="note" rows="3" maxlength="1000" placeholder="Catatan pembayaran atau cicilan">{{ old('note') }}</textarea>
            </div>
            <div class="field wide">
                <label for="attachment">Bukti Pembayaran (PDF/JPG/PNG, maks. 10 MB)</label>
                <input id="attachment" name="attachment" type="file" accept=".pdf,.jpg,.jpeg,.png">
            </div>
            <div class="form-actions wide">
                <a class="btn secondary" href="{{ route('debts.index', ['jenis' => $module]) }}">Batal</a>
                <button class="btn primary" type="submit">Simpan Pembayaran</button>
            </div>
        </form>
    </section>
@endsection
