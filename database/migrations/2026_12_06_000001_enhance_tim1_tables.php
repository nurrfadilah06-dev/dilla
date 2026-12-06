<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payrolls', function (Blueprint $table): void {
            $table->string('approved_by_name', 150)->nullable()->after('approved_by');
            $table->foreignId('rejected_by')->nullable()->after('approval_note')->constrained('users')->nullOnDelete();
            $table->string('rejected_by_name', 150)->nullable()->after('rejected_by');
            $table->timestamp('rejected_at')->nullable()->after('rejected_by_name');
            $table->text('rejection_reason')->nullable()->after('rejected_at');
        });

        Schema::table('payroll_approvals', function (Blueprint $table): void {
            $table->string('approver_name', 150)->nullable()->after('approver_id');
        });

        Schema::table('employee_work_schedules', function (Blueprint $table): void {
            $table->timestamp('submitted_at')->nullable()->after('requested_by');
            $table->foreignId('reviewed_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->foreignId('cancelled_by')->nullable()->after('reviewed_at')->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable()->after('cancelled_by');
            $table->text('cancel_reason')->nullable()->after('cancelled_at');
            $table->foreignId('revision_of_id')->nullable()->after('change_note')->constrained('employee_work_schedules')->nullOnDelete();
            $table->boolean('is_holiday_authorized')->default(false)->after('revision_of_id');
        });

        Schema::create('work_schedule_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('schedule_id')->constrained('employee_work_schedules')->cascadeOnDelete();
            $table->string('action', 30);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24)->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name', 150)->nullable();
            $table->text('note')->nullable();
            $table->json('snapshot')->nullable();
            $table->timestamps();

            $table->index(['schedule_id', 'created_at']);
        });

        Schema::table('attendance_settings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('early_clock_in_minutes')->default(120)->after('late_grace_minutes');
            $table->unsignedSmallInteger('late_clock_in_limit_minutes')->nullable()->after('early_clock_in_minutes');
            $table->unsignedSmallInteger('alpha_grace_minutes')->default(0)->after('late_clock_in_limit_minutes');
            $table->unsignedSmallInteger('required_work_minutes')->nullable()->after('alpha_grace_minutes');
            $table->string('holiday_work_policy', 30)->default('authorized_only')->after('required_work_minutes');
        });

        Schema::table('activity_reports', function (Blueprint $table): void {
            $table->string('title', 180)->nullable()->after('report_type');
            $table->timestamp('submitted_at')->nullable()->after('location_note');
        });

        // Backfill nama pemeriksa/penyetuju historis bila sudah ada
        DB::table('payrolls')
            ->whereNotNull('approved_by')
            ->whereNull('approved_by_name')
            ->orderBy('id')
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    $name = DB::table('users')->where('id', $row->approved_by)->value('name');
                    if ($name) {
                        DB::table('payrolls')->where('id', $row->id)->update(['approved_by_name' => $name]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('activity_reports', function (Blueprint $table): void {
            $table->dropColumn(['title', 'submitted_at']);
        });

        Schema::table('attendance_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'early_clock_in_minutes',
                'late_clock_in_limit_minutes',
                'alpha_grace_minutes',
                'required_work_minutes',
                'holiday_work_policy',
            ]);
        });

        Schema::dropIfExists('work_schedule_histories');

        Schema::table('employee_work_schedules', function (Blueprint $table): void {
            $table->dropForeign(['reviewed_by']);
            $table->dropForeign(['cancelled_by']);
            $table->dropForeign(['revision_of_id']);
            $table->dropColumn([
                'submitted_at',
                'reviewed_by',
                'reviewed_at',
                'cancelled_by',
                'cancelled_at',
                'cancel_reason',
                'revision_of_id',
                'is_holiday_authorized',
            ]);
        });

        Schema::table('payroll_approvals', function (Blueprint $table): void {
            $table->dropColumn('approver_name');
        });

        Schema::table('payrolls', function (Blueprint $table): void {
            $table->dropForeign(['rejected_by']);
            $table->dropColumn([
                'approved_by_name',
                'rejected_by',
                'rejected_by_name',
                'rejected_at',
                'rejection_reason',
            ]);
        });
    }
};
