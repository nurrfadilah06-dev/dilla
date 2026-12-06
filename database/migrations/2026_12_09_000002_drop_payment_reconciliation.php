<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menghapus fitur rekonsiliasi pembayaran manual.
 *
 * Fitur ini hanya berupa penanda audit (centang/batal centang) tanpa efek
 * pada saldo, status invoice, piutang, atau laporan. Karena tidak ada
 * pemilik proses yang jelas dan tidak dipakai pada alur kerja, fitur beserta
 * kolomnya dihapus agar tidak menimbulkan pertanyaan.
 *
 * Sisa tagihan dan piutang TIDAK pernah bergantung pada kolom ini, sehingga
 * penghapusan tidak mengubah angka apa pun.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropForeign(['reconciled_by']);
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->dropColumn(['reconciled', 'reconciled_at', 'reconciled_by']);
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->boolean('reconciled')->default(false);
            $table->timestamp('reconciled_at')->nullable();
            $table->foreignId('reconciled_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }
};
