<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->foreignId('schedule_id')->nullable()->constrained('employee_work_schedules')->nullOnDelete();
            $table->dateTime('scheduled_start_at')->nullable();
            $table->dateTime('scheduled_end_at')->nullable();
            $table->dateTime('check_in_at')->nullable();
            $table->dateTime('check_out_at')->nullable();
            $table->unsignedSmallInteger('late_minutes')->notNull()->default(0);
            $table->unsignedSmallInteger('worked_minutes')->nullable();
            $table->string('source', 20)->notNull()->default('manual');
            $table->boolean('is_auto_alpha')->notNull()->default(false);
            $table->timestamp('alpha_marked_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['status', 'attendance_date']);
        });

        Schema::create('attendance_clock_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->date('attendance_date');
            $table->string('event_type', 4);
            $table->dateTime('event_at');
            $table->string('source', 20)->notNull()->default('web');
            $table->string('source_event_id', 80)->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'attendance_date', 'event_at'], 'ace_emp_date_event_idx');
            $table->unique(['source', 'source_event_id']);
        });

        DB::table('attendances')->orderBy('id')->chunkById(100, function ($rows) {
            foreach ($rows as $row) {
                $update = ['source' => 'legacy'];
                if ($row->check_in) {
                    $update['check_in_at'] = $row->attendance_date.' '.substr($row->check_in, 0, 5).':00';
                }
                if ($row->check_out) {
                    $checkIn = $row->check_in ? substr($row->check_in, 0, 5) : null;
                    $out = substr($row->check_out, 0, 5);
                    $date = ($checkIn !== null && $out < $checkIn)
                        ? date('Y-m-d', strtotime($row->attendance_date.' +1 day'))
                        : $row->attendance_date;
                    $update['check_out_at'] = $date.' '.$out.':00';
                }
                DB::table('attendances')->where('id', $row->id)->update($update);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_clock_events');
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropIndex(['status', 'attendance_date']);
            $table->dropColumn([
                'schedule_id', 'scheduled_start_at', 'scheduled_end_at', 'check_in_at',
                'check_out_at', 'late_minutes', 'worked_minutes', 'source',
                'is_auto_alpha', 'alpha_marked_at', 'updated_by',
            ]);
        });
    }
};
