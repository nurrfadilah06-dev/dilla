<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_work_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->date('schedule_date');
            $table->dateTime('start_at');
            $table->dateTime('end_at');
            $table->string('kind', 12)->notNull()->default('request'); // request|admin
            $table->string('status', 24)->notNull()->default('Draft');
            $table->string('work_type', 120)->nullable();
            $table->text('reason')->nullable();
            $table->string('location', 180)->nullable();
            $table->string('responsible_person', 120)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->text('change_note')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'start_at']);
            $table->index(['status', 'schedule_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_work_schedules');
    }
};
