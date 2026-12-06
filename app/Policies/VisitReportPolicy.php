<?php

namespace App\Policies;

use App\Models\ActivityReport;
use App\Models\User;
use App\Support\MenuAccess;

class VisitReportPolicy
{
    public function viewAny(User $user): bool
    {
        return MenuAccess::allowsMenu($user, 'tim1_visits');
    }

    public function view(User $user, ActivityReport $report): bool
    {
        if (! MenuAccess::allowsMenu($user, 'tim1_visits')) {
            return false;
        }

        if ((int) $report->user_id === (int) $user->id) {
            return true;
        }

        return MenuAccess::allowsAction($user, 'tim1_visits', 'review');
    }

    public function create(User $user): bool
    {
        return MenuAccess::allowsAction($user, 'tim1_visits', 'create');
    }

    public function update(User $user, ActivityReport $report): bool
    {
        if (! MenuAccess::allowsAction($user, 'tim1_visits', 'update')) {
            return false;
        }

        $editable = ['Draft', config('tim1.visit.revision_status', 'Perlu Revisi')];

        return (int) $report->user_id === (int) $user->id
            && in_array($report->status, $editable, true);
    }

    public function submit(User $user, ActivityReport $report): bool
    {
        if (! MenuAccess::allowsAction($user, 'tim1_visits', 'submit')) {
            return false;
        }

        $editable = ['Draft', config('tim1.visit.revision_status', 'Perlu Revisi')];

        return (int) $report->user_id === (int) $user->id
            && in_array($report->status, $editable, true);
    }

    public function review(User $user, ActivityReport $report): bool
    {
        $reviewable = [
            config('tim1.visit.pending_status', 'Diajukan'),
            config('tim1.visit.revision_status', 'Perlu Revisi'),
        ];

        return MenuAccess::allowsAction($user, 'tim1_visits', 'review')
            && (int) $report->user_id !== (int) $user->id
            && in_array($report->status, $reviewable, true);
    }
}
