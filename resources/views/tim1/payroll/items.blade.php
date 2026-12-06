@extends('layouts.app')
@section('title', 'Rincian Komponen Payroll')
@section('heading', 'Rincian Komponen Payroll')

@section('content')
    <div class="page-intro">
        <div>
            <h1>Rincian Tunjangan, Insentif & Potongan</h1>
            <p>Karyawan: <strong>{{ $payroll->employee?->name }}</strong> ({{ $payroll->employee?->employee_code }}) · Periode <strong>{{ $payroll->payroll_period }}</strong></p>
        </div>
        <a class="btn secondary" href="{{ route('tim1.payroll.show', $payroll) }}">← Kembali ke Detail</a>
    </div>

    @php
        $initialItems = old('items', $payroll->items->map(fn ($item) => [
            'component_type' => $item->component_type,
            'name' => $item->name,
            'amount' => (float) $item->amount,
            'note' => $item->note ?? '',
            'period' => $item->period ?? $payroll->payroll_period,
        ])->values()->all());
    @endphp

    <form class="panel form-panel" method="POST" action="{{ route('tim1.payroll.items.update', $payroll) }}"
          x-data="payrollItemsEditor({{ (float) $payroll->basic_salary }}, @js($initialItems))">
        @csrf
        @method('PUT')

        <div class="panel-head form-panel-head">
            <div>
                <h2>Kelola Komponen Gaji</h2>
                <p>Snapshot Gaji Pokok: <strong>Rp {{ number_format((float) $payroll->basic_salary, 0, ',', '.') }}</strong></p>
            </div>
            <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                <button type="button" class="btn secondary" @click="addItem('allowance')">＋ Tunjangan</button>
                <button type="button" class="btn secondary" @click="addItem('incentive')">＋ Insentif</button>
                <button type="button" class="btn secondary" @click="addItem('deduction')">＋ Potongan</button>
            </div>
        </div>

        @error('items')<div class="alert error" style="margin-bottom: 12px;">{{ $message }}</div>@enderror

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th style="width: 150px;">Jenis</th>
                        <th>Nama Komponen</th>
                        <th style="width: 160px;">Nominal (Rp)</th>
                        <th>Keterangan / Alasan</th>
                        <th style="width: 130px;">Periode</th>
                        <th style="width: 70px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="(item, index) in items" :key="index">
                        <tr>
                            <td>
                                <select :name="`items[${index}][component_type]`" x-model="item.component_type" required>
                                    <option value="allowance">Tunjangan</option>
                                    <option value="incentive">Insentif</option>
                                    <option value="deduction">Potongan</option>
                                </select>
                            </td>
                            <td>
                                <input type="text" :name="`items[${index}][name]`" x-model="item.name" placeholder="Nama komponen" maxlength="120">
                            </td>
                            <td>
                                <input type="number" min="0" step="0.01" :name="`items[${index}][amount]`" x-model="item.amount" placeholder="0">
                            </td>
                            <td>
                                <input type="text" :name="`items[${index}][note]`" x-model="item.note" placeholder="Keterangan / alasan" maxlength="1000">
                            </td>
                            <td>
                                <input type="month" :name="`items[${index}][period]`" x-model="item.period">
                            </td>
                            <td>
                                <button type="button" class="link-danger" @click="removeItem(index)">Hapus</button>
                            </td>
                        </tr>
                    </template>
                    <tr x-show="items.length === 0">
                        <td colspan="6" class="empty">Belum ada komponen tambahan. Klik tombol di atas untuk menambah tunjangan, insentif, atau potongan.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="panel" style="background: var(--green-soft); border-color: #b7e3ce; padding: 14px 18px; margin-top: 16px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <div>
                <div>Tunjangan: <strong x-text="formatRupiah(sumByType('allowance'))"></strong> · Insentif: <strong x-text="formatRupiah(sumByType('incentive'))"></strong> · Potongan: <strong style="color: var(--red);" x-text="formatRupiah(sumByType('deduction'))"></strong></div>
            </div>
            <div style="font-size: 16px; color: #047857;">
                Gaji Bersih: <strong x-text="formatRupiah(netSalary)"></strong>
            </div>
        </div>

        <div class="form-actions">
            <a class="btn ghost" href="{{ route('tim1.payroll.show', $payroll) }}">Batal</a>
            <button class="btn primary" type="submit">Simpan Rincian Komponen</button>
        </div>
    </form>

    <script>
        function payrollItemsEditor(basicSalary, initialItems) {
            return {
                basicSalary: Number(basicSalary || 0),
                items: Array.isArray(initialItems) ? initialItems : [],
                sumByType(type) {
                    return this.items
                        .filter(i => i.component_type === type)
                        .reduce((acc, i) => acc + (Number(i.amount) || 0), 0);
                },
                get netSalary() {
                    return this.basicSalary + this.sumByType('allowance') + this.sumByType('incentive') - this.sumByType('deduction');
                },
                addItem(type) {
                    this.items.push({ component_type: type, name: '', amount: '', note: '', period: '{{ $payroll->payroll_period }}' });
                },
                removeItem(index) {
                    this.items.splice(index, 1);
                },
                formatRupiah(val) {
                    return 'Rp ' + Math.round(Number(val || 0)).toLocaleString('id-ID');
                }
            };
        }
    </script>
@endsection
