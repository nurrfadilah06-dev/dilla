@extends('layouts.app')
@section('title', $report ? 'Ubah Laporan Kunjungan' : 'Buat Laporan Aktivitas & Kunjungan')
@section('heading', 'Laporan Aktivitas & Kunjungan')

@section('content')
    <div class="page-intro">
        <div>
            <h1>{{ $report ? 'Ubah Laporan' : 'Buat Laporan Pekerjaan / Kunjungan' }}</h1>
            <p>Pelapor: <strong>{{ auth()->user()->name }}</strong> · Lengkapi detail kunjungan, titik lokasi GPS, dan lampiran foto.</p>
        </div>
        <a class="btn secondary" href="{{ $report ? route('tim1.visits.show', $report) : route('tim1.visits.index') }}">← Kembali</a>
    </div>

    <form class="panel form-panel" method="POST" enctype="multipart/form-data"
          action="{{ $report ? route('tim1.visits.update', $report) : route('tim1.visits.store') }}"
          x-data="visitReportForm({
              reportType: @js(old('report_type', $report?->report_type ?? 'kunjungan')),
              latitude: @js(old('latitude', $report?->latitude ?? '')),
              longitude: @js(old('longitude', $report?->longitude ?? '')),
              accuracy: @js(old('location_accuracy_m', $report?->location_accuracy_m ?? '')),
              recordedAt: @js(old('location_recorded_at', $report?->location_recorded_at?->toIso8601String() ?? '')),
              locationSource: @js(old('location_source', $report?->location_source ?? '')),
              locationNote: @js(old('location_note', $report?->location_note ?? '')),
              locationAddress: @js(old('location_address', $report?->location_address ?? '')),
              mapsUrl: @js(old('location_maps_url', $report?->location_maps_url ?? ''))
          })">
        @csrf
        @if($report) @method('PUT') @endif

        <div class="panel-head form-panel-head">
            <div>
                <h2>Informasi Laporan</h2>
                <p>Formulir dioptimalkan untuk pengisian dari perangkat seluler maupun desktop.</p>
            </div>
        </div>

        <div class="form-grid">
            <div class="field">
                <label for="report_type">Jenis Laporan <em>*</em></label>
                <select id="report_type" name="report_type" x-model="reportType" required>
                    <option value="kunjungan">Laporan Kunjungan</option>
                    <option value="pekerjaan">Laporan Pekerjaan</option>
                </select>
                @error('report_type')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="field">
                <label for="title">Judul / Ringkasan Singkat</label>
                <input id="title" type="text" name="title" maxlength="180" value="{{ old('title', $report?->title) }}" placeholder="Misal: Kunjungan Follow-up Kontrak">
                @error('title')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="field">
                <label for="report_date">Tanggal Kunjungan / Laporan <em>*</em></label>
                <input id="report_date" type="date" name="report_date" value="{{ old('report_date', $report?->report_date?->toDateString() ?? now()->toDateString()) }}" required>
                @error('report_date')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="field">
                <label for="visit_time">Jam Kunjungan</label>
                <input id="visit_time" type="time" name="visit_time" value="{{ old('visit_time', $report?->visit_time ? substr($report->visit_time, 0, 5) : now()->format('H:i')) }}">
                @error('visit_time')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="field">
                <label>Pelapor</label>
                <input type="text" readonly value="{{ auth()->user()->name }}{{ auth()->user()->employee ? ' (' . auth()->user()->employee->employee_code . ')' : '' }}">
            </div>

            <div class="field">
                <label for="visited_name">Nama Orang yang Dikunjungi <em x-show="reportType === 'kunjungan'">*</em></label>
                <input id="visited_name" type="text" name="visited_name" maxlength="150"
                       value="{{ old('visited_name', $report?->visited_name) }}"
                       :required="reportType === 'kunjungan'"
                       placeholder="Nama PIC / pejabat yang ditemui">
                @error('visited_name')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="field">
                <label for="company_name">Nama Perusahaan / Instansi</label>
                <input id="company_name" type="text" name="company_name" maxlength="180" value="{{ old('company_name', $report?->company_name) }}" placeholder="Nama perusahaan atau instansi">
                @error('company_name')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="field">
                <label for="phone">Nomor HP Pihak Dikunjungi</label>
                <input id="phone" type="tel" name="phone" maxlength="30" value="{{ old('phone', $report?->phone) }}" placeholder="08xxxxxxxxxx">
                @error('phone')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="field wide">
                <label for="purpose">Tujuan Kunjungan / Pekerjaan</label>
                <textarea id="purpose" name="purpose" rows="2" maxlength="2000">{{ old('purpose', $report?->purpose) }}</textarea>
                @error('purpose')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="field wide">
                <label for="discussion">Pembahasan</label>
                <textarea id="discussion" name="discussion" rows="3" maxlength="3000">{{ old('discussion', $report?->discussion) }}</textarea>
                @error('discussion')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="field wide">
                <label for="result">Hasil Kunjungan / Pekerjaan</label>
                <textarea id="result" name="result" rows="2" maxlength="2000">{{ old('result', $report?->result) }}</textarea>
                @error('result')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="field wide">
                <label for="follow_up">Tindak Lanjut</label>
                <textarea id="follow_up" name="follow_up" rows="2" maxlength="2000">{{ old('follow_up', $report?->follow_up) }}</textarea>
                @error('follow_up')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="field wide">
                <label for="notes">Keterangan Tambahan</label>
                <textarea id="notes" name="notes" rows="2" maxlength="2000">{{ old('notes', $report?->notes) }}</textarea>
                @error('notes')<small class="field-error">{{ $message }}</small>@enderror
            </div>
        </div>

        <hr style="border: 0; border-top: 1px solid var(--line); margin: 20px 0;">

        {{-- Pengambilan Titik Lokasi GPS --}}
        <div style="margin-bottom: 20px;">
            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap; margin-bottom: 12px;">
                <div>
                    <h2 style="margin: 0; font-size: 15px; color: var(--navy);">Koordinat Lokasi GPS</h2>
                    <p style="margin: 2px 0 0; font-size: 12px; color: var(--muted);">Ambil titik langsung dari perangkat dengan GPS presisi tinggi. Sistem tidak pernah mengisi koordinat palsu.</p>
                </div>
                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <button type="button" class="btn primary" @click="captureLocation()" :disabled="gpsLoading">
                        <span x-text="gpsLoading ? 'Mengambil Lokasi...' : (hasCoords ? '↻ Ambil Ulang Lokasi' : '📍 Ambil Titik Lokasi')"></span>
                    </button>
                    <template x-if="hasCoords">
                        <a class="btn ghost" :href="`https://www.google.com/maps?q=${latitude},${longitude}`" target="_blank" rel="noopener">Buka Google Maps ↗</a>
                    </template>
                </div>
            </div>

            <div x-show="gpsStatus" style="padding: 10px 14px; border-radius: 8px; margin-bottom: 12px; font-size: 12px;"
                 :style="gpsError ? 'background: var(--red-soft); color: var(--red); border: 1px solid #f4cccc;' : 'background: var(--blue-soft); color: var(--navy); border: 1px solid #d7e5f8;'">
                <span x-text="gpsStatus"></span>
            </div>

            <div class="form-grid">
                <div class="field wide">
                    <label>Lokasi di Peta</label>
                    <template x-if="hasCoords || mapsUrl">
                        <span style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                            <a class="btn secondary" :href="googleMapsUrl" target="_blank" rel="noopener">📍 Buka lokasi di Google Maps ↗</a>
                            <a class="btn secondary" :href="osmUrl" target="_blank" rel="noopener">🗺 OpenStreetMap ↗</a>
                        </span>
                    </template>
                    <template x-if="! hasCoords">
                        <span style="color: var(--muted); font-size: 12px;">Belum ada titik lokasi. Klik "Ambil Titik Lokasi" di atas.</span>
                    </template>
                    <template x-if="locationAddress">
                        <div style="margin-top: 6px; font-size: 12px; color: #3b4b63; line-height: 1.5;" x-text="locationAddress"></div>
                    </template>
                    <template x-if="! locationAddress && hasCoords">
                        <div style="margin-top: 6px; font-size: 11px; color: var(--muted);">Alamat akan dilengkapi otomatis saat laporan disimpan.</div>
                    </template>
                    @error('location_address')<small class="field-error">{{ $message }}</small>@enderror
                    @error('latitude')<small class="field-error">{{ $message }}</small>@enderror
                    @error('longitude')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field wide">
                    <label for="location_maps_url">Link Google Maps (opsional)</label>
                    <input id="location_maps_url" type="url" name="location_maps_url" maxlength="1000"
                           x-model="mapsUrl" @input.debounce.600ms="resolveMapsLink()"
                           placeholder="Tempel tautan Google Maps, mis. https://maps.app.goo.gl/...">
                    <small>Alternatif tombol GPS: tempel link Google Maps, titik dan alamatnya diambil otomatis.</small>
                    @error('location_maps_url')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    <label for="location_accuracy_m">Akurasi Lokasi (meter)</label>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <input id="location_accuracy_m" type="number" min="0" name="location_accuracy_m" x-model="accuracy" readonly>
                        <template x-if="accuracyLabel">
                            <span class="accuracy-badge" :class="accuracyClass" x-text="accuracyLabel"></span>
                        </template>
                    </div>
                </div>
                <div class="field">
                    <label for="location_note">Keterangan Lokasi / Kendala GPS</label>
                    <input id="location_note" type="text" name="location_note" maxlength="255" x-model="locationNote" placeholder="Diisi jika GPS ditolak/tidak tersedia atau catatan alamat">
                </div>
            </div>
            <input type="hidden" name="latitude" x-model="latitude">
            <input type="hidden" name="longitude" x-model="longitude">
            <input type="hidden" name="location_address" x-model="locationAddress">
            <input type="hidden" name="location_recorded_at" x-model="recordedAt">
            <input type="hidden" name="location_source" x-model="locationSource">

            <div class="visit-map" x-show="hasCoords" x-cloak>
                <iframe :src="mapSrc" title="Peta titik lokasi kunjungan" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
                <div class="visit-map-caption">
                    <template x-if="accuracy !== '' && accuracy !== null">
                        <span>Akurasi ±<span x-text="accuracy"></span> m</span>
                    </template>
                    <template x-if="recordedAt">
                        <span> · Diambil <span x-text="new Date(recordedAt).toLocaleString('id-ID')"></span></span>
                    </template>
                </div>
            </div>
        </div>

        <hr style="border: 0; border-top: 1px solid var(--line); margin: 20px 0;">

        {{-- Upload Banyak Foto --}}
        <div>
            <h2 style="margin: 0 0 4px; font-size: 15px; color: var(--navy);">Lampiran Foto Kunjungan (Maks. {{ config('tim1.visit.max_photos', 10) }} foto)</h2>
            <p style="margin: 0 0 12px; font-size: 12px; color: var(--muted);">Format JPG/JPEG/PNG/WEBP, maks. {{ round(config('tim1.visit.max_photo_kb', 2048) / 1024, 1) }} MB per foto. Disimpan privat dan hanya dapat diakses sesuai hak akses.</p>

            <div class="field wide" style="margin-bottom: 12px;">
                <input id="photos" type="file" name="photos[]" multiple accept=".jpg,.jpeg,.png,.webp" @change="handlePhotoPreview($event)">
                @error('photos')<small class="field-error">{{ $message }}</small>@enderror
                @error('photos.*')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div x-show="previews.length > 0" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 10px; margin-bottom: 14px;">
                <template x-for="(p, idx) in previews" :key="idx">
                    <div style="border: 1px solid var(--line); border-radius: 8px; padding: 6px; background: #fff; text-align: center;">
                        <img :src="p.url" :alt="p.name" style="width: 100%; height: 90px; object-fit: cover; border-radius: 6px;">
                        <small style="display: block; margin-top: 4px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" x-text="p.name"></small>
                    </div>
                </template>
            </div>

            @if($report && $report->photos->isNotEmpty())
                <div style="margin-top: 10px;">
                    <strong style="font-size: 12px; color: var(--navy);">Foto Tersimpan Saat Ini:</strong>
                    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 10px; margin-top: 8px;">
                        @foreach($report->photos as $photo)
                            <div style="border: 1px solid var(--line); border-radius: 8px; padding: 8px; background: #fff;">
                                <img src="{{ route('tim1.visits.photo.download', [$photo, 'inline' => 1]) }}" alt="{{ $photo->original_name }}" style="width: 100%; height: 96px; object-fit: cover; border-radius: 6px;">
                                <small style="display: block; margin: 4px 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $photo->original_name }}</small>
                                <div style="display: flex; justify-content: space-between; font-size: 11px;">
                                    <a class="table-link" href="{{ route('tim1.visits.photo.download', $photo) }}">Unduh</a>
                                    <button type="submit" form="delete-photo-{{ $photo->id }}" class="link-danger" onclick="return confirm('Hapus foto ini?')">Hapus</button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <div class="form-actions" style="margin-top: 22px;">
            <a class="btn ghost" href="{{ $report ? route('tim1.visits.show', $report) : route('tim1.visits.index') }}">Batal</a>
            <button class="btn secondary" type="submit" name="submit_action" value="draft">Simpan Draft</button>
            <button class="btn primary" type="submit" name="submit_action" value="submit">Simpan & Ajukan Laporan</button>
        </div>
    </form>

    @if($report && $report->photos->isNotEmpty())
        @foreach($report->photos as $photo)
            <form id="delete-photo-{{ $photo->id }}" method="POST" action="{{ route('tim1.visits.photo.destroy', [$report, $photo]) }}" style="display: none;">
                @csrf
                @method('DELETE')
            </form>
        @endforeach
    @endif

    <script>
        function visitReportForm(init) {
            return {
                reportType: init.reportType || 'kunjungan',
                latitude: init.latitude || '',
                longitude: init.longitude || '',
                accuracy: init.accuracy || '',
                recordedAt: init.recordedAt || '',
                locationSource: init.locationSource || '',
                locationNote: init.locationNote || '',
                locationAddress: init.locationAddress || '',
                mapsUrl: init.mapsUrl || '',
                addressLoading: false,
                gpsLoading: false,
                gpsError: false,
                gpsStatus: (init.latitude && init.longitude) ? `Koordinat tersimpan: ${init.latitude}, ${init.longitude}` : '',
                previews: [],
                get hasCoords() {
                    const lat = parseFloat(this.latitude);
                    const lng = parseFloat(this.longitude);
                    return Number.isFinite(lat) && Number.isFinite(lng)
                        && lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180;
                },
                get mapSrc() {
                    if (! this.hasCoords) {
                        return 'about:blank';
                    }
                    const lat = parseFloat(this.latitude);
                    const lng = parseFloat(this.longitude);
                    const d = 0.0025;
                    const bbox = [lng - d, lat - d, lng + d, lat + d].map((v) => v.toFixed(6)).join('%2C');

                    return `https://www.openstreetmap.org/export/embed.html?bbox=${bbox}&layer=mapnik&marker=${lat.toFixed(6)}%2C${lng.toFixed(6)}`;
                },
                get accuracyValue() {
                    const a = parseFloat(this.accuracy);
                    return Number.isFinite(a) ? a : null;
                },
                get accuracyLabel() {
                    const a = this.accuracyValue;
                    if (a === null) {
                        return '';
                    }
                    if (a <= 30) {
                        return `Baik ±${Math.round(a)} m`;
                    }
                    if (a <= 100) {
                        return `Sedang ±${Math.round(a)} m`;
                    }

                    return `Kurang presisi ±${Math.round(a)} m`;
                },
                get accuracyClass() {
                    const a = this.accuracyValue;
                    if (a === null) {
                        return '';
                    }

                    return a <= 30 ? 'ok' : (a <= 100 ? 'warn' : 'bad');
                },
                get googleMapsUrl() {
                    if (this.mapsUrl) {
                        return this.mapsUrl;
                    }

                    return this.hasCoords ? `https://www.google.com/maps?q=${this.latitude},${this.longitude}` : '#';
                },
                get osmUrl() {
                    return this.hasCoords
                        ? `https://www.openstreetmap.org/?mlat=${this.latitude}&mlon=${this.longitude}#map=17/${this.latitude}/${this.longitude}`
                        : '#';
                },
                captureLocation() {
                    if (!navigator.geolocation) {
                        this.gpsError = true;
                        this.locationSource = 'unavailable';
                        this.gpsStatus = 'Browser atau perangkat tidak mendukung pengambilan lokasi GPS. Anda dapat mengisi koordinat atau keterangan lokasi secara manual.';
                        if (!this.locationNote) this.locationNote = 'Perangkat tidak mendukung GPS';
                        return;
                    }
                    this.gpsLoading = true;
                    this.gpsError = false;
                    this.gpsStatus = 'Meminta izin dan mengambil koordinat GPS perangkat...';

                    navigator.geolocation.getCurrentPosition(
                        (pos) => {
                            this.gpsLoading = false;
                            this.latitude = Number(pos.coords.latitude).toFixed(7);
                            this.longitude = Number(pos.coords.longitude).toFixed(7);
                            this.accuracy = Math.round(pos.coords.accuracy || 0);
                            this.recordedAt = new Date().toISOString();
                            this.locationSource = 'gps';
                            this.gpsError = this.accuracy > 100;
                            this.fetchAddress();
                            this.gpsStatus = this.accuracy <= 30
                                ? `Lokasi berhasil diambil dengan presisi baik (±${this.accuracy} m).`
                                : (this.accuracy <= 100
                                    ? `Lokasi berhasil diambil (±${this.accuracy} m). Untuk titik lebih presisi, pindah ke area terbuka lalu ambil ulang.`
                                    : `Lokasi terambil tetapi akurasi rendah (±${this.accuracy} m). Disarankan ambil ulang di area terbuka.`);
                        },
                        (err) => {
                            this.gpsLoading = false;
                            this.gpsError = true;
                            this.locationSource = 'unavailable';
                            const reason = err.code === 1
                                ? 'Izin akses lokasi ditolak pengguna.'
                                : (err.code === 2 ? 'Sinyal lokasi GPS tidak tersedia.' : 'Waktu pengambilan lokasi habis.');
                            this.gpsStatus = `${reason} Anda dapat mencoba lagi atau mengisi koordinat/keterangan secara manual.`;
                            if (!this.locationNote) this.locationNote = reason;
                        },
                        { enableHighAccuracy: true, timeout: 12000, maximumAge: 0 }
                    );
                },
                resolveMapsLink() {
                    const url = (this.mapsUrl || '').trim();
                    if (url === '') {
                        return;
                    }

                    const patterns = [
                        /!3d(-?\d{1,3}(?:\.\d+)?)!4d(-?\d{1,3}(?:\.\d+)?)/,
                        /[?&](?:q|query|ll|center|destination)=(-?\d{1,3}(?:\.\d+)?),\s*(-?\d{1,3}(?:\.\d+)?)/i,
                        /@(-?\d{1,3}(?:\.\d+)?),(-?\d{1,3}(?:\.\d+)?)/,
                    ];

                    let match = null;
                    for (const pattern of patterns) {
                        match = url.match(pattern);
                        if (match) {
                            break;
                        }
                    }

                    if (! match) {
                        this.lookupMapsLink(url);
                        return;
                    }

                    const lat = parseFloat(match[1]);
                    const lng = parseFloat(match[2]);
                    if (! (lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180)) {
                        return;
                    }

                    this.latitude = lat.toFixed(7);
                    this.longitude = lng.toFixed(7);
                    this.locationSource = 'link';
                    this.recordedAt = new Date().toISOString();
                    this.gpsError = false;
                    this.gpsStatus = 'Titik diambil dari link Google Maps. Periksa peta di bawah.';
                    this.fetchAddress();
                },
                lookupMapsLink(url) {
                    this.gpsLoading = true;
                    this.gpsError = false;
                    this.gpsStatus = 'Mengambil titik dan alamat dari link...';

                    const token = document.querySelector('input[name="_token"]')?.value || '';
                    const endpoint = '{{ route('tim1.visits.resolve-location') }}';

                    fetch(endpoint, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': token,
                        },
                        body: JSON.stringify({ url: url }),
                    })
                        .then(async (res) => ({ ok: res.ok, body: await res.json().catch(() => ({})) }))
                        .then(({ ok, body }) => {
                            if (! ok || ! body.ok) {
                                this.gpsError = true;
                                this.gpsStatus = body.message || 'Titik lokasi tidak ditemukan pada link tersebut.';
                                return;
                            }

                            this.latitude = Number(body.latitude).toFixed(7);
                            this.longitude = Number(body.longitude).toFixed(7);
                            this.locationSource = 'link';
                            this.recordedAt = new Date().toISOString();
                            this.gpsError = false;
                            this.gpsStatus = 'Titik dan alamat diambil dari link Google Maps.';

                            if (body.address) {
                                this.locationAddress = body.address;
                            } else {
                                this.fetchAddress();
                            }
                        })
                        .catch(() => {
                            this.gpsError = true;
                            this.gpsStatus = 'Gagal mengambil titik dari link. Coba lagi atau gunakan tombol Ambil Titik Lokasi.';
                        })
                        .finally(() => { this.gpsLoading = false; });
                },
                fetchAddress() {
                    if (! this.hasCoords) {
                        return;
                    }
                    this.addressLoading = true;
                    const lat = this.latitude;
                    const lng = this.longitude;
                    fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${lat}&lon=${lng}&zoom=18&accept-language=id`, {
                        headers: { 'Accept': 'application/json' }
                    })
                        .then((res) => res.ok ? res.json() : null)
                        .then((data) => {
                            if (data && typeof data.display_name === 'string' && data.display_name !== '') {
                                this.locationAddress = data.display_name;
                            }
                        })
                        .catch(() => {})
                        .finally(() => { this.addressLoading = false; });
                },
                handlePhotoPreview(event) {
                    this.previews = [];
                    const files = Array.from(event.target.files || []);
                    for (const file of files) {
                        this.previews.push({
                            name: file.name,
                            url: URL.createObjectURL(file)
                        });
                    }
                }
            };
        }
    </script>
@endsection
