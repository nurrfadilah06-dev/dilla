@extends('layouts.app')
@section('title', 'Manajemen Otorisasi')
@section('heading', 'Manajemen Otorisasi')

@section('content')
    <div class="page-intro">
        <div>
            <h1>Manajemen Otorisasi</h1>
            <p>Pilih akun, lalu centang menu dan tindakan yang boleh diakses. Perubahan diperiksa di backend, bukan hanya disembunyikan dari sidebar.</p>
        </div>
    </div>

    <section class="panel">
        <div class="panel-head">
            <div>
                <h2>Daftar Akun</h2>
                <p>{{ $users->total() }} akun ditemukan</p>
            </div>
        </div>

        <form class="toolbar module-filter-form" method="GET" action="{{ route('authorization.index') }}">
            <label class="search-field">
                <span>Nama atau email</span>
                <input type="search" name="q" value="{{ $search }}" placeholder="Cari nama atau email...">
                @error('q')<small class="field-error">{{ $message }}</small>@enderror
            </label>
            <label class="search-field">
                <span>Peran</span>
                <select name="role">
                    <option value="">Semua Peran</option>
                    @foreach($roles as $role)
                        <option value="{{ $role }}" @selected($roleFilter === $role)>{{ str_replace('_', ' ', $role) }}</option>
                    @endforeach
                </select>
            </label>
            <label class="search-field">
                <span>Status Akun</span>
                <select name="is_active">
                    <option value="">Semua Status</option>
                    <option value="1" @selected($activeFilter === '1')>Aktif</option>
                    <option value="0" @selected($activeFilter === '0')>Nonaktif</option>
                </select>
            </label>
            <div class="filter-actions">
                <button class="btn secondary" type="submit">Terapkan Filter</button>
                <a class="btn ghost" href="{{ route('authorization.index') }}">Reset</a>
            </div>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Nama Akun</th>
                        <th>Email</th>
                        <th>Peran</th>
                        <th>Status</th>
                        <th>Hak Menu</th>
                        <th>Hak Tindakan</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($users as $user)
                        <tr>
                            <td class="strong">{{ $user->name }}</td>
                            <td>{{ $user->email }}</td>
                            <td><span class="role-tag">{{ str_replace('_', ' ', $user->role) }}</span></td>
                            <td><span class="status {{ $user->is_active ? 'aktif' : 'nonaktif' }}">{{ $user->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                            <td>{{ $summaries[$user->id]['menus'] ?? 0 }}</td>
                            <td>{{ $summaries[$user->id]['actions'] ?? 0 }}</td>
                            <td><div class="row-actions"><a href="{{ route('authorization.edit', $user) }}">Atur hak akses</a></div></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty">Belum ada akun yang sesuai.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="pagination">
            @include('components.pagination', ['paginator' => $users])
        </div>
    </section>

    <div class="notice">
        <strong>Default-deny dan pemisahan kewenangan</strong>
        <p>Menu yang tidak dicentang tidak muncul di navigasi dan ditolak oleh middleware saat URL dibuka langsung. Hak tindakan (Setujui, Bayar, Batalkan, Ekspor) diperiksa terpisah, sehingga akses melihat menu tidak otomatis memberi kewenangan menyetujui atau membayar. Aturan peran bisnis tetap berlaku.</p>
    </div>
@endsection