<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Satu tempat untuk pencatatan pembayaran utang.
 *
 * Dipakai oleh:
 * - FinanceDebtController::storePayment() (pembayaran manual oleh Finance)
 * - ModuleController::recordDebtPaymentFromExpense() (pembayaran otomatis saat expense dibayar)
 *
 * Sebelumnya kedua controller menulis debt_payments, mengubah saldo, dan membuat
 * audit secara terpisah. Sekarang aturan saldo/status/audit hanya ada di sini.
 */
class DebtPaymentService
{
    private const MODULES = [
        'money_debts' => [
            'table' => 'money_debts',
            'status' => 'status',
            'foreign_key' => 'money_debt_id',
            'label' => 'Utang Uang',
        ],
        'goods_debts' => [
            'table' => 'goods_debts',
            'status' => 'payment_status',
            'foreign_key' => 'goods_debt_id',
            'label' => 'Utang Barang',
        ],
    ];

    public function definition(string $module): array
    {
        abort_unless(isset(self::MODULES[$module]), 404);

        return self::MODULES[$module];
    }

    /**
     * Catat satu pembayaran utang.
     *
     * @param array $payment amount, payment_date, method, reference, note, recorded_by,
     *                       file_path, file_name, file_mime, file_size
     * @param array $options row (object, opsional), before (array|null), strict (bool),
     *                       source (string), audit_module (string)
     * @return array{amount: float, paid_amount: float, remaining_amount: float}
     */
    public function record(string $module, int $id, array $payment, array $options = []): array
    {
        $info = $this->definition($module);
        $row = $options['row'] ?? DB::table($info['table'])->where('id', $id)->first();
        abort_unless($row, 404, 'Catatan utang tidak ditemukan.');

        $remaining = round((float) $row->remaining_amount, 2);
        abort_if($remaining <= 0, 409, 'Utang sudah lunas.');

        $requested = round((float) ($payment['amount'] ?? 0), 2);
        abort_if($requested <= 0, 422, 'Nominal pembayaran harus lebih dari nol.');

        $strict = (bool) ($options['strict'] ?? false);
        abort_if($strict && $requested > $remaining, 422, 'Nominal pembayaran melebihi sisa utang.');

        // Jalur otomatis (dari pengeluaran) membatasi nominal ke sisa utang;
        // jalur manual sudah divalidasi ketat oleh controller pemanggil.
        $amount = $strict ? $requested : min($remaining, $requested);
        $paid = round((float) $row->paid_amount + $amount, 2);
        $rest = round($remaining - $amount, 2);

        $record = [
            $info['foreign_key'] => $id,
            'amount' => $amount,
            'payment_date' => $payment['payment_date'] ?? now()->toDateString(),
            'method' => $payment['method'] ?? 'Transfer',
            'reference' => $payment['reference'] ?? null,
            'note' => $payment['note'] ?? null,
            'recorded_by' => $payment['recorded_by'] ?? auth()->id(),
            'created_at' => now(),
            'updated_at' => now(),
        ];

        foreach (['file_path', 'file_name', 'file_mime', 'file_size'] as $field) {
            if (array_key_exists($field, $payment)) {
                $record[$field] = $payment[$field];
            }
        }

        $update = [
            'paid_amount' => $paid,
            'remaining_amount' => $rest,
            $info['status'] => $rest <= 0 ? 'Lunas' : 'Dibayar Sebagian',
        ];

        $after = $update + [
            'last_payment' => [
                'amount' => $amount,
                'payment_date' => $record['payment_date'],
                'method' => $record['method'],
            ],
            'source' => $options['source'] ?? 'manual',
        ];

        DB::table('debt_payments')->insert($record);
        DB::table($info['table'])->where('id', $id)->update($update + ['updated_at' => now()]);
        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'module' => $options['audit_module'] ?? $module,
            'action' => 'payment_recorded',
            'record_id' => $id,
            'before_data' => isset($options['before']) ? json_encode($options['before']) : null,
            'after_data' => json_encode($after),
            'ip_address' => request()->ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'amount' => $amount,
            'paid_amount' => $paid,
            'remaining_amount' => $rest,
        ];
    }
}
