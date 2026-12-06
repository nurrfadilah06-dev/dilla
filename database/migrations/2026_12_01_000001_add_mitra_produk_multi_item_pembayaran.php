<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Mitra Kerja Sama (entitas terpisah dari Data Klien).
        Schema::create('partners', function (Blueprint $t): void {
            $t->id();
            $t->string('partner_code', 30)->unique();
            $t->string('name', 180);
            $t->string('type', 50)->default('Kerja Sama');
            $t->string('contact_name')->nullable();
            $t->string('email')->nullable();
            $t->string('phone', 30)->nullable();
            $t->text('address')->nullable();
            $t->string('npwp', 50)->nullable();
            $t->string('status')->default('Aktif');
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        // Master Produk untuk pesanan multi-produk.
        Schema::create('products', function (Blueprint $t): void {
            $t->id();
            $t->string('product_code', 40)->unique();
            $t->string('name', 180);
            $t->string('category', 100)->nullable();
            $t->string('unit', 30)->default('Pcs');
            $t->decimal('price', 15, 2)->default(0);
            $t->string('status')->default('Aktif');
            $t->text('description')->nullable();
            $t->timestamps();
        });

        // Item (multi-produk) per pesanan.
        Schema::create('order_items', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $t->string('product_name', 180);
            $t->string('unit', 30)->nullable();
            $t->decimal('quantity', 12, 3)->default(1);
            $t->decimal('unit_price', 15, 2)->default(0);
            $t->decimal('total', 15, 2)->default(0);
            $t->timestamps();
        });

        // Transaksi Pembayaran per invoice (mendukung pembayaran parsial).
        Schema::create('payments', function (Blueprint $t): void {
            $t->id();
            $t->string('payment_number', 60)->unique();
            $t->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $t->date('payment_date');
            $t->decimal('amount', 15, 2);
            $t->string('payment_method', 30)->nullable();
            $t->string('reference', 150)->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        // Saldo terbayar invoice untuk piutang.
        Schema::table('invoices', function (Blueprint $t): void {
            $t->decimal('amount_paid', 15, 2)->default(0)->after('total_amount');
        });

        // Backfill item pesanan dari data pesanan single-produk yang sudah ada.
        $orders = DB::table('orders')->get();
        $now = now();
        foreach ($orders as $order) {
            $qty = (float) $order->quantity;
            $price = (float) $order->unit_price;
            $total = (float) $order->total_amount;
            DB::table('order_items')->insert([
                'order_id' => $order->id,
                'product_id' => null,
                'product_name' => $order->description !== '' ? \Illuminate\Support\Str::limit((string) $order->description, 180, '') : 'Item pesanan',
                'unit' => null,
                'quantity' => $qty > 0 ? $qty : 1,
                'unit_price' => $price,
                'total' => round($total, 2),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Backfill saldo invoice (belum ada pembayaran tercatat).
        DB::table('invoices')->update(['amount_paid' => 0]);
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $t): void {
            $t->dropColumn('amount_paid');
        });
        Schema::dropIfExists('payments');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('products');
        Schema::dropIfExists('partners');
    }
};
