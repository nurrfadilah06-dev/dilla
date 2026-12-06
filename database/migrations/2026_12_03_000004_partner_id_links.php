<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['orders', 'contracts', 'payments', 'expenses'] as $table) {
            Schema::table($table, function (Blueprint $t): void {
                $t->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['orders', 'contracts', 'payments', 'expenses'] as $table) {
            Schema::table($table, function (Blueprint $t): void {
                $t->dropForeign(['partner_id']);
                $t->dropColumn('partner_id');
            });
        }
    }
};
