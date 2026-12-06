<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $t): void {
            $t->integer('duration_days')->nullable()->after('actual_end_date');
        });

        Schema::table('payments', function (Blueprint $t): void {
            $t->boolean('reconciled')->default(false);
            $t->timestamp('reconciled_at')->nullable();
            $t->foreignId('reconciled_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $t): void {
            $t->dropColumn('duration_days');
        });
        Schema::table('payments', function (Blueprint $t): void {
            $t->dropForeign(['reconciled_by']);
            $t->dropColumn(['reconciled', 'reconciled_at', 'reconciled_by']);
        });
    }
};
