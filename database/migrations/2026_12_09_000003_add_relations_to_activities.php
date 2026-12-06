<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table): void {
            $table->foreignId('order_id')->nullable()->after('employee_id')
                ->constrained('orders')->nullOnDelete();
            $table->foreignId('system_design_id')->nullable()->after('order_id')
                ->constrained('system_designs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table): void {
            $table->dropForeign(['order_id']);
            $table->dropForeign(['system_design_id']);
            $table->dropColumn(['order_id', 'system_design_id']);
        });
    }
};
