<?php

namespace App\Services\Tim1;

use App\Models\ActivityPhoto;
use App\Models\ActivityReport;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VisitReportService
{
    public function createReport(array $data, array $photos, User $actor, bool $submitNow = false, ?string $ip = null): ActivityReport
    {
        return DB::transaction(function () use ($data, $photos, $actor, $submitNow, $ip): ActivityReport {
            $status = $submitNow
                ? config('tim1.visit.pending_status', 'Diajukan')
                : 'Draft';

            $reportType = $data['report_type'] ?? 'kunjungan';
            $visitedName = trim((string) ($data['visited_name'] ?? ''));
            if ($visitedName === '' && $reportType === 'pekerjaan') {
                $visitedName = $data['title'] ?? 'Laporan Pekerjaan Internal';
            }

            $report = ActivityReport::create([
                'user_id' => $actor->id,
                'employee_id' => $actor->employee_id,
                'activity_id' => $data['activity_id'] ?? null,
                'report_type' => $reportType,
                'title' => $data['title'] ?? null,
                'report_date' => $data['report_date'],
                'visit_time' => $data['visit_time'] ?? null,
                'visited_name' => $visitedName,
                'company_name' => $data['company_name'] ?? null,
                'phone' => $data['phone'] ?? null,
                'purpose' => $data['purpose'] ?? null,
                'result' => $data['result'] ?? null,
                'discussion' => $data['discussion'] ?? null,
                'follow_up' => $data['follow_up'] ?? null,
                'notes' => $data['notes'] ?? null,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'location_accuracy_m' => $data['location_accuracy_m'] ?? null,
                'location_recorded_at' => ! empty($data['latitude']) && ! empty($data['longitude'])
                    ? ($data['location_recorded_at'] ?? now())
                    : null,
                'location_source' => $this->resolveLocationSource($data),
                'location_note' => $data['location_note'] ?? null,
                'location_address' => $data['location_address'] ?? null,
                'location_maps_url' => $data['location_maps_url'] ?? null,
                'submitted_at' => $submitNow ? now() : null,
                'status' => $status,
            ]);

            $this->storePhotos($report, $photos);

            $this->writeAudit($actor, $submitNow ? 'created_and_submitted' : 'created', $report->id, null, [
                'report_type' => $report->report_type,
                'report_date' => $report->report_date?->toDateString(),
                'visited_name' => $report->visited_name,
                'status' => $report->status,
                'photos_count' => count($photos),
            ], $ip);

            return $report->fresh(['user', 'employee', 'photos']);
        });
    }

    public function updateReport(ActivityReport $report, array $data, array $photos, User $actor, bool $submitNow = false, ?string $ip = null): ActivityReport
    {
        return DB::transaction(function () use ($report, $data, $photos, $actor, $submitNow, $ip): ActivityReport {
            $locked = ActivityReport::whereKey($report->id)->lockForUpdate()->firstOrFail();

            $editable = ['Draft', config('tim1.visit.revision_status', 'Perlu Revisi')];
            abort_unless(in_array($locked->status, $editable, true), 409, 'Laporan hanya dapat diubah saat berstatus Draft atau Perlu Revisi.');

            $existingCount = $locked->photos()->count();
            $maxPhotos = (int) config('tim1.visit.max_photos', 10);
            if ($existingCount + count($photos) > $maxPhotos) {
                throw ValidationException::withMessages([
                    'photos' => "Total foto maksimal {$maxPhotos} file per laporan.",
                ]);
            }

            $before = $locked->toArray();
            $reportType = $data['report_type'] ?? $locked->report_type;
            $visitedName = trim((string) ($data['visited_name'] ?? ''));
            if ($visitedName === '' && $reportType === 'pekerjaan') {
                $visitedName = $data['title'] ?? 'Laporan Pekerjaan Internal';
            }

            $newStatus = $submitNow
                ? config('tim1.visit.pending_status', 'Diajukan')
                : $locked->status;

            $locked->update([
                'activity_id' => $data['activity_id'] ?? $locked->activity_id,
                'report_type' => $reportType,
                'title' => $data['title'] ?? null,
                'report_date' => $data['report_date'],
                'visit_time' => $data['visit_time'] ?? null,
                'visited_name' => $visitedName,
                'company_name' => $data['company_name'] ?? null,
                'phone' => $data['phone'] ?? null,
                'purpose' => $data['purpose'] ?? null,
                'result' => $data['result'] ?? null,
                'discussion' => $data['discussion'] ?? null,
                'follow_up' => $data['follow_up'] ?? null,
                'notes' => $data['notes'] ?? null,
                'latitude' => array_key_exists('latitude', $data) ? $data['latitude'] : $locked->latitude,
                'longitude' => array_key_exists('longitude', $data) ? $data['longitude'] : $locked->longitude,
                'location_accuracy_m' => array_key_exists('location_accuracy_m', $data) ? $data['location_accuracy_m'] : $locked->location_accuracy_m,
                'location_recorded_at' => ! empty($data['latitude']) && ! empty($data['longitude'])
                    ? ($data['location_recorded_at'] ?? now())
                    : $locked->location_recorded_at,
                'location_source' => $this->resolveLocationSource($data) ?? $locked->location_source,
                'location_note' => $data['location_note'] ?? $locked->location_note,
                'location_address' => $data['location_address'] ?? $locked->location_address,
                'location_maps_url' => $data['location_maps_url'] ?? $locked->location_maps_url,
                'submitted_at' => $submitNow ? now() : $locked->submitted_at,
                'status' => $newStatus,
            ]);

            $this->storePhotos($locked, $photos);

            $this->writeAudit($actor, $submitNow ? 'updated_and_submitted' : 'updated', $locked->id, $before, [
                'status' => $locked->status,
                'photos_added' => count($photos),
            ], $ip);

            return $locked->fresh(['user', 'employee', 'photos']);
        });
    }

    public function submitReport(ActivityReport $report, User $actor, ?string $ip = null): ActivityReport
    {
        return DB::transaction(function () use ($report, $actor, $ip): ActivityReport {
            $locked = ActivityReport::whereKey($report->id)->lockForUpdate()->firstOrFail();
            $editable = ['Draft', config('tim1.visit.revision_status', 'Perlu Revisi')];
            abort_unless(in_array($locked->status, $editable, true), 409, 'Laporan tidak berada pada status yang dapat diajukan.');

            $pendingStatus = config('tim1.visit.pending_status', 'Diajukan');
            $before = ['status' => $locked->status];

            $locked->update([
                'status' => $pendingStatus,
                'submitted_at' => now(),
            ]);

            $this->writeAudit($actor, 'submitted', $locked->id, $before, ['status' => $pendingStatus], $ip);

            return $locked->fresh();
        });
    }

    public function reviewReport(ActivityReport $report, User $reviewer, string $decision, ?string $note = null, ?string $ip = null): ActivityReport
    {
        $approved = config('tim1.visit.approved_status', 'Disetujui');
        $revision = config('tim1.visit.revision_status', 'Perlu Revisi');
        $rejected = config('tim1.visit.rejected_status', 'Ditolak');

        if (! in_array($decision, [$approved, $revision, $rejected], true)) {
            throw ValidationException::withMessages(['status' => 'Keputusan pemeriksaan tidak valid.']);
        }

        if (in_array($decision, [$revision, $rejected], true) && trim((string) $note) === '') {
            throw ValidationException::withMessages(['review_note' => 'Catatan pemeriksaan wajib diisi untuk revisi atau penolakan.']);
        }

        return DB::transaction(function () use ($report, $reviewer, $decision, $note, $ip): ActivityReport {
            $locked = ActivityReport::whereKey($report->id)->lockForUpdate()->firstOrFail();

            abort_unless(
                $reviewer->hasRole(config('tim1.visit.reviewer_roles', ['operations', 'hr', 'director', 'super_admin'])),
                403,
                'Anda tidak berwenang memeriksa laporan.'
            );
            abort_if((int) $locked->user_id === (int) $reviewer->id, 403, 'Anda tidak dapat memeriksa laporan Anda sendiri.');

            $reviewable = [
                config('tim1.visit.pending_status', 'Diajukan'),
                config('tim1.visit.revision_status', 'Perlu Revisi'),
            ];
            abort_unless(in_array($locked->status, $reviewable, true), 409, 'Laporan tidak berada pada tahap pemeriksaan.');

            $before = ['status' => $locked->status, 'review_note' => $locked->review_note];

            $locked->update([
                'status' => $decision,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_note' => $note ?: null,
            ]);

            $this->writeAudit($reviewer, 'reviewed', $locked->id, $before, [
                'status' => $decision,
                'reviewed_by' => $reviewer->id,
                'review_note' => $note,
            ], $ip);

            return $locked->fresh(['user', 'employee', 'reviewer', 'photos']);
        });
    }

    public function deletePhoto(ActivityPhoto $photo, User $actor, ?string $ip = null): void
    {
        DB::transaction(function () use ($photo, $actor, $ip): void {
            $report = ActivityReport::whereKey($photo->activity_report_id)->lockForUpdate()->firstOrFail();
            $editable = ['Draft', config('tim1.visit.revision_status', 'Perlu Revisi')];

            abort_unless((int) $report->user_id === (int) $actor->id, 403, 'Anda tidak berwenang menghapus foto ini.');
            abort_unless(in_array($report->status, $editable, true), 409, 'Foto hanya dapat dihapus saat laporan berstatus Draft atau Perlu Revisi.');

            $disk = config('tim1.visit.photo_disk', 'local');
            $path = $photo->path;
            $photoId = $photo->id;
            $photo->delete();

            if ($path && Storage::disk($disk)->exists($path)) {
                Storage::disk($disk)->delete($path);
            }

            $this->writeAudit($actor, 'photo_deleted', $report->id, ['photo_id' => $photoId, 'path' => $path], null, $ip);
        });
    }

    /**
     * @param  array<int, UploadedFile>  $photos
     */
    private function storePhotos(ActivityReport $report, array $photos): void
    {
        if ($photos === []) {
            return;
        }

        $disk = config('tim1.visit.photo_disk', 'local');
        $sortBase = (int) ($report->photos()->max('sort_order') ?? 0);

        foreach ($photos as $index => $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }

            $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'jpg');
            $safeName = Str::uuid()->toString().'.'.$ext;
            $directory = 'visit-reports/'.$report->id;
            $path = $file->storeAs($directory, $safeName, $disk);

            ActivityPhoto::create([
                'activity_report_id' => $report->id,
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime' => $file->getMimeType() ?: 'image/jpeg',
                'size' => $file->getSize() ?: 0,
                'taken_at' => now(),
                'latitude' => $report->latitude,
                'longitude' => $report->longitude,
                'sort_order' => $sortBase + $index + 1,
            ]);
        }
    }

    private function resolveLocationSource(array $data): ?string
    {
        if (! empty($data['location_source'])) {
            return (string) $data['location_source'];
        }
        if (! empty($data['latitude']) && ! empty($data['longitude'])) {
            return 'gps';
        }
        if (! empty($data['location_note'])) {
            return 'unavailable';
        }

        return null;
    }

    private function writeAudit(User $actor, string $action, int $recordId, ?array $before, ?array $after, ?string $ip): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => $actor->id,
            'module' => 'activity_reports',
            'action' => $action,
            'record_id' => $recordId,
            'before_data' => $before ? json_encode($before) : null,
            'after_data' => $after ? json_encode($after) : null,
            'ip_address' => $ip,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
