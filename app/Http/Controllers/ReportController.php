<?php

namespace App\Http\Controllers;

use App\Services\ProfitLossReportService;
use App\Services\ReportExportService;
use App\Support\MenuAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pusat Laporan Terpadu.
 *
 * Laporan hanya membaca data yang sudah ada. Tidak ada tabel saldo baru,
 * sehingga angka tidak tercatat ganda. Definisi tiap laporan dijelaskan pada
 * halaman agar pendapatan yang ditagihkan, kas yang diterima, biaya yang
 * diakui, dan kewajiban yang belum dibayar tidak dicampur.
 */
class ReportController extends Controller
{
    public function __construct(private readonly ProfitLossReportService $profitLossService) {}

    private const TYPES = [
        'ringkasan' => 'Ringkasan Manajemen',
        'laba-rugi' => 'Laporan Laba/Rugi',
        'penjualan' => 'Laporan Penjualan',
        'penerimaan' => 'Laporan Penerimaan Kas',
        'piutang' => 'Laporan Piutang',
        'pengeluaran' => 'Laporan Pengeluaran',
        'utang' => 'Laporan Utang',
        'penggajian' => 'Laporan Penggajian',
        'mitra' => 'Laporan Mitra Kerja Sama',
    ];

    /**
     * Jenis laporan lama yang sudah dipindahkan ke halaman khusus.
     * URL lama tetap diterima lalu dialihkan agar tautan/bookmark tidak rusak.
     * "karyawan" digantikan oleh /laporan-akhir yang memuat kolom lebih lengkap.
     */
    private const MOVED_TYPES = [
        'karyawan' => 'reports.final',
    ];

    /**
     * Cache kartu ringkasan per periode. Satu request memanggil summary()
     * dan build('ringkasan'), jadi tanpa cache query yang sama dijalankan
     * dua kali.
     */
    private array $summaryCardCache = [];

    public function index(Request $request)
    {
        [$start, $end, $type] = $this->filters($request);

        if (isset(self::MOVED_TYPES[$type])) {
            return redirect()->route(self::MOVED_TYPES[$type], ['start' => $start, 'end' => $end]);
        }

        $isPrint = $request->boolean('print');

        $report = $this->build($type, $start, $end);
        $summary = $this->summary($start, $end);
        $profitLoss = $type === 'laba-rugi' ? $this->profitLossService->build($start, $end, $isPrint) : null;
        $types = self::TYPES;

        return view('reports.index', compact(
            'start',
            'end',
            'type',
            'types',
            'report',
            'summary',
            'profitLoss',
            'isPrint'
        ));
    }

    public function export(Request $request)
    {
        abort_unless(MenuAccess::allowsAction($request->user(), 'reports', 'export'), 403, 'Anda tidak memiliki izin mengekspor laporan.');

        $format = $request->validate([
            'format' => ['nullable', Rule::in(['csv', 'xlsx', 'pdf'])],
        ])['format'] ?? 'csv';

        [$start, $end, $type] = $this->filters($request);
        // "ringkasan" punya tabelnya sendiri (rincian delapan kartu), jadi
        // diekspor apa adanya — bukan dialihkan ke laporan penjualan.
        // Jenis yang sudah dipindah ke halaman khusus tidak punya ekspor di sini.
        if (isset(self::MOVED_TYPES[$type])) {
            return redirect()->route(self::MOVED_TYPES[$type], ['start' => $start, 'end' => $end]);
        }
        $report = $this->build($type, $start, $end);
        $exporter = new ReportExportService();
        $base = 'laporan-' . $type . '-' . $start . '-s.d-' . $end;

        if ($format === 'xlsx') {
            abort_unless(ReportExportService::xlsxAvailable(), 422, 'Ekspor Excel belum tersedia: pustaka PhpSpreadsheet belum terinstal.');
            return response($exporter->toXlsx($report), 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="' . $base . '.xlsx"',
            ]);
        }
        if ($format === 'pdf') {
            abort_unless(ReportExportService::pdfAvailable(), 422, 'Ekspor PDF belum tersedia: pustaka Dompdf belum terinstal.');
            return response($exporter->toPdf($report), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $base . '.pdf"',
            ]);
        }

        $filename = $base . '.csv';

        return response()->streamDownload(function () use ($report): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, array_column($report['columns'], 'label'), ',', '"', '');
            foreach ($report['rows'] as $row) {
                $line = [];
                foreach ($report['columns'] as $column) {
                    $line[] = $row[$column['key']] ?? '';
                }
                fputcsv($handle, $line, ',', '"', '');
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'start' => ['nullable', 'date_format:Y-m-d'],
            'end' => ['nullable', 'date_format:Y-m-d'],
            'type' => ['nullable', Rule::in(array_merge(array_keys(self::TYPES), array_keys(self::MOVED_TYPES)))],
        ]);

        $start = $validated['start'] ?? now()->startOfMonth()->toDateString();
        $end = $validated['end'] ?? now()->endOfMonth()->toDateString();
        if ($end < $start) {
            throw ValidationException::withMessages([
                'end' => 'Tanggal akhir harus sama dengan atau setelah tanggal mulai.',
            ]);
        }

        return [$start, $end, $validated['type'] ?? 'ringkasan'];
    }

    /**
     * Angka kartu ringkasan sekaligus rinciannya.
     *
     * Satu method ini adalah SATU-SATUNYA sumber angka untuk kartu di atas dan
     * tabel tab "Ringkasan Manajemen", sehingga keduanya tidak mungkin berbeda.
     * Setiap nilai kartu memakai filter periode dan filter status yang sama
     * dengan tab laporannya masing-masing.
     */
    private function summary(string $start, string $end): array
    {
        $cacheKey = $start . '|' . $end;
        if (isset($this->summaryCardCache[$cacheKey])) {
            return $this->summaryCardCache[$cacheKey];
        }

        $periodStart = substr($start, 0, 7);
        $periodEnd = substr($end, 0, 7);
        $today = now()->toDateString();

        // ---------- Invoice: dasar kartu "Nilai Ditagihkan" & "Piutang" ----------
        $invoiceStats = DB::table('invoices')
            ->where('status', '!=', 'Dibatalkan')
            ->whereBetween('issue_date', [$start, $end])
            ->selectRaw("COUNT(*) as jumlah")
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total')
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'Draft' THEN 1 ELSE 0 END), 0) as draft_jumlah")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'Draft' THEN total_amount ELSE 0 END), 0) as draft_nilai")
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('Lunas', 'Terbayar') THEN 1 ELSE 0 END), 0) as lunas_jumlah")
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('Lunas', 'Terbayar') THEN total_amount ELSE 0 END), 0) as lunas_nilai")
            ->first();

        // Piutang = invoice belum lunas, bukan Draft (belum diterbitkan ke klien).
        $receivableQuery = DB::table('invoices')
            ->whereNotIn('status', ['Lunas', 'Terbayar', 'Dibatalkan', 'Draft'])
            ->whereBetween('issue_date', [$start, $end]);
        $receivableCount = (int) (clone $receivableQuery)->count();
        $receivable = (float) (clone $receivableQuery)->sum(DB::raw('total_amount - amount_paid'));
        $receivableOverdue = (float) (clone $receivableQuery)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $today)
            ->sum(DB::raw('total_amount - amount_paid'));

        // ---------- Kas diterima: satu baris = satu transaksi pembayaran ----------
        $paymentStats = DB::table('payments')
            ->whereBetween('payment_date', [$start, $end])
            ->selectRaw('COUNT(*) as jumlah, COALESCE(SUM(amount), 0) as total')
            ->first();
        $received = (float) $paymentStats->total;

        // ---------- Pengeluaran: total tabel vs yang diakui sebagai biaya ----------
        $expenseStats = DB::table('expenses')
            ->whereBetween('expense_date', [$start, $end])
            ->selectRaw('COUNT(*) as jumlah')
            ->selectRaw('COALESCE(SUM(amount), 0) as total')
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('Disetujui', 'Dibayar') THEN amount ELSE 0 END), 0) as diakui")
            ->selectRaw("COALESCE(SUM(CASE WHEN obligation_status = 'Diutang' THEN amount ELSE 0 END), 0) as diutang")
            ->first();

        // ---------- Penggajian: total tabel vs yang disetujui/dibayar ----------
        $payrollStats = DB::table('payrolls')
            ->whereBetween('payroll_period', [$periodStart, $periodEnd])
            ->selectRaw('COUNT(*) as jumlah')
            ->selectRaw('COALESCE(SUM(net_salary), 0) as total')
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('Disetujui', 'Disetujui Direktur', 'Dibayar') THEN net_salary ELSE 0 END), 0) as disetujui")
            ->first();

        // ---------- Utang: WAJIB memakai filter periode yang sama dengan tabel ----------
        // Sebelumnya kartu menjumlahkan seluruh utang tanpa batas tanggal,
        // sehingga pada periode yang tidak memuat utang kartu tetap berisi
        // angka sementara tabelnya kosong.
        $moneyDebtStats = DB::table('money_debts')
            ->whereBetween('transaction_date', [$start, $end])
            ->selectRaw('COUNT(*) as jumlah')
            ->selectRaw('COALESCE(SUM(remaining_amount), 0) as sisa')
            ->first();
        $goodsDebtStats = DB::table('goods_debts')
            ->whereBetween('received_date', [$start, $end])
            ->selectRaw('COUNT(*) as jumlah')
            ->selectRaw('COALESCE(SUM(remaining_amount), 0) as sisa')
            ->first();
        // ---------- Pesanan: dasar kartu "Nilai Penjualan" ----------
        $orderStats = DB::table('orders')
            ->whereBetween('order_date', [$start, $end])
            ->selectRaw('COUNT(*) as jumlah')
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total')
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'Selesai' THEN 1 ELSE 0 END), 0) as selesai_jumlah")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'Selesai' THEN total_amount ELSE 0 END), 0) as selesai_nilai")
            ->first();

        // Laba/rugi memakai definisi resmi ProfitLossReportService agar kartu
        // surplus dan tab Laba/Rugi memakai rumus yang sama.
        $pl = $this->profitLossService->totals($start, $end);

        $summary = [
            // Nilai Ditagihkan (Invoice)
            'invoiced' => (float) $invoiceStats->total,
            'invoicedCount' => (int) $invoiceStats->jumlah,
            'invoicedDraftCount' => (int) $invoiceStats->draft_jumlah,
            'invoicedDraftValue' => (float) $invoiceStats->draft_nilai,
            'invoicedPaidCount' => (int) $invoiceStats->lunas_jumlah,
            'invoicedPaidValue' => (float) $invoiceStats->lunas_nilai,

            // Kas Diterima
            'received' => $received,
            'receivedCount' => (int) $paymentStats->jumlah,

            // Piutang Berjalan
            'receivable' => $receivable,
            'receivableCount' => $receivableCount,
            'receivableOverdue' => $receivableOverdue,

            // Sisa Utang
            'debts' => (float) $moneyDebtStats->sisa + (float) $goodsDebtStats->sisa,
            'debtMoneyCount' => (int) $moneyDebtStats->jumlah,
            'debtMoneyValue' => (float) $moneyDebtStats->sisa,
            'debtGoodsCount' => (int) $goodsDebtStats->jumlah,
            'debtGoodsValue' => (float) $goodsDebtStats->sisa,

            // Laba/Rugi Manajerial
            'revenue' => $pl['revenue'],
            'surplus' => $pl['surplus'],
            'plExpenses' => $pl['expenses'],
            'plPayroll' => $pl['payroll'],

            // Nilai Penjualan
            'orders' => (int) $orderStats->jumlah,
            'orderValue' => (float) $orderStats->total,
            'ordersDone' => (int) $orderStats->selesai_jumlah,
            'orderValueDone' => (float) $orderStats->selesai_nilai,

            // Pengeluaran: kartu = yang diakui sebagai biaya; total semua
            // status tetap disimpan untuk rincian di tabel ringkasan.
            'expenses' => (float) $expenseStats->diakui,
            'expensesCount' => (int) $expenseStats->jumlah,
            'expensesApproved' => (float) $expenseStats->diakui,
            'expensesAll' => (float) $expenseStats->total,
            'expensesOwed' => (float) $expenseStats->diutang,

            // Penggajian: kartu = yang disetujui/dibayar; total semua status
            // disimpan untuk rincian.
            'payroll' => (float) $payrollStats->disetujui,
            'payrollCount' => (int) $payrollStats->jumlah,
            'payrollApproved' => (float) $payrollStats->disetujui,
            'payrollAll' => (float) $payrollStats->total,

            'period' => $periodStart . ' s.d. ' . $periodEnd,
        ];

        return $this->summaryCardCache[$cacheKey] = $summary;
    }

    /** Satu kartu total untuk tab laporan: label, nilai tampil, catatan. */
    private function totalCard(string $label, string $display, string $note = ''): array
    {
        return ['label' => $label, 'display' => $display, 'note' => $note];
    }

    private function rupiah(float $value): string
    {
        return 'Rp ' . number_format($value, 0, ',', '.');
    }

    private function build(string $type, string $start, string $end): array
    {
        return match ($type) {
            'laba-rugi' => $this->profitLoss($start, $end),
            'penjualan' => $this->sales($start, $end),
            'penerimaan' => $this->receipts($start, $end),
            'piutang' => $this->receivables($start, $end),
            'pengeluaran' => $this->expenses($start, $end),
            'utang' => $this->debts($start, $end),
            'penggajian' => $this->payrolls($start, $end),
            'mitra' => $this->partners(),
            default => $this->overview($start, $end),
        };
    }

    private function profitLoss(string $start, string $end): array
    {
        return [
            'title' => 'Laporan Laba/Rugi Manajerial',
            'note' => 'Pendapatan dihitung dari pesanan berstatus Selesai; beban operasional dan penggajian diambil dari transaksi berstatus Disetujui atau Dibayar tanpa penghitungan ganda.',
            'columns' => [
                ['key' => 'kelompok', 'label' => 'Kelompok'],
                ['key' => 'komponen', 'label' => 'Komponen'],
                ['key' => 'nilai', 'label' => 'Nilai', 'money' => true],
            ],
            'rows' => $this->profitLossService->summaryRows($start, $end),
        ];
    }

    private function overview(string $start, string $end): array
    {
        // Tab "Ringkasan Manajemen" adalah RINCIAN dari delapan kartu di atas.
        // Semua angka diambil dari summary() — sumber yang sama dengan kartu —
        // jadi nilai kartu selalu muncul identik di tabel ini.
        $s = $this->summary($start, $end);

        // Nilai disimpan sebagai angka, bukan teks "Rp ...", supaya ekspor
        // CSV/Excel/PDF menerima angka asli dan kolom uang bisa diformat.
        // Tampilan layar tetap "Rp ..." karena kolom nilai bertanda money.
        $sub = fn (string $label, float $value, string $note = ''): array => [
            'komponen' => '└ ' . $label,
            'nilai' => $value,
            'penjelasan' => $note,
        ];

        $rows = [
            [
                'komponen' => 'Nilai Ditagihkan (Invoice)',
                'nilai' => $s['invoiced'],
                'penjelasan' => $s['invoicedCount'] . ' invoice terbit pada periode, tanpa yang dibatalkan.',
            ],
            $sub('Sudah lunas', $s['invoicedPaidValue'], $s['invoicedPaidCount'] . ' invoice.'),
            $sub('Masih Draft', $s['invoicedDraftValue'], $s['invoicedDraftCount'] . ' invoice, belum diterbitkan ke klien.'),
            $sub('Belum lunas (selain Draft)', $s['invoiced'] - $s['invoicedPaidValue'] - $s['invoicedDraftValue'], 'Menjadi piutang bila sudah diterbitkan.'),

            [
                'komponen' => 'Kas Diterima',
                'nilai' => $s['received'],
                'penjelasan' => $s['receivedCount'] . ' transaksi pembayaran (DP, cicilan, pelunasan).',
            ],

            [
                'komponen' => 'Piutang Berjalan',
                'nilai' => $s['receivable'],
                'penjelasan' => $s['receivableCount'] . ' invoice belum lunas dan sudah diterbitkan.',
            ],
            $sub('Lewat jatuh tempo', $s['receivableOverdue'], 'Bagian piutang yang tanggal jatuh temponya sudah lewat.'),

            [
                'komponen' => 'Sisa Utang',
                'nilai' => $s['debts'],
                'penjelasan' => $s['debtMoneyCount'] . ' utang uang + ' . $s['debtGoodsCount'] . ' utang barang pada periode.',
            ],
            $sub('Utang uang', $s['debtMoneyValue'], $s['debtMoneyCount'] . ' catatan.'),
            $sub('Utang barang', $s['debtGoodsValue'], $s['debtGoodsCount'] . ' catatan.'),

            [
                'komponen' => 'Laba/Rugi Manajerial',
                'nilai' => $s['surplus'],
                'penjelasan' => 'Pendapatan pesanan Selesai dikurangi beban operasional dan penggajian.',
            ],
            $sub('Pendapatan (pesanan Selesai)', $s['revenue']),
            $sub('Beban operasional', $s['plExpenses']),
            $sub('Penggajian', $s['plPayroll']),

            [
                'komponen' => 'Nilai Penjualan',
                'nilai' => $s['orderValue'],
                'penjelasan' => $s['orders'] . ' dokumen pesanan pada periode.',
            ],
            $sub('Pesanan Selesai', $s['orderValueDone'], $s['ordersDone'] . ' dokumen; belum tentu sudah dibayar.'),

            [
                'komponen' => 'Pengeluaran Diakui',
                'nilai' => $s['expenses'],
                'penjelasan' => 'Disetujui/dibayar pada periode, dari ' . $s['expensesCount'] . ' pengeluaran.',
            ],
            $sub('Total semua pengeluaran', $s['expensesAll'], 'Termasuk yang belum disetujui.'),
            $sub('Diutang (belum kas keluar)', $s['expensesOwed'], 'Lihat Laporan Utang.'),

            [
                'komponen' => 'Gaji Disetujui/Dibayar',
                'nilai' => $s['payroll'],
                'penjelasan' => 'Dari ' . $s['payrollCount'] . ' baris gaji periode ' . $s['period'] . '.',
            ],
            $sub('Total gaji semua status', $s['payrollAll'], 'Termasuk yang belum disetujui; disetujui belum berarti dibayar.'),
        ];

        return [
            'title' => 'Ringkasan Manajemen',
            'note' => 'Tabel ini adalah rincian delapan kartu di atas. Angkanya berasal dari sumber yang sama, memakai filter periode dan status yang sama dengan tab laporannya, sehingga kartu dan tabel tidak berbeda.',
            'columns' => [
                ['key' => 'komponen', 'label' => 'Komponen'],
                ['key' => 'nilai', 'label' => 'Nilai', 'money' => true],
                ['key' => 'penjelasan', 'label' => 'Penjelasan'],
            ],
            'rows' => $rows,
        ];
    }

    private function sales(string $start, string $end): array
    {
        $rows = DB::table('orders')
            ->join('clients', 'clients.id', '=', 'orders.client_id')
            ->whereBetween('orders.order_date', [$start, $end])
            ->select([
                'orders.order_number',
                'orders.order_date',
                'clients.company_name',
                'orders.description',
                'orders.total_amount',
                'orders.status',
            ])
            ->orderByDesc('orders.order_date')
            ->orderByDesc('orders.id')
            ->limit(300)
            ->get()
            ->map(fn ($row): array => [
                'nomor' => $row->order_number,
                'tanggal' => $row->order_date,
                'klien' => $row->company_name,
                'deskripsi' => $row->description,
                'total' => (float) $row->total_amount,
                'status' => $row->status,
            ])->all();

        // Total memakai summary() — sumber angka yang sama dengan kartu di atas,
        // jadi "Nilai Penjualan" pada kartu dan total tabel selalu identik.
        $s = $this->summary($start, $end);

        return [
            'title' => 'Laporan Penjualan / Pesanan',
            'note' => 'Nilai pesanan berasal dari total pesanan. Status "Selesai" belum tentu sudah dibayar; lihat Laporan Penerimaan dan Piutang untuk kas.',
            'columns' => [
                ['key' => 'nomor', 'label' => 'No. Pesanan'],
                ['key' => 'tanggal', 'label' => 'Tanggal'],
                ['key' => 'klien', 'label' => 'Klien'],
                ['key' => 'deskripsi', 'label' => 'Deskripsi'],
                ['key' => 'total', 'label' => 'Nilai Pesanan', 'money' => true],
                ['key' => 'status', 'label' => 'Status'],
            ],
            'rows' => $rows,
            'totals' => [
                $this->totalCard('Total Nilai Pesanan', $this->rupiah($s['orderValue']), 'Sama dengan kartu "Nilai Penjualan" di atas.'),
                $this->totalCard('Jumlah Pesanan', (string) $s['orders'], 'Dokumen pesanan pada periode.'),
                $this->totalCard('Nilai Pesanan Selesai', $this->rupiah($s['orderValueDone']), 'Status Selesai belum tentu sudah dibayar.'),
            ],
        ];
    }

    private function receipts(string $start, string $end): array
    {
        // Satu baris per transaksi pembayaran tercatat (bukan per invoice),
        // supaya DP dan cicilan tampil terpisah dengan nominal sebenarnya.
        $rows = DB::table('payments')
            ->join('invoices', 'invoices.id', '=', 'payments.invoice_id')
            ->join('clients', 'clients.id', '=', 'invoices.client_id')
            ->whereBetween('payments.payment_date', [$start, $end])
            ->select([
                'payments.payment_number',
                'payments.payment_date',
                'payments.amount',
                'payments.payment_method',
                'invoices.invoice_number',
                'invoices.issue_date',
                'clients.company_name',
            ])
            ->orderByDesc('payments.payment_date')
            ->orderByDesc('payments.id')
            ->limit(300)
            ->get()
            ->map(fn ($row): array => [
                'invoice' => $row->invoice_number,
                'pembayaran' => $row->payment_number,
                'terbit' => $row->issue_date,
                'klien' => $row->company_name,
                'dibayar' => $row->payment_date,
                'metode' => $row->payment_method ?? '—',
                'total' => (float) $row->amount,
            ])->all();

        $totals = DB::table('payments')
            ->whereBetween('payment_date', [$start, $end])
            ->selectRaw('COUNT(*) as jumlah, COALESCE(SUM(amount), 0) as total, COALESCE(AVG(amount), 0) as rata')
            ->first();

        // Kartu "Total Kas Diterima" memakai summary() agar identik dengan
        // kartu "Kas Diterima" di atas.
        $s = $this->summary($start, $end);

        return [
            'title' => 'Laporan Penerimaan Kas dari Invoice',
            'note' => 'Diambil dari tabel transaksi pembayaran invoice: setiap DP/cicilan/pelunasan tercatat sebagai satu baris dengan nominal sebenarnya.',
            'columns' => [
                ['key' => 'invoice', 'label' => 'No. Invoice'],
                ['key' => 'pembayaran', 'label' => 'No. Pembayaran'],
                ['key' => 'terbit', 'label' => 'Tanggal Terbit'],
                ['key' => 'klien', 'label' => 'Klien'],
                ['key' => 'dibayar', 'label' => 'Tanggal Bayar'],
                ['key' => 'metode', 'label' => 'Metode'],
                ['key' => 'total', 'label' => 'Nominal Diterima', 'money' => true],
            ],
            'rows' => $rows,
            'totals' => [
                $this->totalCard('Total Kas Diterima', $this->rupiah($s['received']), 'Sama dengan kartu "Kas Diterima" di atas.'),
                $this->totalCard('Jumlah Transaksi', (string) $s['receivedCount'], 'DP, cicilan, dan pelunasan.'),
                $this->totalCard('Rata-rata per Transaksi', $this->rupiah((float) $totals->rata), 'Total dibagi jumlah transaksi.'),
            ],
        ];
    }

    private function receivables(string $start, string $end): array
    {
        $rows = DB::table('invoices')
            ->join('clients', 'clients.id', '=', 'invoices.client_id')
            ->whereNotIn('invoices.status', ['Lunas', 'Terbayar', 'Dibatalkan', 'Draft'])
            ->whereBetween('invoices.issue_date', [$start, $end])
            ->select([
                'invoices.invoice_number',
                'invoices.issue_date',
                'invoices.due_date',
                'clients.company_name',
                'invoices.total_amount',
                'invoices.amount_paid',
                'invoices.status',
            ])
            ->orderBy('invoices.due_date')
            ->limit(300)
            ->get()
            ->map(function ($row): array {
                $age = $row->due_date ? now()->startOfDay()->diffInDays(\Carbon\Carbon::parse($row->due_date)->startOfDay(), false) : null;
                return [
                    'invoice' => $row->invoice_number,
                    'klien' => $row->company_name,
                    'terbit' => $row->issue_date,
                    'jatuh_tempo' => $row->due_date,
                    'umur' => $age === null ? '—' : ($age < 0 ? abs($age) . ' hari terlambat' : $age . ' hari lagi'),
                    'sisa' => (float) $row->total_amount - (float) $row->amount_paid,
                    'status' => $row->status,
                ];
            })->all();

        // Kartu total memakai summary() agar identik dengan kartu "Piutang
        // Berjalan" di atas (termasuk definisi lewat jatuh tempo).
        $s = $this->summary($start, $end);

        return [
            'title' => 'Laporan Piutang',
            'note' => 'Piutang berasal dari invoice yang belum lunas. Tidak ada tabel piutang terpisah agar saldo tidak ganda. Sisa = total invoice dikurangi pembayaran tercatat (kolom Terbayar). Invoice Draft tidak dihitung karena belum diterbitkan ke klien.',
            'columns' => [
                ['key' => 'invoice', 'label' => 'No. Invoice'],
                ['key' => 'klien', 'label' => 'Klien'],
                ['key' => 'terbit', 'label' => 'Terbit'],
                ['key' => 'jatuh_tempo', 'label' => 'Jatuh Tempo'],
                ['key' => 'umur', 'label' => 'Umur'],
                ['key' => 'sisa', 'label' => 'Sisa Piutang', 'money' => true],
                ['key' => 'status', 'label' => 'Status'],
            ],
            'rows' => $rows,
            'totals' => [
                $this->totalCard('Total Sisa Piutang', $this->rupiah($s['receivable']), 'Sama dengan kartu "Piutang Berjalan" di atas.'),
                $this->totalCard('Jumlah Invoice', (string) $s['receivableCount'], 'Invoice belum lunas.'),
                $this->totalCard('Piutang Terlambat', $this->rupiah($s['receivableOverdue']), 'Sisa piutang yang sudah lewat jatuh tempo.'),
            ],
        ];
    }

    private function expenses(string $start, string $end): array
    {
        $rows = DB::table('expenses')
            ->whereBetween('expense_date', [$start, $end])
            ->select([
                'expense_number', 'expense_date', 'category', 'description', 'recipient',
                'pic_name', 'amount', 'payment_method', 'obligation_status', 'status', 'payment_status',
            ])
            ->orderByDesc('expense_date')
            ->orderByDesc('id')
            ->limit(300)
            ->get()
            ->map(fn ($row): array => [
                'nomor' => $row->expense_number,
                'tanggal' => $row->expense_date,
                'kategori' => $row->category,
                'uraian' => $row->description,
                'penerima' => $row->recipient ?: '—',
                'penanggung_jawab' => $row->pic_name ?: '—',
                'nilai' => (float) $row->amount,
                'metode' => $row->payment_method ?: '—',
                'kewajiban' => $row->obligation_status ?: '—',
                'persetujuan' => $row->status,
                'pembayaran' => $row->payment_status ?: '—',
            ])->all();

        $totals = DB::table('expenses')
            ->whereBetween('expense_date', [$start, $end])
            ->selectRaw("COUNT(*) as jumlah, COALESCE(SUM(amount), 0) as total, COALESCE(SUM(CASE WHEN status IN ('Disetujui', 'Dibayar') THEN amount ELSE 0 END), 0) as diakui, COALESCE(SUM(CASE WHEN obligation_status = 'Diutang' THEN amount ELSE 0 END), 0) as diutang")
            ->first();

        return [
            'title' => 'Laporan Pengeluaran Perusahaan',
            'note' => 'Status persetujuan terpisah dari status pembayaran. Pengeluaran Diutang tidak dihitung sebagai kas keluar; lihat Laporan Utang.',
            'columns' => [
                ['key' => 'nomor', 'label' => 'No. Pengeluaran'],
                ['key' => 'tanggal', 'label' => 'Tanggal'],
                ['key' => 'kategori', 'label' => 'Kategori'],
                ['key' => 'uraian', 'label' => 'Uraian'],
                ['key' => 'penerima', 'label' => 'Penerima/Vendor'],
                ['key' => 'penanggung_jawab', 'label' => 'Penanggung Jawab'],
                ['key' => 'nilai', 'label' => 'Nilai', 'money' => true],
                ['key' => 'metode', 'label' => 'Metode'],
                ['key' => 'kewajiban', 'label' => 'Kewajiban'],
                ['key' => 'persetujuan', 'label' => 'Persetujuan'],
                ['key' => 'pembayaran', 'label' => 'Pembayaran'],
            ],
            'rows' => $rows,
            'totals' => [
                // Kartu pertama sengaja memakai angka yang sama dengan kartu
                // global "Pengeluaran Diakui" agar tidak ada dua definisi.
                $this->totalCard('Pengeluaran Diakui', $this->rupiah((float) $totals->diakui), 'Disetujui/dibayar — sama dengan kartu ringkasan.'),
                $this->totalCard('Total Pengeluaran', $this->rupiah((float) $totals->total), 'Seluruh pengeluaran pada periode, termasuk yang belum disetujui.'),
                $this->totalCard('Diutang', $this->rupiah((float) $totals->diutang), 'Belum kas keluar; lihat Laporan Utang.'),
            ],
        ];
    }

    private function debts(string $start, string $end): array
    {
        $money = DB::table('money_debts')
            ->whereBetween('transaction_date', [$start, $end])
            ->get()
            ->map(fn ($row): array => [
                'jenis' => 'Utang Uang',
                'nomor' => $row->debt_number,
                'pihak' => $row->creditor,
                'tanggal' => $row->transaction_date,
                'jatuh_tempo' => $row->due_date,
                'nilai' => (float) $row->principal,
                'dibayar' => (float) $row->paid_amount,
                'sisa' => (float) $row->remaining_amount,
                'status' => $row->status,
            ]);

        $goods = DB::table('goods_debts')
            ->whereBetween('received_date', [$start, $end])
            ->get()
            ->map(fn ($row): array => [
                'jenis' => 'Utang Barang',
                'nomor' => $row->debt_number,
                'pihak' => $row->supplier . ' · ' . $row->item_name,
                'tanggal' => $row->received_date,
                'jatuh_tempo' => $row->due_date,
                'nilai' => (float) $row->total_value,
                'dibayar' => (float) $row->paid_amount,
                'sisa' => (float) $row->remaining_amount,
                'status' => $row->payment_status,
            ]);

        $rows = $money->concat($goods)->sortByDesc('tanggal')->take(300)->values()->all();

        // Kartu total memakai summary() agar identik dengan kartu "Sisa Utang"
        // di atas — termasuk filter periode yang sama dengan tabel.
        $s = $this->summary($start, $end);

        $moneyTotals = DB::table('money_debts')
            ->whereBetween('transaction_date', [$start, $end])
            ->selectRaw('COUNT(*) as jumlah, COALESCE(SUM(principal), 0) as nilai, COALESCE(SUM(paid_amount), 0) as dibayar, COALESCE(SUM(remaining_amount), 0) as sisa')
            ->first();
        $goodsTotals = DB::table('goods_debts')
            ->whereBetween('received_date', [$start, $end])
            ->selectRaw('COUNT(*) as jumlah, COALESCE(SUM(total_value), 0) as nilai, COALESCE(SUM(paid_amount), 0) as dibayar, COALESCE(SUM(remaining_amount), 0) as sisa')
            ->first();

        return [
            'title' => 'Laporan Utang Uang & Utang Barang',
            'note' => 'Utang barang diterima tetapi belum dibayar dicatat sebagai kewajiban, bukan pengeluaran tunai. Setiap cicilan tersimpan pada tabel pembayaran terpisah.',
            'columns' => [
                ['key' => 'jenis', 'label' => 'Jenis'],
                ['key' => 'nomor', 'label' => 'No. Utang'],
                ['key' => 'pihak', 'label' => 'Kreditur/Pemasok'],
                ['key' => 'tanggal', 'label' => 'Tanggal'],
                ['key' => 'jatuh_tempo', 'label' => 'Jatuh Tempo'],
                ['key' => 'nilai', 'label' => 'Nilai', 'money' => true],
                ['key' => 'dibayar', 'label' => 'Dibayar', 'money' => true],
                ['key' => 'sisa', 'label' => 'Sisa', 'money' => true],
                ['key' => 'status', 'label' => 'Status'],
            ],
            'rows' => $rows,
            'totals' => [
                $this->totalCard('Total Sisa Utang', $this->rupiah($s['debts']), 'Sama dengan kartu "Sisa Utang" di atas.'),
                $this->totalCard('Total Nilai Utang', $this->rupiah((float) $moneyTotals->nilai + (float) $goodsTotals->nilai), 'Nilai awal utang uang + utang barang pada periode.'),
                $this->totalCard('Total Dibayar', $this->rupiah((float) $moneyTotals->dibayar + (float) $goodsTotals->dibayar), 'Cicilan yang sudah dibayar.'),
                $this->totalCard('Jumlah Utang', (string) ((int) $moneyTotals->jumlah + (int) $goodsTotals->jumlah), 'Catatan utang pada periode.'),
            ],
        ];
    }

    private function payrolls(string $start, string $end): array
    {
        $rows = DB::table('payrolls')
            ->join('employees', 'employees.id', '=', 'payrolls.employee_id')
            ->whereBetween('payrolls.payroll_period', [substr($start, 0, 7), substr($end, 0, 7)])
            ->select([
                'payrolls.payroll_period', 'employees.name', 'payrolls.basic_salary',
                'payrolls.allowance', 'payrolls.deduction', 'payrolls.net_salary',
                'payrolls.status', 'payrolls.paid_at',
            ])
            ->orderByDesc('payrolls.payroll_period')
            ->orderBy('employees.name')
            ->limit(300)
            ->get()
            ->map(fn ($row): array => [
                'periode' => $row->payroll_period,
                'karyawan' => $row->name,
                'pokok' => (float) $row->basic_salary,
                'tunjangan' => (float) $row->allowance,
                'potongan' => (float) $row->deduction,
                'bersih' => (float) $row->net_salary,
                'status' => $row->status,
                'dibayar' => $row->paid_at ?: '—',
            ])->all();

        $totals = DB::table('payrolls')
            ->whereBetween('payroll_period', [substr($start, 0, 7), substr($end, 0, 7)])
            ->selectRaw('COUNT(*) as jumlah, COALESCE(SUM(net_salary), 0) as bersih, COALESCE(SUM(basic_salary), 0) as pokok, COALESCE(SUM(allowance), 0) as tunjangan, COALESCE(SUM(deduction), 0) as potongan')
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('Disetujui', 'Disetujui Direktur', 'Dibayar') THEN net_salary ELSE 0 END), 0) as disetujui")
            ->first();

        return [
            'title' => 'Laporan Penggajian',
            'note' => 'Status Disetujui bukan bukti gaji sudah dibayar. Rincian komponen tunjangan/insentif per alasan belum tersedia.',
            'columns' => [
                ['key' => 'periode', 'label' => 'Periode'],
                ['key' => 'karyawan', 'label' => 'Karyawan'],
                ['key' => 'pokok', 'label' => 'Gaji Pokok', 'money' => true],
                ['key' => 'tunjangan', 'label' => 'Tunjangan', 'money' => true],
                ['key' => 'potongan', 'label' => 'Potongan', 'money' => true],
                ['key' => 'bersih', 'label' => 'Gaji Bersih', 'money' => true],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'dibayar', 'label' => 'Tanggal Dibayar'],
            ],
            'rows' => $rows,
            'totals' => [
                // Kartu pertama memakai angka yang sama dengan kartu global
                // "Gaji Disetujui/Dibayar" agar tidak ada dua definisi.
                $this->totalCard('Gaji Disetujui/Dibayar', $this->rupiah((float) $totals->disetujui), 'Sama dengan kartu ringkasan; status lain belum diakui.'),
                $this->totalCard('Total Gaji Bersih', $this->rupiah((float) $totals->bersih), 'Seluruh baris gaji pada periode, semua status.'),
                $this->totalCard('Total Gaji Pokok', $this->rupiah((float) $totals->pokok), 'Jumlah gaji pokok.'),
                $this->totalCard('Total Tunjangan', $this->rupiah((float) $totals->tunjangan), 'Jumlah tunjangan.'),
                $this->totalCard('Total Potongan', $this->rupiah((float) $totals->potongan), 'Jumlah potongan.'),
            ],
        ];
    }


    private function partners(): array
    {
        $rows = DB::table('partners')
            ->select(['name', 'type', 'contact_name', 'status', 'created_at'])
            ->orderBy('name')
            ->limit(300)
            ->get()
            ->map(fn ($row): array => [
                'nama' => $row->name,
                'bidang' => $row->type,
                'pic' => $row->contact_name ?: '—',
                'status' => $row->status,
                'terdaftar' => $row->created_at ? substr((string) $row->created_at, 0, 10) : '—',
            ])->all();

        $jumlah = (int) DB::table('partners')->count();
        $aktif = (int) DB::table('partners')->where('status', 'Aktif')->count();

        return [
            'title' => 'Laporan Mitra Kerja Sama',
            'note' => 'Diambil dari modul Mitra Kerja Sama. Data mitra tidak terikat periode laporan; yang tampil adalah seluruh mitra tercatat. Mitra tetap dibedakan dari klien, pemasok/vendor, dan kreditur.',
            'columns' => [
                ['key' => 'nama', 'label' => 'Nama Mitra'],
                ['key' => 'bidang', 'label' => 'Bidang Kerja Sama'],
                ['key' => 'pic', 'label' => 'PIC Internal'],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'terdaftar', 'label' => 'Terdaftar Sejak'],
            ],
            'rows' => $rows,
            'totals' => [
                $this->totalCard('Jumlah Mitra', (string) $jumlah, 'Mitra tercatat.'),
                $this->totalCard('Mitra Aktif', (string) $aktif, 'Mitra berstatus Aktif.'),
                $this->totalCard('Mitra Tidak Aktif', (string) ($jumlah - $aktif), 'Mitra berstatus selain Aktif.'),
            ],
        ];
    }
}