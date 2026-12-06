@extends('layouts.app')
@section('title', 'Tambah Utang')
@section('heading', 'Utang')

@section('content')
    <div class="page-intro">
        <div>
            <h1>Tambah Utang</h1>
            <p>Pilih jenis utang (Utang Uang atau Utang Barang), lalu lengkapi rincian kewajiban.</p>
        </div>
        <a class="btn secondary" href="{{ route('debts.index') }}">← Kembali ke daftar</a>
    </div>

    <form class="panel form-panel" method="POST" enctype="multipart/form-data"
          action="{{ route('debts.store') }}"
          x-data="{
              debtType: @js($defaultType),
              selectedCreditor: '',
              applyCreditor(name) {
                  if (!name) return;
                  if (this.debtType === 'money_debts') {
                      const el = document.getElementById('creditor');
                      if (el) el.value = name;
                  } else {
                      const el = document.getElementById('supplier');
                      if (el) el.value = name;
                  }
              }
          }">
        @csrf

        <div class="panel-head form-panel-head">
            <div>
                <h2>Jenis &amp; Informasi Utang</h2>
                <p>Kolom bertanda <em class="required-mark">*</em> wajib diisi.</p>
            </div>
        </div>

        <div class="form-grid">
            <div class="field">
                <label for="debt_type">Jenis Utang <em>*</em></label>
                <select id="debt_type" name="debt_type" x-model="debtType" required>
                    @if($canMoney)
                        <option value="money_debts">Utang Uang</option>
                    @endif
                    @if($canGoods)
                        <option value="goods_debts">Utang Barang</option>
                    @endif
                </select>
                @error('debt_type')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            @if($creditors->isNotEmpty())
                <div class="field">
                    <label for="creditor_preset">Ambil dari Master Kreditur (opsional)</label>
                    <select id="creditor_preset" x-model="selectedCreditor" @change="applyCreditor(selectedCreditor)">
                        <option value="">— Isi manual —</option>
                        @foreach($creditors as $cName)
                            <option value="{{ $cName }}">{{ $cName }}</option>
                        @endforeach
                    </select>
                    <small>Memilih kreditur akan mengisi nama kreditur/pemasok secara otomatis.</small>
                </div>
            @endif
        </div>

        @if($canMoney)
            <div class="form-grid" x-show="debtType === 'money_debts'" style="margin-top: 14px;">
                <div class="field">
                    <label for="money_debt_number">Kode / Nomor Utang</label>
                    <input id="money_debt_number" type="text" name="debt_number"
                           value="{{ old('debt_type') === 'money_debts' ? old('debt_number', $defaultMoneyNumber) : $defaultMoneyNumber }}"
                           :disabled="debtType !== 'money_debts'">
                    <small>Terisi otomatis oleh sistem saat menambah data. Boleh diubah bila diperlukan.</small>
                    @error('debt_number')<small class="field-error">{{ $message }}</small>@enderror
                </div>

                <div class="field">
                    <label for="creditor">Kreditur / Pemberi Pinjaman <em>*</em></label>
                    <input id="creditor" type="text" name="creditor" value="{{ old('creditor') }}"
                           :disabled="debtType !== 'money_debts'" required>
                    @error('creditor')<small class="field-error">{{ $message }}</small>@enderror
                </div>

                <div class="field">
                    <label for="principal">Nominal Pokok <em>*</em></label>
                    <input id="principal" type="number" step="0.01" min="0.01" name="principal" value="{{ old('principal') }}"
                           :disabled="debtType !== 'money_debts'" required>
                    @error('principal')<small class="field-error">{{ $message }}</small>@enderror
                </div>

                <div class="field">
                    <label for="transaction_date">Tanggal Transaksi <em>*</em></label>
                    <input id="transaction_date" type="date" name="transaction_date" value="{{ old('transaction_date', now()->toDateString()) }}"
                           :disabled="debtType !== 'money_debts'" required>
                    @error('transaction_date')<small class="field-error">{{ $message }}</small>@enderror
                </div>

                <div class="field">
                    <label for="money_due_date">Jatuh Tempo</label>
                    <input id="money_due_date" type="date" name="due_date" value="{{ old('debt_type') === 'money_debts' ? old('due_date') : '' }}"
                           :disabled="debtType !== 'money_debts'">
                    @error('due_date')<small class="field-error">{{ $message }}</small>@enderror
                </div>

                <div class="field">
                    <label for="money_status">Status Utang <em>*</em></label>
                    <select id="money_status" name="status" :disabled="debtType !== 'money_debts'" required>
                        @foreach(['Belum Dibayar', 'Dibayar Sebagian', 'Lunas', 'Jatuh Tempo', 'Dibatalkan'] as $st)
                            <option value="{{ $st }}" @selected(old('status', 'Belum Dibayar') === $st)>{{ $st }}</option>
                        @endforeach
                    </select>
                    @error('status')<small class="field-error">{{ $message }}</small>@enderror
                </div>

                <div class="field wide">
                    <label for="purpose">Tujuan / Keterangan</label>
                    <textarea id="purpose" name="purpose" rows="3" :disabled="debtType !== 'money_debts'">{{ old('purpose') }}</textarea>
                    @error('purpose')<small class="field-error">{{ $message }}</small>@enderror
                </div>

                <div class="field wide">
                    <label for="money_attachment">Bukti Utang (PDF/JPG/PNG, maks. 10 MB)</label>
                    <input id="money_attachment" type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png"
                           :disabled="debtType !== 'money_debts'">
                    @error('attachment')<small class="field-error">{{ $message }}</small>@enderror
                </div>
            </div>
        @endif

        @if($canGoods)
            <div class="form-grid" x-show="debtType === 'goods_debts'" style="margin-top: 14px;">
                <div class="field">
                    <label for="goods_debt_number">Kode / Nomor Utang</label>
                    <input id="goods_debt_number" type="text" name="debt_number"
                           value="{{ old('debt_type') === 'goods_debts' ? old('debt_number', $defaultGoodsNumber) : $defaultGoodsNumber }}"
                           :disabled="debtType !== 'goods_debts'">
                    <small>Terisi otomatis oleh sistem saat menambah data. Boleh diubah bila diperlukan.</small>
                    @error('debt_number')<small class="field-error">{{ $message }}</small>@enderror
                </div>

                <div class="field">
                    <label for="supplier">Pemasok <em>*</em></label>
                    <input id="supplier" type="text" name="supplier" value="{{ old('supplier') }}"
                           :disabled="debtType !== 'goods_debts'" required>
                    @error('supplier')<small class="field-error">{{ $message }}</small>@enderror
                </div>

                <div class="field">
                    <label for="item_name">Nama Barang <em>*</em></label>
                    <input id="item_name" type="text" name="item_name" value="{{ old('item_name') }}"
                           :disabled="debtType !== 'goods_debts'" required>
                    @error('item_name')<small class="field-error">{{ $message }}</small>@enderror
                </div>

                <div class="field">
                    <label for="specification">Spesifikasi</label>
                    <input id="specification" type="text" name="specification" value="{{ old('specification') }}"
                           :disabled="debtType !== 'goods_debts'">
                    @error('specification')<small class="field-error">{{ $message }}</small>@enderror
                </div>

                <div class="field">
                    <label for="unit">Satuan</label>
                    <input id="unit" type="text" name="unit" value="{{ old('unit') }}"
                           :disabled="debtType !== 'goods_debts'" placeholder="Unit / Pcs / Box">
                    @error('unit')<small class="field-error">{{ $message }}</small>@enderror
                </div>

                <div class="field">
                    <label for="quantity">Kuantitas <em>*</em></label>
                    <input id="quantity" type="number" step="0.01" min="0.01" name="quantity" value="{{ old('quantity', '1') }}"
                           :disabled="debtType !== 'goods_debts'" required>
                    @error('quantity')<small class="field-error">{{ $message }}</small>@enderror
                </div>

                <div class="field">
                    <label for="unit_price">Harga per Unit</label>
                    <input id="unit_price" type="number" step="0.01" min="0" name="unit_price" value="{{ old('unit_price', '0') }}"
                           :disabled="debtType !== 'goods_debts'">
                    @error('unit_price')<small class="field-error">{{ $message }}</small>@enderror
                </div>

                <div class="field">
                    <label for="received_date">Tanggal Diterima <em>*</em></label>
                    <input id="received_date" type="date" name="received_date" value="{{ old('received_date', now()->toDateString()) }}"
                           :disabled="debtType !== 'goods_debts'" required>
                    @error('received_date')<small class="field-error">{{ $message }}</small>@enderror
                </div>

                <div class="field">
                    <label for="goods_due_date">Jatuh Tempo</label>
                    <input id="goods_due_date" type="date" name="due_date" value="{{ old('debt_type') === 'goods_debts' ? old('due_date') : '' }}"
                           :disabled="debtType !== 'goods_debts'">
                    @error('due_date')<small class="field-error">{{ $message }}</small>@enderror
                </div>

                <div class="field">
                    <label for="receipt_status">Status Penerimaan <em>*</em></label>
                    <select id="receipt_status" name="receipt_status" :disabled="debtType !== 'goods_debts'" required>
                        @foreach(['Diterima', 'Sebagian', 'Dibatalkan'] as $rs)
                            <option value="{{ $rs }}" @selected(old('receipt_status', 'Diterima') === $rs)>{{ $rs }}</option>
                        @endforeach
                    </select>
                    @error('receipt_status')<small class="field-error">{{ $message }}</small>@enderror
                </div>

                <div class="field">
                    <label for="payment_status">Status Pembayaran <em>*</em></label>
                    <select id="payment_status" name="payment_status" :disabled="debtType !== 'goods_debts'" required>
                        @foreach(['Belum Dibayar', 'Dibayar Sebagian', 'Lunas', 'Jatuh Tempo', 'Dibatalkan'] as $ps)
                            <option value="{{ $ps }}" @selected(old('payment_status', 'Belum Dibayar') === $ps)>{{ $ps }}</option>
                        @endforeach
                    </select>
                    @error('payment_status')<small class="field-error">{{ $message }}</small>@enderror
                </div>

                <div class="field wide">
                    <label for="goods_attachment">Bukti Penerimaan (PDF/JPG/PNG, maks. 10 MB)</label>
                    <input id="goods_attachment" type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png"
                           :disabled="debtType !== 'goods_debts'">
                    @error('attachment')<small class="field-error">{{ $message }}</small>@enderror
                </div>
            </div>
        @endif

        <div class="form-actions">
            <a class="btn secondary" href="{{ route('debts.index') }}">Batal</a>
            <button class="btn primary" type="submit">Simpan Utang</button>
        </div>
    </form>
@endsection
