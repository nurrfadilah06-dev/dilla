<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ---------- A. Kode klien otomatis ----------
        // client_code tetap unik; pembuatan dilakukan sistem (read-only di UI).

        // ---------- B. Pesanan multi-produk + durasi + progres + skema ----------
        Schema::table('orders', function (Blueprint $t): void {
            $t->date('start_date')->nullable()->after('order_date');
            $t->date('target_end_date')->nullable()->after('start_date');
            $t->date('actual_end_date')->nullable()->after('target_end_date');
            $t->unsignedTinyInteger('progress')->default(0)->after('status');
            $t->string('payment_scheme', 20)->default('Tunai');
            $t->string('payment_terms', 100)->nullable();
            $t->decimal('dp_amount', 15, 2)->default(0);
            $t->decimal('dp_percent', 5, 2)->default(0);
            $t->decimal('order_discount', 15, 2)->default(0);
            $t->decimal('tax_rate', 5, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->decimal('additional_fee', 15, 2)->default(0);
        });

        Schema::table('order_items', function (Blueprint $t): void {
            $t->string('item_type', 20)->default('Produk')->after('product_name');
            $t->text('description')->nullable()->after('unit');
            $t->decimal('discount', 15, 2)->default(0)->after('unit_price');
        });

        Schema::create('order_status_history', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->string('from_status')->nullable();
            $t->string('to_status');
            $t->unsignedTinyInteger('progress')->nullable();
            $t->text('note')->nullable();
            $t->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('changed_at');
            $t->timestamps();
        });

        // ---------- Lampiran (banyak file, privat, metadata lengkap) ----------
        Schema::create('attachments', function (Blueprint $t): void {
            $t->id();
            $t->string('attachable_type'); // orders|contracts|partners|invoices|kontrak...
            $t->unsignedBigInteger('attachable_id');
            $t->string('disk')->default('local');
            $t->string('path');
            $t->string('original_name');
            $t->string('mime', 150)->nullable();
            $t->unsignedBigInteger('size')->default(0);
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('category', 50)->nullable();
            $t->text('note')->nullable();
            $t->timestamps();
            $t->index(['attachable_type', 'attachable_id']);
        });

        // ---------- C. Skema pembayaran pada invoice ----------
        Schema::table('invoices', function (Blueprint $t): void {
            $t->string('payment_scheme', 20)->default('Tunai');
            $t->string('payment_terms', 100)->nullable();
            $t->decimal('dp_amount', 15, 2)->default(0);
        });

        Schema::create('invoice_items', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_item_id')->nullable();
            $t->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $t->string('item_type', 20)->default('Produk');
            $t->string('product_name', 180);
            $t->text('description')->nullable();
            $t->string('unit', 30)->nullable();
            $t->decimal('quantity', 12, 3)->default(1);
            $t->decimal('unit_price', 15, 2)->default(0);
            $t->decimal('discount', 15, 2)->default(0);
            $t->decimal('total', 15, 2)->default(0);
            $t->timestamps();
        });

        // ---------- D. Transaksi pembayaran ----------
        Schema::table('payments', function (Blueprint $t): void {
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('payment_type', 20)->default('Cicilan'); // DP|Cicilan|Pelunasan
            $t->boolean('is_dp')->default(false);
        });

        // ---------- E. Piutang: riwayat tindak lanjut penagihan ----------
        Schema::create('collection_followups', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->timestamp('contacted_at');
            $t->string('contact_method', 50)->nullable(); // Telepon|Email|WhatsApp|Surat|Kunjungan
            $t->foreignId('officer_id')->nullable()->constrained('users')->nullOnDelete(); // petugas
            $t->string('officer_name')->nullable();
            $t->string('contact_person')->nullable();
            $t->text('result')->nullable();
            $t->text('note')->nullable();
            $t->timestamp('next_action_at')->nullable();
            $t->text('next_action_note')->nullable();
            $t->string('status_penagihan', 50)->nullable(); // Menunggu|Dihubungi|Janji Bayar|Terlambat|Lunas
            $t->timestamps();
        });

        // ---------- F. Mitra Kerja Sama ----------
        Schema::table('partners', function (Blueprint $t): void {
            $t->string('partner_name')->nullable()->after('name'); // alias; name tetap
            $t->date('start_date')->nullable();
            $t->date('end_date')->nullable();
            $t->string('internal_pic')->nullable(); // PIC internal PT LJI
            $t->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete(); // relasi Mitra<->Klien terkontrol
            $t->boolean('is_vendor')->default(false); // dipisah dari pemasok/vendor
            $t->boolean('is_creditor')->default(false); // dipisah dari pihak pemberi pinjaman/kreditur
        });

        Schema::create('partner_status_history', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $t->string('from_status')->nullable();
            $t->string('to_status');
            $t->text('reason')->nullable();
            $t->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('changed_at');
            $t->timestamps();
        });

        Schema::create('partner_followups', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $t->timestamp('contacted_at')->nullable();
            $t->string('contact_method', 50)->nullable();
            $t->foreignId('officer_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('officer_name')->nullable();
            $t->string('contact_person')->nullable();
            $t->text('note')->nullable();
            $t->text('result')->nullable();
            $t->timestamp('next_action_at')->nullable();
            $t->text('next_action_note')->nullable();
            $t->timestamps();
        });

        // ---------- Status invoice baru ----------
        // Migrasi nilai lama Terbayar -> Lunas.
        DB::table('invoices')->where('status', 'Terbayar')->update(['status' => 'Lunas']);
    }

    public function down(): void
    {
        DB::table('invoices')->where('status', 'Lunas')->update(['status' => 'Terbayar']);

        Schema::dropIfExists('partner_followups');
        Schema::dropIfExists('partner_status_history');
        Schema::table('partners', function (Blueprint $t): void {
            $t->dropForeign(['client_id']);
            $t->dropColumn(['start_date', 'end_date', 'internal_pic', 'client_id', 'is_vendor', 'is_creditor', 'partner_name']); // notes tidak dihapus
        });

        Schema::dropIfExists('collection_followups');
        Schema::table('payments', function (Blueprint $t): void {
            $t->dropForeign(['recorded_by']);
            $t->dropColumn(['recorded_by', 'payment_type', 'is_dp']);
        });
        Schema::dropIfExists('invoice_items');
        Schema::table('invoices', function (Blueprint $t): void {
            $t->dropColumn(['payment_scheme', 'payment_terms', 'dp_amount']);
        });

        Schema::dropIfExists('attachments');
        Schema::dropIfExists('order_status_history');
        Schema::table('order_items', function (Blueprint $t): void {
            $t->dropColumn(['item_type', 'description', 'discount']);
        });
        Schema::table('orders', function (Blueprint $t): void {
            $t->dropColumn(['start_date', 'target_end_date', 'actual_end_date', 'progress', 'payment_scheme', 'payment_terms', 'dp_amount', 'dp_percent', 'order_discount', 'tax_rate', 'tax_amount', 'additional_fee']);
        });
    }
};
