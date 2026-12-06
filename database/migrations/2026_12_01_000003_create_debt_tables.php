<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('money_debts', function (Blueprint $table) {
            $table->id();
            $table->string('debt_number', 60)->unique();
            $table->string('creditor', 180);
            $table->decimal('principal', 15, 2);
            $table->date('transaction_date');
            $table->date('due_date')->nullable();
            $table->text('purpose')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->decimal('remaining_amount', 15, 2)->default(0);
            $table->string('status', 30)->default('Belum Dibayar');
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->string('file_mime')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->timestamps();
        });

        Schema::create('goods_debts', function (Blueprint $table) {
            $table->id();
            $table->string('debt_number', 60)->unique();
            $table->string('supplier', 180);
            $table->string('item_name', 180);
            $table->string('specification', 180)->nullable();
            $table->string('unit', 30)->nullable();
            $table->decimal('quantity', 12, 2);
            $table->decimal('unit_price', 15, 2)->nullable();
            $table->decimal('total_value', 15, 2);
            $table->date('received_date');
            $table->date('due_date')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->decimal('remaining_amount', 15, 2)->default(0);
            $table->string('receipt_status', 30)->default('Diterima');
            $table->string('payment_status', 30)->default('Belum Dibayar');
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->string('file_mime')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->timestamps();
        });

        Schema::create('debt_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('money_debt_id')->nullable()->constrained('money_debts')->nullOnDelete();
            $table->foreignId('goods_debt_id')->nullable()->constrained('goods_debts')->nullOnDelete();
            $table->decimal('amount', 15, 2);
            $table->date('payment_date');
            $table->string('method', 20);
            $table->string('reference', 120)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->string('file_mime')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->timestamps();
            $table->index(['money_debt_id', 'goods_debt_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('debt_payments');
        Schema::dropIfExists('goods_debts');
        Schema::dropIfExists('money_debts');
    }
};
