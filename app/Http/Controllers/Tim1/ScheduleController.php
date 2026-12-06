<?php

namespace App\Http\Controllers\Tim1;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeWorkSchedule;
use App\Models\User;
use App\Services\Tim1\WorkScheduleService;
use App\Support\MenuAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ScheduleController extends Controller
{
    public function __construct(private readonly WorkScheduleService $scheduleService) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', EmployeeWorkSchedule::class);

        $user = $request->user();
        $isStaff = $user->role === 'staff';
        $filters = $request->validate([
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'tanggal_mulai' => ['nullable', 'date_format:Y-m-d'],
            'tanggal_akhir' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', Rule::in(config('tim1.schedule.statuses', []))],
            'kind' => ['nullable', Rule::in(['request', 'admin'])],
            'kalender_bulan' => ['nullable', 'date_format:Y-m'],
            'kalender_minggu' => ['nullable', 'date_format:Y-m-d'],
            'tampilan' => ['nullable', Rule::in(['bulan', 'minggu'])],
            'q' => ['nullable', 'string', 'max:120'],
        ]);

        $query = EmployeeWorkSchedule::query()
            ->with(['employee', 'requester', 'approver'])
            ->orderByDesc('start_at')
            ->orderByDesc('id');

        if ($isStaff) {
            $query->where('employee_id', $user->employee_id);
        } elseif (! empty($filters['employee_id'])) {
            $query->where('employee_id', (int) $filters['employee_id']);
        }

        if (! empty($filters['tanggal_mulai'])) {
            $query->whereDate('schedule_date', '>=', $filters['tanggal_mulai']);
        }
        if (! empty($filters['tanggal_akhir'])) {
            $query->whereDate('schedule_date', '<=', $filters['tanggal_akhir']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['kind'])) {
            $query->where('kind', $filters['kind']);
        }
        if (! empty($filters['q'])) {
            $q = trim((string) $filters['q']);
            $query->where(function ($sub) use ($q): void {
                $sub->where('work_type', 'like', "%{$q}%")
                    ->orWhere('location', 'like', "%{$q}%")
                    ->orWhere('reason', 'like', "%{$q}%")
                    ->orWhereHas('employee', fn ($e) => $e->where('name', 'like', "%{$q}%")->orWhere('employee_code', 'like', "%{$q}%"));
            });
        }

        $schedules = $query->paginate(15)->withQueryString();

        // Kalender: tampilan bulan (default) atau minggu, dengan navigasi periode
        $calendarView = $filters['tampilan'] ?? 'bulan';

        if ($calendarView === 'minggu') {
            $weekStart = ! empty($filters['kalender_minggu'])
                ? \Illuminate\Support\Carbon::parse($filters['kalender_minggu'])->startOfWeek(\Illuminate\Support\Carbon::MONDAY)
                : now()->startOfWeek(\Illuminate\Support\Carbon::MONDAY);

            $calendarStart = $weekStart->copy();
            $calendarEnd = $weekStart->copy()->addDays(6);
            $calendarMonth = $weekStart->copy()->startOfMonth();
            $calendarTitle = 'Minggu, '.$calendarStart->format('d/m').' – '.$calendarEnd->format('d/m/Y');
            $calendarPrev = $weekStart->copy()->subWeek()->format('Y-m-d');
            $calendarNext = $weekStart->copy()->addWeek()->format('Y-m-d');
            $calendarCurrent = now()->startOfWeek(\Illuminate\Support\Carbon::MONDAY)->format('Y-m-d');
        } else {
            $calendarMonth = ! empty($filters['kalender_bulan'])
                ? \Illuminate\Support\Carbon::createFromFormat('Y-m', $filters['kalender_bulan'])->startOfMonth()
                : now()->startOfMonth();

            $calendarStart = $calendarMonth->copy()->startOfWeek(\Illuminate\Support\Carbon::MONDAY);
            $calendarEnd = $calendarMonth->copy()->endOfMonth()->endOfWeek(\Illuminate\Support\Carbon::SUNDAY);
            $calendarTitle = $calendarMonth->translatedFormat('F Y');
            $calendarPrev = $calendarMonth->copy()->subMonth()->format('Y-m');
            $calendarNext = $calendarMonth->copy()->addMonth()->format('Y-m');
            $calendarCurrent = now()->format('Y-m');
        }

        $calendarQuery = EmployeeWorkSchedule::query()
            ->with('employee')
            ->whereBetween('schedule_date', [$calendarStart->toDateString(), $calendarEnd->toDateString()])
            ->whereIn('status', [
                config('tim1.schedule.pending_status', 'Menunggu Persetujuan'),
                config('tim1.schedule.approved_status', 'Disetujui'),
                config('tim1.schedule.completed_status', 'Selesai'),
            ])
            ->orderBy('start_at');

        if ($isStaff) {
            $calendarQuery->where('employee_id', $user->employee_id);
        } elseif (! empty($filters['employee_id'])) {
            $calendarQuery->where('employee_id', (int) $filters['employee_id']);
        }

        $calendarItems = $calendarQuery->get()->groupBy(fn ($s) => $s->schedule_date->toDateString());

        $employees = $isStaff
            ? collect()
            : Employee::where('employment_status', '!=', 'Nonaktif')->orderBy('name')->get();

        $pendingCount = EmployeeWorkSchedule::query()
            ->when($isStaff, fn ($q) => $q->where('employee_id', $user->employee_id))
            ->where('status', config('tim1.schedule.pending_status', 'Menunggu Persetujuan'))
            ->count();

        $approvedCount = EmployeeWorkSchedule::query()
            ->when($isStaff, fn ($q) => $q->where('employee_id', $user->employee_id))
            ->where('status', config('tim1.schedule.approved_status', 'Disetujui'))
            ->count();

        $calendarParam = $calendarView === 'minggu' ? 'kalender_minggu' : 'kalender_bulan';
        $calendarQueryBase = collect($request->query())
            ->except(['tampilan', 'kalender_bulan', 'kalender_minggu'])
            ->all();
        $calendarUrl = fn (array $params) => route('tim1.schedules.index', array_merge($calendarQueryBase, $params));

        return view('tim1.schedules.index', [
            'schedules' => $schedules,
            'employees' => $employees,
            'isStaff' => $isStaff,
            'filters' => [
                'employee_id' => $filters['employee_id'] ?? '',
                'tanggal_mulai' => $filters['tanggal_mulai'] ?? '',
                'tanggal_akhir' => $filters['tanggal_akhir'] ?? '',
                'status' => $filters['status'] ?? '',
                'kind' => $filters['kind'] ?? '',
                'kalender_bulan' => $filters['kalender_bulan'] ?? '',
                'kalender_minggu' => $filters['kalender_minggu'] ?? '',
                'tampilan' => $calendarView,
                'q' => $filters['q'] ?? '',
            ],
            'statuses' => config('tim1.schedule.statuses', []),
            'calendarView' => $calendarView,
            'calendarTitle' => $calendarTitle,
            'calendarMonth' => $calendarMonth,
            'calendarStart' => $calendarStart,
            'calendarEnd' => $calendarEnd,
            'calendarItems' => $calendarItems,
            'calendarPrev' => $calendarPrev,
            'calendarNext' => $calendarNext,
            'calendarCurrent' => $calendarCurrent,
            'calendarWeekStart' => $calendarStart->toDateString(),
            'calendarUrls' => [
                'prev' => $calendarUrl(['tampilan' => $calendarView, $calendarParam => $calendarPrev]),
                'next' => $calendarUrl(['tampilan' => $calendarView, $calendarParam => $calendarNext]),
                'current' => $calendarUrl(['tampilan' => $calendarView, $calendarParam => $calendarCurrent]),
                'month' => $calendarUrl(['tampilan' => 'bulan', 'kalender_bulan' => $calendarMonth->format('Y-m')]),
                'week' => $calendarUrl(['tampilan' => 'minggu', 'kalender_minggu' => $calendarStart->toDateString()]),
            ],
            'pendingCount' => $pendingCount,
            'approvedCount' => $approvedCount,
            'canCreateDirect' => Gate::allows('createDirect', EmployeeWorkSchedule::class),
        ]);
    }

    /**
     * Antrean persetujuan jadwal — halaman terpisah dari manajemen jadwal.
     */
    public function approvals(Request $request): View
    {
        $user = $request->user();
        abort_unless(MenuAccess::allowsMenu($user, 'tim1_schedule_approvals'), 403);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'tanggal_mulai' => ['nullable', 'date_format:Y-m-d'],
            'tanggal_akhir' => ['nullable', 'date_format:Y-m-d'],
            'kewenangan' => ['nullable', Rule::in(['bisa', 'lain'])],
        ]);

        $base = $this->pendingSchedulesQuery($filters);
        $decidableCount = $this->onlyDecidableBy(clone $base, $user)->count();
        $totalPending = (clone $base)->count();

        $listQuery = clone $base;
        if (($filters['kewenangan'] ?? '') === 'bisa') {
            $this->onlyDecidableBy($listQuery, $user);
        } elseif (($filters['kewenangan'] ?? '') === 'lain') {
            $listQuery->where(function (Builder $q) use ($user): void {
                $q->where('requested_by', $user->id);
                if ($user->employee_id !== null) {
                    $q->orWhere('employee_id', $user->employee_id);
                }
            });
        }

        $schedules = $listQuery->orderBy('start_at')->orderBy('id')->paginate(15)->withQueryString();

        $decidedCount = EmployeeWorkSchedule::query()
            ->where('approved_by', $user->id)
            ->where('approved_at', '>=', now()->subDays(7))
            ->count();

        return view('tim1.schedules.approvals', [
            'schedules' => $schedules,
            'filters' => [
                'q' => $filters['q'] ?? '',
                'tanggal_mulai' => $filters['tanggal_mulai'] ?? '',
                'tanggal_akhir' => $filters['tanggal_akhir'] ?? '',
                'kewenangan' => $filters['kewenangan'] ?? '',
            ],
            'decidableCount' => $decidableCount,
            'otherCount' => max(0, $totalPending - $decidableCount),
            'decidedCount' => $decidedCount,
            'slaHours' => (int) config('tim1.schedule.review_sla_hours', 24),
        ]);
    }

    private function pendingSchedulesQuery(array $filters): Builder
    {
        $query = EmployeeWorkSchedule::query()
            ->with(['employee', 'requester'])
            ->where('status', config('tim1.schedule.pending_status', 'Menunggu Persetujuan'));

        if (! empty($filters['tanggal_mulai'])) {
            $query->whereDate('schedule_date', '>=', $filters['tanggal_mulai']);
        }
        if (! empty($filters['tanggal_akhir'])) {
            $query->whereDate('schedule_date', '<=', $filters['tanggal_akhir']);
        }
        if (! empty($filters['q'])) {
            $q = trim((string) $filters['q']);
            $query->where(function (Builder $sub) use ($q): void {
                $sub->where('work_type', 'like', "%{$q}%")
                    ->orWhere('location', 'like', "%{$q}%")
                    ->orWhere('reason', 'like', "%{$q}%")
                    ->orWhereHas('employee', fn ($e) => $e->where('name', 'like', "%{$q}%")->orWhere('employee_code', 'like', "%{$q}%"));
            });
        }

        return $query;
    }

    /**
     * Samakan dengan aturan WorkSchedulePolicy::approve(): bukan pengajuan
     * sendiri dan bukan jadwal untuk karyawan yang tertaut ke akun sendiri.
     */
    private function onlyDecidableBy(Builder $query, User $user): Builder
    {
        return $query
            ->where(function (Builder $q) use ($user): void {
                $q->whereNull('requested_by')->orWhere('requested_by', '!=', $user->id);
            })
            ->when($user->employee_id !== null, fn (Builder $q) => $q->where('employee_id', '!=', $user->employee_id));
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', EmployeeWorkSchedule::class);

        $user = $request->user();
        $canDirect = Gate::allows('createDirect', EmployeeWorkSchedule::class);
        $prefillDate = $request->validate([
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
        ])['tanggal'] ?? null;
        $employees = $user->role === 'staff'
            ? Employee::whereKey($user->employee_id)->get()
            : Employee::where('employment_status', '!=', 'Nonaktif')->orderBy('name')->get();

        return view('tim1.schedules.form', [
            'schedule' => null,
            'employees' => $employees,
            'canDirect' => $canDirect,
            'isStaff' => $user->role === 'staff',
            'isRevision' => false,
            'prefillDate' => $prefillDate,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', EmployeeWorkSchedule::class);

        $user = $request->user();
        $canDirect = Gate::allows('createDirect', EmployeeWorkSchedule::class);
        $isAdminDirect = $canDirect && $request->input('mode', 'request') === 'admin';

        $rules = [
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date', 'after:start_at'],
            'work_type' => ['nullable', 'string', 'max:120'],
            'reason' => ['required', 'string', 'max:2000'],
            'location' => ['nullable', 'string', 'max:180'],
            'responsible_person' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'submit_now' => ['nullable', 'boolean'],
            'is_holiday_authorized' => ['nullable', 'boolean'],
        ];

        if ($user->role === 'staff') {
            abort_unless($user->employee_id, 403, 'Akun Anda belum tertaut ke data karyawan.');
            $employeeId = (int) $user->employee_id;
        } else {
            $rules['employee_id'] = ['required', 'integer', 'exists:employees,id'];
        }

        $data = $request->validate($rules);
        if ($user->role !== 'staff') {
            $employeeId = (int) $data['employee_id'];
        }
        $data['employee_id'] = $employeeId;
        $data['submit_now'] = $request->input('submit_action', 'submit') === 'submit';

        $schedule = $this->scheduleService->createSchedule($data, $user, $isAdminDirect, $request->ip());

        $message = $isAdminDirect
            ? 'Jadwal kerja langsung oleh Admin/HR berhasil ditetapkan dan disetujui.'
            : ($schedule->status === 'Draft'
                ? 'Draft pengajuan jadwal kerja berhasil disimpan.'
                : 'Pengajuan jadwal kerja berhasil dikirim dan menunggu persetujuan.');

        return redirect()->route('tim1.schedules.show', $schedule)->with('success', $message);
    }

    public function show(EmployeeWorkSchedule $schedule): View
    {
        return $this->renderSchedule($schedule, request('from') === 'approvals');
    }

    /**
     * Detail pengajuan di dalam area Persetujuan Jadwal (URL terpisah dari
     * manajemen jadwal), agar menu dan alurnya tidak tercampur.
     */
    public function approvalShow(EmployeeWorkSchedule $schedule): View
    {
        $user = auth()->user();
        abort_unless(MenuAccess::allowsMenu($user, 'tim1_schedule_approvals'), 403);

        return $this->renderSchedule($schedule, true);
    }

    private function renderSchedule(EmployeeWorkSchedule $schedule, bool $fromApprovals): View
    {
        Gate::authorize('view', $schedule);
        $schedule->load(['employee', 'requester', 'approver', 'reviewer', 'canceller', 'revisionOf', 'histories.actor', 'attendance']);

        return view('tim1.schedules.show', [
            'schedule' => $schedule,
            'fromApprovals' => $fromApprovals,
        ]);
    }

    public function edit(EmployeeWorkSchedule $schedule): View
    {
        $isRevision = $schedule->status === config('tim1.schedule.approved_status', 'Disetujui');
        if ($isRevision) {
            Gate::authorize('revise', $schedule);
        } else {
            Gate::authorize('update', $schedule);
        }

        $user = auth()->user();
        $employees = $user->role === 'staff'
            ? Employee::whereKey($user->employee_id)->get()
            : Employee::where('employment_status', '!=', 'Nonaktif')->orderBy('name')->get();

        return view('tim1.schedules.form', [
            'schedule' => $schedule,
            'employees' => $employees,
            'canDirect' => false,
            'isStaff' => $user->role === 'staff',
            'isRevision' => $isRevision,
        ]);
    }

    public function update(Request $request, EmployeeWorkSchedule $schedule): RedirectResponse
    {
        $isRevision = $schedule->status === config('tim1.schedule.approved_status', 'Disetujui');
        if ($isRevision) {
            Gate::authorize('revise', $schedule);
        } else {
            Gate::authorize('update', $schedule);
        }

        $data = $request->validate([
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date', 'after:start_at'],
            'work_type' => ['nullable', 'string', 'max:120'],
            'reason' => ['required', 'string', 'max:2000'],
            'location' => ['nullable', 'string', 'max:180'],
            'responsible_person' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'change_note' => [$isRevision ? 'required' : 'nullable', 'string', 'max:1000'],
            'is_holiday_authorized' => ['nullable', 'boolean'],
        ]);

        if ($isRevision) {
            $revised = $this->scheduleService->reviseApproved($schedule, $data, $request->user(), $request->ip());

            return redirect()->route('tim1.schedules.show', $revised)
                ->with('success', 'Revisi jadwal kerja berhasil dibuat dan riwayat perubahan tercatat.');
        }

        $data['submit_now'] = $request->input('submit_action', 'draft') === 'submit';
        $updated = $this->scheduleService->updateDraftOrRejected($schedule, $data, $request->user(), $request->ip());

        return redirect()->route('tim1.schedules.show', $updated)
            ->with('success', 'Pengajuan jadwal kerja berhasil diperbarui.');
    }

    public function submit(Request $request, EmployeeWorkSchedule $schedule): RedirectResponse
    {
        Gate::authorize('submit', $schedule);
        $this->scheduleService->submit($schedule, $request->user(), $request->ip());

        return redirect()->route('tim1.schedules.show', $schedule)
            ->with('success', 'Pengajuan jadwal kerja berhasil dikirim untuk persetujuan.');
    }

    public function approve(Request $request, EmployeeWorkSchedule $schedule): RedirectResponse
    {
        Gate::authorize('approve', $schedule);
        $data = $request->validate([
            'change_note' => ['nullable', 'string', 'max:1000'],
            'is_holiday_authorized' => ['nullable', 'boolean'],
        ]);

        $this->scheduleService->approve(
            $schedule,
            $request->user(),
            $data['change_note'] ?? null,
            (bool) ($data['is_holiday_authorized'] ?? false),
            $request->ip()
        );

        $redirect = $request->input('from') === 'approvals'
            ? redirect()->route('tim1.schedules.approvals')
            : redirect()->route('tim1.schedules.show', $schedule);

        return $redirect->with('success', 'Jadwal kerja fleksibel berhasil disetujui.');
    }

    public function reject(Request $request, EmployeeWorkSchedule $schedule): RedirectResponse
    {
        Gate::authorize('reject', $schedule);
        $data = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:1000'],
        ]);

        $this->scheduleService->reject($schedule, $request->user(), $data['rejection_reason'], $request->ip());

        $redirect = $request->input('from') === 'approvals'
            ? redirect()->route('tim1.schedules.approvals')
            : redirect()->route('tim1.schedules.show', $schedule);

        return $redirect->with('success', 'Pengajuan jadwal kerja ditolak.');
    }

    public function cancel(Request $request, EmployeeWorkSchedule $schedule): RedirectResponse
    {
        Gate::authorize('cancel', $schedule);
        $data = $request->validate([
            'cancel_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->scheduleService->cancel($schedule, $request->user(), $data['cancel_reason'] ?? null, $request->ip());

        return redirect()->route('tim1.schedules.show', $schedule)
            ->with('success', 'Jadwal kerja berhasil dibatalkan.');
    }

    public function complete(Request $request, EmployeeWorkSchedule $schedule): RedirectResponse
    {
        Gate::authorize('complete', $schedule);
        $this->scheduleService->complete($schedule, $request->user(), $request->ip());

        return redirect()->route('tim1.schedules.show', $schedule)
            ->with('success', 'Jadwal kerja ditandai Selesai.');
    }
}
