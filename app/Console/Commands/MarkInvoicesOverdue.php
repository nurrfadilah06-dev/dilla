<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MarkInvoicesOverdue extends Command
{
    protected $signature = 'invoices:mark-overdue';
    protected $description = 'Tandai invoice yang melewati jatuh tempo & belum lunas sebagai Jatuh Tempo';

    public function handle(): int
    {
        $today = now()->toDateString();

        $affected = DB::table('invoices')
            ->whereNotNull('due_date')
            ->where('due_date', '<', $today)
            ->whereNotIn('status', ['Dibatalkan', 'Draft', 'Lunas', 'Terbayar', 'Jatuh Tempo'])
            ->whereRaw('(total_amount - amount_paid) > 0.005')
            ->update(['status' => 'Jatuh Tempo', 'updated_at' => now()]);

        $this->info("Invoice jatuh tempo ditandai: {$affected}.");

        return self::SUCCESS;
    }
}
