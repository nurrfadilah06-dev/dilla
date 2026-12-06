@extends('layouts.app')
@section('title', 'Buat Payroll Karyawan')
@section('heading', 'Buat Payroll Karyawan')

@section('content')
    <div class="page-intro">
        <div>
            <h1>Buat Payroll Baru</h1>
            <p>Gaji pokok diambil otomatis sebagai snapshot dari Data Karyawan. Tambahkan rincian tunjangan, insentif, dan potongan beserta keterangannya.</p>
        </div>
        <a class="btn secondary" href="{{ route('tim1.payroll.index') }}">← Kembali ke Daftar</a>
    </div>

    @php
        $employeeMap = $employees->mapWithKeys(fn ($e) => [
            $e->id => [
                'name' => $e->name,
                'code' => $e->employee_code,
                'department' => $e->department ?: '—',
                'position' => $e->position ?: '—',
                'base_salary' => (float) ($e->base_salary ?? 0),
            ],
        ]);
        $oldItems = old('items', [
            ['component_type' => 'allowance', 'name' => '', 'amount' => '', 'note' => ''],
        ]);
    @endphp

    <form class="panel form-panel" method="POST" action="{{ route('tim1.payroll.store') }}"
          x-data="payrollBuilder(@js($employeeMap), @js(old('employee_id', '')), @js($oldItems))">
        @csrf

        <div class="panel-head form-panel-head">
            <div>
                <h2>Data Karyawan & Periode</h2>
                <p>Perhitungan gaji bersih dilakukan di server. Perubahan gaji pokok di masa depan tidak mengubah payroll yang sudah tersimpan.</p>
            </div>
        </div>

        <div class="form-grid">
            <div class="field">
                <label for="employee_id">Karyawan <em>*</em></label>
                <select id="employee_id" name="employee_id" x-model="employeeId" required>
                    <option value="">Pilih Karyawan</option>
                    @foreach($employees as $emp)
                        <option value="{{ $emp->id }}">{{ $emp->employee_code }} — {{ $emp->name }}</option>
                    @endforeach
                </select>
                @error('employee_id')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="field">
                <label for="payroll_period">Periode Penggajian <em>*</em></label>
                <x-month-picker id="payroll_period" name="payroll_period"
                                :value="old('payroll_period', $defaultPeriod)"
                                label="Pilih periode penggajian" />
                @error('payroll_period')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="field">
                <label>Departemen & Jabatan</label>
                <input type="text" readonly :value="selectedEmployee ? (selectedEmployee.department + ' / ' + selectedEmployee.position) : 'Pilih karyawan dahulu'">
            </div>

            <div class="field">
                <label>Snapshot Gaji Pokok (Otomatis)</label>
                <input type="text" readonly :value="formatRupiah(baseSalary)">
            </div>
        </div>

        <hr style="border: 0; border-top: 1px solid var(--line); margin: 20px 0;">

        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; gap: 12px; flex-wrap: wrap;">
            <div>
                <h2 style="margin: 0; font-size: 15px; color: var(--navy);">Rincian Komponen Gaji</h2>
                <p style="margin: 2px 0 0; font-size: 12px; color: var(--muted);">Tambahkan tunjangan, insentif, dan potongan beserta alasan/keterangan agar dapat diperiksa Direktur.</p>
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
                        <th style="width: 160px;">Jenis Komponen</th>
                        <th>Nama Komponen</th>
                        <th style="width: 170px;">Nominal (Rp)</th>
                        <th>Keterangan / Alasan</th>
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
                                <input type="text" :name="`items[${index}][name]`" x-model="item.name"
                                       placeholder="Misal: Transportasi / Insentif Proyek / Keterlambatan" maxlength="120">
                            </td>
                            <td>
                                <input type="number" min="0" step="0.01" :name="`items[${index}][amount]`" x-model="item.amount" placeholder="0">
                            </td>
                            <td>
                                <input type="text" :name="`items[${index}][note]`" x-model="item.note"
                                       placeholder="Alasan / keterangan untuk Direktur" maxlength="1000">
                            </td>
                            <td>
                                <button type="button" class="link-danger" @click="removeItem(index)">Hapus</button>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <div class="stat-grid four" style="margin-top: 18px; display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px;">
            <div class="stat-card">
                <span class="stat-card-label">Gaji Pokok</span>
                <strong style="font-size: 18px;" x-text="formatRupiah(baseSalary)"></strong>
            </div>
            <div class="stat-card">
                <span class="stat-card-label">Total Tunjangan</span>
                <strong style="font-size: 18px;" x-text="formatRupiah(sumByType('allowance'))"></strong>
            </div>
            <div class="stat-card">
                <span class="stat-card-label">Total Insentif</span>
                <strong style="font-size: 18px;" x-text="formatRupiah(sumByType('incentive'))"></strong>
            </div>
            <div class="stat-card">
                <span class="stat-card-label">Total Potongan</span>
                <strong style="font-size: 18px; color: var(--red);" x-text="'- ' + formatRupiah(sumByType('deduction'))"></strong>
            </div>
        </div>

        <div class="panel" style="background: var(--green-soft); border-color: #b7e3ce; padding: 14px 18px; margin-top: 14px; display: flex; justify-content: space-between; align-items: center;">
            <strong style="color: #065f46;">Estimasi Gaji Bersih (Dihitung ulang di server)</strong>
            <strong style="font-size: 18px; color: #047857;" x-text="formatRupiah(netSalary)"></strong>
        </div>

        <div class="form-actions">
            <a class="btn ghost" href="{{ route('tim1.payroll.index') }}">Batal</a>
            <button class="btn secondary" type="submit" name="action" value="draft">Simpan Draft</button>
            <button class="btn primary" type="submit" name="action" value="submit">Simpan & Ajukan ke Direktur</button>
        </div>
    </form>

    <script>
        function payrollBuilder(employeeMap, initialEmployeeId, initialItems) {
            return {
                employeeMap,
                employeeId: String(initialEmployeeId || ''),
                items: Array.isArray(initialItems) && initialItems.length
                    ? initialItems
                    : [{ component_type: 'allowance', name: '', amount: '', note: '' }],
                get selectedEmployee() {
                    return this.employeeMap[this.employeeId] || null;
                },
                get baseSalary() {
                    return this.selectedEmployee ? Number(this.selectedEmployee.base_salary || 0) : 0;
                },
                sumByType(type) {
                    return this.items
                        .filter(i => i.component_type === type)
                        .reduce((acc, i) => acc + (Number(i.amount) || 0), 0);
                },
                get netSalary() {
                    return this.baseSalary + this.sumByType('allowance') + this.sumByType('incentive') - this.sumByType('deduction');
                },
                addItem(type) {
                    this.items.push({ component_type: type, name: '', amount: '', note: '' });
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
