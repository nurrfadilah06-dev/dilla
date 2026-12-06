@php
    $attachments = \Illuminate\Support\Facades\DB::table('attachments')
        ->where('attachable_type', $attachableType)
        ->where('attachable_id', $attachableId)
        ->orderByDesc('id')->get();
    $uploader = fn ($uid) => $uid ? \Illuminate\Support\Facades\DB::table('users')->where('id', $uid)->value('name') : '—';
@endphp

<div class="panel" style="margin-top:16px">
    <div class="panel-head"><div><h2>Lampiran Dokumen</h2><p>Banyak file; metadata nama/tipe/ukuran/pengunggah/waktu; file privat + kontrol akses.</p></div></div>

    @if($attachments->count())
        <div class="table-wrap"><table>
            <thead><tr><th>Nama</th><th>Tipe</th><th>Ukuran</th><th>Pengunggah</th><th>Waktu</th><th>Kategori</th><th></th></tr></thead>
            <tbody>
                @foreach($attachments as $a)
                    <tr>
                        <td><a class="table-link" href="{{ route('attachments.download', $a->id) }}">{{ $a->original_name }}</a></td>
                        <td>{{ $a->mime }}</td>
                        <td>{{ number_format($a->size / 1024, 1) }} KB</td>
                        <td>{{ $uploader($a->uploaded_by) }}</td>
                        <td>{{ \Carbon\Carbon::parse($a->created_at)->format('d/m/Y H:i') }}</td>
                        <td>{{ $a->category ?: '—' }}</td>
                        <td>
                            <form method="POST" action="{{ route('attachments.destroy', $a->id) }}" onsubmit="return confirm('Hapus lampiran?')">
                                @csrf @method('DELETE') <button class="link-danger" type="submit">Hapus</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
    @else
        <div class="panel-body"><p class="muted">Belum ada lampiran.</p></div>
    @endif

    <div class="panel-body">
    <form method="POST" enctype="multipart/form-data" action="{{ route('attachments.store', [$attachableType, $attachableId]) }}" class="form-grid" style="margin-top:8px">
        @csrf
        <div class="field"><label>File (PDF/JPG/PNG, maks. 10 MB)</label><input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" required></div>
        <div class="field"><label>Kategori</label><input type="text" name="category" placeholder="mis. MoU / PKS / Kontrak / Lampiran"></div>
        <div class="field"><label>Catatan</label><input type="text" name="note"></div>
        <div class="filter-actions" style="grid-column:1/-1"><button class="btn primary" type="submit">Unggah lampiran</button></div>
    </form>
    </div>
</div>
