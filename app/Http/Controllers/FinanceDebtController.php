<?php

namespace App\Http\Controllers;

use App\Services\DebtPaymentService;
use App\Support\MenuAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class FinanceDebtController extends Controller
{
    private const MODULES = [
        'money_debts' => [
            'table' => 'money_debts',
            'status' => 'status',
            'label' => 'Utang Uang',
            'foreign_key' => 'money_debt_id',
        ],
        'goods_debts' => [
            'table' => 'goods_debts',
            'status' => 'payment_status',
            'label' => 'Utang Barang',
            'foreign_key' => 'goods_debt_id',
        ],
    ];

    private function config(string $module): array
    {
        abort_unless(isset(self::MODULES[$module]), 404);
        $d = config("simlji.$module");
        abort_unless($d, 404);
        abort_unless(auth()->user()->hasRole(['finance', 'super_admin']), 403, 'Anda tidak berwenang mencatat pembayaran utang.');
        abort_unless(MenuAccess::allowsAction(auth()->user(), $module, 'pay'), 403, 'Anda tidak memiliki izin tindakan pembayaran utang pada menu ini.');

        return $d;
    }

    private function row(string $module, int $id): object
    {
        $row = DB::table(self::MODULES[$module]['table'])->where('id', $id)->first();
        abort_unless($row, 404);

        return $row;
    }

    public function createPayment(string $module, int $id)
    {
        $d = $this->config($module);
        $info = self::MODULES[$module];
        $row = $this->row($module, $id);
        abort_if((float) $row->remaining_amount <= 0, 409, 'Utang sudah lunas.');
        abort_if($row->{$info['status']} === 'Dibatalkan', 409, 'Utang dibatalkan tidak dapat dibayar.');

        return view('debts.payment', compact('module', 'd', 'row', 'info'));
    }

    public function storePayment(Request $request, string $module, int $id)
    {
        $this->config($module);
        $info = self::MODULES[$module];
        $row = $this->row($module, $id);
        $remaining = round((float) $row->remaining_amount, 2);

        abort_if($remaining <= 0, 409, 'Utang sudah lunas.');
        abort_if($row->{$info['status']} === 'Dibatalkan', 409, 'Utang dibatalkan tidak dapat dibayar.');

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:' . $remaining],
            'payment_date' => ['required', 'date'],
            'method' => ['required', 'in:Tunai,Transfer'],
            'reference' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);

        $path = null;
        if (isset($data['attachment']) && $data['attachment'] instanceof \Illuminate\Http\UploadedFile) {
            $path = $data['attachment']->store('debts', 'local');
        }

        // Seluruh aturan saldo, status, dan audit ada di DebtPaymentService.
        // Jalur manual memakai strict=true agar validasi max:$remaining tetap berlaku.
        DB::transaction(function () use ($module, $id, $data, $path, $row): void {
            app(DebtPaymentService::class)->record($module, $id, [
                'amount' => (float) $data['amount'],
                'payment_date' => $data['payment_date'],
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'note' => $data['note'] ?? null,
                'recorded_by' => auth()->id(),
                'file_path' => $path,
                'file_name' => $path ? $data['attachment']->getClientOriginalName() : null,
                'file_mime' => $path ? $data['attachment']->getMimeType() : null,
                'file_size' => $path ? $data['attachment']->getSize() : null,
            ], [
                'row' => $row,
                'before' => (array) $row,
                'strict' => true,
                'source' => 'manual',
                'audit_module' => $module,
            ]);
        });

        // Halaman daftar utang lama sudah tidak ada; selalu kembali ke Pusat Utang
        // dengan filter jenis yang sesuai agar pengguna tidak kehilangan konteks.
        $redirectUrl = route('debts.index', ['jenis' => $module]);

        return redirect($redirectUrl)
            ->with('success', 'Pembayaran ' . strtolower($info['label']) . ' berhasil dicatat.');
    }

    public function downloadProof(int $payment)
    {
        abort_unless(auth()->user()->hasRole(['finance', 'super_admin']), 403, 'Anda tidak berwenang mengunduh bukti pembayaran.');
        $row = DB::table('debt_payments')->where('id', $payment)->first();
        abort_unless($row && $row->file_path && Storage::disk('local')->exists($row->file_path), 404);
        if (! ($row->money_debt_id || $row->goods_debt_id)) {
            abort(404);
        }
        $module = $row->money_debt_id ? 'money_debts' : 'goods_debts';
        abort_unless(MenuAccess::allowsAction(auth()->user(), $module, 'download'), 403, 'Anda tidak memiliki izin mengunduh bukti pembayaran utang.');

        return Storage::disk('local')->download($row->file_path, $row->file_name ?: basename($row->file_path));
    }
}
