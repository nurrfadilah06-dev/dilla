<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Hapus fitur Pemasok/Vendor + Rekonsiliasi Bank.
// TIDAK menghapus payments.reconciled* (rekonsiliasi pembayaran manual tetap ada)
// dan TIDAK menghapus creditors/kreditur.
return new class extends Migration
{
    public function up(): void
    {
        // lepas kolom vendor_id pada pengeluaran
        if (Schema::hasColumn('expenses', 'vendor_id')) {
            Schema::table('expenses', function (Blueprint $t): void {
                try { $t->dropForeign(['vendor_id']); } catch (\Throwable $e) {}
                $t->dropColumn('vendor_id');
            });
        }

        // hapus rekonsiliasi bank
        Schema::dropIfExists('bank_statements');

        // hapus pemasok/vendor
        Schema::dropIfExists('vendors');
    }

    public function down(): void
    {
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

        Schema::create('bank_statements', function (Blueprint $t): void {
            $t->id();
            $t->string('account_name')->nullable();
            $t->string('txn_id')->nullable();
            $t->date('txn_date');
            $t->decimal('amount', 15, 2);
            $t->string('direction', 10)->default('in');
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

        Schema::table('expenses', function (Blueprint $t): void {
            $t->foreignId('vendor_id')->nullable()->constrained('vendors')->nullOnDelete();
        });
    }
};
