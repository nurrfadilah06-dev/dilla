<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Hapus modul Kreditur -> ganti nama Utang. Data sama; slug/tabel `utang`.
return new class extends Migration
{
    public function up(): void
    {
        // lepas FK expenses.creditor_id sebelum rename
        if (Schema::hasColumn('expenses', 'creditor_id')) {
            try {
                Schema::table('expenses', function (Blueprint $t): void { $t->dropForeign(['creditor_id']); });
            } catch (\Throwable $e) {}
        }

        if (Schema::hasTable('creditors') && ! Schema::hasTable('utang')) {
            Schema::rename('creditors', 'utang');
        }

        if (Schema::hasColumn('expenses', 'creditor_id')) {
            Schema::table('expenses', function (Blueprint $t): void {
                $t->foreign('creditor_id')->references('id')->on('utang')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('expenses', 'creditor_id')) {
            try { Schema::table('expenses', function (Blueprint $t): void { $t->dropForeign(['creditor_id']); }); } catch (\Throwable $e) {}
        }
        if (Schema::hasTable('utang') && ! Schema::hasTable('creditors')) {
            Schema::rename('utang', 'creditors');
        }
        if (Schema::hasColumn('expenses', 'creditor_id')) {
            Schema::table('expenses', function (Blueprint $t): void {
                $t->foreign('creditor_id')->references('id')->on('creditors')->nullOnDelete();
            });
        }
    }
};
