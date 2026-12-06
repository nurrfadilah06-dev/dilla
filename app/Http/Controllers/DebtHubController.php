<?php

namespace App\Http\Controllers;

use App\Support\MenuAccess;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Pusat Utang Terpadu (menggabungkan Utang Uang & Utang Barang sebagai Jenis Utang).
 */
class DebtHubController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $canMoney = MenuAccess::allowsMenu($user, 'money_debts');
        $canGoods = MenuAccess::allowsMenu($user, 'goods_debts');
        $canMaster = MenuAccess::allowsMenu($user, 'utang');

        abort_unless($canMoney || $canGoods || $canMaster, 403, 'Anda tidak memiliki izin mengakses menu Utang.');

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'jenis' => ['nullable', Rule::in(['money_debts', 'goods_debts'])],
            'status' => ['nullable', Rule::in(['Belum Dibayar', 'Dibayar Sebagian', 'Lunas', 'Jatuh Tempo', 'Dibatalkan'])],
            'tanggal_mulai' => ['nullable', 'date_format:Y-m-d'],
            'tanggal_akhir' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $filters = [
            'q' => trim((string) ($validated['q'] ?? '')),
            'jenis' => (string) ($validated['jenis'] ?? ''),
            'status' => (string) ($validated['status'] ?? ''),
            'tanggal_mulai' => (string) ($validated['tanggal_mulai'] ?? ''),
            'tanggal_akhir' => (string) ($validated['tanggal_akhir'] ?? ''),
        ];

        if ($filters['tanggal_mulai'] !== '' && $filters['tanggal_akhir'] !== '' && $filters['tanggal_akhir'] < $filters['tanggal_mulai']) {
            return redirect()->route('debts.index')
                ->withErrors(['tanggal_akhir' => 'Tanggal akhir tidak boleh sebelum tanggal mulai.'])
                ->withInput($request->query());
        }

        $items = collect();
        $showMoney = ($canMoney || $canMaster) && ($filters['jenis'] === '' || $filters['jenis'] === 'money_debts');
        $showGoods = ($canGoods || $canMaster) && ($filters['jenis'] === '' || $filters['jenis'] === 'goods_debts');

        if ($showMoney) {
            $moneyQuery = DB::table('money_debts');
            if ($filters['q'] !== '') {
                $q = '%' . $filters['q'] . '%';
                $moneyQuery->where(function ($query) use ($q): void {
                    $query->where('debt_number', 'like', $q)
                        ->orWhere('creditor', 'like', $q)
                        ->orWhere('purpose', 'like', $q);
                });
            }
            if ($filters['status'] !== '') {
                $moneyQuery->where('status', $filters['status']);
            }
            if ($filters['tanggal_mulai'] !== '') {
                $moneyQuery->whereDate('transaction_date', '>=', $filters['tanggal_mulai']);
            }
            if ($filters['tanggal_akhir'] !== '') {
                $moneyQuery->whereDate('transaction_date', '<=', $filters['tanggal_akhir']);
            }

            $items = $items->concat(
                $moneyQuery->get()->map(fn (object $row): array => [
                    'id' => (int) $row->id,
                    'debt_type' => 'money_debts',
                    'type_label' => 'Utang Uang',
                    'debt_number' => $row->debt_number,
                    'party' => $row->creditor,
                    'detail' => $row->purpose ?: '—',
                    'date' => $row->transaction_date,
                    'due_date' => $row->due_date,
                    'total_amount' => (float) $row->principal,
                    'paid_amount' => (float) $row->paid_amount,
                    'remaining_amount' => (float) $row->remaining_amount,
                    'status' => $row->status,
                    'receipt_status' => null,
                    'has_file' => ! empty($row->file_path),
                    'can_edit' => MenuAccess::allowsAction($user, 'money_debts', 'update') && $user->role !== 'staff',
                    'can_pay' => MenuAccess::allowsAction($user, 'money_debts', 'pay')
                        && $user->hasRole(['finance', 'super_admin'])
                        && ! in_array($row->status, ['Lunas', 'Dibatalkan'], true),
                    'can_download' => MenuAccess::allowsAction($user, 'money_debts', 'download'),
                ])
            );
        }

        if ($showGoods) {
            $goodsQuery = DB::table('goods_debts');
            if ($filters['q'] !== '') {
                $q = '%' . $filters['q'] . '%';
                $goodsQuery->where(function ($query) use ($q): void {
                    $query->where('debt_number', 'like', $q)
                        ->orWhere('supplier', 'like', $q)
                        ->orWhere('item_name', 'like', $q)
                        ->orWhere('specification', 'like', $q);
                });
            }
            if ($filters['status'] !== '') {
                $goodsQuery->where('payment_status', $filters['status']);
            }
            if ($filters['tanggal_mulai'] !== '') {
                $goodsQuery->whereDate('received_date', '>=', $filters['tanggal_mulai']);
            }
            if ($filters['tanggal_akhir'] !== '') {
                $goodsQuery->whereDate('received_date', '<=', $filters['tanggal_akhir']);
            }

            $items = $items->concat(
                $goodsQuery->get()->map(function (object $row) use ($user): array {
                    $qty = rtrim(rtrim(number_format((float) $row->quantity, 2, ',', '.'), '0'), ',');
                    $unit = $row->unit ? ' ' . $row->unit : '';
                    $detail = $row->item_name . ($row->specification ? ' (' . $row->specification . ')' : '') . ' · ' . $qty . $unit;

                    return [
                        'id' => (int) $row->id,
                        'debt_type' => 'goods_debts',
                        'type_label' => 'Utang Barang',
                        'debt_number' => $row->debt_number,
                        'party' => $row->supplier,
                        'detail' => $detail,
                        'date' => $row->received_date,
                        'due_date' => $row->due_date,
                        'total_amount' => (float) $row->total_value,
                        'paid_amount' => (float) $row->paid_amount,
                        'remaining_amount' => (float) $row->remaining_amount,
                        'status' => $row->payment_status,
                        'receipt_status' => $row->receipt_status,
                        'has_file' => ! empty($row->file_path),
                        'can_edit' => MenuAccess::allowsAction($user, 'goods_debts', 'update') && $user->role !== 'staff',
                        'can_pay' => MenuAccess::allowsAction($user, 'goods_debts', 'pay')
                            && $user->hasRole(['finance', 'super_admin'])
                            && ! in_array($row->payment_status, ['Lunas', 'Dibatalkan'], true),
                        'can_download' => MenuAccess::allowsAction($user, 'goods_debts', 'download'),
                    ];
                })
            );
        }

        $sorted = $items->sort(function (array $a, array $b): int {
            $cmp = strcmp((string) ($b['date'] ?? ''), (string) ($a['date'] ?? ''));

            return $cmp !== 0 ? $cmp : ($b['id'] <=> $a['id']);
        })->values();

        $perPage = 15;
        $page = max(1, (int) $request->integer('page', 1));
        $rows = new LengthAwarePaginator(
            $sorted->forPage($page, $perPage)->values(),
            $sorted->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $moneyRemaining = ($canMoney || $canMaster)
            ? (float) DB::table('money_debts')->whereNotIn('status', ['Lunas', 'Dibatalkan'])->sum('remaining_amount')
            : 0.0;
        $goodsRemaining = ($canGoods || $canMaster)
            ? (float) DB::table('goods_debts')->whereNotIn('payment_status', ['Lunas', 'Dibatalkan'])->sum('remaining_amount')
            : 0.0;
        $unpaidMoney = ($canMoney || $canMaster)
            ? (int) DB::table('money_debts')->whereNotIn('status', ['Lunas', 'Dibatalkan'])->count()
            : 0;
        $unpaidGoods = ($canGoods || $canMaster)
            ? (int) DB::table('goods_debts')->whereNotIn('payment_status', ['Lunas', 'Dibatalkan'])->count()
            : 0;

        $summary = [
            'money_remaining' => $moneyRemaining,
            'goods_remaining' => $goodsRemaining,
            'total_remaining' => $moneyRemaining + $goodsRemaining,
            'unpaid_count' => $unpaidMoney + $unpaidGoods,
        ];

        $canCreate = $user->role !== 'staff' && (
            MenuAccess::allowsAction($user, 'money_debts', 'create')
            || MenuAccess::allowsAction($user, 'goods_debts', 'create')
        );

        return view('debts.index', compact(
            'rows',
            'filters',
            'summary',
            'canCreate',
            'canMaster'
        ));
    }

    public function create(Request $request)
    {
        $user = $request->user();
        abort_if($user->role === 'staff', 403);

        $canMoney = MenuAccess::allowsAction($user, 'money_debts', 'create');
        $canGoods = MenuAccess::allowsAction($user, 'goods_debts', 'create');
        abort_unless($canMoney || $canGoods, 403, 'Anda tidak memiliki izin menambah data utang.');

        $requestedType = (string) old('debt_type', $request->query('jenis', $canMoney ? 'money_debts' : 'goods_debts'));
        if ($requestedType === 'money_debts' && ! $canMoney) {
            $requestedType = 'goods_debts';
        }
        if ($requestedType === 'goods_debts' && ! $canGoods) {
            $requestedType = 'money_debts';
        }

        $creditors = DB::table('utang')->where('status', 'Aktif')->orderBy('name')->pluck('name', 'id');
        $moduleController = app(ModuleController::class);

        return view('debts.form', [
            'canMoney' => $canMoney,
            'canGoods' => $canGoods,
            'defaultType' => in_array($requestedType, ['money_debts', 'goods_debts'], true) ? $requestedType : 'money_debts',
            'creditors' => $creditors,
            'defaultMoneyNumber' => $moduleController->generateNumber('money_debts'),
            'defaultGoodsNumber' => $moduleController->generateNumber('goods_debts'),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'debt_type' => ['required', Rule::in(['money_debts', 'goods_debts'])],
        ]);

        $request->merge(['from' => 'utang']);

        return app(ModuleController::class)->store($request, $validated['debt_type']);
    }
}
