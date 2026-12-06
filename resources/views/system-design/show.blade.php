@extends('layouts.app')
@section('title', $design->title)
@section('heading', 'Rancangan Sistem')

@section('content')
    <div class="page-intro">
        <div>
            <h1>{{ $design->title }}</h1>
            <p>{{ $design->client_info ?? 'Klien belum dicantumkan.' }} · Dibuat oleh {{ $design->creator?->name ?? '—' }} · Terakhir diperbarui {{ $design->updated_at->format('d M Y H:i') }}</p>
            <p><strong>Pesanan sumber:</strong> {{ $design->order?->order_number ?? '—' }}</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a class="btn secondary" href="{{ route('system-design.index') }}">← Daftar</a>
            <a class="btn secondary" href="{{ route('system-design.edit', $design) }}">Ubah Spesifikasi</a>
            @if($canManage)
                <a class="btn secondary" href="{{ route('system-design.access.edit', $design) }}">Atur Hak Akses</a>
            @endif
        </div>
    </div>

    <section class="panel">
        <div class="panel-head">
            <div><h2>Spesifikasi Kebutuhan Klien</h2><p>Ruang lingkup aplikasi yang dipesan.</p></div>
        </div>
        <div class="panel-body">
            @if($design->specifications)
                <p style="white-space:pre-line;">{{ $design->specifications }}</p>
            @else
                <p class="empty">Spesifikasi tambahan belum diisi.</p>
            @endif
        </div>
        @if(! empty($design->modules))
            <div class="table-wrap">
                <table>
                    <thead><tr><th>#</th><th>Nama Modul</th><th>Rincian Fungsi</th></tr></thead>
                    <tbody>
                        @foreach($design->modules as $i => $modul)
                            <tr>
                                <td>{{ $i + 1 }}</td>
                                <td class="strong">{{ $modul['name'] ?? '' }}</td>
                                <td>{{ $modul['description'] ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="panel">
        <div class="panel-head">
            <div><h2>Pengguna yang Memiliki Akses</h2><p>Hanya pengguna di bawah ini (dan Super Admin) yang dapat melihat proyek ini.</p></div>
        </div>
        <div class="panel-body">
            @foreach($design->users as $user)
                <span class="role-tag">{{ $user->employee?->name ?? $user->name }} · {{ str_replace('_', ' ', $user->role) }}</span>
            @endforeach
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <div><h2>Desain UI/UX</h2><p>Unggah file desain (.fig, .pdf, .zip, .png, .jpg) atau tautan Figma / Adobe XD. Maksimal 500 MB per file.</p></div>
        </div>
        <div class="panel-body">
            <form method="POST" action="{{ route('system-design.design.store', $design) }}" enctype="multipart/form-data">
                @csrf
                <div class="form-grid">
                    <div class="field">
                        <label for="design_file">File Desain</label>
                        <input id="design_file" type="file" name="file" accept=".fig,.pdf,.zip,.png,.jpg,.jpeg">
                    </div>
                    <div class="field">
                        <label for="design_url">atau Tautan Eksternal</label>
                        <input id="design_url" type="url" name="external_url" maxlength="1000" placeholder="https://www.figma.com/file/...">
                    </div>
                </div>
                <div class="form-actions">
                    <button class="btn primary" type="submit">Unggah Desain</button>
                </div>
            </form>
        </div>
        @if($design->designFiles->isEmpty())
            <div class="panel-body"><p class="empty">Belum ada file desain.</p></div>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>File / Tautan</th><th>Ukuran</th><th>Diunggah oleh</th><th>Tanggal</th><th></th></tr></thead>
                    <tbody>
                        @foreach($design->designFiles as $file)
                            <tr>
                                <td class="strong">{{ $file->displayName() }}</td>
                                <td>{{ $file->size ? number_format($file->size / 1024, 0) . ' KB' : '—' }}</td>
                                <td>{{ $file->uploader?->name ?? '—' }}</td>
                                <td>{{ $file->created_at->format('d M Y H:i') }}</td>
                                <td style="white-space:nowrap;">
                                    <span class="table-actions">
                                    @if($file->isPreviewable())
                                        <a class="btn btn-sm secondary" href="{{ route('system-design.file.preview', $file) }}" target="_blank">Pratinjau</a>
                                    @endif
                                    <a class="btn btn-sm secondary" href="{{ route('system-design.file.download', $file) }}">Unduh</a>
                                    <form method="POST" action="{{ route('system-design.file.destroy', $file) }}" style="display:inline;" onsubmit="return confirm('Hapus file ini?')">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm ghost" type="submit">Hapus</button>
                                    </form>
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="panel">
        <div class="panel-head">
            <div><h2>Source Code / Backup</h2><p>Unggah arsip (.zip, .rar, .tar.gz) atau tautan repositori Git, beserta versi dan catatan rilis. Maksimal 500 MB per file.</p></div>
        </div>
        <div class="panel-body">
            <form method="POST" action="{{ route('system-design.backup.store', $design) }}" enctype="multipart/form-data">
                @csrf
                <div class="form-grid">
                    <div class="field">
                        <label for="backup_file">File Arsip</label>
                        <input id="backup_file" type="file" name="file" accept=".zip,.rar,.gz">
                    </div>
                    <div class="field">
                        <label for="backup_url">atau Tautan Repositori Git</label>
                        <input id="backup_url" type="url" name="external_url" maxlength="1000" placeholder="https://github.com/...">
                    </div>
                    <div class="field">
                        <label for="version">Versi</label>
                        <input id="version" type="text" name="version" maxlength="50" placeholder="Misal: v1.0.0">
                    </div>
                    <div class="field">
                        <label for="release_notes">Catatan Rilis</label>
                        <input id="release_notes" type="text" name="release_notes" maxlength="5000" placeholder="Misal: Rilis awal — modul pesanan dan invoice selesai">
                    </div>
                </div>
                <div class="form-actions">
                    <button class="btn primary" type="submit">Unggah Backup</button>
                </div>
            </form>
        </div>
        @if($design->backupFiles->isEmpty())
            <div class="panel-body"><p class="empty">Belum ada source code / backup.</p></div>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>File / Repositori</th><th>Versi</th><th>Catatan Rilis</th><th>Diunggah oleh</th><th>Tanggal</th><th></th></tr></thead>
                    <tbody>
                        @foreach($design->backupFiles as $file)
                            <tr>
                                <td class="strong">{{ $file->displayName() }}</td>
                                <td>{{ $file->version ?? '—' }}</td>
                                <td>{{ $file->release_notes ?? '—' }}</td>
                                <td>{{ $file->uploader?->name ?? '—' }}</td>
                                <td>{{ $file->created_at->format('d M Y H:i') }}</td>
                                <td style="white-space:nowrap;">
                                    <span class="table-actions">
                                    <a class="btn btn-sm secondary" href="{{ route('system-design.file.download', $file) }}">Unduh</a>
                                    <form method="POST" action="{{ route('system-design.file.destroy', $file) }}" style="display:inline;" onsubmit="return confirm('Hapus file ini?')">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm ghost" type="submit">Hapus</button>
                                    </form>
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="panel">
        <div class="panel-head">
            <div><h2>Riwayat Perubahan</h2><p>Aktivitas penting pada perancangan ini (dibuat, diubah, akses diubah, file diunggah).</p></div>
        </div>
        @if($history->isEmpty())
            <div class="panel-body"><p class="empty">Belum ada riwayat tercatat.</p></div>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Waktu</th><th>Aktivitas</th><th>Oleh</th></tr></thead>
                    <tbody>
                        @foreach($history as $row)
                            <tr>
                                <td>{{ \Illuminate\Support\Carbon::parse($row->created_at)->format('d M Y H:i') }}</td>
                                <td class="strong">{{ str_replace('_', ' ', $row->action) }}</td>
                                <td>{{ \App\Models\User::find($row->user_id)?->name ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @if($canManage)
        <form method="POST" action="{{ route('system-design.destroy', $design) }}" onsubmit="return confirm('Hapus perancangan ini beserta semua file-nya?')">
            @csrf @method('DELETE')
            <button class="btn ghost" type="submit">Hapus Perancangan</button>
        </form>
    @endif
@endsection
