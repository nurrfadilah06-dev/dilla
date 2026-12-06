@extends('layouts.app')
@section('title', ($fromApprovals ? 'Persetujuan Jadwal' : 'Detail Jadwal Kerja') . ' · ' . ($schedule->employee?->name ?? 'Karyawan'))
@section('heading', $fromApprovals ? 'Persetujuan Jadwal' : 'Detail Jadwal Kerja Fleksibel')

@section('content')
    <div class="page-intro">
        <div>
            <h1>{{ $fromApprovals ? 'Persetujuan Jadwal' : 'Jadwal Kerja' }} — {{ $schedule->employee?->name }}</h1>
            <p>
                {{ $schedule->start_at->format('d/m/Y H:i') }} s/d {{ $schedule->end_at->format('d/m/Y H:i') }}
                ({{ number_format($schedule->durationMinutes() / 60, 1) }} jam)
                @if($schedule->crossesMidnight()) · <strong>Lintas Tanggal</strong> @endif
            </p>
        </div>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <a class="btn secondary" href="{{ $fromApprovals ? route('tim1.schedules.approvals') : route('tim1.schedules.index') }}">← Kembali</a>
            @can('update', $schedule)
                <a class="btn secondary" href="{{ route('tim1.schedules.edit', $schedule) }}">✎ Ubah Pengajuan</a>
            @endcan
            @can('revise', $schedule)
                <a class="btn secondary" href="{{ route('tim1.schedules.edit', $schedule) }}">✎ Revisi Jadwal</a>
            @endcan
        </div>
    </div>

    <section class="panel" style="padding: 20px 24px;">
        <div class="panel-head" style="padding: 0 0 14px; margin-bottom: 16px;">
            <div>
                <h2>Informasi Jadwal</h2>
                <p>Status saat ini: <span class="status {{ \Illuminate\Support\Str::slug($schedule->status) }}">{{ $schedule->status }}</span></p>
            </div>
        </div>

        <dl class="attendance-reference-grid">
            <div><dt>Karyawan</dt><dd>{{ $schedule->employee?->name }} ({{ $schedule->employee?->employee_code }})</dd></div>
            <div><dt>Tanggal Kerja (Awal Shift)</dt><dd>{{ $schedule->schedule_date->format('d/m/Y') }}</dd></div>
            <div><dt>Mulai</dt><dd>{{ $schedule->start_at->format('d/m/Y H:i') }}</dd></div>
            <div><dt>Selesai</dt><dd>{{ $schedule->end_at->format('d/m/Y H:i') }}</dd></div>
            <div><dt>Jenis Pekerjaan</dt><dd>{{ $schedule->work_type ?: '—' }}</dd></div>
            <div><dt>Lokasi</dt><dd>{{ $schedule->location ?: '—' }}</dd></div>
            <div><dt>Penanggung Jawab</dt><dd>{{ $schedule->responsible_person ?: '—' }}</dd></div>
            <div><dt>Sumber</dt><dd>{{ $schedule->kind === 'admin' ? 'Penetapan Langsung Admin/HR' : 'Pengajuan Karyawan' }}</dd></div>
            <div><dt>Pembuat</dt><dd>{{ $schedule->requester?->name ?? '—' }}</dd></div>
            <div><dt>Pemeriksa / Penyetuju</dt><dd>{{ $schedule->approver?->name ?? ($schedule->reviewer?->name ?? '—') }}</dd></div>
            <div><dt>Otorisasi Hari Libur</dt><dd>{{ $schedule->is_holiday_authorized ? 'Ya, diotorisasi' : 'Tidak' }}</dd></div>
            @if($schedule->revisionOf)
                <div><dt>Revisi Dari Jadwal</dt><dd><a class="table-link" href="{{ route('tim1.schedules.show', $schedule->revisionOf) }}">#{{ $schedule->revisionOf->id }}</a></dd></div>
            @endif
            <div class="attendance-reference-notes"><dt>Alasan</dt><dd>{{ $schedule->reason ?: '—' }}</dd></div>
            <div class="attendance-reference-notes"><dt>Keterangan Tambahan</dt><dd>{{ $schedule->notes ?: '—' }}</dd></div>
            @if($schedule->rejection_reason)
                <div class="attendance-reference-notes"><dt>Alasan Penolakan</dt><dd style="color: var(--red);">{{ $schedule->rejection_reason }}</dd></div>
            @endif
            @if($schedule->cancel_reason)
                <div class="attendance-reference-notes"><dt>Alasan Pembatalan</dt><dd>{{ $schedule->cancel_reason }}</dd></div>
            @endif
        </dl>

        @if($schedule->attendance)
            <div style="margin-top: 16px; padding: 12px 14px; border-radius: 10px; background: var(--blue-soft); font-size: 12px;">
                <strong>Absensi Terkait:</strong>
                Status <strong>{{ $schedule->attendance->status }}</strong> ·
                Masuk: {{ $schedule->attendance->check_in_at?->format('d/m/Y H:i') ?? ($schedule->attendance->check_in ?: '—') }} ·
                Pulang: {{ $schedule->attendance->check_out_at?->format('d/m/Y H:i') ?? ($schedule->attendance->check_out ?: '—') }}
                @if($schedule->attendance->worked_minutes !== null)
                    · Durasi kerja: {{ intdiv($schedule->attendance->worked_minutes, 60) }}j {{ $schedule->attendance->worked_minutes % 60 }}m
                @endif
            </div>
        @endif
    </section>

    <div style="display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 18px;">
        @can('submit', $schedule)
            <form method="POST" action="{{ route('tim1.schedules.submit', $schedule) }}">
                @csrf
                <button class="btn primary" type="submit">Kirim Pengajuan Persetujuan</button>
            </form>
        @endcan

        @can('complete', $schedule)
            <form method="POST" action="{{ route('tim1.schedules.complete', $schedule) }}">
                @csrf
                <button class="btn secondary" type="submit">Tandai Selesai</button>
            </form>
        @endcan
    </div>

    @can('approve', $schedule)
        <section class="panel" style="padding: 18px 22px;">
            <h2 style="margin: 0 0 12px; font-size: 15px;">Pemeriksaan & Persetujuan Jadwal</h2>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px;">
                <form method="POST" action="{{ route('tim1.schedules.approve', $schedule) }}" style="border: 1px solid #cce7d8; background: #f4fbf7; padding: 14px; border-radius: 10px;">
                    @csrf
                    @if($fromApprovals)
                        <input type="hidden" name="from" value="approvals">
                    @endif
                    <label class="field" style="margin-bottom: 10px;">
                        <span>Catatan Persetujuan (opsional)</span>
                        <input type="text" name="change_note" maxlength="1000" placeholder="Catatan pemeriksa...">
                    </label>
                    <label class="option-card" style="margin-bottom: 10px;">
                        <input type="checkbox" name="is_holiday_authorized" value="1">
                        <span>
                            Otorisasi bila jatuh di hari libur
                            <small>Centang bila tanggal jadwal memang hari libur atau Minggu.</small>
                        </span>
                    </label>
                    <button class="btn primary" type="submit">✓ Setujui Jadwal</button>
                </form>

                <form method="POST" action="{{ route('tim1.schedules.reject', $schedule) }}" style="border: 1px solid #f5cccc; background: #fff7f7; padding: 14px; border-radius: 10px;">
                    @csrf
                    @if($fromApprovals)
                        <input type="hidden" name="from" value="approvals">
                    @endif
                    <label class="field" style="margin-bottom: 10px;">
                        <span>Alasan Penolakan <em>*</em></span>
                        <input type="text" name="rejection_reason" maxlength="1000" required placeholder="Alasan penolakan wajib diisi">
                    </label>
                    <button class="btn danger" type="submit">✕ Tolak Pengajuan</button>
                </form>
            </div>
        </section>
    @endcan

    @if($schedule->status === config('tim1.schedule.pending_status', 'Menunggu Persetujuan') && auth()->user()->cannot('approve', $schedule))
        @php
            $me = auth()->user();
            $roleLabels = [
                'super_admin' => 'Super Admin',
                'hr' => 'HR',
                'operations' => 'Operations',
                'director' => 'Direktur',
                'finance' => 'Keuangan',
                'staff' => 'Karyawan',
            ];
            $approverRoles = config('tim1.schedule.approver_roles', ['operations', 'hr', 'super_admin']);
            $approverLabels = collect($approverRoles)->map(fn ($r) => $roleLabels[$r] ?? ucfirst($r))->implode(', ');

            if (! $me->hasRole($approverRoles)) {
                $reason = 'Role Anda ('.($roleLabels[$me->role] ?? $me->role).') tidak berwenang menyetujui jadwal. Persetujuan dilakukan oleh '.$approverLabels.'.';
            } elseif ($schedule->requested_by !== null && (int) $schedule->requested_by === (int) $me->id) {
                $reason = 'Anda adalah pembuat pengajuan ini. Sistem tidak mengizinkan menyetujui pengajuan sendiri; pengajuan perlu diperiksa oleh atasan lain ('.$approverLabels.').';
            } elseif ($me->employee_id !== null && (int) $me->employee_id === (int) $schedule->employee_id) {
                $reason = 'Jadwal ini untuk data karyawan yang tertaut dengan akun Anda, sehingga tidak dapat Anda setujui sendiri.';
            } else {
                $reason = 'Pengajuan ini belum dapat Anda putuskan saat ini.';
            }
        @endphp

        <section class="panel" style="padding: 18px 22px; background: #fffbf2; border-color: #f0dfb9;">
            <h2 style="margin: 0 0 6px; font-size: 15px; color: #8a5a12;">Menunggu Persetujuan Pihak Lain</h2>
            <p style="margin: 0; color: #6b5326; font-size: 12px; line-height: 1.65;">{{ $reason }}</p>
        </section>
    @endif

    @can('cancel', $schedule)
        <section class="panel" style="padding: 16px 22px;">
            <form method="POST" action="{{ route('tim1.schedules.cancel', $schedule) }}" style="display: flex; gap: 10px; align-items: end; flex-wrap: wrap;"
                  onsubmit="return confirm('Batalkan jadwal kerja ini?')">
                @csrf
                <label class="field" style="flex: 1; min-width: 240px;">
                    <span>Alasan Pembatalan (opsional)</span>
                    <input type="text" name="cancel_reason" maxlength="1000" placeholder="Alasan pembatalan...">
                </label>
                <button class="btn danger" type="submit">Batalkan Jadwal</button>
            </form>
        </section>
    @endcan

    <section class="panel">
        <div class="panel-head">
            <div>
                <h2>Riwayat Perubahan Status Jadwal</h2>
                <p>Seluruh pengajuan, persetujuan, revisi, dan pembatalan tercatat di sini.</p>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Aksi</th>
                        <th>Perubahan Status</th>
                        <th>Oleh</th>
                        <th>Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($schedule->histories as $history)
                        <tr>
                            <td>{{ $history->created_at?->format('d/m/Y H:i') }}</td>
                            <td>{{ $history->action }}</td>
                            <td>{{ $history->from_status ?: '—' }} → <strong>{{ $history->to_status }}</strong></td>
                            <td>{{ $history->actor_name ?: ($history->actor?->name ?? 'Sistem') }}</td>
                            <td>{{ $history->note ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="empty">Belum ada riwayat perubahan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
