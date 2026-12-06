<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payrolls', function (Blueprint $table) {
            $table->decimal('gross_salary', 15, 2)->nullable();
            $table->decimal('total_incentive', 15, 2)->notNull()->default(0);
            $table->char('currency', 3)->notNull()->default('IDR');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('approval_note')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('payment_method', 30)->nullable();
            $table->string('payment_reference', 80)->nullable();
            $table->text('return_note')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->index(['status', 'payroll_period']);
        });

        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_id')->constrained('payrolls')->cascadeOnDelete();
            $table->string('component_type', 20);
            $table->string('code', 40);
            $table->string('name', 120);
            $table->decimal('amount', 15, 2)->notNull()->default(0);
            $table->text('note')->nullable();
            $table->string('period', 7)->nullable();
            $table->unsignedSmallInteger('sort_order')->notNull()->default(0);
            $table->timestamps();
            $table->unique(['payroll_id', 'code']);
            $table->index(['payroll_id', 'component_type']);
        });

        Schema::create('payroll_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_id')->constrained('payrolls')->cascadeOnDelete();
            $table->string('stage', 20);
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision', 12);
            $table->text('note')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['payroll_id', 'stage']);
        });

        // Backfill aman: tidak mengubah nilai lama, hanya mengisi kolom baru.
        DB::table('payrolls')->orderBy('id')->chunkById(100, function ($payrolls) {
            foreach ($payrolls as $payroll) {
                $allowance = (float) ($payroll->allowance ?? 0);
                $deduction = (float) ($payroll->deduction ?? 0);
                $basic = (float) ($payroll->basic_salary ?? 0);

                DB::table('payrolls')->where('id', $payroll->id)->update([
                    'gross_salary' => round($basic + $allowance, 2),
                    'total_incentive' => 0,
                    'currency' => config('tim1.payroll.currency', 'IDR'),
                ]);

                $hasItems = DB::table('payroll_items')->where('payroll_id', $payroll->id)->exists();
                if ($hasItems) {
                    continue;
                }

                // Data historis dipertahankan. Keterangan sengaja dikosongkan:
                // aplikasi menampilkan "Keterangan belum tersedia", bukan alasan palsu.
                $rows = [];
                if ($allowance > 0) {
                    $rows[] = [
                        'payroll_id' => $payroll->id, 'component_type' => 'allowance',
                        'code' => 'LEGACY_ALLOWANCE', 'name' => 'Tunjangan (data lama)',
                        'amount' => $allowance, 'note' => null, 'period' => $payroll->payroll_period,
                        'sort_order' => 1, 'created_at' => now(), 'updated_at' => now(),
                    ];
                }
                if ($deduction > 0) {
                    $rows[] = [
                        'payroll_id' => $payroll->id, 'component_type' => 'deduction',
                        'code' => 'LEGACY_DEDUCTION', 'name' => 'Potongan (data lama)',
                        'amount' => $deduction, 'note' => null, 'period' => $payroll->payroll_period,
                        'sort_order' => 2, 'created_at' => now(), 'updated_at' => now(),
                    ];
                }
                if ($rows !== []) {
                    DB::table('payroll_items')->insert($rows);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_approvals');
        Schema::dropIfExists('payroll_items');
        Schema::table('payrolls', function (Blueprint $table) {
            $table->dropIndex(['status', 'payroll_period']);
            $table->dropColumn([
                'gross_salary', 'total_incentive', 'currency', 'approved_by', 'approved_at',
                'approval_note', 'paid_by', 'payment_method', 'payment_reference',
                'return_note', 'submitted_at',
            ]);
        });
    }
};
