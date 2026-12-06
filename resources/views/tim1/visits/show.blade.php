@extends('layouts.app')
@section('title', 'Detail Laporan Kunjungan')
@section('heading', 'Detail Laporan Kunjungan')

@section('content')
    <div class="page-intro">
        <div>
            <h1>{{ ucfirst($report->report_type) }} — {{ $report->visited_name }}</h1>
            <p>
                Pelapor: <strong>{{ $report->user?->name }}</strong>
                @if($report->employee) ({{ $report->employee->employee_code }}) @endif
                · Tanggal: <strong>{{ $report->report_date?->format('d/m/Y') }}</strong>
                @if($report->visit_time) pukul {{ substr($report->visit_time, 0, 5) }} @endif
            </p>
        </div>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <a class="btn secondary" href="{{ route('tim1.visits.index') }}">← Kembali</a>
            @can('update', $report)
                <a class="btn secondary" href="{{ route('tim1.visits.edit', $report) }}">✎ Ubah Laporan</a>
            @endcan
        </div>
    </div>

    <section class="panel" style="padding: 20px 24px;">
        <div class="panel-head" style="padding: 0 0 14px; margin-bottom: 16px;">
            <div>
                <h2>Rincian Laporan</h2>
                <p>Status: <span class="status {{ \Illuminate\Support\Str::slug($report->status) }}">{{ $report->status }}</span></p>
            </div>
        </div>

        <dl class="attendance-reference-grid">
            <div><dt>Jenis Laporan</dt><dd>{{ ucfirst($report->report_type) }}</dd></div>
            <div><dt>Judul</dt><dd>{{ $report->title ?: '—' }}</dd></div>
            <div><dt>Pelapor</dt><dd>{{ $report->user?->name }} ({{ str_replace('_', ' ', $report->user?->role ?? '') }})</dd></div>
            <div><dt>Tanggal & Jam</dt><dd>{{ $report->report_date?->format('d/m/Y') }} {{ $report->visit_time ? substr($report->visit_time, 0, 5) : '' }}</dd></div>
            <div><dt>Orang yang Dikunjungi</dt><dd>{{ $report->visited_name }}</dd></div>
            <div><dt>Perusahaan / Instansi</dt><dd>{{ $report->company_name ?: '—' }}</dd></div>
            <div><dt>Nomor HP</dt><dd>{{ $report->phone ?: '—' }}</dd></div>
            <div><dt>Pemeriksa</dt><dd>{{ $report->reviewer?->name ? $report->reviewer->name . ($report->reviewed_at ? ' (' . $report->reviewed_at->format('d/m/Y H:i') . ')' : '') : '—' }}</dd></div>
            <div class="attendance-reference-notes"><dt>Tujuan Kunjungan</dt><dd>{{ $report->purpose ?: '—' }}</dd></div>
            <div class="attendance-reference-notes"><dt>Pembahasan</dt><dd>{{ $report->discussion ?: '—' }}</dd></div>
            <div class="attendance-reference-notes"><dt>Hasil Kunjungan</dt><dd>{{ $report->result ?: '—' }}</dd></div>
            <div class="attendance-reference-notes"><dt>Tindak Lanjut</dt><dd>{{ $report->follow_up ?: '—' }}</dd></div>
            <div class="attendance-reference-notes"><dt>Keterangan</dt><dd>{{ $report->notes ?: '—' }}</dd></div>
            @if($report->review_note)
                <div class="attendance-reference-notes"><dt>Catatan Pemeriksa</dt><dd>{{ $report->review_note }}</dd></div>
            @endif
        </dl>

        <div style="margin-top: 16px; padding: 12px 14px; border-radius: 10px; background: var(--blue-soft); font-size: 12px;">
            <strong>Lokasi Kunjungan:</strong>
            @if($report->location_address)
                <div style="margin: 4px 0 6px; font-weight: 600; color: #2b3b52; line-height: 1.5;">{{ $report->location_address }}</div>
            @endif

            @if($report->location_maps_url || $report->hasCoordinates())
                <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin: 6px 0;">
                    <a class="btn secondary" href="{{ $report->location_maps_url ?: $report->googleMapsUrl() }}" target="_blank" rel="noopener">📍 Buka lokasi di Google Maps ↗</a>
                    @if($report->hasCoordinates())
                        <a class="btn secondary" href="https://www.openstreetmap.org/?mlat={{ $report->latitude }}&mlon={{ $report->longitude }}#map=17/{{ $report->latitude }}/{{ $report->longitude }}" target="_blank" rel="noopener">🗺 OpenStreetMap ↗</a>
                    @endif
                </div>
            @endif

            @if($report->hasCoordinates())
                <div style="font-size: 11px; color: var(--muted); line-height: 1.6;">
                    @if($report->location_accuracy_m !== null) Akurasi ±{{ $report->location_accuracy_m }} m @endif
                    @if($report->location_recorded_at) · Diambil {{ $report->location_recorded_at->format('d/m/Y H:i') }} @endif
                    @if($report->location_source) · Sumber: {{ $report->location_source }} @endif
                </div>

                @php
                    $lat = (float) $report->latitude;
                    $lng = (float) $report->longitude;
                    $d = 0.0025;
                    $bbox = implode('%2C', array_map(
                        fn ($v) => number_format($v, 6, '.', ''),
                        [$lng - $d, $lat - $d, $lng + $d, $lat + $d]
                    ));
                @endphp
                <div class="visit-map">
                    <iframe src="https://www.openstreetmap.org/export/embed.html?bbox={{ $bbox }}&layer=mapnik&marker={{ $lat }},{{ $lng }}"
                            title="Peta lokasi kunjungan" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
                </div>
            @elseif(! $report->location_maps_url && ! $report->location_address)
                <span>Lokasi belum tersedia.</span>
                @if($report->location_note) <span>Catatan: {{ $report->location_note }}</span> @endif
            @endif
        </div>
    </section>

    <section class="panel" style="padding: 20px 24px;">
        <div class="panel-head" style="padding: 0 0 12px; margin-bottom: 14px;">
            <div>
                <h2>Lampiran Foto ({{ $report->photos->count() }})</h2>
                <p>Foto tersimpan di storage privat dan hanya dapat dibuka oleh pengguna yang berwenang.</p>
            </div>
        </div>
        @if($report->photos->isEmpty())
            <p class="muted">Tidak ada lampiran foto pada laporan ini.</p>
        @else
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 14px;">
                @foreach($report->photos as $photo)
                    <div style="border: 1px solid var(--line); border-radius: 10px; padding: 10px; background: #fff;">
                        <a href="{{ route('tim1.visits.photo.download', [$photo, 'inline' => 1]) }}" target="_blank" rel="noopener">
                            <img src="{{ route('tim1.visits.photo.download', [$photo, 'inline' => 1]) }}" alt="{{ $photo->original_name }}"
                                 style="width: 100%; height: 140px; object-fit: cover; border-radius: 8px; display: block;">
                        </a>
                        <div style="margin-top: 8px; font-size: 11px;">
                            <div class="strong" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $photo->original_name }}</div>
                            <div class="muted">{{ number_format($photo->size / 1024, 1) }} KB</div>
                            <a class="table-link" href="{{ route('tim1.visits.photo.download', $photo) }}">Unduh Foto ↗</a>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    @can('submit', $report)
        <section class="panel" style="padding: 16px 22px;">
            <form method="POST" action="{{ route('tim1.visits.submit', $report) }}">
                @csrf
                <button class="btn primary" type="submit">Ajukan Laporan untuk Pemeriksaan</button>
            </form>
        </section>
    @endcan

    @can('review', $report)
        <section class="panel" style="padding: 18px 22px;">
            <h2 style="margin: 0 0 8px; font-size: 15px;">Pemeriksaan Laporan oleh Atasan</h2>
            <form method="POST" action="{{ route('tim1.visits.review', $report) }}" class="form-grid">
                @csrf
                <label class="field">
                    <span>Keputusan <em>*</em></span>
                    <select name="status" required>
                        <option value="Disetujui">Disetujui</option>
                        <option value="Perlu Revisi">Perlu Revisi</option>
                        <option value="Ditolak">Ditolak</option>
                    </select>
                </label>
                <label class="field wide">
                    <span>Catatan Pemeriksaan (wajib untuk Perlu Revisi / Ditolak)</span>
                    <textarea name="review_note" rows="3" maxlength="2000" placeholder="Berikan catatan pemeriksaan untuk pelapor..."></textarea>
                </label>
                <div class="form-actions" style="grid-column: 1 / -1;">
                    <button class="btn primary" type="submit">Simpan Hasil Pemeriksaan</button>
                </div>
            </form>
        </section>
    @endcan
@endsection
