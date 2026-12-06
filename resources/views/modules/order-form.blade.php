@extends('layouts.app')
@section('title', ($row ? 'Ubah ' : 'Tambah ') . 'Pesanan')
@section('heading', $d['title'])

@section('content')
    @php
        $clients = $relations['client_id'] ?? collect();
        $selectedClient = (string) old('client_id', $row->client_id ?? '');
        $selectedStatus = (string) old('status', $row->status ?? 'Pesanan Baru');
        $statuses = ['Pesanan Baru','Penawaran','Menunggu','Disetujui','Diproses','Selesai','Dibatalkan'];
        $orderNumber = old('order_number', $row->order_number ?? ($defaults['order_number'] ?? ''));
        $orderDate = old('order_date', $row->order_date ?? now()->toDateString());
        $description = old('description', $row->description ?? '');
        $progress = (int) old('progress', $row->progress ?? 0);
        $paymentScheme = (string) old('payment_scheme', $row->payment_scheme ?? 'Tunai');
        $paymentTerms = old('payment_terms', $row->payment_terms ?? '');
        $dpAmount = old('dp_amount', $row->dp_amount ?? 0);
        $dpPercent = old('dp_percent', $row->dp_percent ?? 0);
        $orderDiscount = old('order_discount', $row->order_discount ?? 0);
        $taxRate = old('tax_rate', $row->tax_rate ?? 0);
        $additionalFee = old('additional_fee', $row->additional_fee ?? 0);
        $startDate = old('start_date', $row->start_date ?? '');
        $targetEndDate = old('target_end_date', $row->target_end_date ?? '');
        $actualEndDate = old('actual_end_date', $row->actual_end_date ?? '');
        $productsJson = collect($products)->map(fn ($p) => [
            'id' => $p->id, 'product_code' => $p->product_code, 'name' => $p->name,
            'unit' => $p->unit, 'price' => (float) $p->price, 'status' => $p->status,
        ])->values()->toJson();
        $itemsJson = collect($items)->map(fn ($i) => [
            'product_id' => $i['product_id'] ?? null,
            'product_name' => $i['product_name'] ?? '',
            'item_type' => $i['item_type'] ?? 'Produk',
            'description' => $i['description'] ?? '',
            'unit' => $i['unit'] ?? '',
            'quantity' => (float) ($i['quantity'] ?? 1),
            'unit_price' => (float) ($i['unit_price'] ?? 0),
            'discount' => (float) ($i['discount'] ?? 0),
        ])->values()->toJson();
    @endphp

    <div class="page-intro">
        <div>
            <h1>{{ $row ? 'Ubah' : 'Tambah' }} Pesanan</h1>
            <p>Pesanan multi-produk/jasa. Total dihitung otomatis di server dari semua item + pajak - diskon.</p>
        </div>
        <a class="btn secondary" href="{{ route('modules.index', $module) }}">Kembali ke daftar</a>
        @if($row)
            <a class="btn secondary" href="{{ route('invoices.from-order', $row->id) }}">Buat Invoice dari Pesanan</a>
        @endif
    </div>

    <form class="panel form-panel" method="POST"
          action="{{ $row ? route('modules.update', [$module, $row->id]) : route('modules.store', $module) }}"
          x-data="orderForm({{ $productsJson }}, {{ $itemsJson }})">
        @csrf
        @if($row) @method('PUT') @endif

        <div class="panel-head form-panel-head"><div><h2>Informasi Pesanan</h2><p>Kolom bertanda <em class="required-mark">*</em> wajib diisi.</p></div></div>

        <div class="form-grid">
            <div class="field"><label for="order_number">Nomor Pesanan</label><input id="order_number" type="text" name="order_number" value="{{ $orderNumber }}"><small>Kosongkan untuk dibuat otomatis.</small>@error('order_number')<small class="field-error">{{ $message }}</small>@enderror</div>
            <div class="field"><label for="client_id">Klien <em>*</em></label><select id="client_id" name="client_id" required><option value="">Pilih klien</option>@foreach($clients as $id => $label)<option value="{{ $id }}" @selected($selectedClient === (string) $id)>{{ $label }}</option>@endforeach</select>@error('client_id')<small class="field-error">{{ $message }}</small>@enderror</div>
            <div class="field"><label for="partner_id">Mitra Kerja Sama terkait</label><select id="partner_id" name="partner_id"><option value="">— tidak ada —</option>@foreach(($partners ?? []) as $p)<option value="{{ $p->id }}" @selected((string)old('partner_id', $row->partner_id ?? '')===(string)$p->id)>{{ $p->name }}</option>@endforeach</select></div>
            <div class="field"><label for="order_date">Tanggal Pesanan <em>*</em></label><input id="order_date" type="date" name="order_date" value="{{ $orderDate }}" required>@error('order_date')<small class="field-error">{{ $message }}</small>@enderror</div>
            <div class="field"><label for="status">Status <em>*</em></label><select id="status" name="status" required>@foreach($statuses as $s)<option value="{{ $s }}" @selected($selectedStatus === $s)>{{ $s }}</option>@endforeach</select></div>
            @if($row)
            <div class="field"><label for="progress">Progres Pengerjaan (%)</label><input id="progress" type="number" min="0" max="100" name="progress" value="{{ $progress }}"></div>
            @endif
            <div class="field"><label for="start_date">Tanggal Mulai Pengerjaan</label><input id="start_date" type="date" name="start_date" value="{{ $startDate }}"></div>
            <div class="field"><label for="target_end_date">Target Selesai</label><input id="target_end_date" type="date" name="target_end_date" value="{{ $targetEndDate }}"></div>
            @if($row)
            <div class="field"><label for="actual_end_date">Tanggal Selesai Aktual</label><input id="actual_end_date" type="date" name="actual_end_date" value="{{ $actualEndDate }}"></div>
            @endif
            <div class="field"><label for="status_note">Catatan perubahan status</label><input id="status_note" type="text" name="status_note" value="{{ old('status_note','') }}"></div>
            <div class="field"><label for="payment_scheme">Skema Pembayaran</label><select id="payment_scheme" name="payment_scheme"><option value="Tunai" @selected($paymentScheme==='Tunai')>Cash / Tunai</option><option value="Kredit" @selected($paymentScheme==='Kredit')>Kredit / Termin</option></select></div>
            <div class="field"><label for="payment_terms">Termin Pembayaran</label><input id="payment_terms" type="text" name="payment_terms" value="{{ $paymentTerms }}" placeholder="mis. Net 30 / DP 50%"></div>
            <div class="field"><label for="dp_amount">DP (nominal)</label><input id="dp_amount" type="number" step="0.01" min="0" name="dp_amount" value="{{ $dpAmount }}"></div>
            <div class="field"><label for="dp_percent">DP (%)</label><input id="dp_percent" type="number" step="0.01" min="0" max="100" name="dp_percent" value="{{ $dpPercent }}"></div>
            <div class="field wide"><label for="description">Deskripsi Pesanan</label><textarea id="description" name="description" rows="2">{{ $description }}</textarea></div>
        </div>

        <div class="panel-head form-panel-head"><div><h2>Item Produk / Jasa</h2><p>Baris kosong diabaikan.</p></div><button class="btn secondary" type="button" @click="addItem()">+ Tambah item</button></div>

        <div class="table-wrap"><table>
            <thead><tr><th style="min-width:150px">Produk</th><th style="min-width:150px">Nama</th><th style="min-width:90px">Jenis</th><th style="min-width:150px">Deskripsi</th><th style="min-width:70px">Satuan</th><th style="min-width:80px">Qty</th><th style="min-width:110px">Harga</th><th style="min-width:90px">Diskon</th><th style="min-width:100px">Subtotal</th><th></th></tr></thead>
            <tbody>
                <template x-for="(it, i) in items" :key="i"><tr>
                    <td><select :name="'items['+i+'][product_id]'" x-model="it.product_id" @change="applyProduct(i, it.product_id)"><option value="">— manual —</option>@foreach($products as $p)<option value="{{ $p->id }}">{{ $p->product_code }} · {{ $p->name }}</option>@endforeach</select></td>
                    <td><input type="text" :name="'items['+i+'][product_name]'" x-model="it.product_name"></td>
                    <td><select :name="'items['+i+'][item_type]'" x-model="it.item_type"><option value="Produk">Produk</option><option value="Jasa">Jasa</option></select></td>
                    <td><input type="text" :name="'items['+i+'][description]'" x-model="it.description"></td>
                    <td><input type="text" :name="'items['+i+'][unit]'" x-model="it.unit" style="min-width:60px"></td>
                    <td><input type="number" step="0.001" min="0" :name="'items['+i+'][quantity]'" x-model.number="it.quantity" style="min-width:70px"></td>
                    <td><input type="number" step="0.01" min="0" :name="'items['+i+'][unit_price]'" x-model.number="it.unit_price" style="min-width:100px"></td>
                    <td><input type="number" step="0.01" min="0" :name="'items['+i+'][discount]'" x-model.number="it.discount" style="min-width:80px"></td>
                    <td><span class="strong" x-text="rupiah(lineTotal(it))"></span></td>
                    <td><button class="link-danger" type="button" @click="removeItem(i)">Hapus</button></td>
                </tr></template>
            </tbody>
        </table></div>
        @error('items')<small class="field-error">{{ $message }}</small>@enderror

        <div class="form-grid" style="margin-top:12px">
            <div class="field"><label for="order_discount">Diskon Pesanan (Rp)</label><input id="order_discount" type="number" step="0.01" min="0" name="order_discount" value="{{ $orderDiscount }}" @input="orderDiscount=Number($event.target.value)||0"></div>
            <div class="field"><label for="tax_rate">Pajak (PPN %)</label><input id="tax_rate" type="number" step="0.01" min="0" max="100" name="tax_rate" value="{{ $taxRate }}" @input="taxRate=Number($event.target.value)||0"></div>
            <div class="field"><label for="additional_fee">Biaya Tambahan (Rp)</label><input id="additional_fee" type="number" step="0.01" min="0" name="additional_fee" value="{{ $additionalFee }}" @input="additionalFee=Number($event.target.value)||0"></div>
            <div class="field"><label>Total (server menghitung ulang)</label><strong class="strong" x-text="rupiah(grandTotal())"></strong></div>
        </div>

        <div class="form-actions"><a class="btn secondary" href="{{ route('modules.index', $module) }}">Batal</a><button class="btn primary" type="submit">{{ $row ? 'Simpan Perubahan' : 'Simpan Data' }}</button></div>
    </form>

    @if($row)
        @include('components.attachments', ['attachableType' => 'orders', 'attachableId' => $row->id])
    @endif

    <script>
        window.orderForm = function (products, initialItems) {
            return {
                products: products || [],
                orderDiscount: {{ (float) $orderDiscount }},
                taxRate: {{ (float) $taxRate }},
                additionalFee: {{ (float) $additionalFee }},
                items: (initialItems && initialItems.length ? initialItems : [{ product_id:'', product_name:'', item_type:'Produk', description:'', unit:'', quantity:1, unit_price:0, discount:0 }]).map(function (it) {
                    return { product_id: it.product_id ?? '', product_name: it.product_name ?? '', item_type: it.item_type ?? 'Produk', description: it.description ?? '', unit: it.unit ?? '', quantity: Number(it.quantity)||0, unit_price: Number(it.unit_price)||0, discount: Number(it.discount)||0 };
                }),
                addItem: function () { this.items.push({ product_id:'', product_name:'', item_type:'Produk', description:'', unit:'', quantity:1, unit_price:0, discount:0 }); },
                removeItem: function (i) { this.items.splice(i,1); if (this.items.length===0) this.addItem(); },
                applyProduct: function (i, pid) { const p=this.products.find(function(x){return String(x.id)===String(pid);}); const it=this.items[i]; it.product_id=pid; if(p){ it.product_name=p.name; it.unit=p.unit||''; it.unit_price=p.price; if(!it.quantity) it.quantity=1; } },
                lineTotal: function (it) { return Math.max((Number(it.quantity)||0)*(Number(it.unit_price)||0)-(Number(it.discount)||0),0); },
                itemsTotal: function () { const s=this; return this.items.reduce(function(a,it){return a+s.lineTotal(it);},0); },
                grandTotal: function () { const t=Math.max(this.itemsTotal()-(Number(this.orderDiscount)||0),0); const tax=t*((Number(this.taxRate)||0)/100); return t+tax+(Number(this.additionalFee)||0); },
                rupiah: function (v) { return 'Rp '+(Math.round(Number(v)||0)).toLocaleString('id-ID'); },
            };
        };
    </script>
@endsection
