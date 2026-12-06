@extends('layouts.app')
@section('title', 'Atur Hak Akses · ' . $user->name)
@section('heading', 'Atur Hak Akses')

@section('content')
    <div class="page-intro">
        <div>
            <h1>{{ $user->name }}</h1>
            <p>{{ $user->email }} · peran <strong>{{ str_replace('_', ' ', $user->role) }}</strong> · {{ $user->is_active ? 'aktif' : 'nonaktif' }}</p>
        </div>
        <a class="btn ghost" href="{{ route('authorization.index') }}">← Kembali ke daftar</a>
    </div>

    @if($isSelf)
        <div class="alert error">
            <span class="alert-symbol">!</span>
            <span>Anda tidak dapat mengubah hak akses akun sendiri. Ini mencegah eskalasi hak akses mandiri. Minta Super Admin lain melakukan perubahan.</span>
        </div>
    @endif

    <div class="auth-summary">
        <div class="auth-summary-card"><small>Hak menu</small><strong>{{ $summary['menus'] }}</strong></div>
        <div class="auth-summary-card"><small>Hak tindakan</small><strong>{{ $summary['actions'] }}</strong></div>
        <div class="auth-summary-card"><small>Total izin</small><strong>{{ $summary['total'] }}</strong></div>
        <div class="auth-summary-card wide">
            <small>Role saat ini</small>
            <strong>{{ str_replace('_', ' ', $user->role) }}</strong>
            <span>Hak default peran ditandai “default”. Penyesuaian khusus dapat dicentang ulang kapan saja.</span>
        </div>
    </div>

    <form method="POST" action="{{ route('authorization.update', $user) }}" id="authorization-form"
          onsubmit="return confirm('Simpan perubahan hak akses untuk akun ini?');">
        @csrf
        @method('PUT')

        <div class="auth-toolbar">
            <div>
                <strong>Katalog menu & tindakan</strong>
                <span>Centang menu untuk memberi akses halaman. Centang tindakan hanya bila akun memang berwenang melakukannya.</span>
            </div>
            @unless($isSelf)
                <div class="auth-toolbar-actions">
                    <button class="btn ghost" type="button" data-check-all>Pilih Semua</button>
                    <button class="btn ghost" type="button" data-uncheck-all>Hapus Semua</button>
                </div>
            @endunless
        </div>

        <div class="auth-groups">
            @foreach($catalog as $group)
                <section class="panel auth-group">
                    <div class="panel-head">
                        <div>
                            <h2>{{ $group['label'] }}</h2>
                            <p>{{ count($group['items']) }} menu dalam kelompok ini</p>
                        </div>
                        @unless($isSelf)
                            <div class="auth-group-actions">
                                <button class="link-button" type="button" data-group-check="{{ $group['key'] }}">Pilih semua</button>
                                <button class="link-button" type="button" data-group-uncheck="{{ $group['key'] }}">Hapus semua</button>
                            </div>
                        @endunless
                    </div>

                    <div class="auth-menu-list">
                        @foreach($group['items'] as $item)
                            @php($menuChecked = isset($selectedLookup[$item['menu_permission']]))
                            <div class="auth-menu-item" data-group="{{ $group['key'] }}">
                                <label class="auth-menu-main">
                                    <input type="checkbox" name="permissions[]" value="{{ $item['menu_permission'] }}"
                                           data-group="{{ $group['key'] }}" @checked($menuChecked) @disabled($isSelf)>
                                    <span class="auth-menu-icon">{{ $item['icon'] }}</span>
                                    <span class="auth-menu-copy">
                                        <strong>{{ $item['label'] }}</strong>
                                        <small>
                                            {{ $item['menu_permission'] }}
                                            @if(in_array($item['menu_permission'], $defaultKeys, true))
                                                · <span class="auth-default">default</span>
                                            @endif
                                        </small>
                                    </span>
                                </label>

                                @if(!empty($item['actions']))
                                    <div class="auth-actions">
                                        @foreach($item['actions'] as $action)
                                            <label class="auth-action">
                                                <input type="checkbox" name="permissions[]" value="{{ $action['permission'] }}"
                                                       data-group="{{ $group['key'] }}" @checked(isset($selectedLookup[$action['permission']])) @disabled($isSelf)>
                                                <span>{{ $action['label'] }}</span>
                                                @if(in_array($action['permission'], $defaultKeys, true))
                                                    <em>default</em>
                                                @endif
                                            </label>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>

        @unless($isSelf)
            <div class="auth-savebar">
                <div>
                    <strong>Simpan perubahan?</strong>
                    <span>Perubahan langsung berlaku pada permintaan berikutnya dan dicatat pada audit trail.</span>
                </div>
                <button class="btn primary" type="submit">Simpan Hak Akses</button>
            </div>
        @endunless
    </form>

    @unless($isSelf)
        <form method="POST" action="{{ route('authorization.reset', $user) }}" class="auth-reset"
              onsubmit="return confirm('Kembalikan seluruh hak akses ke default peran {{ str_replace('_', ' ', $user->role) }}? Penyesuaian khusus akan hilang.');">
            @csrf
            <button class="btn ghost" type="submit">Kembalikan ke Default Peran</button>
        </form>
    @endunless

    <div class="notice">
        <strong>Catatan keamanan</strong>
        <p>Hak menu tidak menggantikan aturan peran bisnis. Contoh: akun dapat diberi akses melihat menu Penggajian, tetapi hanya Direktur yang dapat menyetujui dan hanya Finance yang dapat menandai pembayaran. Setiap perubahan disimpan pada <code>audit_logs</code> (modul <code>authorization</code>) berisi daftar izin sebelum, sesudah, serta izin yang ditambah/dihapus.</p>
    </div>

    <script>
        (function () {
            const form = document.getElementById('authorization-form');
            if (!form) return;

            document.querySelectorAll('[data-check-all]').forEach((button) => {
                button.addEventListener('click', () => {
                    form.querySelectorAll('input[type="checkbox"]:not(:disabled)').forEach((input) => input.checked = true);
                });
            });
            document.querySelectorAll('[data-uncheck-all]').forEach((button) => {
                button.addEventListener('click', () => {
                    form.querySelectorAll('input[type="checkbox"]:not(:disabled)').forEach((input) => input.checked = false);
                });
            });
            document.querySelectorAll('[data-group-check]').forEach((button) => {
                button.addEventListener('click', () => {
                    const group = button.dataset.groupCheck;
                    form.querySelectorAll('input[data-group="' + group + '"]:not(:disabled)').forEach((input) => input.checked = true);
                });
            });
            document.querySelectorAll('[data-group-uncheck]').forEach((button) => {
                button.addEventListener('click', () => {
                    const group = button.dataset.groupUncheck;
                    form.querySelectorAll('input[data-group="' + group + '"]:not(:disabled)').forEach((input) => input.checked = false);
                });
            });
        })();
    </script>
@endsection