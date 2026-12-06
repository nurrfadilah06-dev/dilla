<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReceivableController extends Controller
{
    public const ROLES = ['super_admin', 'director', 'finance', 'operations'];

    public function index(Request $request)
    {
        abort_unless(auth()->user()->hasRole(self::ROLES), 403);

        $today = now()->startOfDay();
        $filter = (string) $request->query('filter', '');
        $validFilters = ['belum_jatuh_tempo', 'jatuh_tempo', 'terlambat', 'sebagian_dibayar', 'lunas'];
        $filter = in_array($filter, $validFilters, true) ? $filter : '';

        // Base: invoice dari pesanan/dikeluarkan, tidak dibatalkan.
        // Status Lunas/Terbayar juga dikecualikan dari daftar piutang supaya
        // data lama yang amount_paid-nya belum sinkron (mis. status Lunas
        // tetapi amount_paid masih 0) tidak tampil sebagai piutang baru.
        $base = DB::table('invoices')
            ->join('clients', 'clients.id', '=', 'invoices.client_id')
            ->whereNotIn('invoices.status', ['Dibatalkan', 'Draft']);

        // Untuk filter 'lunas', tampilkan yang lunas; selain itu hanya yang masih bersisa.
        if ($filter === 'lunas') {
            $rows = (clone $base)->where(function ($q) { $q->where('invoices.status', 'Lunas')->orWhereRaw('(invoices.total_amount - invoices.amount_paid) <= 0.005'); })
                ->orderByDesc('invoices.id')->get($this->columns());
        } else {
            $rows = (clone $base)
                ->whereNotIn('invoices.status', ['Lunas', 'Terbayar'])
                ->whereRaw('(invoices.total_amount - invoices.amount_paid) > 0.005')
                ->orderByRaw('COALESCE(invoices.due_date, invoices.issue_date) asc')->orderByDesc('invoices.id')
                ->get($this->columns());
        }

        // status penagihan terakhir per invoice
        $invoiceIds = $rows->pluck('id')->all();
        $lastStatus = collect();
        if ($invoiceIds) {
            $lastStatus = DB::table('collection_followups')
                ->whereIn('invoice_id', $invoiceIds)
                ->orderByDesc('contacted_at')->orderByDesc('id')
                ->get(['invoice_id', 'status_penagihan'])
                ->groupBy('invoice_id')
                ->map(fn ($g) => $g->first()->status_penagihan);
        }

        $items = $rows->map(function ($row) use ($today, $lastStatus) {
            $total = (float) $row->total_amount;
            $paid = (float) $row->amount_paid;
            $outstanding = round(max($total - $paid, 0), 2);
            $dueRaw = $row->due_date ?: $row->issue_date;
            $due = $dueRaw ? Carbon::parse($dueRaw)->startOfDay() : $today;
            $overdueDays = $due->lt($today) ? (int) $due->diffInDays($today) : 0;

            if ($overdueDays <= 0) { $aging = 'belum_jatuh_tempo'; }
            elseif ($overdueDays <= 30) { $aging = '1_30'; }
            elseif ($overdueDays <= 60) { $aging = '31_60'; }
            elseif ($overdueDays <= 90) { $aging = '61_90'; }
            else { $aging = '90_plus'; }

            $isPaid = $outstanding <= 0.005 || $row->status === 'Lunas';
            $isPartial = ! $isPaid && $paid > 0.005;

            return [
                'id' => $row->id,
                'invoice_number' => $row->invoice_number,
                'client_name' => $row->client_name,
                'issue_date' => $row->issue_date,
                'due_date' => $row->due_date,
                'status' => $row->status,
                'total' => $total,
                'paid' => $paid,
                'outstanding' => $outstanding,
                'overdue_days' => $overdueDays,
                'aging' => $aging,
                'is_paid' => $isPaid,
                'is_partial' => $isPartial,
                'is_overdue' => $overdueDays > 0,
                'not_due' => $overdueDays <= 0,
                'status_penagihan' => $lastStatus[$row->id] ?? null,
            ];
        });

        // simpan items penuh untuk ringkasan sebelum filter
        $allItems = $items;
        $unpaidCount = $allItems->where('is_paid', false)->count();

        // terapkan filter
        $filtered = $items->filter(function ($it) use ($filter) {
            return match ($filter) {
                'belum_jatuh_tempo' => $it['not_due'] && ! $it['is_paid'],
                'jatuh_tempo' => $it['overdue_days'] === 0 && ! $it['is_paid'] && $it['due_date'],
                'terlambat' => $it['is_overdue'] && ! $it['is_paid'],
                'sebagian_dibayar' => $it['is_partial'],
                'lunas' => $it['is_paid'],
                default => true,
            };
        })->values();

        // ringkasan aging dari piutang (yang belum lunas)
        $bucketLabels = [
            'belum_jatuh_tempo' => 'Belum Jatuh Tempo', '1_30' => 'Terlambat 1-30 hari',
            '31_60' => 'Terlambat 31-60 hari', '61_90' => 'Terlambat 61-90 hari', '90_plus' => 'Terlambat >90 hari',
        ];
        $buckets = [];
        foreach ($bucketLabels as $k => $label) { $buckets[$k] = ['label' => $label, 'total' => 0.0, 'count' => 0]; }
        foreach ($allItems->where('is_paid', false) as $it) {
            $buckets[$it['aging']]['total'] += $it['outstanding'];
            $buckets[$it['aging']]['count'] += 1;
        }

        $unpaid = $allItems->where('is_paid', false);
        $grandTotal = round($unpaid->sum('outstanding'), 2);

        return view('modules.piutang', [
            'items' => $filtered,
            'buckets' => $buckets,
            'grandTotal' => $grandTotal,
            'totalPaid' => round($unpaid->sum('paid'), 2),
            'overdueTotal' => round($unpaid->where('is_overdue', true)->sum('outstanding'), 2),
            'overdueCount' => $unpaid->where('is_overdue', true)->count(),
            'count' => $unpaidCount,
            'shownCount' => $filtered->count(),
            'filter' => $filter,
            'validFilters' => $validFilters,
        ]);
    }

    private function columns(): array
    {
        return [
            'invoices.id', 'invoices.invoice_number', 'clients.company_name as client_name',
            'invoices.issue_date', 'invoices.due_date', 'invoices.status',
            'invoices.total_amount', 'invoices.amount_paid',
        ];
    }

    public function storeFollowup(Request $request, int $invoice)
    {
        abort_unless(auth()->user()->hasRole(self::ROLES), 403);
        abort_unless(DB::table('invoices')->where('id', $invoice)->exists(), 404);

        $validated = $request->validate([
            'contacted_at' => ['nullable', 'date'],
            'contact_method' => ['nullable', 'string', 'max:50'],
            'contact_person' => ['nullable', 'string', 'max:150'],
            'result' => ['nullable', 'string', 'max:2000'],
            'note' => ['nullable', 'string', 'max:2000'],
            'next_action_at' => ['nullable', 'date'],
            'next_action_note' => ['nullable', 'string', 'max:2000'],
            'status_penagihan' => ['nullable', 'string', 'max:50'],
        ]);

        DB::table('collection_followups')->insert([
            'invoice_id' => $invoice,
            'contacted_at' => $validated['contacted_at'] ?? now(),
            'contact_method' => $validated['contact_method'] ?? null,
            'officer_id' => auth()->id(),
            'officer_name' => auth()->user()->name,
            'contact_person' => $validated['contact_person'] ?? null,
            'result' => $validated['result'] ?? null,
            'note' => $validated['note'] ?? null,
            'next_action_at' => $validated['next_action_at'] ?? null,
            'next_action_note' => $validated['next_action_note'] ?? null,
            'status_penagihan' => $validated['status_penagihan'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Tindak lanjut penagihan dicatat.');
    }
}
