<?php

namespace App\Http\Controllers\Tim1;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Payroll;
use App\Services\Tim1\PayrollService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PayrollController extends Controller
{
    public function __construct(private readonly PayrollService $payrollService) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Payroll::class);

        $user = $request->user();
        $filters = $request->validate([
            'periode' => ['nullable', 'date_format:Y-m'],
            'status' => ['nullable', 'string', 'max:40'],
            'q' => ['nullable', 'string', 'max:120'],
        ]);

        $query = Payroll::query()
            ->with(['employee', 'items'])
            ->orderByDesc('payroll_period')
            ->orderByDesc('id');

        if ($user->role === 'staff') {
            $query->where('employee_id', $user->employee_id)
                ->whereIn('status', array_values(array_unique(array_filter(array_merge(
                    [config('tim1.payroll.approved_status'), config('tim1.payroll.paid_status')],
                    config('tim1.payroll.legacy_approved_statuses', ['Disetujui'])
                )))));
        } elseif ($user->role === 'finance') {
            $query->whereIn('status', array_values(array_unique(array_filter(array_merge(
                [config('tim1.payroll.approved_status'), config('tim1.payroll.paid_status')],
                config('tim1.payroll.legacy_approved_statuses', ['Disetujui'])
            )))));
        }

        if (! empty($filters['periode'])) {
            $query->where('payroll_period', $filters['periode']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['q'])) {
            $q = trim((string) $filters['q']);
            $query->whereHas('employee', function ($empQuery) use ($q): void {
                $empQuery->where('name', 'like', "%{$q}%")
                    ->orWhere('employee_code', 'like', "%{$q}%")
                    ->orWhere('department', 'like', "%{$q}%");
            });
        }

        $payrolls = $query->paginate(15)->withQueryString();

        $pendingDirectorCount = Payroll::where('status', config('tim1.payroll.pending_status'))->count();
        $approvedReadyPayCount = Payroll::whereIn('status', array_values(array_unique(array_filter(array_merge(
            [config('tim1.payroll.approved_status')],
            config('tim1.payroll.legacy_approved_statuses', ['Disetujui'])
        )))))->count();
        $draftCount = Payroll::whereIn('status', config('tim1.payroll.editable_statuses', ['Draft', 'Ditolak Direktur']))->count();

        return view('tim1.payroll.index', [
            'payrolls' => $payrolls,
            'filters' => [
                'periode' => $filters['periode'] ?? '',
                'status' => $filters['status'] ?? '',
                'q' => $filters['q'] ?? '',
            ],
            'pendingDirectorCount' => $pendingDirectorCount,
            'approvedReadyPayCount' => $approvedReadyPayCount,
            'draftCount' => $draftCount,
            'statuses' => [
                config('tim1.payroll.draft_status', 'Draft'),
                config('tim1.payroll.pending_status', 'Menunggu Persetujuan Direktur'),
                config('tim1.payroll.approved_status', 'Disetujui Direktur'),
                config('tim1.payroll.rejected_status', 'Ditolak Direktur'),
                config('tim1.payroll.paid_status', 'Dibayar'),
            ],
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Payroll::class);

        $employees = Employee::query()
            ->where('employment_status', '!=', 'Nonaktif')
            ->orderBy('name')
            ->get();

        return view('tim1.payroll.create', [
            'employees' => $employees,
            'defaultPeriod' => now()->format('Y-m'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Payroll::class);

        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'payroll_period' => ['required', 'date_format:Y-m'],
            'items' => ['nullable', 'array'],
            'items.*.component_type' => ['required_with:items.*.name', Rule::in(config('tim1.payroll.component_types', ['allowance', 'incentive', 'deduction']))],
            'items.*.name' => ['nullable', 'string', 'max:120'],
            'items.*.amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.note' => ['nullable', 'string', 'max:1000'],
            'items.*.period' => ['nullable', 'date_format:Y-m'],
            'action' => ['nullable', Rule::in(['draft', 'submit'])],
        ]);

        $year = (int) substr($data['payroll_period'], 0, 4);
        $yearFrom = now()->year - 2;
        $yearTo = now()->year + 2;
        if ($year < $yearFrom || $year > $yearTo) {
            return back()->withErrors([
                'payroll_period' => "Periode gaji harus berada dalam rentang tahun {$yearFrom}–{$yearTo}.",
            ])->withInput();
        }

        $payroll = $this->payrollService->createPayroll(
            (int) $data['employee_id'],
            $data['payroll_period'],
            $data['items'] ?? [],
            $request->user(),
            $request->ip()
        );

        if (($data['action'] ?? 'draft') === 'submit') {
            $this->payrollService->submit($payroll, $request->user(), $request->ip());

            return redirect()->route('tim1.payroll.show', $payroll)
                ->with('success', 'Payroll dibuat dari gaji pokok karyawan dan langsung diajukan ke Direktur.');
        }

        return redirect()->route('tim1.payroll.show', $payroll)
            ->with('success', 'Draft payroll berhasil dibuat dengan snapshot gaji pokok karyawan.');
    }

    public function generateBatch(Request $request): RedirectResponse
    {
        Gate::authorize('create', Payroll::class);

        $data = $request->validate([
            'period' => ['required', 'date_format:Y-m'],
        ]);

        $count = $this->payrollService->generateBatch($data['period'], $request->user(), $request->ip());

        return redirect()->route('tim1.payroll.index', ['periode' => $data['period']])
            ->with(
                $count > 0 ? 'success' : 'info',
                $count > 0
                    ? "Berhasil membuat {$count} draft payroll untuk periode {$data['period']}."
                    : "Semua karyawan aktif sudah memiliki payroll untuk periode {$data['period']}."
            );
    }

    public function show(Payroll $payroll): View
    {
        Gate::authorize('view', $payroll);
        $payroll->load(['employee', 'items', 'approvals.approver', 'approvedByUser', 'rejectedByUser', 'paidByUser']);

        return view('tim1.payroll.show', compact('payroll'));
    }

    public function editItems(Payroll $payroll): View
    {
        Gate::authorize('editItems', $payroll);
        $payroll->load(['employee', 'items']);

        return view('tim1.payroll.items', compact('payroll'));
    }

    public function updateItems(Request $request, Payroll $payroll): RedirectResponse
    {
        Gate::authorize('editItems', $payroll);

        $data = $request->validate([
            'items' => ['nullable', 'array'],
            'items.*.component_type' => ['required_with:items.*.name', Rule::in(config('tim1.payroll.component_types', ['allowance', 'incentive', 'deduction']))],
            'items.*.name' => ['nullable', 'string', 'max:120'],
            'items.*.amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.note' => ['nullable', 'string', 'max:1000'],
            'items.*.period' => ['nullable', 'date_format:Y-m'],
        ]);

        $this->payrollService->syncItems($payroll, $data['items'] ?? [], $request->user(), $request->ip());

        return redirect()->route('tim1.payroll.show', $payroll)
            ->with('success', 'Rincian tunjangan, insentif, dan potongan berhasil diperbarui.');
    }

    public function submit(Request $request, Payroll $payroll): RedirectResponse
    {
        Gate::authorize('submit', $payroll);
        $this->payrollService->submit($payroll, $request->user(), $request->ip());

        return redirect()->route('tim1.payroll.show', $payroll)
            ->with('success', 'Payroll berhasil diajukan ke Direktur untuk persetujuan slip gaji.');
    }

    public function approve(Request $request, Payroll $payroll): RedirectResponse
    {
        Gate::authorize('approve', $payroll);
        $data = $request->validate([
            'approval_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->payrollService->approve($payroll, $request->user(), $data['approval_note'] ?? null, $request->ip());

        return redirect()->route('tim1.payroll.show', $payroll)
            ->with('success', 'Slip gaji disetujui Direktur dan siap dibayar oleh Finance.');
    }

    public function reject(Request $request, Payroll $payroll): RedirectResponse
    {
        Gate::authorize('reject', $payroll);
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $this->payrollService->reject($payroll, $request->user(), $data['reason'], $request->ip());

        return redirect()->route('tim1.payroll.show', $payroll)
            ->with('success', 'Slip gaji ditolak Direktur beserta alasan dan dikembalikan ke HR untuk revisi.');
    }

    public function returnToDraft(Request $request, Payroll $payroll): RedirectResponse
    {
        Gate::authorize('returnToDraft', $payroll);
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $this->payrollService->returnToDraft($payroll, $request->user(), $data['reason'], $request->ip());

        return redirect()->route('tim1.payroll.show', $payroll)
            ->with('success', 'Payroll dikembalikan ke Draft untuk diperbaiki HR.');
    }

    public function pay(Request $request, Payroll $payroll): RedirectResponse
    {
        Gate::authorize('pay', $payroll);
        $data = $request->validate([
            'paid_at' => ['required', 'date_format:Y-m-d'],
            'payment_method' => ['nullable', Rule::in(['Transfer', 'Tunai', 'Cek', 'Lainnya'])],
            'payment_reference' => ['nullable', 'string', 'max:80'],
        ]);

        $this->payrollService->recordPayment($payroll, $request->user(), $data, $request->ip());

        return redirect()->route('tim1.payroll.show', $payroll)
            ->with('success', 'Pembayaran gaji berhasil dicatat oleh Finance.');
    }

    public function slip(Payroll $payroll): View
    {
        Gate::authorize('viewSlip', $payroll);
        $payroll->load(['employee', 'items', 'approvals.approver', 'approvedByUser', 'paidByUser']);

        $payrollData = (object) array_merge($payroll->toArray(), [
            'employee_name' => $payroll->employee?->name ?? '—',
            'employee_code' => $payroll->employee?->employee_code ?? '—',
            'department' => $payroll->employee?->department,
            'position' => $payroll->employee?->position,
            'employment_status' => $payroll->employee?->employment_status ?? '—',
        ]);

        return view('modules.payrolls.slip', [
            'payroll' => $payrollData,
            'items' => $payroll->items,
            'approvals' => $payroll->approvals,
            'payrollModel' => $payroll,
        ]);
    }
}
