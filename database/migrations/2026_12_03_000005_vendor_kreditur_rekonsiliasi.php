<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pemasok / Vendor (terpisah dari Mitra Kerja Sama & Klien; opsional ditautkan ke mitra).
        Schema::create('vendors', function (Blueprint $t): void {
            $t->id();
            $t->string('vendor_code', 40)->unique();
            $t->string('name', 180);
            $t->string('type', 60)->nullable();
            $t->string('contact_name')->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('email')->nullable();
            $t->text('address')->nullable();
            $t->string('bank_name')->nullable();
            $t->string('bank_account')->nullable();
            $t->string('status')->default('Aktif');
            $t->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        // Kreditur / Pihak pemberi pinjaman (terpisah; opsional ditautkan ke mitra).
        Schema::create('creditors', function (Blueprint $t): void {
            $t->id();
            $t->string('creditor_code', 40)->unique();
            $t->string('name', 180);
            $t->string('type', 60)->nullable();
            $t->string('contact_name')->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('email')->nullable();
            $t->text('address')->nullable();
            $t->string('bank_name')->nullable();
            $t->string('bank_account')->nullable();
            $t->decimal('credit_limit', 15, 2)->default(0);
            $t->decimal('due_amount', 15, 2)->default(0);
            $t->string('status')->default('Aktif');
            $t->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        // Rekonsiliasi bank: mutasi bank + pencocokan ke pembayaran.
        Schema::create('bank_statements', function (Blueprint $t): void {
            $t->id();
            $t->string('account_name')->nullable();
            $t->string('txn_id')->nullable();
            $t->date('txn_date');
            $t->decimal('amount', 15, 2);
            $t->string('direction', 10)->default('in'); // in|out
            $t->string('description')->nullable();
            $t->string('counterparty')->nullable();
            $t->string('reference')->nullable();
            $t->boolean('matched')->default(false);
            $t->foreignId('matched_payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $t->timestamp('matched_at')->nullable();
            $t->foreignId('matched_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['txn_date', 'amount']);
        });

        // vendor/kreditur links pada transaksi
        Schema::table('expenses', function (Blueprint $t): void {
            $t->foreignId('vendor_id')->nullable()->constrained('vendors')->nullOnDelete();
            $t->foreignId('creditor_id')->nullable()->constrained('creditors')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $t): void {
            $t->dropForeign(['vendor_id']); $t->dropForeign(['creditor_id']);
            $t->dropColumn(['vendor_id', 'creditor_id']);
        });
        Schema::dropIfExists('bank_statements');
        Schema::dropIfExists('creditors');
        Schema::dropIfExists('vendors');
    }
};
