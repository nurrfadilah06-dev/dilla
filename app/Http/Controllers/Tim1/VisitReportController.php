<?php

namespace App\Http\Controllers\Tim1;

use App\Http\Controllers\Controller;
use App\Models\ActivityPhoto;
use App\Models\ActivityReport;
use App\Services\MapsLinkResolver;
use App\Services\ReverseGeocoder;
use App\Services\Tim1\VisitReportService;
use App\Support\MenuAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VisitReportController extends Controller
{
    public function __construct(
        private readonly VisitReportService $visitService,
        private readonly ReverseGeocoder $geocoder,
        private readonly MapsLinkResolver $mapsLinkResolver
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', ActivityReport::class);

        $user = $request->user();
        $isReviewer = MenuAccess::allowsAction($user, 'tim1_visits', 'review');

        $filters = $request->validate([
            'tanggal_mulai' => ['nullable', 'date_format:Y-m-d'],
            'tanggal_akhir' => ['nullable', 'date_format:Y-m-d'],
            'periode' => ['nullable', 'date_format:Y-m'],
            'pelapor' => ['nullable', 'string', 'max:120'],
            'visited_name' => ['nullable', 'string', 'max:150'],
            'company_name' => ['nullable', 'string', 'max:180'],
            'status' => ['nullable', Rule::in(config('tim1.visit.statuses', []))],
            'report_type' => ['nullable', Rule::in(['kunjungan', 'pekerjaan'])],
            'q' => ['nullable', 'string', 'max:150'],
        ]);

        $baseQuery = ActivityReport::query()->with(['user', 'employee', 'reviewer', 'photos']);
        if (! $isReviewer) {
            $baseQuery->where('user_id', $user->id);
        }

        if (! empty($filters['tanggal_mulai'])) {
            $baseQuery->whereDate('report_date', '>=', $filters['tanggal_mulai']);
        }
        if (! empty($filters['tanggal_akhir'])) {
            $baseQuery->whereDate('report_date', '<=', $filters['tanggal_akhir']);
        }
        if (! empty($filters['periode'])) {
            [$year, $month] = explode('-', $filters['periode']);
            $baseQuery->whereYear('report_date', (int) $year)->whereMonth('report_date', (int) $month);
        }
        if (! empty($filters['pelapor'])) {
            $pelapor = trim((string) $filters['pelapor']);
            $baseQuery->whereHas('user', fn ($u) => $u->where('name', 'like', "%{$pelapor}%"));
        }
        if (! empty($filters['visited_name'])) {
            $baseQuery->where('visited_name', 'like', '%'.trim((string) $filters['visited_name']).'%');
        }
        if (! empty($filters['company_name'])) {
            $baseQuery->where('company_name', 'like', '%'.trim((string) $filters['company_name']).'%');
        }
        if (! empty($filters['status'])) {
            $baseQuery->where('status', $filters['status']);
        }
        if (! empty($filters['report_type'])) {
            $baseQuery->where('report_type', $filters['report_type']);
        }
        if (! empty($filters['q'])) {
            $q = trim((string) $filters['q']);
            $baseQuery->where(function ($sub) use ($q): void {
                $sub->where('visited_name', 'like', "%{$q}%")
                    ->orWhere('company_name', 'like', "%{$q}%")
                    ->orWhere('title', 'like', "%{$q}%")
                    ->orWhere('purpose', 'like', "%{$q}%")
                    ->orWhere('result', 'like', "%{$q}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$q}%"));
            });
        }

        $summary = [
            'total' => (clone $baseQuery)->count(),
            'kunjungan' => (clone $baseQuery)->where('report_type', 'kunjungan')->count(),
            'diajukan' => (clone $baseQuery)->where('status', config('tim1.visit.pending_status', 'Diajukan'))->count(),
            'disetujui' => (clone $baseQuery)->where('status', config('tim1.visit.approved_status', 'Disetujui'))->count(),
            'revisi' => (clone $baseQuery)->where('status', config('tim1.visit.revision_status', 'Perlu Revisi'))->count(),
        ];

        $reports = $baseQuery->orderByDesc('report_date')->orderByDesc('id')->paginate(12)->withQueryString();

        return view('tim1.visits.index', [
            'reports' => $reports,
            'summary' => $summary,
            'isReviewer' => $isReviewer,
            'statuses' => config('tim1.visit.statuses', []),
            'filters' => array_merge([
                'tanggal_mulai' => '',
                'tanggal_akhir' => '',
                'periode' => '',
                'pelapor' => '',
                'visited_name' => '',
                'company_name' => '',
                'status' => '',
                'report_type' => '',
                'q' => '',
            ], $filters),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', ActivityReport::class);

        return view('tim1.visits.form', [
            'report' => null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', ActivityReport::class);

        $data = $this->withLocationAddress($this->validateReport($request));
        $photos = $request->file('photos', []);
        $submitNow = $request->input('submit_action', 'submit') === 'submit';

        $report = $this->visitService->createReport($data, is_array($photos) ? $photos : [], $request->user(), $submitNow, $request->ip());

        return redirect()->route('tim1.visits.show', $report)
            ->with('success', $submitNow
                ? 'Laporan berhasil dikirim untuk pemeriksaan.'
                : 'Draft laporan berhasil disimpan.');
    }

    public function show(ActivityReport $report): View
    {
        Gate::authorize('view', $report);
        $report->load(['user', 'employee', 'reviewer', 'photos']);

        return view('tim1.visits.show', [
            'report' => $report,
        ]);
    }

    public function edit(ActivityReport $report): View
    {
        Gate::authorize('update', $report);
        $report->load('photos');

        return view('tim1.visits.form', [
            'report' => $report,
        ]);
    }

    /**
     * Ekstrak titik + alamat dari link peta (untuk preview langsung di form).
     */
    public function resolveLocation(Request $request): JsonResponse
    {
        Gate::authorize('create', ActivityReport::class);

        $data = $request->validate([
            'url' => ['required', 'string', 'max:1000'],
        ]);

        $resolved = $this->mapsLinkResolver->resolve($data['url']);

        if ($resolved === null) {
            return response()->json([
                'ok' => false,
                'message' => 'Titik lokasi tidak ditemukan pada link tersebut.',
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'latitude' => $resolved['latitude'],
            'longitude' => $resolved['longitude'],
            'address' => $resolved['address'] ?? $this->geocoder->addressFor($resolved['latitude'], $resolved['longitude']),
        ]);
    }

    public function update(Request $request, ActivityReport $report): RedirectResponse
    {
        Gate::authorize('update', $report);

        $data = $this->withLocationAddress($this->validateReport($request));
        $photos = $request->file('photos', []);
        $submitNow = $request->input('submit_action', 'draft') === 'submit';

        $updated = $this->visitService->updateReport($report, $data, is_array($photos) ? $photos : [], $request->user(), $submitNow, $request->ip());

        return redirect()->route('tim1.visits.show', $updated)
            ->with('success', $submitNow
                ? 'Laporan berhasil diperbarui dan diajukan.'
                : 'Perubahan laporan berhasil disimpan.');
    }

    public function submit(Request $request, ActivityReport $report): RedirectResponse
    {
        Gate::authorize('submit', $report);
        $this->visitService->submitReport($report, $request->user(), $request->ip());

        return redirect()->route('tim1.visits.show', $report)
            ->with('success', 'Laporan berhasil diajukan untuk pemeriksaan atasan.');
    }

    public function review(Request $request, ActivityReport $report): RedirectResponse
    {
        Gate::authorize('review', $report);

        $data = $request->validate([
            'status' => ['required', Rule::in([
                config('tim1.visit.approved_status', 'Disetujui'),
                config('tim1.visit.revision_status', 'Perlu Revisi'),
                config('tim1.visit.rejected_status', 'Ditolak'),
            ])],
            'review_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->visitService->reviewReport(
            $report,
            $request->user(),
            $data['status'],
            $data['review_note'] ?? null,
            $request->ip()
        );

        return redirect()->route('tim1.visits.show', $report)
            ->with('success', 'Status pemeriksaan laporan berhasil diperbarui.');
    }

    public function downloadPhoto(Request $request, ActivityPhoto $photo): StreamedResponse
    {
        $report = $photo->report()->firstOrFail();
        Gate::authorize('view', $report);

        $disk = config('tim1.visit.photo_disk', 'local');
        abort_unless($photo->path && Storage::disk($disk)->exists($photo->path), 404);

        if ($request->boolean('inline')) {
            return Storage::disk($disk)->response($photo->path, $photo->original_name, [
                'Content-Type' => $photo->mime,
            ]);
        }

        return Storage::disk($disk)->download($photo->path, $photo->original_name);
    }

    public function destroyPhoto(Request $request, ActivityReport $report, ActivityPhoto $photo): RedirectResponse
    {
        abort_unless((int) $photo->activity_report_id === (int) $report->id, 404);
        Gate::authorize('update', $report);

        $this->visitService->deletePhoto($photo, $request->user(), $request->ip());

        return back()->with('success', 'Foto berhasil dihapus dari laporan.');
    }

    private function validateReport(Request $request): array
    {
        $mimes = implode(',', config('tim1.visit.allowed_mimes', ['jpg', 'jpeg', 'png', 'webp']));
        $maxKb = (int) config('tim1.visit.max_photo_kb', 2048);
        $maxPhotos = (int) config('tim1.visit.max_photos', 10);

        return $request->validate([
            'report_type' => ['required', Rule::in(['kunjungan', 'pekerjaan'])],
            'title' => ['nullable', 'string', 'max:180'],
            'report_date' => ['required', 'date_format:Y-m-d'],
            'visit_time' => ['nullable', 'date_format:H:i'],
            'visited_name' => ['required_if:report_type,kunjungan', 'nullable', 'string', 'max:150'],
            'company_name' => ['nullable', 'string', 'max:180'],
            'phone' => ['nullable', 'string', 'max:30'],
            'purpose' => ['nullable', 'string', 'max:2000'],
            'result' => ['nullable', 'string', 'max:2000'],
            'discussion' => ['nullable', 'string', 'max:3000'],
            'follow_up' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'location_accuracy_m' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'location_recorded_at' => ['nullable', 'date'],
            'location_source' => ['nullable', Rule::in(['gps', 'manual', 'link', 'unavailable'])],
            'location_note' => ['nullable', 'string', 'max:255'],
            'location_address' => ['nullable', 'string', 'max:500'],
            'location_maps_url' => ['nullable', 'url', 'max:1000'],
            'photos' => ['nullable', 'array', 'max:'.$maxPhotos],
            'photos.*' => ['file', 'mimes:'.$mimes, 'max:'.$maxKb],
        ]);
    }

    /**
     * Lengkapi alamat dari koordinat bila belum diisi (reverse geocoding).
     */
    private function withLocationAddress(array $data): array
    {
        // Waktu dari perangkat biasanya ISO/UTC; simpan dalam zona waktu aplikasi.
        if (! empty($data['location_recorded_at'])) {
            $data['location_recorded_at'] = \Illuminate\Support\Carbon::parse($data['location_recorded_at'])
                ->setTimezone(config('app.timezone'));
        }

        // Link peta dapat menjadi sumber titik bila GPS tidak diambil.
        if ((empty($data['latitude']) || empty($data['longitude'])) && ! empty($data['location_maps_url'])) {
            $resolved = $this->mapsLinkResolver->resolve((string) $data['location_maps_url']);

            if ($resolved !== null) {
                $data['latitude'] = $resolved['latitude'];
                $data['longitude'] = $resolved['longitude'];
                $data['location_source'] = ($data['location_source'] ?? null) ?: 'link';
                $data['location_recorded_at'] = $data['location_recorded_at'] ?? now();

                if (empty($data['location_address']) && ! empty($resolved['address'])) {
                    $data['location_address'] = $resolved['address'];
                }
            }
        }

        if (! empty($data['location_address'])) {
            return $data;
        }

        if (empty($data['latitude']) || empty($data['longitude'])) {
            return $data;
        }

        $data['location_address'] = $this->geocoder->addressFor($data['latitude'], $data['longitude']);

        return $data;
    }
}
