<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->string('recipient', 180)->nullable()->after('item_name');
            $table->string('pic_name', 180)->nullable()->after('recipient');
            $table->string('debt_module', 30)->nullable()->after('payment_status');
            $table->unsignedBigInteger('debt_id')->nullable()->after('debt_module');
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropColumn(['recipient', 'pic_name', 'debt_module', 'debt_id']);
        });
    }
};
