<?php

namespace App\Policies;

use App\Models\EmployeeWorkSchedule;
use App\Models\User;
use App\Support\MenuAccess;

class WorkSchedulePolicy
{
    public function viewAny(User $user): bool
    {
        if (! MenuAccess::allowsMenu($user, 'tim1_schedules')) {
            return false;
        }

        if ($user->role === 'staff') {
            return (bool) ($user->employee_id && $user->employee()->exists());
        }

        return true;
    }

    public function view(User $user, EmployeeWorkSchedule $schedule): bool
    {
        if (! MenuAccess::allowsMenu($user, 'tim1_schedules') && ! MenuAccess::allowsMenu($user, 'tim1_schedule_approvals')) {
            return false;
        }

        if ($user->role === 'staff') {
            return $user->employee_id !== null && (int) $user->employee_id === (int) $schedule->employee_id;
        }

        return true;
    }

    public function create(User $user): bool
    {
        if (! MenuAccess::allowsAction($user, 'tim1_schedules', 'create')) {
            return false;
        }

        if ($user->role === 'staff') {
            $employee = $user->employee;

            return $employee !== null && $employee->isActive();
        }

        return true;
    }

    public function createDirect(User $user): bool
    {
        return MenuAccess::allowsAction($user, 'tim1_schedules', 'create')
            && $user->hasRole(config('tim1.schedule.admin_roles', ['hr', 'super_admin']));
    }

    public function update(User $user, EmployeeWorkSchedule $schedule): bool
    {
        if (! MenuAccess::allowsAction($user, 'tim1_schedules', 'update')) {
            return false;
        }

        $editable = ['Draft', config('tim1.schedule.rejected_status', 'Ditolak')];

        if ($user->hasRole(config('tim1.schedule.admin_roles', ['hr', 'super_admin']))) {
            return in_array($schedule->status, $editable, true);
        }

        return $this->isOwner($user, $schedule) && in_array($schedule->status, $editable, true);
    }

    public function revise(User $user, EmployeeWorkSchedule $schedule): bool
    {
        return MenuAccess::allowsAction($user, 'tim1_schedules', 'update')
            && $user->hasRole(config('tim1.schedule.admin_roles', ['hr', 'super_admin']))
            && $schedule->status === config('tim1.schedule.approved_status', 'Disetujui');
    }

    public function submit(User $user, EmployeeWorkSchedule $schedule): bool
    {
        if (! MenuAccess::allowsAction($user, 'tim1_schedules', 'submit')) {
            return false;
        }

        if ($schedule->status !== 'Draft') {
            return false;
        }

        return $this->isOwner($user, $schedule)
            || $user->hasRole(config('tim1.schedule.admin_roles', ['hr', 'super_admin']));
    }

    public function approve(User $user, EmployeeWorkSchedule $schedule): bool
    {
        if (! MenuAccess::allowsAction($user, 'tim1_schedule_approvals', 'approve')) {
            return false;
        }

        if ($schedule->status !== config('tim1.schedule.pending_status', 'Menunggu Persetujuan')) {
            return false;
        }

        if ($schedule->requested_by !== null && (int) $schedule->requested_by === (int) $user->id) {
            return false;
        }

        if ($user->employee_id !== null && (int) $user->employee_id === (int) $schedule->employee_id) {
            return false;
        }

        return true;
    }

    public function reject(User $user, EmployeeWorkSchedule $schedule): bool
    {
        if (! MenuAccess::allowsAction($user, 'tim1_schedule_approvals', 'reject')) {
            return false;
        }

        if ($schedule->status !== config('tim1.schedule.pending_status', 'Menunggu Persetujuan')) {
            return false;
        }

        if ($schedule->requested_by !== null && (int) $schedule->requested_by === (int) $user->id) {
            return false;
        }

        if ($user->employee_id !== null && (int) $user->employee_id === (int) $schedule->employee_id) {
            return false;
        }

        return true;
    }

    public function cancel(User $user, EmployeeWorkSchedule $schedule): bool
    {
        if (! MenuAccess::allowsAction($user, 'tim1_schedules', 'cancel')) {
            return false;
        }

        if ($user->hasRole(config('tim1.schedule.admin_roles', ['hr', 'super_admin']))) {
            return in_array($schedule->status, [
                'Draft',
                config('tim1.schedule.pending_status', 'Menunggu Persetujuan'),
                config('tim1.schedule.approved_status', 'Disetujui'),
            ], true);
        }

        return $this->isOwner($user, $schedule) && in_array($schedule->status, [
            'Draft',
            config('tim1.schedule.pending_status', 'Menunggu Persetujuan'),
        ], true);
    }

    public function complete(User $user, EmployeeWorkSchedule $schedule): bool
    {
        return MenuAccess::allowsAction($user, 'tim1_schedules', 'complete')
            && $schedule->status === config('tim1.schedule.approved_status', 'Disetujui');
    }

    private function isOwner(User $user, EmployeeWorkSchedule $schedule): bool
    {
        if ($schedule->requested_by !== null && (int) $schedule->requested_by === (int) $user->id) {
            return true;
        }

        return $user->employee_id !== null && (int) $user->employee_id === (int) $schedule->employee_id;
    }
}
