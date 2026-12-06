@extends('layouts.app')
@section('title', $design ? 'Ubah Perancangan' : 'Buat Perancangan')
@section('heading', 'Rancangan Sistem')

@section('content')
    <div class="page-intro">
        <div>
            <h1>{{ $design ? 'Ubah Perancangan' : 'Buat Perancangan Baru' }}</h1>
            <p>Dokumentasikan kebutuhan klien: judul aplikasi, daftar modul, dan spesifikasi. Pengguna yang dicentang mendapat akses ke perancangan ini.</p>
        </div>
        <a class="btn secondary" href="{{ $design ? route('system-design.show', $design) : route('system-design.index') }}">← Kembali</a>
    </div>

    @php
        $actionUrl = $design ? route('system-design.update', $design) : route('system-design.store');
        $modules = old('modules', $design?->modules ?? [['name' => '', 'description' => '']]);
        $assignedIds = old('user_ids', $design ? $design->users()->pluck('users.id')->all() : [auth()->id()]);
    @endphp

    <form class="panel form-panel" method="POST" action="{{ $actionUrl }}">
        @csrf
        @if($design) @method('PUT') @endif

        <div class="panel-head form-panel-head">
            <div>
                <h2>Kebutuhan Klien</h2>
                <p>Judul aplikasi wajib diisi. Daftar modul dan spesifikasi dapat dilengkapi kemudian.</p>
            </div>
        </div>

        <div class="form-grid">
            <div class="field">
                <label for="title">Judul Aplikasi <em>*</em></label>
                <input id="title" type="text" name="title" maxlength="255" required value="{{ old('title', $design?->title) }}" placeholder="Misal: Aplikasi Layanan Pelanggan">
                @error('title')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="field">
                <label for="order_id">Pesanan Sumber</label>
                <select id="order_id" name="order_id">
                    <option value="">Tidak dari pesanan tertentu</option>
                    @foreach($orders as $order)
                        <option value="{{ $order->id }}" @selected((string) old('order_id', $design?->order_id ?? $selectedOrderId) === (string) $order->id)>{{ $order->order_number }}</option>
                    @endforeach
                </select>
                <small>Kosongkan informasi klien untuk mengisi otomatis dari pesanan yang dipilih.</small>
                @error('order_id')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="field">
                <label for="client_info">Informasi Klien</label>
                <input id="client_info" type="text" name="client_info" maxlength="1000" value="{{ old('client_info', $design?->client_info) }}" placeholder="Misal: PT Cakrawala Digital — Bpk. Rizal Akbar">
                @error('client_info')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="field wide">
                <label for="specifications">Catatan / Spesifikasi Tambahan</label>
                <textarea id="specifications" name="specifications" rows="5" maxlength="20000" placeholder="Deskripsi lengkap kebutuhan klien: alur utama, teknologi yang diminta, batasan, dan catatan lainnya.">{{ old('specifications', $design?->specifications) }}</textarea>
                @error('specifications')<small class="field-error">{{ $message }}</small>@enderror
            </div>
        </div>

        <div class="panel-head form-panel-head">
            <div>
                <h2>Daftar Modul</h2>
                <p>Setiap modul berisi nama dan rincian fungsinya. Baris kosong diabaikan saat disimpan.</p>
            </div>
            <button class="btn btn-sm secondary" type="button" onclick="tambahModul()">+ Tambah Modul</button>
        </div>

        <div class="form-grid" id="modul-list">
            @foreach($modules as $i => $modul)
                <div class="field">
                    <label>Nama Modul</label>
                    <input type="text" name="modules[{{ $i }}][name]" maxlength="120" value="{{ $modul['name'] ?? '' }}" placeholder="Misal: Manajemen Pesanan">
                </div>
                <div class="field">
                    <label>Rincian Fungsi</label>
                    <input type="text" name="modules[{{ $i }}][description]" maxlength="2000" value="{{ $modul['description'] ?? '' }}" placeholder="Misal: Buat, ubah, dan lacak status pesanan klien">
                </div>
            @endforeach
        </div>

        <div class="panel-head form-panel-head">
            <div>
                <h2>Hak Akses Proyek</h2>
                <p>Centang pengguna yang boleh melihat dan mengelola perancangan ini. Pembuat selalu memiliki akses.</p>
            </div>
        </div>

        <div class="form-grid">
            @foreach($users as $user)
                <div class="field">
                    <label class="option-card">
                        <input type="checkbox" name="user_ids[]" value="{{ $user->id }}" @checked(in_array($user->id, (array) $assignedIds))>
                        <span>
                            {{ $user->employee?->name ?? $user->name }}
                            <small>{{ $user->name }} · {{ $user->email }} · {{ str_replace('_', ' ', $user->role) }}</small>
                        </span>
                    </label>
                </div>
            @endforeach
        </div>

        <div class="form-actions">
            <a class="btn ghost" href="{{ $design ? route('system-design.show', $design) : route('system-design.index') }}">Batal</a>
            <button class="btn primary" type="submit">{{ $design ? 'Simpan Perubahan' : 'Buat Perancangan' }}</button>
        </div>
    </form>

    <script>
        let modulIndex = {{ count($modules) }};
        function tambahModul() {
            const list = document.getElementById('modul-list');
            const nama = document.createElement('div');
            nama.className = 'field';
            nama.innerHTML = '<label>Nama Modul</label><input type="text" name="modules[' + modulIndex + '][name]" maxlength="120" placeholder="Misal: Manajemen Pesanan">';
            const rincian = document.createElement('div');
            rincian.className = 'field';
            rincian.innerHTML = '<label>Rincian Fungsi</label><input type="text" name="modules[' + modulIndex + '][description]" maxlength="2000" placeholder="Misal: Buat, ubah, dan lacak status pesanan klien">';
            list.appendChild(nama);
            list.appendChild(rincian);
            modulIndex++;
        }
    </script>
@endsection
