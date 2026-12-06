<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('expense_category_id')->nullable()->after('category')
                ->constrained('expense_categories')->nullOnDelete();
            $table->string('item_name', 180)->nullable()->after('category');
            $table->foreignId('requested_by')->nullable()->after('amount')
                ->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->after('requested_by')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->foreignId('paid_by')->nullable()->after('approved_at')
                ->constrained('users')->nullOnDelete();
            $table->date('paid_at')->nullable()->after('paid_by');
            $table->string('paid_account', 120)->nullable()->after('paid_at');
            $table->string('payment_reference', 120)->nullable()->after('paid_account');
            $table->text('payment_note')->nullable()->after('payment_reference');
            $table->string('obligation_status', 30)->default('Dibayar Langsung')->after('payment_method');
            $table->string('payment_status', 30)->default('Belum Dibayar')->after('obligation_status');
            $table->string('file_path')->nullable()->after('payment_note');
            $table->string('file_name')->nullable()->after('file_path');
            $table->string('file_mime')->nullable()->after('file_name');
            $table->unsignedBigInteger('file_size')->nullable()->after('file_mime');
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropColumn([
                'expense_category_id', 'item_name', 'requested_by', 'approved_by',
                'approved_at', 'paid_by', 'paid_at', 'paid_account', 'payment_reference',
                'payment_note', 'obligation_status', 'payment_status',
                'file_path', 'file_name', 'file_mime', 'file_size',
            ]);
        });
    }
};
