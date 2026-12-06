@extends('layouts.app')
@section('title', 'Atur Hak Akses — ' . $design->title)
@section('heading', 'Rancangan Sistem')

@section('content')
    <div class="page-intro">
        <div>
            <h1>Atur Hak Akses</h1>
            <p>Perancangan: <strong>{{ $design->title }}</strong>. Pengguna yang dicentang dapat melihat dan mengelola perancangan ini; yang tidak dicentang tidak melihatnya di daftar dan mendapat 403 bila membuka URL langsung.</p>
        </div>
        <a class="btn secondary" href="{{ route('system-design.show', $design) }}">← Kembali</a>
    </div>

    <form class="panel form-panel" method="POST" action="{{ route('system-design.access.update', $design) }}">
        @csrf
        @method('PUT')

        <div class="panel-head form-panel-head">
            <div>
                <h2>Pengguna yang Memiliki Akses</h2>
                <p>Pembuat perancangan selalu memiliki akses dan tidak dapat dihapus dari daftar ini.</p>
            </div>
        </div>

        <div class="form-grid">
            @foreach($users as $user)
                <div class="field">
                    <label class="option-card">
                        <input type="checkbox" name="user_ids[]" value="{{ $user->id }}"
                            @checked(in_array($user->id, $assignedIds) || (int) $design->created_by === (int) $user->id)
                            @disabled((int) $design->created_by === (int) $user->id)>
                        <span>
                            {{ $user->employee?->name ?? $user->name }}
                            <small>{{ $user->name }} · {{ $user->email }} · {{ str_replace('_', ' ', $user->role) }}{{ (int) $design->created_by === (int) $user->id ? ' · pembuat' : '' }}</small>
                        </span>
                    </label>
                </div>
            @endforeach
        </div>

        <div class="form-actions">
            <a class="btn ghost" href="{{ route('system-design.show', $design) }}">Batal</a>
            <button class="btn primary" type="submit">Simpan Hak Akses</button>
        </div>
    </form>
@endsection
