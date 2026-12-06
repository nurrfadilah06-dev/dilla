<?php

namespace App\Providers;

use App\Models\ActivityReport;
use App\Models\EmployeeWorkSchedule;
use App\Models\Payroll;
use App\Policies\PayrollPolicy;
use App\Policies\VisitReportPolicy;
use App\Policies\WorkSchedulePolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Schema::defaultStringLength(191);

        Gate::policy(Payroll::class, PayrollPolicy::class);
        Gate::policy(EmployeeWorkSchedule::class, WorkSchedulePolicy::class);
        Gate::policy(ActivityReport::class, VisitReportPolicy::class);
    }
}
