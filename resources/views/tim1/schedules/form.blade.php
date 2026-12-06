@extends('layouts.app')
@section('title', $isRevision ? 'Revisi Jadwal Kerja' : ($schedule ? 'Ubah Pengajuan Jadwal' : 'Buat Jadwal Kerja Fleksibel'))
@section('heading', 'Jadwal Kerja Fleksibel')

@section('content')
    <div class="page-intro">
        <div>
            <h1>{{ $isRevision ? 'Revisi Jadwal Kerja Disetujui' : ($schedule ? 'Ubah Pengajuan Jadwal Kerja' : 'Form Jadwal Kerja Fleksibel') }}</h1>
            <p>Mendukung jadwal pagi, siang, sore, malam, dini hari, maupun shift lintas pergantian tanggal.</p>
        </div>
        <a class="btn secondary" href="{{ $schedule ? route('tim1.schedules.show', $schedule) : route('tim1.schedules.index') }}">← Kembali</a>
    </div>

    @php
        $actionUrl = $schedule ? route('tim1.schedules.update', $schedule) : route('tim1.schedules.store');
        $prefillDay = $prefillDate ?? now()->format('Y-m-d');
        $defaultStart = old('start_at', $schedule?->start_at ? $schedule->start_at->format('Y-m-d\TH:i') : $prefillDay.'T09:00');
        $defaultEnd = old('end_at', $schedule?->end_at ? $schedule->end_at->format('Y-m-d\TH:i') : $prefillDay.'T17:00');
    @endphp

    <form class="panel form-panel" method="POST" action="{{ $actionUrl }}"
          x-data="{ startAt: @js($defaultStart), endAt: @js($defaultEnd), get durationLabel() { if (!this.startAt || !this.endAt) return '—'; const diff = (new Date(this.endAt) - new Date(this.startAt)) / 60000; if (isNaN(diff) || diff <= 0) return 'Waktu selesai harus setelah mulai'; const h = Math.floor(diff / 60); const m = Math.round(diff % 60); return h + ' jam ' + (m > 0 ? m + ' menit' : ''); } }">
        @csrf
        @if($schedule) @method('PUT') @endif

        <div class="panel-head form-panel-head">
            <div>
                <h2>Informasi Penugasan & Jam Kerja</h2>
                <p>Durasi dihitung otomatis berdasarkan tanggal dan waktu lengkap mulai sampai selesai.</p>
            </div>
        </div>

        <div class="form-grid">
            @if(! $isStaff && ! $schedule)
                <div class="field">
                    <label for="employee_id">Karyawan <em>*</em></label>
                    <select id="employee_id" name="employee_id" required>
                        <option value="">Pilih Karyawan</option>
                        @foreach($employees as $emp)
                            <option value="{{ $emp->id }}" @selected((string) old('employee_id') === (string) $emp->id)>{{ $emp->employee_code }} — {{ $emp->name }}</option>
                        @endforeach
                    </select>
                    @error('employee_id')<small class="field-error">{{ $message }}</small>@enderror
                </div>
            @else
                <div class="field">
                    <label>Karyawan</label>
                    <input type="text" readonly value="{{ $schedule?->employee?->name ?? auth()->user()->employee?->name ?? auth()->user()->name }}">
                </div>
            @endif

            @if($canDirect && ! $schedule)
                <div class="field">
                    <label for="mode">Mode Pembuatan <em>*</em></label>
                    <select id="mode" name="mode">
                        <option value="admin" @selected(old('mode', 'admin') === 'admin')>Penetapan Langsung Admin/HR (Langsung Disetujui)</option>
                        <option value="request" @selected(old('mode') === 'request')>Pengajuan (Butuh Persetujuan Pihak Lain)</option>
                    </select>
                </div>
            @endif

            <div class="field">
                <label for="start_at">Tanggal & Waktu Mulai <em>*</em></label>
                <input id="start_at" type="datetime-local" name="start_at" x-model="startAt" value="{{ $defaultStart }}" required>
                @error('start_at')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="field">
                <label for="end_at">Tanggal & Waktu Selesai <em>*</em></label>
                <input id="end_at" type="datetime-local" name="end_at" x-model="endAt" value="{{ $defaultEnd }}" required>
                <small>Durasi terhitung: <strong x-text="durationLabel"></strong></small>
                @error('end_at')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="field">
                <label for="work_type">Jenis Pekerjaan</label>
                <input id="work_type" type="text" name="work_type" maxlength="120" value="{{ old('work_type', $schedule?->work_type) }}" placeholder="Misal: Maintenance Server Malam / Kunjungan Klien">
                @error('work_type')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="field">
                <label for="location">Lokasi Pekerjaan</label>
                <input id="location" type="text" name="location" maxlength="180" value="{{ old('location', $schedule?->location) }}" placeholder="Kantor / Data Center / Site Klien">
                @error('location')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="field">
                <label for="responsible_person">Penanggung Jawab</label>
                <input id="responsible_person" type="text" name="responsible_person" maxlength="120" value="{{ old('responsible_person', $schedule?->responsible_person) }}" placeholder="Nama koordinator / atasan">
                @error('responsible_person')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="field wide">
                <label for="reason">Alasan Pengajuan / Penetapan <em>*</em></label>
                <textarea id="reason" name="reason" rows="3" maxlength="2000" required>{{ old('reason', $schedule?->reason) }}</textarea>
                @error('reason')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="field wide">
                <label for="notes">Keterangan Tambahan</label>
                <textarea id="notes" name="notes" rows="2" maxlength="2000">{{ old('notes', $schedule?->notes) }}</textarea>
                @error('notes')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            @if($isRevision)
                <div class="field wide">
                    <label for="change_note">Alasan / Catatan Revisi <em>*</em></label>
                    <textarea id="change_note" name="change_note" rows="2" maxlength="1000" required placeholder="Wajib jelaskan alasan revisi jadwal yang sudah disetujui">{{ old('change_note') }}</textarea>
                    @error('change_note')<small class="field-error">{{ $message }}</small>@enderror
                </div>
            @endif

            @if($canDirect || $isRevision)
                <div class="field wide">
                    <label class="option-card">
                        <input type="checkbox" name="is_holiday_authorized" value="1" @checked((bool) old('is_holiday_authorized', $schedule?->is_holiday_authorized))>
                        <span>
                            Otorisasi kerja pada hari libur / Minggu
                            <small>Centang bila tanggal jadwal jatuh pada hari libur atau hari Minggu.</small>
                        </span>
                    </label>
                </div>
            @endif
        </div>

        <div class="form-actions">
            <a class="btn ghost" href="{{ $schedule ? route('tim1.schedules.show', $schedule) : route('tim1.schedules.index') }}">Batal</a>
            @if($isRevision)
                <button class="btn primary" type="submit">Simpan Revisi Jadwal</button>
            @elseif($canDirect && ! $schedule)
                <button class="btn primary" type="submit" name="submit_action" value="submit">Simpan Jadwal</button>
            @else
                <button class="btn secondary" type="submit" name="submit_action" value="draft">Simpan Draft</button>
                <button class="btn primary" type="submit" name="submit_action" value="submit">Ajukan Persetujuan</button>
            @endif
        </div>
    </form>
@endsection
