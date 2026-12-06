<?php

namespace App\Policies;

use App\Models\Payroll;
use App\Models\User;
use App\Support\MenuAccess;

class PayrollPolicy
{
    public function viewAny(User $user): bool
    {
        if (! MenuAccess::allowsMenu($user, 'tim1_payroll')) {
            return false;
        }

        if ($user->role === 'staff') {
            return (bool) ($user->employee_id && $user->employee()->exists());
        }

        return true;
    }

    public function view(User $user, Payroll $payroll): bool
    {
        if (! MenuAccess::allowsMenu($user, 'tim1_payroll')) {
            return false;
        }

        if ($user->role === 'staff') {
            return $user->employee_id !== null
                && (int) $user->employee_id === (int) $payroll->employee_id
                && $payroll->isReleasedForStaff();
        }

        if ($user->role === 'finance') {
            return $payroll->isReleasedForStaff();
        }

        return true;
    }

    public function create(User $user): bool
    {
        return MenuAccess::allowsAction($user, 'tim1_payroll', 'create');
    }

    public function editItems(User $user, Payroll $payroll): bool
    {
        return MenuAccess::allowsAction($user, 'tim1_payroll', 'update')
            && $payroll->isEditable();
    }

    public function submit(User $user, Payroll $payroll): bool
    {
        return MenuAccess::allowsAction($user, 'tim1_payroll', 'submit')
            && $payroll->isEditable();
    }

    public function approve(User $user, Payroll $payroll): bool
    {
        // Pemisahan tugas: Super Admin tidak menyetujui atau membayar slip gaji.
        return ! MenuAccess::isSuper($user)
            && MenuAccess::allowsAction($user, 'tim1_payroll', 'approve')
            && $payroll->status === config('tim1.payroll.pending_status', 'Menunggu Persetujuan Direktur')
            && (! $user->employee_id || (int) $user->employee_id !== (int) $payroll->employee_id);
    }

    public function reject(User $user, Payroll $payroll): bool
    {
        return ! MenuAccess::isSuper($user)
            && MenuAccess::allowsAction($user, 'tim1_payroll', 'reject')
            && $payroll->status === config('tim1.payroll.pending_status', 'Menunggu Persetujuan Direktur')
            && (! $user->employee_id || (int) $user->employee_id !== (int) $payroll->employee_id);
    }

    public function returnToDraft(User $user, Payroll $payroll): bool
    {
        $returnable = array_values(array_unique(array_filter(array_merge(
            [config('tim1.payroll.pending_status'), config('tim1.payroll.approved_status')],
            config('tim1.payroll.legacy_approved_statuses', ['Disetujui'])
        ))));

        return ! MenuAccess::isSuper($user)
            && MenuAccess::allowsAction($user, 'tim1_payroll', 'return')
            && in_array($payroll->status, $returnable, true);
    }

    public function pay(User $user, Payroll $payroll): bool
    {
        $payable = array_values(array_unique(array_filter(array_merge(
            [config('tim1.payroll.approved_status')],
            config('tim1.payroll.legacy_approved_statuses', ['Disetujui'])
        ))));

        return ! MenuAccess::isSuper($user)
            && MenuAccess::allowsAction($user, 'tim1_payroll', 'pay')
            && in_array($payroll->status, $payable, true);
    }

    public function viewSlip(User $user, Payroll $payroll): bool
    {
        if (! MenuAccess::allowsMenu($user, 'tim1_payroll') && ! MenuAccess::allowsMenu($user, 'payrolls')) {
            return false;
        }

        if ($user->role === 'staff') {
            return $user->employee_id !== null
                && (int) $user->employee_id === (int) $payroll->employee_id
                && $payroll->isReleasedForStaff();
        }

        if ($user->role === 'finance') {
            return $payroll->isReleasedForStaff();
        }

        return true;
    }
}
