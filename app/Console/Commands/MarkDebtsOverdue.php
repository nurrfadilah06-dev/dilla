<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Tandai utang (uang dan barang) yang melewati tanggal jatuh tempo dan
 * masih bersisa sebagai Jatuh Tempo, tanpa mengandalkan status manual.
 * Dijalankan harian bersama invoices:mark-overdue.
 */
class MarkDebtsOverdue extends Command
{
    protected $signature = 'debts:mark-overdue';
    protected $description = 'Tandai utang uang dan barang yang melewati jatuh tempo & masih bersisa sebagai Jatuh Tempo';

    public function handle(): int
    {
        $today = now()->toDateString();

        $money = DB::table('money_debts')
            ->whereNotNull('due_date')
            ->where('due_date', '<', $today)
            ->whereNotIn('status', ['Lunas', 'Dibatalkan', 'Jatuh Tempo'])
            ->whereRaw('remaining_amount > 0.005')
            ->update(['status' => 'Jatuh Tempo', 'updated_at' => now()]);

        $goods = DB::table('goods_debts')
            ->whereNotNull('due_date')
            ->where('due_date', '<', $today)
            ->whereNotIn('payment_status', ['Lunas', 'Dibatalkan', 'Jatuh Tempo'])
            ->whereRaw('remaining_amount > 0.005')
            ->update(['payment_status' => 'Jatuh Tempo', 'updated_at' => now()]);

        $this->info("Utang uang jatuh tempo ditandai: {$money}; utang barang jatuh tempo ditandai: {$goods}.");

        return self::SUCCESS;
    }
}
